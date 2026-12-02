<?php

namespace App\Models;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'delivery_request_id',
    'disk',
    'file_path',
    'file_name',
    'file_type',
    'file_size',
])]
class RequestPhoto extends Model
{
    use HasFactory;

    public const DISK_PRIVATE = 'private';

    public const DISK_S3 = 's3';

    public function storage(): Filesystem
    {
        return Storage::disk($this->disk ?: self::DISK_PRIVATE);
    }

    public function deliveryRequest(): BelongsTo
    {
        return $this->belongsTo(DeliveryRequest::class);
    }

    public function getUrl(): string
    {
        return $this->storage()->url($this->file_path);
    }

    public function getTemporaryUrl(int $expiration = 3600): string
    {
        return $this->storage()->temporaryUrl($this->file_path, now()->addSeconds($expiration));
    }

    public function deleteFile(): bool
    {
        if ($this->file_path && $this->storage()->exists($this->file_path)) {
            return $this->storage()->delete($this->file_path);
        }

        return true;
    }
}
