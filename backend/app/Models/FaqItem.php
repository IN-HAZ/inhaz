<?php

namespace App\Models;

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
}
