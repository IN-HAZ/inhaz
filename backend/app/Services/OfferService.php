<?php

namespace App\Services;

use App\Enums\DeliveryRequestStatus;
use App\Enums\OfferStatus;
use App\Enums\TripStatus;
use App\Events\DriverFeedEvent;
use App\Events\OfferChanged;
use App\Models\DeliveryRequest;
use App\Models\Offer;
use App\Models\OfferRound;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OfferService
{
    public function __construct(private CommissionLedger $ledger) {}

    /**
     * Accept an offer and create the trip.
     *
     * The parent delivery request row is locked first: every offer of the
     * same request serialises on it, so two concurrent accepts of two
     * *different* offers can no longer both succeed (spec 01 §2.4, tech spec §8).
     */
    public function accept(Offer $offer, User $actor): Trip
    {
        return DB::transaction(function () use ($offer, $actor) {
            $deliveryRequest = DeliveryRequest::lockForUpdate()->findOrFail($offer->delivery_request_id);
            $offer = Offer::lockForUpdate()->findOrFail($offer->id);
            $offer->setRelation('deliveryRequest', $deliveryRequest);

            if (! $offer->canBeAccepted()) {
                throw new \DomainException('Cette offre ne peut plus être acceptée.');
            }

            // US-403: you accept the *other* party's latest proposal.
            $acceptingAsClient = $actor->id === $deliveryRequest->user_id;
            if ($acceptingAsClient && ! $offer->isAwaitingClient()) {
                throw new \DomainException('En attente de la réponse du chauffeur à votre contre-offre.');
            }
            if (! $acceptingAsClient && ! $offer->isAwaitingDriver()) {
                throw new \DomainException('En attente de la réponse du client.');
            }

            $offer->accept();

            $losingIds = $deliveryRequest->offers()
                ->where('id', '!=', $offer->id)
                ->where('status', OfferStatus::Pending)
                ->pluck('id');

            $deliveryRequest->offers()
                ->where('id', '!=', $offer->id)
                ->where('status', OfferStatus::Pending)
                ->update([
                    'status' => OfferStatus::Rejected,
                    'rejection_reason' => 'Offre concurrente acceptée',
                ]);

            $deliveryRequest->update(['status' => DeliveryRequestStatus::Matched]);

            // Losing bidders + the winner learn the outcome; drivers' feeds drop the request.
            Offer::whereIn('id', $losingIds)->get()->each(fn (Offer $o) => OfferChanged::dispatch($o, 'rejected'));
            OfferChanged::dispatch($offer->fresh(), 'accepted');
            DriverFeedEvent::dispatch('request_claimed', 'Demande attribuée', 'Cette demande a été attribuée à un chauffeur.', null, $deliveryRequest->id);

            return Trip::create([
                'delivery_request_id' => $offer->delivery_request_id,
                'offer_id' => $offer->id,
                'driver_user_id' => $offer->user_id,
                'client_user_id' => $deliveryRequest->user_id,
                'status' => TripStatus::Assigned,
                'agreed_price' => $offer->price,
                // Spec 07 §2.1: snapshot so later rate changes never rewrite history.
                'commission_rate' => $this->ledger->currentRate(),
                'assigned_at' => now(),
            ]);
        });
    }

    public function store(DeliveryRequest $deliveryRequest, User $user, float $price, ?string $message): Offer
    {
        if (! $deliveryRequest->isOpen()) {
            throw new \DomainException('Cette demande n\'est pas ouverte aux offres');
        }

        if ($deliveryRequest->user_id === $user->id) {
            throw new \DomainException('Vous ne pouvez pas faire une offre sur votre propre demande');
        }

        $minPrice = app(SystemSettings::class)->float(SystemSettings::MIN_PRICE);
        if ($price < $minPrice) {
            throw new \DomainException("Le montant minimum est de {$minPrice} MAD");
        }

        return DB::transaction(function () use ($deliveryRequest, $user, $price, $message) {
            // offers(delivery_request_id, user_id) is UNIQUE: one row per driver
            // per request. A driver who withdrew / was rejected re-bids by
            // re-activating that row instead of hitting the constraint (500).
            $existing = Offer::where('delivery_request_id', $deliveryRequest->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->isPending()) {
                    throw new \DomainException('Vous avez déjà une offre en cours pour cette demande');
                }

                if ($existing->isAccepted()) {
                    throw new \DomainException('Votre offre a déjà été acceptée');
                }

                $existing->update([
                    'status' => OfferStatus::Pending,
                    'awaiting' => OfferRound::BY_CLIENT,
                    'price' => $price,
                    'message' => $message,
                    'rejection_reason' => null,
                ]);
                $existing->rounds()->create(['proposed_by' => OfferRound::BY_DRIVER, 'price' => $price, 'message' => $message]);
                OfferChanged::dispatch($existing, 'created');

                return $existing->fresh();
            }

            $offer = Offer::create([
                'delivery_request_id' => $deliveryRequest->id,
                'user_id' => $user->id,
                'status' => OfferStatus::Pending,
                'awaiting' => OfferRound::BY_CLIENT,
                'price' => $price,
                'message' => $message,
            ]);
            $offer->rounds()->create(['proposed_by' => OfferRound::BY_DRIVER, 'price' => $price, 'message' => $message]);
            OfferChanged::dispatch($offer, 'created');

            return $offer;
        });
    }

    /**
     * US-403 — the party whose turn it is proposes a new price.
     * Client counters a driver proposal; driver re-counters a client one.
     */
    public function counter(Offer $offer, User $actor, float $price, ?string $message): Offer
    {
        $minPrice = app(SystemSettings::class)->float(SystemSettings::MIN_PRICE);
        if ($price < $minPrice) {
            throw new \DomainException("Le montant minimum est de {$minPrice} MAD");
        }

        return DB::transaction(function () use ($offer, $actor, $price, $message) {
            $deliveryRequest = DeliveryRequest::lockForUpdate()->findOrFail($offer->delivery_request_id);
            $offer = Offer::lockForUpdate()->findOrFail($offer->id);

            if (! $offer->isPending() || ! $deliveryRequest->isOpen()) {
                throw new \DomainException('Cette négociation est terminée.');
            }

            $by = $actor->id === $deliveryRequest->user_id ? OfferRound::BY_CLIENT : OfferRound::BY_DRIVER;

            if ($offer->awaiting !== $by) {
                throw new \DomainException("Ce n'est pas à vous de répondre : en attente de l'autre partie.");
            }

            $offer->update([
                'price' => $price,
                'awaiting' => $by === OfferRound::BY_CLIENT ? OfferRound::BY_DRIVER : OfferRound::BY_CLIENT,
            ]);
            $offer->rounds()->create(['proposed_by' => $by, 'price' => $price, 'message' => $message]);

            OfferChanged::dispatch($offer, 'countered');

            return $offer->fresh(['rounds', 'driver']);
        });
    }

    public function reject(Offer $offer, ?string $reason): Offer
    {
        if (! $offer->canBeRejected()) {
            throw new \DomainException('Cette offre ne peut plus être rejetée.');
        }

        $offer->reject($reason);
        OfferChanged::dispatch($offer, 'rejected');

        return $offer->fresh();
    }

    public function withdraw(Offer $offer): Offer
    {
        if (! $offer->canBeWithdrawn()) {
            throw new \DomainException('Cette offre ne peut plus être retirée.');
        }

        $offer->withdraw();
        OfferChanged::dispatch($offer, 'withdrawn');

        return $offer->fresh();
    }
}
