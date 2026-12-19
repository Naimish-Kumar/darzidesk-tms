<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ProductionStage;
use App\Models\ProductionAssignment;
use App\Models\User;
use Illuminate\Http\Request;

class ProductionKanbanController extends Controller
{
    public function index()
    {
        $stages = ProductionStage::orderBy('order_index', 'asc')->get();

        if ($stages->isEmpty()) {
            $defaults = ProductionStage::getDefaultStages();
            foreach ($defaults as $default) {
                ProductionStage::create([
                    'name' => $default['name'],
                    'slug' => $default['slug'],
                    'order_index' => $default['order_index'],
                    'color_code' => $default['color_code'],
                    'is_default' => true,
                ]);
            }
            $stages = ProductionStage::orderBy('order_index', 'asc')->get();
        }

        $firstStage = $stages->first();

        // Ensure orders without stage get assigned to default stage
        if ($firstStage) {
            Order::whereNull('production_stage_id')->update(['production_stage_id' => $firstStage->id]);
        }

        $orders = Order::with(['customers', 'clothTypes', 'users', 'productionStage', 'assignments.worker'])
            ->orderBy('id', 'desc')
            ->get();

        $kanbanData = [];
        foreach ($stages as $stage) {
            $kanbanData[$stage->id] = [
                'stage' => $stage,
                'orders' => $orders->where('production_stage_id', $stage->id),
            ];
        }

        // Tailors and Staff for assignments
        $parentId = parentId();
        $tailors = User::where(function($q) use ($parentId) {
            $q->where('parent_id', $parentId)->orWhere('id', $parentId);
        })->whereIn('type', ['employee', 'owner', 'manager'])->get();

        return view('production.kanban', compact('stages', 'kanbanData', 'tailors'));
    }

    public function updateStage(Request $request)
    {
        if (\Auth::user()->type === 'customer'
            || !\App\Http\Middleware\EnsureApiPermission::allows(\Auth::user(), ['edit order'])) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'code' => 'forbidden', 'message' => __('Permission denied.')], 403);
            }
            return redirect()->back()->with('error', __('Permission denied.'));
        }

        $request->validate([
            'order_id' => 'required|integer',
            'stage_id' => 'required|integer',
        ]);

        // Both lookups are scoped to the current shop by ParentScope.
        $order = Order::findOrFail($request->order_id);
        $stage = ProductionStage::findOrFail($request->stage_id);

        // Same stage -> status mapping as the production pipeline; never auto-sets 'delivered'
        // (delivery happens through invoicing).
        ProductionPipelineController::applyStage($order, $stage);

        // Dispatch FCM Push Notification to Customer
        try {
            $orderCode = orderPrefix() . $order->order_id;
            \App\Services\FcmService::sendToUser(
                $order->customer,
                "Order Status Updated: {$orderCode}",
                "Your tailoring order #{$orderCode} is now in stage: {$stage->name}",
                [
                    'type' => 'order_status_update',
                    'order_id' => (string)$order->id,
                    'stage' => $stage->name,
                ]
            );
        } catch (\Exception $e) {
            \Log::error('FCM trigger error on stage update: ' . $e->getMessage());
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => __('Order stage updated successfully.'),
                'order' => $order,
            ]);
        }

        return redirect()->back()->with('success', __('Order stage updated successfully.'));
    }

    public function assignWorker(Request $request)
    {
        if (\Auth::user()->type === 'customer'
            || !\App\Http\Middleware\EnsureApiPermission::allows(\Auth::user(), ['edit order'])) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'code' => 'forbidden', 'message' => __('Permission denied.')], 403);
            }
            return redirect()->back()->with('error', __('Permission denied.'));
        }

        $request->validate([
            'order_id' => 'required|integer',
            'worker_id' => 'required|integer',
            'piece_rate_pay' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $order = Order::findOrFail($request->order_id);

        // The worker must belong to this shop.
        $parentId = parentId();
        $worker = User::where('id', $request->worker_id)
            ->where(function ($q) use ($parentId) {
                $q->where('parent_id', $parentId)->orWhere('id', $parentId);
            })
            ->where('type', '!=', 'customer')
            ->first();
        if (!$worker) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => __('Worker not found.')], 422);
            }
            return redirect()->back()->with('error', __('Worker not found.'));
        }

        ProductionAssignment::updateOrCreate(
            [
                'order_id' => $order->id,
                'worker_id' => $request->worker_id,
            ],
            [
                'stage_id' => $order->production_stage_id,
                'piece_rate_pay' => $request->piece_rate_pay ?? 0,
                'notes' => $request->notes,
                'assigned_at' => now(),
                'status' => 'assigned',
                'parent_id' => parentId(),
            ]
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => __('Tailor assigned successfully.'),
            ]);
        }

        return redirect()->back()->with('success', __('Tailor assigned successfully.'));
    }
}
