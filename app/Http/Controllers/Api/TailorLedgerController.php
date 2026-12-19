<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TailorLedger;
use App\Models\User;
use App\Models\ProductionAssignment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TailorLedgerController extends Controller
{
    private function isShopStaff(int $userId): bool
    {
        return User::where('id', $userId)
            ->where('parent_id', parentId())
            ->whereNotIn('type', ['customer', 'owner', 'super admin'])
            ->exists();
    }

    public function index()
    {
        $parentId = parentId();

        // Get all workers / tailors in this tenancy
        $tailors = User::where('parent_id', $parentId)
            ->whereIn('type', ['employee', 'worker', 'tailor'])
            ->get();

        // Totals per tailor in three grouped queries (not three queries per tailor).
        $tailorIds = $tailors->pluck('id');
        $earningsByTailor = ProductionAssignment::where('parent_id', $parentId)
            ->whereIn('worker_id', $tailorIds)
            ->where('status', 'completed')
            ->selectRaw('worker_id, SUM(piece_rate_pay) as total')
            ->groupBy('worker_id')
            ->pluck('total', 'worker_id');
        $ledgerTotals = TailorLedger::where('parent_id', $parentId)
            ->whereIn('tailor_id', $tailorIds)
            ->whereIn('type', ['advance', 'settlement'])
            ->selectRaw('tailor_id, type, SUM(amount) as total')
            ->groupBy('tailor_id', 'type')
            ->get()
            ->groupBy('tailor_id');

        $summaries = [];

        foreach ($tailors as $tailor) {
            $earnings = (float) ($earningsByTailor[$tailor->id] ?? 0);
            $rows = $ledgerTotals->get($tailor->id, collect());
            $advances = (float) optional($rows->firstWhere('type', 'advance'))->total;
            $settlements = (float) optional($rows->firstWhere('type', 'settlement'))->total;

            $netPayable = max(0, $earnings - $advances - $settlements);

            $summaries[] = [
                'tailor_id' => $tailor->id,
                'tailor_name' => $tailor->name,
                'email' => $tailor->email,
                'total_earnings' => round($earnings, 2),
                'total_advances' => round($advances, 2),
                'total_settlements' => round($settlements, 2),
                'net_payable' => round($netPayable, 2),
            ];
        }

        // Recent transaction history
        $transactions = TailorLedger::where('parent_id', $parentId)
            ->with('tailor')
            ->orderBy('id', 'desc')
            ->limit(50)
            ->get()
            ->map(function ($t) {
                return [
                    'id' => $t->id,
                    'tailor_name' => $t->tailor->name ?? 'Tailor',
                    'type' => $t->type,
                    'amount' => (float) $t->amount,
                    'notes' => $t->notes,
                    'created_at' => $t->created_at ? $t->created_at->format('Y-m-d H:i') : '',
                ];
            });

        return response()->json([
            'success' => true,
            'tailor_summaries' => $summaries,
            'data' => $summaries,
            'transactions' => $transactions,
            'currency_symbol' => settings()['CURRENCY_SYMBOL'] ?? '₹',
        ]);
    }

    public function recordAdvance(Request $request)
    {
        $request->validate([
            'tailor_id' => 'required|integer',
            'amount' => 'required|numeric|min:1',
            'notes' => 'nullable|string',
        ]);

        // The tailor must be a staff member of this shop.
        if (!$this->isShopStaff((int) $request->tailor_id)) {
            return response()->json(['success' => false, 'message' => 'This staff member does not belong to your shop.'], 422);
        }

        $ledger = TailorLedger::create([
            'tailor_id' => $request->tailor_id,
            'type' => 'advance',
            'amount' => $request->amount,
            'notes' => $request->notes ?? 'Salary Advance',
            'parent_id' => parentId(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Salary advance recorded successfully',
            'ledger' => $ledger
        ]);
    }

    public function processSettlement(Request $request)
    {
        $request->validate([
            'tailor_id' => 'required|integer',
            'amount' => 'required|numeric|min:1',
            'notes' => 'nullable|string',
        ]);

        // The tailor must be a staff member of this shop.
        if (!$this->isShopStaff((int) $request->tailor_id)) {
            return response()->json(['success' => false, 'message' => 'This staff member does not belong to your shop.'], 422);
        }

        $ledger = TailorLedger::create([
            'tailor_id' => $request->tailor_id,
            'type' => 'settlement',
            'amount' => $request->amount,
            'notes' => $request->notes ?? 'Disbursement Settlement',
            'parent_id' => parentId(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Payout settlement processed successfully',
            'ledger' => $ledger
        ]);
    }
}
