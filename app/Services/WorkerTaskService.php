<?php

namespace App\Services;

use App\Http\Controllers\ProductionPipelineController;
use App\Models\Order;
use App\Models\PieceRate;
use App\Models\ProductionAssignment;
use App\Models\ProductionStage;
use App\Models\TailorLedger;
use Illuminate\Support\Facades\DB;

/**
 * Completing a production assignment: status, piece-rate pay, earning ledger entry and
 * moving the order to the next production stage.
 *
 * Earnings model: the assignment's piece_rate_pay on completed assignments is the source of truth
 * (the same figure TailorLedgerController::index and the web worker board already sum). One
 * tailor_ledgers row of type "earning" (reference_id = assignment id) is written per completed
 * assignment as the ledger record of that pay.
 */
class WorkerTaskService
{
    /**
     * Pay for an assignment: the amount set when it was assigned, otherwise the shop rate card
     * (rate per piece x order quantity). 0 when neither is set.
     */
    public static function payFor(ProductionAssignment $assignment, ?Order $order): float
    {
        $preset = round((float) $assignment->piece_rate_pay, 2);
        if ($preset > 0) {
            return $preset;
        }
        if (!$order) {
            return 0.0;
        }

        $rate = PieceRate::resolve(
            (int) $assignment->parent_id,
            $order->cloth_type ? (int) $order->cloth_type : null,
            $assignment->stage_id ? (int) $assignment->stage_id : null
        );
        if ($rate === null) {
            return 0.0;
        }

        return round($rate * max(1, (int) $order->quantity), 2);
    }

    /**
     * Mark the assignment completed (inside a row lock, so a repeated or concurrent call does
     * nothing). Returns ['completed' => bool (false when it already was), 'earning' => ?TailorLedger,
     * 'stage' => ?ProductionStage (the stage the order moved to)].
     */
    public static function complete(int $assignmentId, ?string $note = null): array
    {
        return DB::transaction(function () use ($assignmentId, $note) {
            $assignment = ProductionAssignment::withoutGlobalScopes()->lockForUpdate()->findOrFail($assignmentId);
            if ($assignment->status === 'completed') {
                return ['completed' => false, 'earning' => null, 'stage' => null, 'assignment' => $assignment];
            }

            $order = Order::withoutGlobalScopes()->where('parent_id', $assignment->parent_id)->find($assignment->order_id);

            $assignment->status = 'completed';
            $assignment->completed_at = now();
            $assignment->piece_rate_pay = self::payFor($assignment, $order);
            if ($note !== null && trim($note) !== '') {
                $assignment->notes = trim(trim((string) $assignment->notes) . "\n[Done] " . trim($note));
            }
            $assignment->save();

            $earning = self::recordEarning($assignment);
            $stage = $order ? self::advanceOrder($order, $assignment) : null;

            return ['completed' => true, 'earning' => $earning, 'stage' => $stage, 'assignment' => $assignment];
        });
    }

    /** Create the "earning" ledger row for a completed assignment once (no-op when pay is 0). */
    public static function recordEarning(ProductionAssignment $assignment): ?TailorLedger
    {
        $amount = round((float) $assignment->piece_rate_pay, 2);
        if ($amount <= 0) {
            return null;
        }

        $existing = TailorLedger::where('type', 'earning')
            ->where('reference_id', $assignment->id)
            ->where('tailor_id', $assignment->worker_id)
            ->first();
        if ($existing) {
            return $existing;
        }

        return TailorLedger::create([
            'tailor_id' => $assignment->worker_id,
            'type' => 'earning',
            'amount' => $amount,
            'notes' => 'Piece-rate pay for task #' . $assignment->id,
            'reference_id' => $assignment->id,
            'parent_id' => $assignment->parent_id,
        ]);
    }

    /**
     * Keep pay and the earning ledger row in step after a plain status change (kanban / task board):
     * entering "completed" fills the pay from the rate card and records the earning, leaving it
     * removes the earning row. Does not move the order's stage.
     */
    public static function syncEarningAfterStatusChange(ProductionAssignment $assignment, ?string $oldStatus): void
    {
        try {
            if ($assignment->status === 'completed' && $oldStatus !== 'completed') {
                $order = Order::withoutGlobalScopes()->where('parent_id', $assignment->parent_id)->find($assignment->order_id);
                $pay = self::payFor($assignment, $order);
                if ($pay !== round((float) $assignment->piece_rate_pay, 2)) {
                    $assignment->piece_rate_pay = $pay;
                    $assignment->save();
                }
                self::recordEarning($assignment);
            } elseif ($assignment->status !== 'completed' && $oldStatus === 'completed') {
                self::revokeEarning($assignment);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Earning sync failed: ' . $e->getMessage());
        }
    }

    /** Drop the earning row when an assignment is moved back out of "completed". */
    public static function revokeEarning(ProductionAssignment $assignment): void
    {
        TailorLedger::where('type', 'earning')
            ->where('reference_id', $assignment->id)
            ->where('tailor_id', $assignment->worker_id)
            ->delete();
    }

    /**
     * Move the order to the stage after the assignment's stage, using the shared pipeline mapping.
     * Only when the order is still at that stage and no other open assignment for the same stage
     * remains. Returns the new stage, or null when the order did not move.
     */
    public static function advanceOrder(Order $order, ProductionAssignment $assignment): ?ProductionStage
    {
        $stages = ProductionStage::withoutGlobalScopes()
            ->where('parent_id', $order->parent_id)
            ->orderBy('order_index')
            ->orderBy('id')
            ->get();
        if ($stages->isEmpty()) {
            return null;
        }

        $fromId = $assignment->stage_id ?: $order->production_stage_id;
        if (!$fromId) {
            return null;
        }
        if ($order->production_stage_id && (int) $order->production_stage_id !== (int) $fromId) {
            return null; // the order has already moved elsewhere
        }

        $stillOpen = ProductionAssignment::withoutGlobalScopes()
            ->where('parent_id', $order->parent_id)
            ->where('order_id', $order->id)
            ->where('id', '!=', $assignment->id)
            ->where('status', '!=', 'completed')
            ->where(function ($q) use ($fromId) {
                $q->where('stage_id', $fromId)->orWhereNull('stage_id');
            })
            ->exists();
        if ($stillOpen) {
            return null;
        }

        $index = $stages->search(function ($s) use ($fromId) {
            return (int) $s->id === (int) $fromId;
        });
        if ($index === false || !isset($stages[$index + 1])) {
            return null;
        }

        $next = $stages[$index + 1];
        ProductionPipelineController::applyStage($order, $next);

        return $next;
    }
}
