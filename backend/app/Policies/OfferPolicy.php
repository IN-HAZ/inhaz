<?php

namespace App\Policies;

use App\Models\DeliveryRequest;
use App\Models\Offer;
use App\Models\User;

class OfferPolicy
{
    public function viewAny(User $user, DeliveryRequest $deliveryRequest): bool
    {
        return $user->id === $deliveryRequest->user_id;
    }

    /**
     * Only drivers in driver mode with an APPROVED profile may bid
     * (tech spec §4.1 / §4.3). Previously any authenticated user could.
     */
    public function create(User $user, DeliveryRequest $deliveryRequest): bool
    {
        return $user->isDriver()
            && $user->driverProfile !== null
            && $user->driverProfile->isApproved();
    }

    public function accept(User $user, Offer $offer): bool
    {
        return $user->id === $offer->deliveryRequest->user_id;
    }

    public function reject(User $user, Offer $offer): bool
    {
        return $user->id === $offer->deliveryRequest->user_id;
    }

    public function withdraw(User $user, Offer $offer): bool
    {
        return $user->id === $offer->user_id;
    }
}
