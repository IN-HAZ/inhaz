<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MessageResource extends JsonResource
{
    public function toArray(?Request $request = null): array
    {
        return [
            'id' => $this->id,
            'trip_id' => $this->trip_id,
            'sender_id' => $this->sender_id,
            'sender_name' => $this->sender?->name,
            'content' => $this->content,
            'photo_url' => $this->photo_path ? route('messages.photo', $this->resource) : null,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
