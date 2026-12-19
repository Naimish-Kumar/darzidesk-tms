<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ProductionAssignment;
use App\Models\ProductionStage;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Worker task board. ProductionAssignment, Order and ProductionStage carry the shop scope;
 * users do not, so workers are always looked up inside the current shop.
 */
class WorkerAssignmentController extends Controller
{
    /** Employees and staff without "manage order" only see and move their own tasks. */
    private function onlyOwnTasks(): bool
    {
        $user = \Auth::user();

        return in_array($user->type, ['employee', 'customer'], true)
            || !\App\Http\Middleware\EnsureApiPermission::allows($user, ['manage order']);
    }

    private function canAssign(): bool
    {
        return \Auth::user()->type !== 'customer'
            && \App\Http\Middleware\EnsureApiPermission::allows(\Auth::user(), ['edit order']);
    }

    /** Staff of the current shop who can take tasks (the owner included). */
    private function shopWorkers()
    {
        $shopId = parentId();

        return User::where(function ($q) use ($shopId) {
            $q->where('parent_id', $shopId)->orWhere('id', $shopId);
        })->whereNotIn('type', ['customer', 'super admin'])->get();
    }

    public function index()
    {
        $query = ProductionAssignment::with(['order.customers', 'worker', 'stage'])
            ->orderBy('created_at', 'desc');
        if ($this->onlyOwnTasks()) {
            $query->where('worker_id', \Auth::id());
        }
        $assignments = $query->get();

        $workers = $this->shopWorkers();

        $orders = Order::with('customers')->get();
        $stages = ProductionStage::orderBy('order_index', 'asc')->get();

        // Calculate piece-rate earnings & turnaround time summary per worker
        $workerEarnings = $assignments->groupBy('worker_id')->map(function ($items, $workerId) use ($workers) {
            $worker = $workers->firstWhere('id', $workerId);
            $completedItems = $items->where('status', 'completed');
            $totalEarned = $completedItems->sum('piece_rate_pay');
            $pendingEarned = $items->where('status', '!=', 'completed')->sum('piece_rate_pay');

            // Calculate average turnaround time in days
            $totalHours = 0;
            $completedCount = $completedItems->count();
            foreach ($completedItems as $ci) {
                if ($ci->updated_at && $ci->created_at) {
                    $totalHours += max(1, $ci->created_at->diffInHours($ci->updated_at));
                }
            }
            $avgTatDays = $completedCount > 0 ? round(($totalHours / $completedCount) / 24, 1) : 0;

            return [
                'worker' => $worker,
                'total_earned' => $totalEarned,
                'pending_earned' => $pendingEarned,
                'total_tasks' => $items->count(),
                'completed_tasks' => $completedCount,
                'avg_tat_days' => $avgTatDays,
            ];
        });

        return view('workers.assignments', compact('assignments', 'workers', 'orders', 'stages', 'workerEarnings'));
    }

    public function store(Request $request)
    {
        if (!$this->canAssign()) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }

        $request->validate([
            'order_id' => 'required|integer',
            'worker_id' => 'required|integer',
            'stage_id' => 'nullable|integer',
            'piece_rate_pay' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        // Order and stage lookups are shop-scoped; the worker must be a member of this shop.
        $order = Order::find($request->order_id);
        $worker = $this->shopWorkers()->firstWhere('id', (int) $request->worker_id);
        $stage = $request->filled('stage_id') ? ProductionStage::find($request->stage_id) : null;
        if (!$order || !$worker || ($request->filled('stage_id') && !$stage)) {
            return redirect()->back()->with('error', __('Order, worker or stage not found.'));
        }

        $assignment = ProductionAssignment::create([
            'order_id' => $order->id,
            'worker_id' => $worker->id,
            'stage_id' => $stage ? $stage->id : null,
            'piece_rate_pay' => $request->piece_rate_pay,
            'status' => 'pending',
            'notes' => $request->notes,
            'assigned_at' => now(),
        ]);

        // Dispatch FCM Push & In-App Notification to assigned Tailor Worker
        try {
            $orderCode = $order->order_id;
            \App\Http\Controllers\Api\NotificationController::createNotification(
                $worker->id,
                'order_stage_update',
                '✂️ New Tailor Task Assigned',
                "You have been assigned a new tailoring task for Order {$orderCode}.",
                $order->parent_id ?? 0
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('FCM tailor assignment push error: ' . $e->getMessage());
        }

        return redirect()->back()->with('success', __('Task assigned to tailor successfully.'));
    }

    public function updateStatus(Request $request, $id)
    {
        $assignment = ProductionAssignment::findOrFail($id);
        if ($this->onlyOwnTasks() && (int) $assignment->worker_id !== (int) \Auth::id()) {
            abort(404);
        }

        $request->validate([
            'status' => 'required|in:pending,in_progress,completed',
        ]);

        $oldStatus = $assignment->status;
        $assignment->status = $request->status;
        if ($request->status === 'completed') {
            $assignment->completed_at = now();
        }
        $assignment->save();
        \App\Services\WorkerTaskService::syncEarningAfterStatusChange($assignment, $oldStatus);

        return redirect()->back()->with('success', __('Task status updated successfully.'));
    }

    public function destroy($id)
    {
        if (!$this->canAssign()) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
        $assignment = ProductionAssignment::findOrFail($id);
        $assignment->delete();

        return redirect()->back()->with('success', __('Assignment removed successfully.'));
    }
}
