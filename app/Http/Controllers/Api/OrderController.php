<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PaginatesResponses;
use App\Http\Controllers\Api\Concerns\ShopRecords;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OrderController extends Controller
{
    use ShopRecords;
    use PaginatesResponses;

    /** Normalised fields the app reads on both list and detail screens. */
    private function extraOrderFields(Order $o, ?float $amount = null): array
    {
        $amount = $amount ?? $this->orderAmount($o);
        $deadline = $o->deadline_date ? \Carbon\Carbon::parse($o->deadline_date)->format('Y-m-d') : null;

        return [
            'deadline_date' => $deadline,
            'delivery_date' => $deadline,
            'total_amount' => $amount,
            'customer_name' => $o->customers->name ?? 'Unknown',
            'customer_phone' => $o->customers->phone_number ?? '',
            'cloth_type_name' => $o->clothTypes->title ?? 'Unknown',
            'status' => $o->status,
            'status_label' => Order::$status[$o->status] ?? ucfirst(str_replace('_', ' ', (string) $o->status)),
            'production_stage_id' => $o->production_stage_id,
            'tracking_token' => $o->tracking_token,
        ];
    }

    /** Wave2C: photo count and first thumbnail (signed, 60 min) for the order detail screen. */
    private function photoSummary(Order $order): array
    {
        $photos = \App\Models\Media::where('parent_id', $order->parent_id)
            ->where('attachable_type', $order->getMorphClass())
            ->where('attachable_id', $order->id)
            ->orderBy('id');
        $first = (clone $photos)->first();

        return [
            'photos_count' => $photos->count(),
            'first_photo_thumb_url' => $first ? $first->thumbUrl() : null,
            'first_photo_url' => $first ? $first->url() : null,
        ];
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $query = Order::with(array_merge(['customers'], $this->orderAmountRelations()))->orderBy('id', 'desc');
        $currency_symbol = $this->currencySymbol();

        if ($user->type == 'customer') {
            $query->where('customer_id', $user->id);
        } elseif ($user->type == 'employee') {
            $query->where('responsible', $user->id);
        } else {
            $query->where('parent_id', parentId());
        }

        // ?status=pending or ?status=pending,in_progress (keys of Order::$status). Unknown values are
        // dropped; if none is valid the request gets a 422 instead of a silently unfiltered list.
        if ($request->filled('status')) {
            $raw = $request->query('status');
            $requested = is_array($raw) ? $raw : explode(',', (string) $raw);
            $statuses = array_values(array_intersect(
                array_map(function ($s) {
                    return strtolower(trim((string) $s));
                }, $requested),
                array_keys(Order::$status)
            ));
            if (empty($statuses)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid status. Allowed: ' . implode(', ', array_keys(Order::$status)),
                    'errors' => ['status' => ['Allowed values: ' . implode(', ', array_keys(Order::$status))]],
                ], 422);
            }
            $query->whereIn('status', $statuses);
        }

        // Search by customer name / phone or order number ("#12", "ORD-12" and "12" all match order 12).
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $term = $this->likeTerm($search);
            $digits = preg_replace('/\D/', '', $search);
            $query->where(function ($q) use ($term, $digits) {
                $q->whereHas('customers', function ($c) use ($term) {
                    $c->where('name', 'like', $term)->orWhere('phone_number', 'like', $term);
                });
                if ($digits !== '') {
                    $q->orWhere('order_id', (int) $digits);
                }
            });
        }

        [$rows, $meta] = $this->fetchList($query);

        $orders = $rows->map(function($o) use ($currency_symbol) {
            $amount = $this->orderAmount($o);
            return [
                'id' => $o->id,
                'order_id' => $o->order_id,
                'customer_id' => $o->customer_id,
                'customer_name' => $o->customers->name ?? 'Unknown',
                'cloth_type_id' => $o->cloth_type,
                'cloth_type' => $o->clothTypes->title ?? 'Unknown',
                'responsible_id' => $o->responsible,
                'order_date' => $o->order_date,
                'deadline' => $o->deadline_date,
                'status' => $o->status,
                'status_label' => Order::$status[$o->status] ?? ucfirst($o->status),
                'amount' => $currency_symbol . number_format($amount, 2),
                'amount_value' => $this->moneyValue($amount),
            ] + $this->extraOrderFields($o, $amount);
        });

        return $this->listResponse($orders, $meta, 'data', ['currency_symbol' => $currency_symbol]);
    }

    public function show($id)
    {
        $order = Order::with(array_merge(['customers'], $this->orderAmountRelations()))
            ->where('id', $id)
            ->where('parent_id', parentId())
            ->first();

        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Order not found'], 404);
        }

        $currency_symbol = $this->currencySymbol();
        $amount = $this->orderAmount($order);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $order->id,
                'order_id' => $order->order_id,
                'customer_id' => $order->customer_id,
                'customer' => $order->customers->name ?? 'Unknown',
                'phone' => $order->customers->phone_number ?? 'N/A',
                'cloth_type_id' => $order->cloth_type,
                'cloth_type' => $order->clothTypes->title ?? 'Unknown',
                'fabric' => $order->febric,
                'color' => $order->febric_color,
                'quantity' => $order->quantity,
                'order_date' => $order->order_date,
                'deadline' => $order->deadline_date,
                'status' => $order->status,
                'responsible_id' => $order->responsible,
                'measurements' => $order->measurement,
                'notes' => $order->notes,
                'total' => $currency_symbol . number_format($amount, 2),
                'total_value' => $this->moneyValue($amount),
            ] + $this->extraOrderFields($order, $amount) + $this->photoSummary($order),
            'currency_symbol' => $currency_symbol,
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $order = Order::where('id', $id)->where('parent_id', parentId())->first();
        
        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Order not found'], 404);
        }

        $request->validate(['status' => 'required|in:' . implode(',', array_keys(Order::$status))]);

        $order->status = $request->status;
        $order->save();

        // Dispatch Email & WhatsApp/SMS Notification to Customer
        $statusLabel = Order::$status[$request->status] ?? ucfirst($request->status);
        if ($order->customers && !empty($order->customers->email)) {
            try {
                \Mail::to($order->customers->email)->send(
                    new \App\Mail\OrderNotificationMail(
                        $order,
                        "Status Updated to {$statusLabel}",
                        "Good news! Your bespoke order status has been updated to {$statusLabel} at our atelier."
                    )
                );
            } catch (\Throwable $e) {
                \Log::error('Order email dispatch failed: ' . $e->getMessage());
            }
        }

        try {
            \App\Http\Controllers\Api\WhatsAppWebhookController::dispatchStageNotification($order->id, $statusLabel);
        } catch (\Throwable $e) {
            \Log::error('WhatsApp notification dispatch failed: ' . $e->getMessage());
        }

        // Dispatch FCM Push Notification
        if ($order->customers && !empty($order->customers->fcm_token)) {
            try {
                \App\Services\FcmService::sendNotification(
                    $order->customers->fcm_token,
                    "✂️ DarziDesk Order Update: #{$order->order_id}",
                    "Good news! Your order status has been updated to {$statusLabel}.",
                    [
                        'order_id' => (string)$order->id,
                        'status' => $statusLabel,
                        'type' => 'order_status_update',
                        'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                    ]
                );
            } catch (\Throwable $e) {
                \Log::error('FCM push notification dispatch failed: ' . $e->getMessage());
            }
        }

        // Real-time WebSocket Event Dispatch (Pusher / Echo)
        try {
            event(new \App\Events\OrderStatusUpdatedEvent($order, $statusLabel));
            event(new \App\Events\LiveNotificationEvent(
                $order->parent_id,
                "Order Status Updated",
                "Order #{$order->order_id} has been moved to {$statusLabel}",
                "order_update",
                ['order_id' => $order->id, 'status' => $order->status]
            ));
        } catch (\Throwable $e) {
            \Log::error('WebSocket broadcast failed: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Order status updated to ' . (Order::$status[$request->status] ?? $request->status),
            'new_status' => $order->status
        ]);
    }

    public function getStatuses()
    {
        return response()->json([
            'success' => true,
            'data' => Order::$status
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'order_id' => 'required',
            'customer_id' => 'required',
            'order_date' => 'required',
            'deadline_date' => 'required',
            'quantity' => 'required',
            'febric' => 'required',
            'febric_color' => 'required',
            'cloth_type' => 'required',
            'measurements' => 'required|array',
        ]);

        $shopId = (int) parentId();
        // Number allocation and insert share one transaction (DocumentNumber serialises per shop).
        // A numeric order_id from the app is kept when free; otherwise the next number is used.
        $order = DocumentNumber::createOrder($shopId, function (int $number) use ($request, $shopId) {
            $order = new Order();
            $order->parent_id = $shopId;
            $order->order_id = $number;
            $order->customer_id = $request->customer_id;
            $order->order_date = $request->order_date;
            $order->deadline_date = $request->deadline_date;
            $order->quantity = $request->quantity;
            $order->febric = $request->febric;
            $order->febric_color = $request->febric_color;
            $order->gender = $request->gender;
            $order->cloth_type = $request->cloth_type;
            $order->status = $request->status ?? 'pending';
            $order->notes = $request->notes;
            $order->responsible = $request->responsible ?? 0;
            $order->measurement = $request->measurements; // cast to JSON by the Order model
            // Start on the shop's first kanban stage so the order shows up on the production board.
            $order->production_stage_id = $this->firstProductionStageId($shopId);
            $order->tracking_token = \Illuminate\Support\Str::uuid()->toString();
            $order->save();

            return $order;
        }, $request->order_id);

        return response()->json([
            'success' => true,
            'message' => 'Order created successfully',
            'data' => $order
        ]);
    }

    public function update(Request $request, $id)
    {
        $order = Order::where('id', $id)->where('parent_id', parentId())->first();
        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Order not found'], 404);
        }

        $request->validate([
            'order_id' => 'required',
            'customer_id' => 'required',
            'order_date' => 'required',
            'deadline_date' => 'required',
            'quantity' => 'required',
            'febric' => 'required',
            'cloth_type' => 'required',
            'measurements' => 'required|array',
        ]);

        if (is_numeric($request->order_id) && (int) $request->order_id !== (int) $order->order_id) {
            if (DocumentNumber::isTaken(DocumentNumber::ORDER, (int) $order->parent_id, $request->order_id, $order->id)) {
                return response()->json(['success' => false, 'message' => 'This order number is already used by another order.'], 422);
            }
            $order->order_id = (int) $request->order_id;
        }
        $order->customer_id = $request->customer_id;
        $order->order_date = $request->order_date;
        $order->deadline_date = $request->deadline_date;
        $order->quantity = $request->quantity;
        $order->febric = $request->febric;
        $order->febric_color = $request->febric_color;
        $order->gender = $request->gender;
        $order->cloth_type = $request->cloth_type;
        $order->status = $request->status ?? $order->status;
        $order->notes = $request->notes;
        $order->responsible = $request->responsible ?? $order->responsible;
        $order->measurement = $request->measurements;
        $order->save();

        return response()->json([
            'success' => true,
            'message' => 'Order updated successfully',
            'data' => $order
        ]);
    }

    public function destroy($id)
    {
        $order = Order::where('id', $id)->where('parent_id', parentId())->first();
        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Order not found'], 404);
        }

        $order->delete();
        return response()->json(['success' => true, 'message' => 'Order deleted successfully']);
    }

    public function downloadGarmentTagPdf($id)
    {
        $order = Order::with(['customers', 'clothTypes'])->where('id', $id)->first();
        if (!$order) {
            abort(404, 'Order not found');
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.garment_tag', compact('order'));
        $pdf->setPaper([0, 0, 226.77, 425.20], 'portrait'); // 80mm x 150mm thermal tag dimensions
        return $pdf->download('GarmentTag-' . $order->order_id . '.pdf');
    }
}
