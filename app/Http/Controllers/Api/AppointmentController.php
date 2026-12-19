<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PaginatesResponses;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\User;
use App\Models\Order;
use Illuminate\Http\Request;

class AppointmentController extends Controller
{
    use PaginatesResponses;

    public function index(Request $request)
    {
        // appointments.customer_id is a users.id (Appointment::customer() points at the customers
        // table, which has no name/phone), so customers are loaded from users here.
        $query = Appointment::where('parent_id', parentId())->with(['order']);

        if ($request->has('status') && !empty($request->status)) {
            $query->where('status', $request->status);
        }

        [$rows, $meta] = $this->fetchList($query->orderBy('appointment_date', 'asc')->orderBy('id', 'desc'));
        $customers = User::whereIn('id', $rows->pluck('customer_id')->unique())->get()->keyBy('id');

        $appointments = $rows->map(function ($a) use ($customers) {
            $customer = $customers->get($a->customer_id);
            return [
                'id' => $a->id,
                'customer_id' => $a->customer_id,
                'customer_name' => $customer->name ?? 'Guest',
                'customer_phone' => $customer->phone_number ?? '',
                'order_id' => $a->order->order_id ?? '-',
                'appointment_date' => $a->appointment_date,
                'appointment_time' => $a->appointment_time ?? '10:00 AM',
                'type' => $a->type,
                'service_type' => $a->service_type,
                'status' => $a->status,
                'notes' => $a->notes,
            ];
        });

        return $this->listResponse($appointments, $meta, 'appointments');
    }

    public function store(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|integer',
            'order_id' => 'nullable|integer',
            'appointment_date' => 'required|date',
            'type' => 'required|in:in_store_fitting,home_pickup,trial,consultation',
        ]);

        $customer = User::where('id', $request->customer_id)
            ->where('parent_id', parentId())
            ->where('type', 'customer')
            ->first();
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Customer not found'], 404);
        }

        $orderId = null;
        if ($request->filled('order_id')) {
            $order = Order::where('parent_id', parentId())->find($request->order_id);
            if (!$order) {
                return response()->json(['success' => false, 'message' => 'Order not found'], 404);
            }
            $orderId = $order->id;
        }

        $appointment = new Appointment();
        $appointment->forceFill([
            'customer_id' => $customer->id,
            'order_id' => $orderId,
            'tailor_id' => parentId(),
            'appointment_date' => $request->appointment_date,
            'appointment_time' => $request->appointment_time ?? '11:00 AM',
            'type' => $request->type,
            'status' => 'scheduled',
            'notes' => $request->notes,
            'parent_id' => parentId(),
        ]);
        $appointment->save();

        // Dispatch FCM Push Notification to Customer
        try {
            NotificationController::createNotification(
                $customer->id,
                'appointment',
                '📅 Appointment Scheduled',
                "Your fitting appointment has been scheduled for {$request->appointment_date} at " . ($request->appointment_time ?? '11:00 AM') . ".",
                parentId()
            );
        } catch (\Throwable $e) {
            \Log::warning('FCM appointment push error: ' . $e->getMessage());
        }

        return response()->json(['success' => true, 'message' => 'Appointment scheduled successfully', 'appointment' => $appointment]);
    }

    public function updateStatus(Request $request, $id)
    {
        // "pending" = customer request from the portal; the shop confirms it by moving it to "scheduled".
        $request->validate(['status' => 'required|in:pending,scheduled,completed,cancelled']);

        $appointment = Appointment::where('parent_id', parentId())->findOrFail($id);
        $appointment->status = $request->status;
        $appointment->save();

        // Dispatch FCM Push Notification to Customer on status change
        try {
            if ($appointment->customer_id) {
                $statusTitle = ucfirst($request->status);
                NotificationController::createNotification(
                    $appointment->customer_id,
                    'appointment',
                    "📅 Appointment {$statusTitle}",
                    "Your fitting appointment status is now: {$statusTitle}.",
                    parentId()
                );
            }
        } catch (\Throwable $e) {
            \Log::warning('FCM appointment status update error: ' . $e->getMessage());
        }

        return response()->json(['success' => true, 'message' => 'Appointment status updated', 'appointment' => $appointment]);
    }
}
