<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'delivery_request_id' => $this->delivery_request_id,
            'status' => $this->status,
            // US-403: whose turn it is (client|driver) + negotiation history.
            'awaiting' => $this->awaiting,
            'rounds' => $this->whenLoaded('rounds', fn () => $this->rounds->map(fn ($r) => [
                'id' => $r->id,
                'proposed_by' => $r->proposed_by,
                'price' => $r->price,
                'message' => $r->message,
                'created_at' => $r->created_at?->toIso8601String(),
            ])),
            'price' => $this->price,
            'message' => $this->message,
            'rejection_reason' => $this->rejection_reason,
            'driver' => new UserResource($this->whenLoaded('driver')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
