<?php

namespace App\Events;

use App\Http\Resources\OfferResource;
use App\Models\Offer;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** US-401 §4.3 / US-402 — offer stream on `private-request.{id}`. */
class OfferChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public bool $afterCommit = true;

    /** @param  'created'|'updated'|'countered'|'accepted'|'rejected'|'withdrawn'  $action */
    public function __construct(public Offer $offer, public string $action) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('request.'.$this->offer->delivery_request_id),
            new PrivateChannel('user.'.$this->offer->user_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'offer.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'request_id' => $this->offer->delivery_request_id,
            'offer' => (new OfferResource($this->offer->loadMissing('driver')))->resolve(),
        ];
    }
}
