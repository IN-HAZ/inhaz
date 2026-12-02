<?php

use App\Enums\OfferStatus;
use App\Models\DeliveryRequest;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Private channels (spec 01 §2.2). Auth endpoint: POST /api/v1/broadcasting/auth
| with the Sanctum bearer token (mobile lib/api/echo.ts).
*/

// Personal notifications (offer accepted, document status, ...).
Broadcast::channel('user.{id}', fn (User $user, int $id) => $user->id === $id);

// Bidding thread: the request owner, drivers who bid on it, and approved
// drivers while the request is OPEN (they watch the detail screen).
Broadcast::channel('request.{requestId}', function (User $user, int $requestId) {
    $request = DeliveryRequest::find($requestId);
    if (! $request) {
        return false;
    }

    if ($request->user_id === $user->id) {
        return true;
    }

    if ($request->offers()->where('user_id', $user->id)->where('status', '!=', OfferStatus::Withdrawn)->exists()) {
        return true;
    }

    return $request->isOpen() && $user->driverProfile?->isApproved();
});

// Active trip: GPS pings, status transitions, chat.
Broadcast::channel('trip.{tripId}', function (User $user, int $tripId) {
    $trip = Trip::find($tripId);

    return $trip && in_array($user->id, [$trip->client_user_id, $trip->driver_user_id], true);
});

// Driver live feed (new / claimed / cancelled requests). Applicants included
// (read-only markers, mobile decision Q4).
Broadcast::channel('drivers.feed', fn (User $user) => $user->driverProfile !== null);
