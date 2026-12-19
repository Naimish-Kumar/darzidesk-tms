<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use App\Traits\ParentIdTrait;

class Tax extends Model
{
    use HasFactory;
    use ParentIdTrait;

    protected $fillable=[
        'tax',
        'rate',
        'parent_id',
    ];

    protected static function boot()
    {
        parent::boot();

        // getTaxRate() caches rates per request: drop the cache when a tax changes.
        static::saved(function () {
            forgetTaxRateCache();
        });
        static::deleted(function () {
            forgetTaxRateCache();
        });
    }
}
