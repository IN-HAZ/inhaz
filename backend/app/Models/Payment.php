<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['trip_id', 'method', 'amount', 'status', 'transaction_ref'])]
class Payment extends Model
{
    public const METHOD_CASH = 'cash';

    public const STATUS_COMPLETED = 'completed';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public static function referenceFor(Trip $trip): string
    {
        return 'COD-'.$trip->id;
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
