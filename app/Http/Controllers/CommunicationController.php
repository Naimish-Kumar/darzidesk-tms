<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\Order;
use Illuminate\Http\Request;

class CommunicationController extends Controller
{
    public function __construct()
    {
        // Messaging is for the shop owner and managers only (same rule as the API /whatsapp/* routes).
        $this->middleware(function ($request, $next) {
            $user = \Auth::user();
            if (!$user || $user->type === 'customer'
                || !\App\Http\Middleware\EnsureApiPermission::allows($user, ['type=manager'])) {
                if ($request->expectsJson()) {
                    return \App\Http\Middleware\EnsureApiPermission::forbidden(__('Permission Denied.'));
                }
                return redirect()->route('dashboard')->with('error', __('Permission Denied.'));
            }
            return $next($request);
        });
    }

    /**
     * Display communication dashboard.
     */
    public function index()
    {
        // This shop's in-app notifications only (never other shops' rows or email templates).
        $notifications = Notification::where('parent_id', parentId())
            ->whereNull('short_code')
            ->where(function ($q) {
                $q->whereNull('module')->orWhereNotIn('module', Notification::templateModules());
            })
            ->latest()
            ->paginate(10);
        return view('communication.index', compact('notifications'));
    }

    /**
     * Display fitting alerts configuration page.
     */
    public function alerts()
    {
        return view('communication.alerts');
    }

    /**
     * Display message templates library.
     */
    public function templates()
    {
        $templates = collect([
            (object)[
                'id' => 1,
                'name' => 'Fitting Appointment Reminder',
                'category' => 'Fitting Alert',
                'channel' => 'WhatsApp',
                'body' => "Dear {customer_name}, your trial fitting for Order #{order_id} is scheduled for tomorrow at {fitting_time}. Please reply YES to confirm.",
                'status' => 'Active',
            ],
            (object)[
                'id' => 2,
                'name' => 'Order Ready for Pickup',
                'category' => 'Order Status',
                'channel' => 'SMS',
                'body' => "Hello {customer_name}! Great news — your bespoke suit #{order_id} is crafted and ready for collection at our atelier.",
                'status' => 'Active',
            ],
            (object)[
                'id' => 3,
                'name' => 'Payment Deposit Received',
                'category' => 'Billing',
                'channel' => 'Email & WhatsApp',
                'body' => "Thank you {customer_name}! We received your deposit of {amount} for Order #{order_id}. Master tailor has commenced cutting.",
                'status' => 'Active',
            ],
        ]);

        return view('communication.templates', compact('templates'));
    }

    /**
     * Send test WhatsApp / SMS alert message.
     */
    public function sendAlert(Request $request)
    {
        $validated = $request->validate([
            'order_id' => 'required',
            'channel' => 'required|string|max:30',
            'message' => 'required|string|max:1000',
            'test' => 'nullable|boolean',
        ]);

        $shopId = (int) parentId();
        $channel = ucfirst($validated['channel']);

        if ($request->boolean('test')) {
            // "Send Test Message": goes to the sender's own inbox.
            $recipientId = (int) auth()->id();
        } else {
            // order_id is the order's record id or its shop order number; only this shop's orders.
            $order = Order::where('parent_id', $shopId)->where('id', $validated['order_id'])->first()
                ?? Order::where('parent_id', $shopId)->where('order_id', $validated['order_id'])->first();
            if (!$order || empty($order->customer_id)) {
                return redirect()->back()->with('error', __('Order not found.'));
            }
            $recipientId = (int) $order->customer_id;
        }

        // In-app notification in the recipient's inbox (+ FCM push when they have a device token).
        \App\Http\Controllers\Api\NotificationController::createNotification(
            $recipientId,
            'customer_alert',
            'Customer Alert (' . $channel . ')',
            $validated['message'],
            $shopId
        );

        return redirect()->back()->with('success', 'Customer alert notification dispatched successfully via ' . strtoupper($validated['channel']));
    }
}
