<?php

namespace App\Http\Controllers;

use App\Models\ProductionStage;
use App\Models\Order;
use Illuminate\Http\Request;

class ProductionPipelineController extends Controller
{
    use \App\Http\Controllers\Concerns\GuardsWebPermission;

    public function __construct()
    {
        $this->guardWith(['manage order'], ['index']);
    }

    /**
     * Order statuses that a production stage move must never overwrite.
     * Delivery is only reached through invoicing; cancelled/on-hold are manual decisions.
     */
    const LOCKED_STATUSES = ['delivered', 'cancelled', 'on_hold'];

    /**
     * Single source of truth for production stage slug -> Order::$status key.
     * Used by both the production pipeline and the production kanban.
     * Returns null when the stage should not change the order status (custom stages).
     * A stage never maps to 'delivered': delivery requires an invoice.
     */
    public static function statusForStage(?string $slug): ?string
    {
        $map = [
            'new-order' => 'pending',
            'cutting' => 'in_progress',
            'stitching-embroidery' => 'in_progress',
            'trial-fitting' => 'completed',
            'ready-for-delivery' => 'ready_for_delivery',
            'delivered' => 'ready_for_delivery',
        ];

        $status = $map[(string) $slug] ?? null;

        return ($status !== null && array_key_exists($status, Order::$status)) ? $status : null;
    }

    /**
     * Move an order to a production stage and sync its status using the shared mapping.
     */
    public static function applyStage(Order $order, ProductionStage $stage): Order
    {
        $order->production_stage_id = $stage->id;

        $status = self::statusForStage($stage->slug);
        if ($status !== null && !in_array($order->status, self::LOCKED_STATUSES, true)) {
            $order->status = $status;
        }

        $order->save();

        return $order;
    }

    public function index()
    {
        $stages = ProductionStage::orderBy('order_index')->get();

        if ($stages->isEmpty()) {
            foreach (ProductionStage::getDefaultStages() as $def) {
                ProductionStage::create(array_merge($def, ['parent_id' => parentId()]));
            }
            $stages = ProductionStage::orderBy('order_index')->get();
        }

        $orders = Order::with(['customer', 'clothType'])
            ->where('parent_id', parentId())
            ->whereNotIn('status', ['delivered', 'cancelled'])
            ->latest()
            ->get();

        // Orders created before stages existed belong to the first stage.
        $firstStageId = optional($stages->first())->id;
        $stageIds = $stages->pluck('id')->all();
        $orders->each(function ($order) use ($firstStageId, $stageIds) {
            if (empty($order->production_stage_id) || !in_array($order->production_stage_id, $stageIds)) {
                $order->production_stage_id = $firstStageId;
            }
        });

        $totalInProduction = $orders->count();
        $dueToday = $orders->filter(function ($order) {
            return !empty($order->deadline_date) && date('Y-m-d', strtotime($order->deadline_date)) === date('Y-m-d');
        })->count();

        return view('production.index', compact('stages', 'orders', 'totalInProduction', 'dueToday'));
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

        // Order has no shop global scope, so it is filtered explicitly; ProductionStage is scoped by ParentScope.
        $order = Order::where('parent_id', parentId())->findOrFail($request->order_id);
        $stage = ProductionStage::findOrFail($request->stage_id);

        self::applyStage($order, $stage);

        // Dispatch FCM Push Notification & In-App Notification
        try {
            $title = "Order #{$order->order_id} Updated";
            $body = "Your order status has been updated to stage: {$stage->name}";
            if ($order->customer_id) {
                \App\Http\Controllers\Api\NotificationController::createNotification(
                    $order->customer_id,
                    'order_stage_update',
                    $title,
                    $body,
                    $order->parent_id ?? 0
                );
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('FCM stage update error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => __('Order moved to ') . $stage->name,
            'status' => $order->status,
        ]);
    }
}
