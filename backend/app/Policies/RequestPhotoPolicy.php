<?php

namespace App\Policies;

use App\Models\DeliveryRequest;
use App\Models\RequestPhoto;
use App\Models\User;

class RequestPhotoPolicy
{
    public function manage(User $user, DeliveryRequest $deliveryRequest): bool
    {
        return $user->id === $deliveryRequest->user_id;
    }

    /**
     * Owner always; approved drivers on OPEN requests (they need the photos to
     * price a bid, spec 05); the assigned driver for the trip's lifetime.
     */
    public function view(User $user, RequestPhoto $photo): bool
    {
        $deliveryRequest = $photo->deliveryRequest;

        if ($user->id === $deliveryRequest->user_id) {
            return true;
        }

        if ($deliveryRequest->isOpen() && $user->isDriver() && $user->driverProfile?->isApproved()) {
            return true;
        }

        return $deliveryRequest->trip?->driver_user_id === $user->id;
    }

    public function delete(User $user, RequestPhoto $photo): bool
    {
        return $user->id === $photo->deliveryRequest->user_id;
    }
}
