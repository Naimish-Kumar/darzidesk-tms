<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PaginatesResponses;
use App\Http\Controllers\Api\Concerns\ShopRecords;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Order;
use App\Models\Measurement;
use App\Models\MeasurementHistory;
use App\Models\Invoice;
use App\Models\Appointment;
use App\Services\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CustomerPortalController extends Controller
{
    use ShopRecords;
    use PaginatesResponses;

    /** Closed order statuses (Order::$status slugs are lowercase). */
    private const CLOSED_STATUSES = ['delivered', 'cancelled', 'completed'];

    /** An active shop owner account a customer can book with / order from. */
    private function findShop($shopId): ?User
    {
        return User::where('id', $shopId)->where('type', 'owner')->where('is_active', 1)->first();
    }

    /** Map the portal's free-text service name onto the appointment type values the shop app uses. */
    private function appointmentType(?string $service): string
    {
        $service = strtolower((string) $service);
        if (str_contains($service, 'pickup')) return 'home_pickup';
        if (str_contains($service, 'consult')) return 'consultation';
        if (str_contains($service, 'trial')) return 'trial';
        return 'in_store_fitting';
    }

    private function appointmentPayload(Appointment $a, $shops): array
    {
        $shop = $shops->get($a->parent_id);
        $shopInfo = $shop ? [
            'id' => $shop->id,
            'name' => $shop->name,
            'shop_name' => $shop->shop_name ?: $shop->name,
            'phone_number' => $shop->phone_number,
        ] : null;

        return array_merge($a->toArray(), [
            'time_slot' => $a->appointment_time,
            'service_type' => $a->service_type ?: ucwords(str_replace('_', ' ', (string) $a->type)),
            'shop_id' => $a->parent_id,
            'shop_name' => $shopInfo['shop_name'] ?? null,
            'tailor' => $shopInfo,
        ]);
    }

    /**
     * Self-registration for end customers
     */
    public function registerCustomer(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'phone_number' => 'nullable|string',
            'city' => 'nullable|string',
            'shop_id' => 'nullable|integer',
            'device_name' => 'required|string',
        ]);

        $parentId = $request->shop_id ?? 1;

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'phone_number' => $request->phone_number,
            'city' => $request->city,
            'type' => 'customer',
            'parent_id' => $parentId,
            'lang' => 'en',
            'is_active' => 1,
        ]);

        return response()->json([
            'success' => true,
            'token' => $user->createToken($request->device_name)->plainTextToken,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone_number' => $user->phone_number,
                'city' => $user->city,
                'type' => $user->type,
                'parent_id' => $user->parent_id,
            ]
        ]);
    }

    /**
     * Customer Dashboard summary
     */
    public function dashboard(Request $request)
    {
        $user = $request->user();

        // Filtered by the customer's own id, so orders placed with any shop (marketplace) are included.
        $activeOrders = Order::withoutGlobalScopes()
            ->where('customer_id', $user->id)
            ->whereNotIn('status', self::CLOSED_STATUSES)
            ->with(['productionStage', 'clothTypes'])
            ->orderBy('id', 'desc')
            ->get();

        $appointments = Appointment::where('customer_id', $user->id)
            ->where('appointment_date', '>=', date('Y-m-d'))
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->orderBy('appointment_date', 'asc')
            ->get();
        $shops = User::whereIn('id', $appointments->pluck('parent_id')->filter()->unique())->get()->keyBy('id');
        $upcomingAppointments = $appointments->map(function ($a) use ($shops) {
            return $this->appointmentPayload($a, $shops);
        })->values();

        // invoices has no payment_status column: the status column holds paid / unpaid / partial_paid.
        $unpaidInvoices = Invoice::withoutGlobalScopes()
            ->with(['items', 'payments'])
            ->where('customer_id', $user->id)
            ->where('status', '!=', 'paid')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'active_orders_count' => $activeOrders->count(),
                'active_orders' => $activeOrders,
                'upcoming_appointments' => $upcomingAppointments,
                'unpaid_invoices_count' => $unpaidInvoices->count(),
                'unpaid_amount' => round($unpaidInvoices->sum(function ($inv) {
                    return max(0, (float) $inv->getInvoiceDueAmount());
                }), 2),
            ]
        ]);
    }

    /**
     * Get customer's orders with progress stage timeline
     */
    public function myOrders(Request $request)
    {
        $user = $request->user();

        $query = Order::withoutGlobalScopes()
            ->where('customer_id', $user->id)
            ->with(array_merge(['productionStage'], $this->orderAmountRelations()))
            ->orderBy('id', 'desc');
        [$rows, $meta] = $this->fetchList($query);
        $currency = $this->currencySymbol();

        $orders = $rows->map(function ($order) {
                $amount = $this->orderAmount($order);
                return [
                    'id' => $order->id,
                    'order_id' => $order->order_id,
                    'cloth_type' => $order->clothTypes->title ?? 'Custom Garment',
                    'status' => $order->status,
                    'stage_name' => $order->productionStage->name ?? 'Pending',
                    'deadline_date' => $order->deadline_date,
                    'tracking_token' => $order->tracking_token,
                    'total_amount' => $amount,
                    'total_amount_value' => $this->moneyValue($amount),
                    'status_label' => Order::$status[$order->status] ?? ucfirst(str_replace('_', ' ', (string) $order->status)),
                    'created_at' => $order->created_at ? $order->created_at->format('Y-m-d H:i') : null,
                ];
            });

        return $this->listResponse($orders, $meta, 'data', ['currency_symbol' => $currency]);
    }

    /**
     * Get customer's saved body measurements & version history
     */
    public function myMeasurements(Request $request)
    {
        $user = $request->user();

        $measurements = Measurement::where('customer', $user->id)
            ->with(['clothTypes', 'users'])
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($m) {
                return [
                    'id' => $m->id,
                    'measurement_id' => $m->measurement_id,
                    'cloth_type' => $m->clothTypes->title ?? 'Bespoke Garment',
                    'cloth_type_id' => $m->cloth_type,
                    'responsible_name' => $m->users->name ?? 'Master Tailor',
                    'date' => $m->date ?? ($m->created_at ? $m->created_at->format('Y-m-d') : date('Y-m-d')),
                    'measurement_detail' => $m->measurement_detail,
                    'details' => $m->measurement_detail,
                    'posture_adjustments' => $m->posture_adjustments,
                    'created_at' => $m->created_at ? $m->created_at->format('Y-m-d H:i') : null,
                ];
            });

        $history = MeasurementHistory::where('customer_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($h) {
                return [
                    'id' => $h->id,
                    'field_name' => $h->field_name,
                    'old_value' => $h->old_value,
                    'new_value' => $h->new_value,
                    'changed_at' => $h->created_at ? $h->created_at->format('d M Y • H:i') : null,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'measurements' => $measurements,
                'history' => $history,
            ]
        ]);
    }

    /**
     * Get customer's invoices and payment receipts
     */
    public function myInvoices(Request $request)
    {
        $user = $request->user();

        $query = Invoice::withoutGlobalScopes()->where('customer_id', $user->id)
            ->with(['items', 'payments', 'shop:id,name,shop_name,phone_number,address,city'])
            ->orderBy('id', 'desc');
        [$rows, $meta] = $this->fetchList($query);

        // Model attributes as before, plus numeric totals so the app doesn't have to sum items itself.
        $invoices = $rows->map(function ($inv) {
            $total = (float) $inv->getInvoiceTotalAmount();
            $paid = (float) $inv->getPaidAmount();
            return array_merge($inv->toArray(), [
                'total_amount_value' => $this->moneyValue($total),
                'paid_amount_value' => $this->moneyValue($paid),
                'due_amount_value' => $this->moneyValue($total - $paid),
            ]);
        });

        return $this->listResponse($invoices, $meta, 'data', ['currency_symbol' => $this->currencySymbol()]);
    }

    /**
     * Get customer's appointments
     */
    public function myAppointments(Request $request)
    {
        $user = $request->user();

        $appointments = Appointment::where('customer_id', $user->id)
            ->orderBy('appointment_date', 'desc')
            ->get();
        $shops = User::whereIn('id', $appointments->pluck('parent_id')->filter()->unique())->get()->keyBy('id');

        return response()->json([
            'success' => true,
            'data' => $appointments->map(function ($a) use ($shops) {
                return $this->appointmentPayload($a, $shops);
            })->values(),
        ]);
    }

    /**
     * Book fitting/consultation appointment with a tailor shop
     */
    public function bookAppointment(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'shop_id' => 'required|integer',
            'appointment_date' => 'required|date|after_or_equal:today',
            'time_slot' => 'required|string|max:50',
            'service_type' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
        ]);

        $shop = $this->findShop($request->shop_id);
        if (!$shop) {
            return response()->json(['success' => false, 'message' => 'Tailor shop not found.'], 404);
        }

        // appointments.customer_id holds users.id (see migration 2026_12_18_100100); status "pending"
        // marks a customer request the shop still has to confirm.
        $appointment = new Appointment();
        $appointment->forceFill([
            'customer_id' => $user->id,
            'tailor_id' => $shop->id,
            'parent_id' => $shop->id,
            'appointment_date' => $request->appointment_date,
            'appointment_time' => $request->time_slot,
            'type' => $this->appointmentType($request->service_type),
            'service_type' => $request->service_type ?? 'Trial Session',
            'notes' => $request->notes,
            'status' => 'pending',
        ]);
        $appointment->save();

        try {
            NotificationController::createNotification(
                $shop->id,
                'appointment',
                'New Fitting Appointment Request',
                "Customer {$user->name} requested a fitting appointment for {$request->appointment_date} ({$request->time_slot}).",
                $shop->id
            );
        } catch (\Throwable $e) {
            \Log::warning('Appointment notification error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Appointment booked successfully! Tailor shop will confirm your slot.',
            'data' => $this->appointmentPayload($appointment, collect([$shop->id => $shop])),
        ]);
    }

    /**
     * Request custom stitching order / inquiry with a tailor shop
     */
    public function requestCustomOrder(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'shop_id' => 'required|integer',
            'cloth_type_id' => 'nullable|integer',
            'cloth_title' => 'required|string|max:255',
            'fabric_details' => 'nullable|string|max:255',
            'deadline_date' => 'required|date',
            'notes' => 'nullable|string|max:2000',
        ]);

        $shop = $this->findShop($request->shop_id);
        if (!$shop) {
            return response()->json(['success' => false, 'message' => 'Tailor shop not found.'], 404);
        }

        // Only accept a cloth type of the chosen shop; otherwise the title is kept in the notes.
        $clothTypeId = 0;
        if ($request->filled('cloth_type_id')) {
            $clothType = \App\Models\ClothType::withoutGlobalScopes()
                ->where('parent_id', $shop->id)
                ->find($request->cloth_type_id);
            $clothTypeId = $clothType ? $clothType->id : 0;
        }

        $trackingToken = \Str::uuid()->toString();

        $order = DocumentNumber::createOrder((int) $shop->id, function (int $number) use ($shop, $trackingToken, $user, $clothTypeId, $request) {
            $order = new Order();
            $order->parent_id = $shop->id;
            $order->order_id = $number; // integer column
            $order->tracking_token = $trackingToken;
            $order->customer_id = $user->id;
            $order->cloth_type = $clothTypeId;
            $order->order_date = date('Y-m-d');
            $order->deadline_date = $request->deadline_date;
            $order->quantity = 1;
            $order->febric = $request->fabric_details ?? 'Customer Provided Fabric';
            $order->status = 'pending';
            $order->notes = 'Custom Request (' . $request->cloth_title . '): ' . ($request->notes ?? '');
            $order->production_stage_id = $this->firstProductionStageId($shop->id);
            $order->save();

            return $order;
        });

        try {
            NotificationController::createNotification(
                $shop->id,
                'order',
                'New Custom Stitching Order Inquiry',
                "Customer {$user->name} submitted a custom order inquiry for {$request->cloth_title} (Target: {$request->deadline_date}).",
                $shop->id
            );
        } catch (\Throwable $e) {
            \Log::warning('Custom order notification error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Custom stitching order request submitted to tailor shop!',
            'data' => [
                'order' => $order,
                'tracking_token' => $trackingToken,
            ]
        ]);
    }
}
