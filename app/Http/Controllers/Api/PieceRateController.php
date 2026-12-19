<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClothType;
use App\Models\PieceRate;
use App\Models\ProductionStage;
use Illuminate\Http\Request;

/**
 * Shop piece-rate card (owner / manager / "manage user"). A null cloth_type_id or stage_id means
 * "any"; the most specific row is used when a task is completed.
 */
class PieceRateController extends Controller
{
    private function payload(PieceRate $r): array
    {
        return [
            'id' => $r->id,
            'cloth_type_id' => $r->cloth_type_id ? (int) $r->cloth_type_id : null,
            'cloth_type_name' => $r->cloth_type_id ? optional($r->clothType)->title : 'Any cloth type',
            'stage_id' => $r->stage_id ? (int) $r->stage_id : null,
            'stage_name' => $r->stage_id ? optional($r->stage)->name : 'Any stage',
            'rate' => round((float) $r->rate, 2),
        ];
    }

    public function index()
    {
        $rates = PieceRate::with([
            'clothType' => function ($q) {
                $q->withoutGlobalScopes();
            },
            'stage' => function ($q) {
                $q->withoutGlobalScopes();
            },
        ])
            ->where('parent_id', parentId())
            ->orderBy('cloth_type_id')
            ->orderBy('stage_id')
            ->get()
            ->map(function ($r) {
                return $this->payload($r);
            });

        return response()->json([
            'success' => true,
            'data' => $rates,
            'currency_symbol' => settings()['CURRENCY_SYMBOL'] ?? '₹',
        ]);
    }

    /** Validates the body and returns [cloth_type_id, stage_id, rate] or a 422 response. */
    private function validated(Request $request, ?int $ignoreId = null)
    {
        $request->validate([
            'cloth_type_id' => 'nullable|integer',
            'stage_id' => 'nullable|integer',
            'rate' => 'required|numeric|min:0|max:9999999999.99',
        ]);

        $clothTypeId = $request->filled('cloth_type_id') ? (int) $request->cloth_type_id : null;
        $stageId = $request->filled('stage_id') ? (int) $request->stage_id : null;

        if ($clothTypeId && !ClothType::withoutGlobalScopes()->where('parent_id', parentId())->whereKey($clothTypeId)->exists()) {
            return response()->json(['success' => false, 'message' => 'Cloth type not found', 'errors' => ['cloth_type_id' => ['Cloth type not found']]], 422);
        }
        if ($stageId && !ProductionStage::withoutGlobalScopes()->where('parent_id', parentId())->whereKey($stageId)->exists()) {
            return response()->json(['success' => false, 'message' => 'Production stage not found', 'errors' => ['stage_id' => ['Production stage not found']]], 422);
        }

        $duplicate = PieceRate::where('parent_id', parentId())
            ->where(function ($q) use ($clothTypeId) {
                $clothTypeId ? $q->where('cloth_type_id', $clothTypeId) : $q->whereNull('cloth_type_id');
            })
            ->where(function ($q) use ($stageId) {
                $stageId ? $q->where('stage_id', $stageId) : $q->whereNull('stage_id');
            })
            ->when($ignoreId, function ($q) use ($ignoreId) {
                $q->where('id', '!=', $ignoreId);
            })
            ->exists();
        if ($duplicate) {
            return response()->json(['success' => false, 'message' => 'A rate for this cloth type and stage already exists.'], 422);
        }

        return [$clothTypeId, $stageId, round((float) $request->rate, 2)];
    }

    public function store(Request $request)
    {
        $v = $this->validated($request);
        if (!is_array($v)) {
            return $v;
        }

        $rate = PieceRate::create([
            'parent_id' => parentId(),
            'cloth_type_id' => $v[0],
            'stage_id' => $v[1],
            'rate' => $v[2],
        ]);

        return response()->json(['success' => true, 'message' => 'Piece rate saved', 'data' => $this->payload($rate->fresh())], 201);
    }

    public function update(Request $request, $id)
    {
        $rate = PieceRate::where('parent_id', parentId())->find($id);
        if (!$rate) {
            return response()->json(['success' => false, 'message' => 'Piece rate not found'], 404);
        }

        $v = $this->validated($request, $rate->id);
        if (!is_array($v)) {
            return $v;
        }

        $rate->update(['cloth_type_id' => $v[0], 'stage_id' => $v[1], 'rate' => $v[2]]);

        return response()->json(['success' => true, 'message' => 'Piece rate updated', 'data' => $this->payload($rate->fresh())]);
    }

    public function destroy($id)
    {
        $rate = PieceRate::where('parent_id', parentId())->find($id);
        if (!$rate) {
            return response()->json(['success' => false, 'message' => 'Piece rate not found'], 404);
        }
        $rate->delete();

        return response()->json(['success' => true, 'message' => 'Piece rate deleted']);
    }
}
