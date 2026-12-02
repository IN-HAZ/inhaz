<?php

namespace App\Services;

use App\Enums\DeliveryRequestStatus;
use App\Enums\TripStatus;
use App\Events\TripStatusChanged;
use App\Models\Rating;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TripService
{
    public function __construct(private CommissionLedger $ledger) {}

    public function transition(Trip $trip, TripStatus $newStatus): Trip
    {
        return DB::transaction(function () use ($trip, $newStatus) {
            // Lock so two rapid taps / retries cannot both pass the state check.
            $trip = Trip::lockForUpdate()->findOrFail($trip->id);

            if ($trip->status->nextStatus() !== $newStatus) {
                throw new \DomainException("Transition de {$trip->status->value} vers {$newStatus->value} non autorisée.");
            }

            $trip->transitionTo($newStatus->value);

            if ($newStatus === TripStatus::Delivered) {
                $trip->deliveryRequest->update(['status' => DeliveryRequestStatus::Completed]);
                // Same transaction: commission + COD payment are booked atomically.
                $this->ledger->recordDelivery($trip);
            }

            $trip = $trip->fresh();
            TripStatusChanged::dispatch($trip);

            return $trip;
        });
    }

    public function cancel(Trip $trip, string $reason): Trip
    {
        return DB::transaction(function () use ($trip, $reason) {
            $trip = Trip::lockForUpdate()->findOrFail($trip->id);

            if (! $trip->canBeCancelled()) {
                throw new \DomainException('Ce trajet ne peut plus être annulé.');
            }

            $trip->cancel($reason);
            $trip->deliveryRequest->update(['status' => DeliveryRequestStatus::Cancelled]);

            $trip = $trip->fresh();
            TripStatusChanged::dispatch($trip);

            return $trip;
        });
    }

    public function rate(Trip $trip, User $reviewer, int $score, ?string $comment): Rating
    {
        if (! $trip->isCompleted()) {
            throw new \DomainException('Seuls les trajets terminés peuvent être notés');
        }

        $existing = Rating::where('trip_id', $trip->id)
            ->where('reviewer_id', $reviewer->id)
            ->exists();

        if ($existing) {
            throw new \DomainException('Vous avez déjà noté ce trajet');
        }

        $revieweeId = $reviewer->id === $trip->driver_user_id ? $trip->client_user_id : $trip->driver_user_id;

        return Rating::create([
            'trip_id' => $trip->id,
            'reviewer_id' => $reviewer->id,
            'reviewee_id' => $revieweeId,
            'score' => $score,
            'comment' => $comment,
        ]);
    }
}
