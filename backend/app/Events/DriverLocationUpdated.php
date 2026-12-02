<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * US-502 — live GPS ping on `private-trip.{id}`. Broadcast synchronously:
 * a queued ping that arrives late is worthless (spec target < 200 ms).
 */
class DriverLocationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $tripId,
        public float $latitude,
        public float $longitude,
        public ?float $heading = null,
        public ?float $speed = null,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('trip.'.$this->tripId);
    }

    public function broadcastAs(): string
    {
        return 'driver.location';
    }

    public function broadcastWith(): array
    {
        return [
            'trip_id' => $this->tripId,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'heading' => $this->heading,
            'speed' => $this->speed,
            'recorded_at' => now()->toIso8601String(),
        ];
    }
}
