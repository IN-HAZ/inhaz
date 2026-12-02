<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['slug', 'title', 'body_md', 'locale'])]
class ContentPage extends Model
{
    use HasUuids;
}
