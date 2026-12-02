<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['offer_id', 'proposed_by', 'price', 'message'])]
class OfferRound extends Model
{
    public const UPDATED_AT = null;

    public const BY_CLIENT = 'client';

    public const BY_DRIVER = 'driver';

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }
}
