<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Str;

/**
 * Driver live feed (mobile `FeedEvent` contract, lib/api/mock/types.ts):
 * new_request | request_claimed | request_cancelled.
 */
class DriverFeedEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public bool $afterCommit = true;

    public function __construct(
        public string $type,
        public string $title,
        public string $message,
        public ?array $request = null,
        public ?int $requestId = null,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('drivers.feed');
    }

    public function broadcastAs(): string
    {
        return 'feed.event';
    }

    public function broadcastWith(): array
    {
        return array_filter([
            'id' => (string) Str::uuid(),
            'type' => $this->type,
            'title' => $this->title,
            'message' => $this->message,
            'created_at' => now()->toIso8601String(),
            'request' => $this->request,
            'request_id' => $this->requestId,
        ], fn ($v) => $v !== null);
    }
}
