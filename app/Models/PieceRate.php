<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Shop rate card: pay per piece for a cloth type and/or production stage.
 * NULL cloth_type_id / stage_id are wildcards. Queries filter on parent_id explicitly.
 */
class PieceRate extends Model
{
    protected $fillable = ['parent_id', 'cloth_type_id', 'stage_id', 'rate'];

    protected $casts = ['rate' => 'decimal:2'];

    public function clothType()
    {
        return $this->belongsTo(ClothType::class, 'cloth_type_id');
    }

    public function stage()
    {
        return $this->belongsTo(ProductionStage::class, 'stage_id');
    }

    /**
     * Rate per piece for a shop / cloth type / stage. The most specific row wins:
     * (cloth type + stage) > (cloth type, any stage) > (any cloth type, stage) > (shop default).
     * Returns null when the shop has no matching row.
     */
    public static function resolve(int $parentId, ?int $clothTypeId, ?int $stageId): ?float
    {
        $rows = static::where('parent_id', $parentId)
            ->where(function ($q) use ($clothTypeId) {
                $q->whereNull('cloth_type_id');
                if ($clothTypeId) {
                    $q->orWhere('cloth_type_id', $clothTypeId);
                }
            })
            ->where(function ($q) use ($stageId) {
                $q->whereNull('stage_id');
                if ($stageId) {
                    $q->orWhere('stage_id', $stageId);
                }
            })
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $best = $rows->sortByDesc(function ($r) {
            return ($r->cloth_type_id ? 2 : 0) + ($r->stage_id ? 1 : 0);
        })->first();

        return round((float) $best->rate, 2);
    }
}
