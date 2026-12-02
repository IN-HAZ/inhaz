<?php

namespace App\Models;

use App\Http\Controllers\Api\V1\ContentController;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['category', 'question', 'answer', 'locale', 'sort_order'])]
class FaqItem extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /** Admin edits (Filament) invalidate the public content cache. */
    protected static function booted(): void
    {
        static::saved(fn () => ContentController::flush());
        static::deleted(fn () => ContentController::flush());
    }
}
