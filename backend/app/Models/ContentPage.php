<?php

namespace App\Models;

use App\Http\Controllers\Api\V1\ContentController;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['slug', 'title', 'body_md', 'locale'])]
class ContentPage extends Model
{
    use HasUuids;

    /** Admin edits (Filament) invalidate the public content cache. */
    protected static function booted(): void
    {
        static::saved(fn () => ContentController::flush());
        static::deleted(fn () => ContentController::flush());
    }
}
