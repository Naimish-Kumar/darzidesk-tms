<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureApiPermission;
use App\Models\ProductionStage;
use App\Models\Order;
use App\Models\ProductionAssignment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProductionController extends Controller
{
    /** Employees and staff without "manage order" are limited to the tasks assigned to them. */
    private function onlyOwnTasks($user): bool
    {
        return $user->type === 'employee' || !EnsureApiPermission::allows($user, ['manage order']);
    }

    public function kanban()
    {
        $stages = ProductionStage::where('parent_id', parentId())
            ->orderBy('order_index')
            ->get()
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'color_code' => $s->color_code,
                    'order_index' => $s->order_index,
                ];
            });

        $orders = Order::where('parent_id', parentId())
            ->whereNotNull('production_stage_id')
            ->with(['customers', 'clothTypes', 'productionStage'])
            ->orderBy('deadline_date')
            ->get()
            ->map(function ($o) {
                return [
                    'id' => $o->id,
                    'order_id' => $o->order_id,
                    'customer_name' => $o->customers->name ?? 'Unknown',
                    'cloth_title' => $o->clothTypes->title ?? 'Garment',
                    'deadline' => $o->deadline_date,
                    'status' => $o->status,
                    'production_stage_id' => $o->production_stage_id,
                ];
            });

        return response()->json([
            'success' => true,
            'stages' => $stages,
            'orders' => $orders,
        ]);
    }

    public function updateStage(Request $request)
    {
        $request->validate([
            'order_id' => 'required|integer',
            'stage_id' => 'required|integer',
        ]);

        $order = Order::where('parent_id', parentId())->findOrFail($request->order_id);
        // The stage must be one of this shop's kanban columns.
        $stage = ProductionStage::where('parent_id', parentId())->findOrFail($request->stage_id);
        $order->production_stage_id = $stage->id;
        $order->save();

        if ($stage) {
            WhatsAppWebhookController::dispatchStageNotification($order->id, $stage->name);
            
            try {
                $title = "Order #{$order->order_id} Stage Update";
                $body = "Your order status is now: {$stage->name}";
                if ($order->customer_id) {
                    NotificationController::createNotification(
                        $order->customer_id,
                        'order_stage_update',
                        $title,
                        $body,
                        $order->parent_id ?? 0
                    );
                }
            } catch (\Throwable $e) {
                \Log::warning('FCM update error: ' . $e->getMessage());
            }
        }

        return response()->json(['success' => true, 'message' => 'Stage updated']);
    }

    public function assignments()
    {
        $user = Auth::user();
        $query = ProductionAssignment::where('parent_id', parentId())
            ->with(['order.customers', 'order.clothTypes', 'worker']);

        // Workers (employees, and staff who cannot manage orders) only see their own tasks.
        if ($this->onlyOwnTasks($user)) {
            $query->where('worker_id', $user->id);
        }

        $assignments = $query->orderBy('id', 'desc')->get()->map(function ($a) {
            return [
                'id' => $a->id,
                'order_id' => $a->order->order_id ?? '-',
                'customer_name' => $a->order->customers->name ?? 'Unknown',
                'tailor_name' => $a->worker->name ?? 'Unknown',
                'status' => $a->status,
                'piece_rate_pay' => $a->piece_rate_pay,
                'notes' => $a->notes,
            ];
        });

        return response()->json([
            'success' => true,
            'assignments' => $assignments,
        ]);
    }

    /**
     * Assign an order to a worker of the shop. Body: order_id (orders.id), staff_id or worker_id,
     * optional piece_rate_pay, notes, stage_id.
     */
    public function assign(Request $request)
    {
        if (!$request->filled('staff_id') && $request->filled('worker_id')) {
            $request->merge(['staff_id' => $request->worker_id]);
        }

        $request->validate([
            'order_id' => 'required|integer',
            'staff_id' => 'required|integer',
            'piece_rate_pay' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
            'stage_id' => 'nullable|integer',
        ]);

        $order = Order::where('parent_id', parentId())->find($request->order_id);
        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Order not found'], 404);
        }

        $worker = User::where('id', $request->staff_id)
            ->where('parent_id', parentId())
            ->whereNotIn('type', ['customer', 'owner', 'super admin'])
            ->first();
        if (!$worker) {
            return response()->json(['success' => false, 'message' => 'This staff member does not belong to your shop.'], 422);
        }

        $stageId = $order->production_stage_id;
        if ($request->filled('stage_id')) {
            $stage = ProductionStage::where('parent_id', parentId())->find($request->stage_id);
            if (!$stage) {
                return response()->json(['success' => false, 'message' => 'Production stage not found'], 422);
            }
            $stageId = $stage->id;
        }

        $assignment = new ProductionAssignment();
        $assignment->order_id = $order->id;
        $assignment->worker_id = $worker->id;
        $assignment->stage_id = $stageId;
        $assignment->piece_rate_pay = (float) ($request->piece_rate_pay ?? 0);
        $assignment->status = 'pending';
        $assignment->notes = $request->notes;
        $assignment->assigned_at = now();
        $assignment->parent_id = parentId();
        $assignment->save();

        if (empty($order->responsible)) {
            $order->responsible = $worker->id;
            $order->save();
        }

        try {
            NotificationController::createNotification(
                $worker->id,
                'production_assignment',
                'New task assigned',
                "Order #{$order->order_id} has been assigned to you.",
                parentId()
            );
        } catch (\Throwable $e) {
            \Log::warning('Assignment notification error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Order assigned to ' . $worker->name,
            'data' => [
                'id' => $assignment->id,
                'order_id' => $order->id,
                'order_number' => $order->order_id,
                'worker_id' => $worker->id,
                'staff_id' => $worker->id,
                'tailor_name' => $worker->name,
                'stage_id' => $assignment->stage_id,
                'piece_rate_pay' => (float) $assignment->piece_rate_pay,
                'status' => $assignment->status,
                'notes' => $assignment->notes,
            ],
        ]);
    }

    public function updateAssignmentStatus(Request $request, $id)
    {
        $request->validate(['status' => 'required|in:pending,in_progress,completed']);

        $assignment = ProductionAssignment::where('parent_id', parentId())->findOrFail($id);
        // Workers may only move their own tasks.
        if ($this->onlyOwnTasks(Auth::user()) && $assignment->worker_id != Auth::id()) {
            return response()->json(['success' => false, 'message' => 'Assignment not found'], 404);
        }
        $oldStatus = $assignment->status;
        $assignment->status = $request->status;
        $assignment->completed_at = $request->status === 'completed' ? now() : null;
        $assignment->save();
        \App\Services\WorkerTaskService::syncEarningAfterStatusChange($assignment, $oldStatus);

        return response()->json(['success' => true, 'message' => 'Status updated']);
    }
}
