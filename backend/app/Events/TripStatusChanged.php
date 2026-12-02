<?php

namespace App\Events;

use App\Models\Trip;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** US-501 — trip milestones pushed to both parties. */
class TripStatusChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public bool $afterCommit = true;

    public function __construct(public Trip $trip) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('trip.'.$this->trip->id),
            new PrivateChannel('user.'.$this->trip->client_user_id),
            new PrivateChannel('user.'.$this->trip->driver_user_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'trip.status';
    }

    public function broadcastWith(): array
    {
        return [
            'trip_id' => $this->trip->id,
            'status' => $this->trip->status->value,
            'cancellation_reason' => $this->trip->cancellation_reason,
            'updated_at' => $this->trip->updated_at?->toIso8601String(),
        ];
    }
}
