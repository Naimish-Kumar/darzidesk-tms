<?php

namespace App\Traits;

use App\Models\Media;

/**
 * Photos attached to a model (orders, measurements, customers). Deleting the model deletes its
 * media records, and Media deletes the stored files.
 */
trait HasMedia
{
    public static function bootHasMedia()
    {
        static::deleted(function ($model) {
            try {
                Media::where('attachable_type', $model->getMorphClass())
                    ->where('attachable_id', $model->getKey())
                    ->get()
                    ->each->delete();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Media cleanup failed: ' . $e->getMessage());
            }
        });
    }

    public function photos()
    {
        return $this->morphMany(Media::class, 'attachable')->orderBy('id');
    }
}
