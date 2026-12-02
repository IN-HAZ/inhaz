<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Append-only records (chat messages, audit logs): created once, never
 * updated or deleted through the model layer (US-802 §3.2).
 *
 * Fields listed in $appendOnlyMutable (e.g. messages.read_at) may still be
 * changed — everything else is frozen after insert.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function ($model) {
            $allowed = property_exists($model, 'appendOnlyMutable') ? $model->appendOnlyMutable : [];
            $illegal = array_diff(array_keys($model->getDirty()), $allowed);

            if ($illegal !== []) {
                throw new LogicException(static::class.' is append-only; cannot modify: '.implode(', ', $illegal));
            }
        });

        static::deleting(function () {
            throw new LogicException(static::class.' is append-only; records cannot be deleted.');
        });
    }
}
