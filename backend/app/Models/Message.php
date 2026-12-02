<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['delivery_request_id', 'trip_id', 'sender_id', 'content', 'photo_path', 'read_at'])]
class Message extends Model
{
    use AppendOnly, HasFactory;

    public const UPDATED_AT = null;

    /** Only the read receipt may change after insert. */
    protected array $appendOnlyMutable = ['read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function deliveryRequest(): BelongsTo
    {
        return $this->belongsTo(DeliveryRequest::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
