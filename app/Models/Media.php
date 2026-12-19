<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * A photo attached to an order, measurement or customer.
 *
 * No global shop scope: every query filters on parent_id explicitly, and the signed /media/{id}
 * route must resolve the record without a logged-in user.
 */
class Media extends Model
{
    protected $table = 'media';

    public const KINDS = ['fabric', 'reference', 'fitting', 'finished', 'measurement', 'customer'];

    /** Photos per order / measurement / customer. */
    public const MAX_PER_ITEM = 20;

    /** Lifetime of the signed URLs handed to clients. */
    public const URL_TTL_MINUTES = 60;

    /** Short names used in API payloads for the attachable classes. */
    public const TYPE_NAMES = [
        Order::class => 'order',
        Measurement::class => 'measurement',
        User::class => 'customer',
    ];

    protected $fillable = [
        'parent_id',
        'attachable_type',
        'attachable_id',
        'kind',
        'caption',
        'disk',
        'path',
        'thumb_path',
        'original_name',
        'mime',
        'size',
        'width',
        'height',
        'uploaded_by',
    ];

    protected $casts = [
        'size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
    ];

    protected static function booted()
    {
        // Remove the stored files together with the record.
        static::deleted(function (Media $media) {
            try {
                $disk = Storage::disk($media->disk ?: 'private');
                $disk->delete(array_values(array_filter([$media->path, $media->thumb_path])));
            } catch (\Throwable $e) {
                Log::warning('Media file delete failed: ' . $e->getMessage());
            }
        });
    }

    public function attachable()
    {
        return $this->morphTo();
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function url(): string
    {
        return URL::temporarySignedRoute('media.show', now()->addMinutes(self::URL_TTL_MINUTES), ['media' => $this->id]);
    }

    public function thumbUrl(): string
    {
        if (empty($this->thumb_path)) {
            return $this->url();
        }

        return URL::temporarySignedRoute('media.thumb', now()->addMinutes(self::URL_TTL_MINUTES), ['media' => $this->id]);
    }

    public function typeName(): string
    {
        return self::TYPE_NAMES[$this->attachable_type] ?? 'other';
    }

    /** API payload. */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'caption' => $this->caption,
            'attachable_type' => $this->typeName(),
            'attachable_id' => (int) $this->attachable_id,
            'original_name' => $this->original_name,
            'mime' => $this->mime,
            'size' => (int) $this->size,
            'width' => $this->width,
            'height' => $this->height,
            'uploaded_by' => $this->uploaded_by ? (int) $this->uploaded_by : null,
            'uploaded_by_name' => optional($this->uploader)->name,
            'url' => $this->url(),
            'thumb_url' => $this->thumbUrl(),
            'expires_in' => self::URL_TTL_MINUTES * 60,
            'created_at' => $this->created_at ? $this->created_at->format('Y-m-d H:i:s') : null,
        ];
    }
}
