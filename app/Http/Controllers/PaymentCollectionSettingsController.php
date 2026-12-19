<?php

namespace App\Http\Controllers;

use App\Models\ShopPaymentSetting;
use App\Models\User;
use App\Services\GstCalculator;
use App\Services\UpiPayment;
use Illuminate\Http\Request;

/** Web page for the shop's UPI ID, own Razorpay keys and GSTIN (same rules as /api/settings/payments + /api/settings/gst). */
class PaymentCollectionSettingsController extends Controller
{
    private function authorizeManager(): bool
    {
        return in_array(\Auth::user()->type, ['owner', 'manager', 'super admin'], true);
    }

    public function index()
    {
        if (!$this->authorizeManager()) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
        $shopId = (int) parentId();
        $settings = ShopPaymentSetting::forShop($shopId);
        $gst = GstCalculator::shopProfile($shopId);

        return view('payment_collection.settings', [
            'settings' => $settings,
            'gst' => $gst,
            'states' => GstCalculator::STATES,
            'webhookUrl' => url('/api/webhooks/razorpay/' . $shopId),
            'maskedSecret' => ShopPaymentSetting::mask($settings->razorpay_key_secret),
            'maskedWebhookSecret' => ShopPaymentSetting::mask($settings->razorpay_webhook_secret),
        ]);
    }

    public function update(Request $request)
    {
        if (!$this->authorizeManager()) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
        $validator = \Validator::make($request->all(), [
            'upi_id' => ['nullable', 'string', 'max:100', function ($attr, $value, $fail) {
                if ($value !== null && $value !== '' && !UpiPayment::isValidVpa($value)) {
                    $fail(__('Enter a valid UPI ID, e.g. shopname@okhdfcbank.'));
                }
            }],
            'upi_payee_name' => 'nullable|string|max:100',
            'razorpay_key_id' => ['nullable', 'string', 'max:100', 'regex:/^rzp_(test|live)_[A-Za-z0-9]+$/'],
            'razorpay_key_secret' => 'nullable|string|min:8|max:100',
            'razorpay_webhook_secret' => 'nullable|string|min:8|max:200',
            'gstin' => ['nullable', 'string', 'max:20', GstCalculator::gstinRule()],
            'state_code' => 'nullable|string|max:2',
        ], ['razorpay_key_id.regex' => __('The Razorpay Key ID starts with rzp_live_ or rzp_test_.')]);
        if ($validator->fails()) {
            return redirect()->back()->with('error', $validator->getMessageBag()->first())->withInput($request->except(['razorpay_key_secret', 'razorpay_webhook_secret']));
        }

        $shopId = (int) parentId();
        $settings = ShopPaymentSetting::forShop($shopId);
        $settings->parent_id = $shopId;
        $settings->upi_id = $request->filled('upi_id') ? trim((string) $request->upi_id) : null;
        $settings->upi_payee_name = $request->filled('upi_payee_name') ? trim((string) $request->upi_payee_name) : null;
        if ($request->boolean('clear_razorpay')) {
            $settings->razorpay_key_id = null;
            $settings->razorpay_key_secret = null;
            $settings->razorpay_webhook_secret = null;
        } else {
            if ($request->filled('razorpay_key_id')) {
                $settings->razorpay_key_id = trim((string) $request->razorpay_key_id);
            }
            if ($request->filled('razorpay_key_secret')) {
                $settings->razorpay_key_secret = trim((string) $request->razorpay_key_secret);
            }
            if ($request->filled('razorpay_webhook_secret')) {
                $settings->razorpay_webhook_secret = trim((string) $request->razorpay_webhook_secret);
            }
        }
        $settings->save();

        $shop = User::find($shopId);
        $shop->gstin = GstCalculator::normalizeGstin($request->input('gstin'));
        $shop->state_code = GstCalculator::stateFromGstin($shop->gstin) ?? GstCalculator::normalizeStateCode($request->input('state_code'));
        $shop->save();

        return redirect()->route('payment.collection.settings')->with('success', __('Payment & GST settings saved.'));
    }
}
