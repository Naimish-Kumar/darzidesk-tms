<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\PackageTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class SubscriptionController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        if ($user->type != 'owner') {
            return response()->json([
                'success' => false,
                'message' => 'Only owners can access subscription management.'
            ], 403);
        }

        $currency_symbol = settings()['CURRENCY_SYMBOL'] ?? '₹';

        // Load user's current subscription
        $currentSub = Subscription::find($user->subscription);
        
        $current_subscription_data = null;
        if ($currentSub) {
            $current_subscription_data = [
                'id' => $currentSub->id,
                'title' => $currentSub->title,
                'package_amount' => $currency_symbol . number_format($currentSub->package_amount, 2),
                'package_amount_value' => round((float) $currentSub->package_amount, 2),
                'package_amount_raw' => $currentSub->package_amount,
                'interval' => $currentSub->interval,
                'user_limit' => $currentSub->user_limit,
                'customer_limit' => $currentSub->customer_limit,
                'employee_limit' => $currentSub->employee_limit,
                'cloth_type_limit' => $currentSub->cloth_type_limit,
                'expire_date' => $user->subscription_expire_date ? Carbon::parse($user->subscription_expire_date)->format('Y-m-d') : 'Lifetime',
                'is_expired' => $user->subscription_expire_date ? Carbon::now()->gt(Carbon::parse($user->subscription_expire_date)) : false,
            ];
        }

        // Fetch usages
        $usages = [
            'staff_count' => $user->totalUser(),
            'customer_count' => $user->totalCustomer(),
            'employee_count' => $user->totalEmployee(),
            'cloth_type_count' => $user->totalClothType(),
        ];

        // Fetch all subscriptions
        $subscriptions = Subscription::orderBy('package_amount', 'asc')->get()->map(function($sub) use ($currency_symbol) {
            return [
                'id' => $sub->id,
                'title' => $sub->title,
                'package_amount' => $currency_symbol . number_format($sub->package_amount, 2),
                'package_amount_value' => round((float) $sub->package_amount, 2),
                'package_amount_raw' => $sub->package_amount,
                'interval' => $sub->interval,
                'user_limit' => $sub->user_limit,
                'customer_limit' => $sub->customer_limit,
                'employee_limit' => $sub->employee_limit,
                'cloth_type_limit' => $sub->cloth_type_limit,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'current_subscription' => $current_subscription_data,
                'usages' => $usages,
                'subscriptions' => $subscriptions,
            ],
            'currency_symbol' => $currency_symbol,
        ]);
    }

    public function transactions()
    {
        $user = Auth::user();
        if ($user->type != 'owner') {
            return response()->json([
                'success' => false,
                'message' => 'Only owners can access transactions.'
            ], 403);
        }

        $currency_symbol = settings()['CURRENCY_SYMBOL'] ?? '₹';

        $transactions = PackageTransaction::with('subscriptions')
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'DESC')
            ->get()
            ->map(function ($txn) use ($currency_symbol) {
                return [
                    'id' => $txn->id,
                    'subscription_name' => $txn->subscriptions->title ?? 'Unknown Plan',
                    'amount' => $currency_symbol . number_format($txn->amount, 2),
                    'amount_value' => round((float) $txn->amount, 2),
                    'payment_type' => $txn->payment_type ?? 'Mock Payment',
                    'payment_status' => $txn->payment_status ?? 'Success',
                    'transaction_id' => $txn->transaction_id ?? 'N/A',
                    'date' => $txn->created_at->format('Y-m-d H:i:s'),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $transactions,
            'currency_symbol' => $currency_symbol,
        ]);
    }

    public function getRazorpayConfig()
    {
        $user = Auth::user();
        if ($user->type != 'owner') {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        $payment_setting = settingsById(1);
        return response()->json([
            'success' => true,
            'razorpay_key' => $payment_setting['razorpay_key'] ?? '',
            'currency' => $payment_setting['CURRENCY'] ?? 'INR'
        ]);
    }

    public function verifyRazorpayPayment(Request $request)
    {
        $user = Auth::user();
        if ($user->type != 'owner') {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'plan_id' => 'required|integer',
            'razorpay_payment_id' => 'required|string',
            'razorpay_order_id' => 'nullable|string',
            'razorpay_signature' => 'nullable|string',
        ]);

        $plan = Subscription::find($request->plan_id);
        if (!$plan) {
            return response()->json(['success' => false, 'message' => 'Subscription plan not found.'], 404);
        }

        $paymentId = $request->razorpay_payment_id;
        if (PackageTransaction::where('transaction_id', $paymentId)->exists()) {
            return response()->json(['success' => false, 'message' => 'This payment has already been used.'], 409);
        }

        $payment_setting = settingsById(1);
        $razorpay_key = $payment_setting['razorpay_key'] ?? '';
        $razorpay_secret = $payment_setting['razorpay_secret'] ?? '';
        $currency = strtoupper($payment_setting['CURRENCY'] ?? 'INR');
        $expectedAmount = (int) round($plan->package_amount * 100);

        try {
            $api = new \Razorpay\Api\Api($razorpay_key, $razorpay_secret);

            // When the payment was made against a server-created order, check Razorpay's signature too.
            if ($request->filled('razorpay_order_id') || $request->filled('razorpay_signature')) {
                $api->utility->verifyPaymentSignature([
                    'razorpay_order_id' => (string) $request->razorpay_order_id,
                    'razorpay_payment_id' => $paymentId,
                    'razorpay_signature' => (string) $request->razorpay_signature,
                ]);
            }

            $payment = $api->payment->fetch($paymentId);

            if ($request->filled('razorpay_order_id') && $payment->order_id !== $request->razorpay_order_id) {
                return response()->json(['success' => false, 'message' => 'Payment does not belong to this order.'], 400);
            }

            if ((int) $payment->amount !== $expectedAmount || strtoupper($payment->currency) !== $currency) {
                \Log::warning('Razorpay subscription amount mismatch', ['user' => $user->id, 'plan' => $plan->id, 'payment' => $paymentId]);
                return response()->json(['success' => false, 'message' => 'Payment amount does not match the selected plan.'], 400);
            }

            if ($payment->status == 'authorized') {
                $payment = $payment->capture(['amount' => $expectedAmount, 'currency' => $currency]);
            }

            if ($payment->status != 'captured') {
                return response()->json(['success' => false, 'message' => 'Transaction was not captured successfully.'], 400);
            }
        } catch (\Throwable $e) {
            \Log::error('Razorpay subscription verification failed: ' . $e->getMessage(), ['user' => $user->id, 'payment' => $paymentId]);
            return response()->json(['success' => false, 'message' => 'We could not verify this payment. If you were charged, please contact support.'], 400);
        }

        PackageTransaction::transactionData([
            'user_id' => $user->id,
            'holder_name' => $user->name,
            'subscription_id' => $plan->id,
            'amount' => $plan->package_amount,
            'subscription_transactions_id' => uniqid('', true),
            'transaction_id' => $paymentId,
            'payment_type' => 'Razorpay',
        ]);
        assignSubscription($plan->id);

        return response()->json([
            'success' => true,
            'message' => 'Subscription activated successfully.'
        ]);
    }

    public function createRazorpayOrder(Request $request)
    {
        $user = Auth::user();
        if ($user->type != 'owner') {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $request->validate(['plan_id' => 'required|integer']);

        $plan = Subscription::find($request->plan_id);
        if (!$plan) {
            return response()->json(['success' => false, 'message' => 'Subscription plan not found.'], 404);
        }

        $payment_setting = settingsById(1);
        $razorpay_key = $payment_setting['razorpay_key'] ?? '';
        $razorpay_secret = $payment_setting['razorpay_secret'] ?? '';
        $currency = $payment_setting['CURRENCY'] ?? 'INR';

        $amountInPaise = (int) round($plan->package_amount * 100);
        $receipt = 'rcpt_sub_' . $plan->id . '_' . time();

        try {
            $api = new \Razorpay\Api\Api($razorpay_key, $razorpay_secret);
            $order = $api->order->create([
                'receipt' => $receipt,
                'amount' => $amountInPaise,
                'currency' => $currency,
            ]);

            return response()->json([
                'success' => true,
                'order_id' => $order['id'],
                'amount' => $amountInPaise,
                'currency' => $currency,
                'razorpay_key' => $razorpay_key,
            ]);
        } catch (\Exception $e) {
            \Log::error('Razorpay order creation failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Could not start the payment. Please try again later.',
            ], 502);
        }
    }

    public function getPaypalConfig()
    {
        $user = Auth::user();
        if ($user->type != 'owner') {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $payment_setting = settingsById(1);
        return response()->json([
            'success' => true,
            'paypal_client_id' => $payment_setting['paypal_client_id'] ?? '',
            'paypal_mode' => $payment_setting['paypal_mode'] ?? 'sandbox',
            'currency' => $payment_setting['CURRENCY'] ?? 'USD',
        ]);
    }

    public function verifyPaypalPayment(Request $request)
    {
        $user = Auth::user();
        if ($user->type != 'owner') {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'plan_id' => 'required|integer',
            'paypal_order_id' => 'required|string',
        ]);

        $plan = Subscription::find($request->plan_id);
        if (!$plan) {
            return response()->json(['success' => false, 'message' => 'Subscription plan not found.'], 404);
        }

        $orderId = $request->paypal_order_id;
        if (PackageTransaction::where('transaction_id', $orderId)->exists()) {
            return response()->json(['success' => false, 'message' => 'This payment has already been used.'], 409);
        }

        $paypalSetting = settingsById(1);
        $mode = ($paypalSetting['paypal_mode'] ?? 'sandbox') === 'live' ? 'live' : 'sandbox';
        $currency = strtoupper($paypalSetting['CURRENCY'] ?? 'USD');

        try {
            config([
                "paypal.mode" => $mode,
                "paypal.{$mode}.client_id" => $paypalSetting['paypal_client_id'] ?? '',
                "paypal.{$mode}.client_secret" => $paypalSetting['paypal_secret_key'] ?? '',
                'paypal.currency' => $currency,
            ]);
            $provider = new \Srmklive\PayPal\Services\PayPal;
            $provider->setApiCredentials(config('paypal'));
            $provider->getAccessToken();

            $order = $provider->showOrderDetails($orderId);
            if (($order['status'] ?? '') === 'APPROVED') {
                $order = $provider->capturePaymentOrder($orderId);
            }

            $captured = $order['purchase_units'][0]['payments']['captures'][0]['amount']
                ?? $order['purchase_units'][0]['amount']
                ?? [];

            $paid = ($order['status'] ?? '') === 'COMPLETED'
                && (int) round(((float) ($captured['value'] ?? 0)) * 100) === (int) round($plan->package_amount * 100)
                && strtoupper($captured['currency_code'] ?? '') === $currency;

            if (!$paid) {
                \Log::warning('PayPal subscription verification failed', ['user' => $user->id, 'plan' => $plan->id, 'order' => $orderId]);
                return response()->json(['success' => false, 'message' => 'Payment could not be verified for the selected plan.'], 400);
            }
        } catch (\Throwable $e) {
            \Log::error('PayPal subscription verification error: ' . $e->getMessage(), ['user' => $user->id, 'order' => $orderId]);
            return response()->json(['success' => false, 'message' => 'We could not verify this payment. If you were charged, please contact support.'], 400);
        }

        PackageTransaction::transactionData([
            'user_id' => $user->id,
            'holder_name' => $user->name,
            'subscription_id' => $plan->id,
            'amount' => $plan->package_amount,
            'subscription_transactions_id' => uniqid('', true),
            'transaction_id' => $orderId,
            'payment_type' => 'PayPal',
        ]);
        assignSubscription($plan->id);

        return response()->json([
            'success' => true,
            'message' => 'PayPal Subscription activated successfully.'
        ]);
    }
}
