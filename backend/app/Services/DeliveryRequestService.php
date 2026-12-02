<?php

namespace App\Services;

use App\Enums\DeliveryRequestStatus;
use App\Enums\OfferStatus;
use App\Events\DriverFeedEvent;
use App\Models\DeliveryRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeliveryRequestService
{
    /**
     * Create a request. It is always persisted as DRAFT first, then promoted
     * to OPEN through publish() so the publish invariants are enforced on
     * every path (no more "OPEN request without stops/price").
     *
     * - status=DRAFT            → stays a draft.
     * - status=OPEN             → must be publishable, otherwise DomainException (422).
     * - no status, empty body   → draft (wizard flow).
     * - no status, full body    → auto-published when publishable, else kept as draft.
     */
    public function create(User $user, array $data = [], array $stops = []): DeliveryRequest
    {
        $requestedStatus = $data['status'] ?? null;
        unset($data['status']);
        $data['vehicle_type'] = isset($data['vehicle_type']) ? mb_strtolower($data['vehicle_type']) : null;

        return DB::transaction(function () use ($user, $data, $stops, $requestedStatus) {
            $deliveryRequest = $user->deliveryRequests()->create(
                array_merge($data, ['status' => DeliveryRequestStatus::Draft])
            );

            foreach ($stops as $index => $stop) {
                $stop['order'] = $stop['order'] ?? $index;
                $deliveryRequest->stops()->create($stop);
            }

            $wantsOpen = $requestedStatus === DeliveryRequestStatus::Open->value;
            $autoPublish = $requestedStatus === null && (! empty(array_filter($data)) || ! empty($stops));

            if ($wantsOpen) {
                return $this->publish($deliveryRequest);
            }

            if ($autoPublish && $this->publishabilityError($deliveryRequest) === null) {
                return $this->publish($deliveryRequest);
            }

            return $deliveryRequest->load(['stops', 'photos']);
        });
    }

    public function patchStep(DeliveryRequest $deliveryRequest, string $step, array $data): DeliveryRequest
    {
        if (! $deliveryRequest->isDraft()) {
            throw new \DomainException('Seules les demandes en brouillon peuvent être modifiées par étapes');
        }

        switch ($step) {
            case 'locations':
                if (isset($data['stops']) && is_array($data['stops'])) {
                    $deliveryRequest->stops()->delete();
                    foreach ($data['stops'] as $index => $stop) {
                        $deliveryRequest->stops()->create([
                            'type' => $stop['type'] ?? 'DESTINATION',
                            'address' => $stop['address'] ?? '',
                            'latitude' => $stop['latitude'] ?? null,
                            'longitude' => $stop['longitude'] ?? null,
                            'contact_name' => $stop['contact_name'] ?? null,
                            'contact_phone' => $stop['contact_phone'] ?? null,
                            'order' => $stop['order'] ?? $index,
                        ]);
                    }
                }
                break;

            case 'package':
                $updateData = [];
                if (array_key_exists('package_description', $data)) {
                    $updateData['description'] = $data['package_description'];
                } elseif (array_key_exists('description', $data)) {
                    $updateData['description'] = $data['description'];
                }

                if (array_key_exists('package_weight_kg', $data)) {
                    $updateData['package_weight'] = $data['package_weight_kg'];
                } elseif (array_key_exists('package_weight', $data)) {
                    $updateData['package_weight'] = $data['package_weight'];
                }

                if (! empty($updateData)) {
                    $deliveryRequest->update($updateData);
                }
                break;

            case 'vehicle':
                if (isset($data['vehicle_type'])) {
                    $deliveryRequest->update(['vehicle_type' => mb_strtolower($data['vehicle_type'])]);
                }
                break;

            case 'pricing':
                if (isset($data['proposed_price'])) {
                    $price = (float) $data['proposed_price'];
                    $minPrice = app(SystemSettings::class)->float(SystemSettings::MIN_PRICE);
                    if ($price < $minPrice) {
                        throw new \DomainException("Le prix proposé ne peut pas être inférieur à {$minPrice} MAD");
                    }
                    $deliveryRequest->update(['proposed_price' => $price]);
                }
                break;

            default:
                throw new \DomainException("Étape invalide: {$step}");
        }

        return $deliveryRequest->fresh(['stops', 'photos']);
    }

    public function update(DeliveryRequest $deliveryRequest, array $data): DeliveryRequest
    {
        if (! $deliveryRequest->canBeModified()) {
            throw new \DomainException('Cette demande ne peut plus être modifiée');
        }

        if (array_key_exists('vehicle_type', $data) && $data['vehicle_type'] !== null) {
            $data['vehicle_type'] = mb_strtolower($data['vehicle_type']);
        }

        return DB::transaction(function () use ($deliveryRequest, $data) {
            $deliveryRequest->update($data);

            // An OPEN request is visible to drivers: it must stay publishable.
            if ($deliveryRequest->isOpen() && ($error = $this->publishabilityError($deliveryRequest->fresh())) !== null) {
                throw new \DomainException($error);
            }

            return $deliveryRequest->fresh(['stops', 'photos']);
        });
    }

    public function publish(DeliveryRequest $deliveryRequest): DeliveryRequest
    {
        if (! $deliveryRequest->isDraft()) {
            throw new \DomainException('Seules les demandes en brouillon peuvent être publiées');
        }

        if (($error = $this->publishabilityError($deliveryRequest)) !== null) {
            throw new \DomainException($error);
        }

        $deliveryRequest->update(['status' => DeliveryRequestStatus::Open]);
        $deliveryRequest = $deliveryRequest->fresh(['stops', 'photos']);

        if ($payload = NearbyRequestFeed::present($deliveryRequest)) {
            DriverFeedEvent::dispatch('new_request', 'Nouvelle demande', $payload['pickup_address'].' → '.$payload['destination_address'], $payload);
        }

        return $deliveryRequest;
    }

    /**
     * Returns the first reason the request cannot be OPEN, or null if it can.
     */
    public function publishabilityError(DeliveryRequest $deliveryRequest): ?string
    {
        $pickupCount = $deliveryRequest->stops()->where('type', 'PICKUP')->count();
        $destCount = $deliveryRequest->stops()->where('type', 'DESTINATION')->count();

        if ($pickupCount < 1 || $destCount < 1) {
            return 'Il faut au moins un point de retrait (PICKUP) et une destination';
        }

        if (empty($deliveryRequest->description)) {
            return 'La description du colis est obligatoire pour publier';
        }

        if (empty($deliveryRequest->vehicle_type)) {
            return 'Le type de véhicule est obligatoire pour publier';
        }

        $minPrice = app(SystemSettings::class)->float(SystemSettings::MIN_PRICE);
        if (is_null($deliveryRequest->proposed_price) || (float) $deliveryRequest->proposed_price < $minPrice) {
            return "Le prix proposé ne peut pas être inférieur à {$minPrice} MAD";
        }

        return null;
    }

    public function cancel(DeliveryRequest $deliveryRequest, ?string $reason = null): DeliveryRequest
    {
        return DB::transaction(function () use ($deliveryRequest, $reason) {
            $deliveryRequest = DeliveryRequest::lockForUpdate()->findOrFail($deliveryRequest->id);

            if (! $deliveryRequest->canBeCancelled()) {
                throw new \DomainException('Cette demande ne peut pas être annulée');
            }

            $deliveryRequest->update([
                'status' => DeliveryRequestStatus::Cancelled,
                'cancellation_reason' => $reason,
            ]);

            // Drivers must not keep "pending" bids on a dead request.
            $deliveryRequest->offers()
                ->where('status', OfferStatus::Pending)
                ->update([
                    'status' => OfferStatus::Rejected,
                    'rejection_reason' => 'Demande annulée par le client',
                ]);

            DriverFeedEvent::dispatch('request_cancelled', 'Demande annulée', 'Cette demande n\'est plus disponible.', null, $deliveryRequest->id);

            return $deliveryRequest->fresh(['stops', 'photos']);
        });
    }
}
