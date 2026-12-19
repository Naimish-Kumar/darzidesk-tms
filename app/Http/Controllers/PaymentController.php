<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\CouponHistory;
use App\Models\PackageTransaction;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Srmklive\PayPal\Services\PayPal as PayPalClient;

class PaymentController extends Controller
{
    public function paymentSettings()
    {
        $paymentSetting = subscriptionPaymentSettings();
        return $paymentSetting;
    }

    /** Only the platform super admin may approve payments or assign plans by hand. */
    private function ensureSuperAdmin()
    {
        if (!\Auth::check() || \Auth::user()->type !== 'super admin') {
            abort(403, __('Permission Denied.'));
        }
    }

    /** A gateway payment reference may unlock a plan only once. */
    private function paymentAlreadyRecorded($reference): bool
    {
        return !empty($reference) && PackageTransaction::where('transaction_id', (string) $reference)->exists();
    }

    /** Amount in the smallest currency unit (paise, cents, kobo). */
    private function minorUnits($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public function subscriptionBankTransfer(Request $request, $id)
    {
        $subscriptionId = \Illuminate\Support\Facades\Crypt::decrypt($id);
        $validator = \Validator::make(
            $request->all(), [
                'payment_receipt' => 'required',
            ]
        );
        if ($validator->fails()) {
            $messages = $validator->getMessageBag();

            return redirect()->back()->with('error', $messages->first());
        }

        if (!empty($request->payment_receipt)) {
            $recieptFileName = safeUploadName($request->file('payment_receipt'), ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
            if (!$recieptFileName) {
                return redirect()->back()->with('error', __('Please upload the receipt as an image or PDF.'));
            }

            $dir = storage_path('upload/payment_receipt');


            if (!file_exists($dir)) {
                mkdir($dir, 0777, true);
            }
            $request->file('payment_receipt')->storeAs('upload/payment_receipt/', $recieptFileName);
            $data['receipt_url'] = $recieptFileName;
        }

        $coupon = $request->coupon;
        $subscription=Subscription::find($subscriptionId);

        $amount = Coupon::couponApply($subscriptionId,$coupon);
        $packageTransId = uniqid('', true);

        $data['holder_name'] = $request->name;
        $data['subscription_id'] = $subscription->id;
        $data['amount'] = $amount;
        $data['subscription_transactions_id'] = $packageTransId;
        $data['payment_type'] = 'Bank Transfer';
        $data['status'] = 'Pending';
        PackageTransaction::transactionData($data);

        if($subscription->couponCheck()>0 && !empty($request->coupon)){
            $couhis['coupon']=$request->coupon;
            $couhis['package']=$subscription->id;
            CouponHistory::couponData($couhis);
        }
        return redirect()
            ->back()
            ->with('success', __('Subscription payment successfully completed.'));

    }

    public function subscriptionManualAssignPackage(Request $request, $id, $user_id)
    {
        $this->ensureSuperAdmin();
        $subscriptionId = \Illuminate\Support\Facades\Crypt::decrypt($id);

        $coupon = $request->coupon;
        $subscription=Subscription::find($subscriptionId);

        $amount = Coupon::couponApply($subscriptionId,$coupon);
        $packageTransId = uniqid('', true);

        $data['user_id'] = $user_id;
        $data['holder_name'] = $request->name;
        $data['subscription_id'] = $subscription->id;
        $data['amount'] = $amount;
        $data['subscription_transactions_id'] = $packageTransId;
        $data['payment_type'] = 'Manually Assign By Super admin';
        $data['status'] = 'Success';
        $data['receipt_url'] = '';
        $order = PackageTransaction::transactionData($data);
        $assignPlan = assignManuallySubscription($subscriptionId,$user_id);

        return redirect()
            ->back()
            ->with('success', __('Subscription payment successfully completed.'));

    }

    public function subscriptionBankTransferAction($id,$status)
    {
        $this->ensureSuperAdmin();
        $order = PackageTransaction::where('payment_type', 'Bank Transfer')->findOrFail($id);
        if (strtolower((string) $order->payment_status) !== 'pending') {
            return redirect()->back()->with('error', __('This payment has already been processed.'));
        }
        if($status=='accept'){
            $subscription=Subscription::find($order->subscription_id);
            $assignPlan = assignManuallySubscription($subscription->id,$order->user_id);
            if(!empty($order)){
                $order->payment_status='Success';
                $order->save();
            }
        }else{

            $order->payment_status='Reject';
            $order->save();

            $couponHistory=CouponHistory::where('package',$id)->where('user_id',$order->user_id)->latest()->first();
            if(!empty($couponHistory)){
                $couponHistory->delete();
            }

        }

        return redirect()
            ->back()
            ->with('success', __('Subscription payment status is '.$status));
    }
    public function subscriptionPaypal(Request $request, $id)
    {

        $subscriptionId = \Illuminate\Support\Facades\Crypt::decrypt($id);
        $price = Coupon::couponApply($subscriptionId,$request->coupon);
        $paypalSetting = $this->paymentSettings();

        if ($paypalSetting['paypal_mode'] == 'live') {
            config([
                'paypal.live.client_id' => isset($paypalSetting['paypal_client_id']) ? $paypalSetting['paypal_client_id'] : '',
                'paypal.live.client_secret' => isset($paypalSetting['paypal_secret_key']) ? $paypalSetting['paypal_secret_key'] : '',
                'paypal.mode' => isset($paypalSetting['paypal_mode']) ? $paypalSetting['paypal_mode'] : '',
                'paypal.currency' => isset($paypalSetting['CURRENCY']) ? $paypalSetting['CURRENCY'] : '',
            ]);
        } else {
            config([
                'paypal.sandbox.client_id' => isset($paypalSetting['paypal_client_id']) ? $paypalSetting['paypal_client_id'] : '',
                'paypal.sandbox.client_secret' => isset($paypalSetting['paypal_secret_key']) ? $paypalSetting['paypal_secret_key'] : '',
                'paypal.mode' => isset($paypalSetting['paypal_mode']) ? $paypalSetting['paypal_mode'] : '',
                'paypal.currency' => isset($paypalSetting['CURRENCY']) ? $paypalSetting['CURRENCY'] : '',
            ]);
        }

        try{
            $provider = new PayPalClient;
            $provider->setApiCredentials(config('paypal'));

            $token = $provider->getAccessToken();

            $response = $provider->createOrder([
                "intent" => "CAPTURE",
                "application_context" => [
                    "return_url" => route('subscription.paypal.status', [$subscriptionId, 'success', 'coupon' => $request->coupon]),
                    "cancel_url" => route('subscription.paypal.status', [$subscriptionId, 'cancel', 'coupon' => $request->coupon]),
                ],
                "purchase_units" => [
                    0 => [
                        "amount" => [
                            "currency_code" => isset($paypalSetting['CURRENCY']) ? $paypalSetting['CURRENCY'] : '',
                            "value" => $price
                        ]
                    ]
                ]
            ]);
            if (isset($response['id']) && $response['id'] != null) {
                // redirect to approve href
                foreach ($response['links'] as $links) {
                    if ($links['rel'] == 'approve') {
                        return redirect()->away($links['href']);
                    }
                }
                return redirect()
                    ->back()
                    ->with('error', 'Something went wrong.');
            } else {
                return redirect()
                    ->back()
                    ->with('error', $response['message'] ?? 'Something went wrong.');
            }
        }catch (\Exception $exception){
            return redirect()
                ->back()
                ->with('error', $exception->getMessage());
        }
    }

    public function subscriptionPaypalStatus(Request $request, $subscriptionId, $status)
    {
        if ($status == 'success') {
            $paypalSetting = $this->paymentSettings();

            if ($paypalSetting['paypal_mode'] == 'live') {
                config([
                    'paypal.live.client_id' => isset($paypalSetting['paypal_client_id']) ? $paypalSetting['paypal_client_id'] : '',
                    'paypal.live.client_secret' => isset($paypalSetting['paypal_secret_key']) ? $paypalSetting['paypal_secret_key'] : '',
                    'paypal.mode' => isset($paypalSetting['paypal_mode']) ? $paypalSetting['paypal_mode'] : '',
                    'paypal.currency' => isset($paypalSetting['CURRENCY']) ? $paypalSetting['CURRENCY'] : '',
                ]);
            } else {
                config([
                    'paypal.sandbox.client_id' => isset($paypalSetting['paypal_client_id']) ? $paypalSetting['paypal_client_id'] : '',
                    'paypal.sandbox.client_secret' => isset($paypalSetting['paypal_secret_key']) ? $paypalSetting['paypal_secret_key'] : '',
                    'paypal.mode' => isset($paypalSetting['paypal_mode']) ? $paypalSetting['paypal_mode'] : '',
                    'paypal.currency' => isset($paypalSetting['CURRENCY']) ? $paypalSetting['CURRENCY'] : '',
                ]);
            }

            $provider = new PayPalClient;
            $provider->setApiCredentials(config('paypal'));
            $provider->getAccessToken();
            if ($this->paymentAlreadyRecorded($request['token'])) {
                return redirect()->back()->with('error', __('This payment has already been used.'));
            }
            $response = $provider->capturePaymentOrder($request['token']);
            if (isset($response['status']) && $response['status'] == 'COMPLETED') {
                $coupon = $request->coupon;
                $subscription=Subscription::findOrFail($subscriptionId);
                $amount = Coupon::couponApply($subscriptionId,$coupon);
                $packageTransId = uniqid('', true);

                // The plan id comes from the return URL, so check PayPal actually charged this plan's price.
                $captured = $response['purchase_units'][0]['payments']['captures'][0]['amount'] ?? [];
                $expectedCurrency = strtoupper($paypalSetting['CURRENCY'] ?? '');
                if ($this->minorUnits($captured['value'] ?? 0) !== $this->minorUnits($amount)
                    || strtoupper($captured['currency_code'] ?? '') !== $expectedCurrency) {
                    \Log::warning('PayPal subscription amount mismatch', ['user' => \Auth::id(), 'plan' => $subscriptionId, 'captured' => $captured]);
                    return redirect()->back()->with('error', __('Payment amount does not match the selected plan.'));
                }
                $data['transaction_id'] = $request['token'];

                $data['holder_name'] = $request->name;
                $data['subscription_id'] = $subscription->id;
                $data['amount'] = $amount;
                $data['subscription_transactions_id'] = $packageTransId;
                $data['payment_type'] = 'Paypal';
                PackageTransaction::transactionData($data);

                if($subscription->couponCheck()>0 && !empty($request->coupon)){
                    $couhis['coupon']=$request->coupon;
                    $couhis['package']=$subscription->id;
                    CouponHistory::couponData($couhis);
                }

                 assignSubscription($subscription->id);

                return redirect()
                    ->back()
                    ->with('success', __('Subscription payment successfully completed.'));
            } else {
                return redirect()
                    ->back()
                    ->with('error', $response['message'] ?? __('Something went wrong.'));
            }

        } else {
            return redirect()
                ->back()
                ->with('error', __('Transaction failed.'));
        }

    }

    public function subscriptionFlutterwave(Request $request, $subscription_id, $txRef)
    {
        $subscriptionId = Crypt::decrypt($subscription_id);
        $subscription = Subscription::find($subscriptionId);
        $this->subscriptionData = $subscription;

        $paymentSetting = $this->paymentSettings();
        $result    = array();

        $coupon = $request->coupon;
        $amount = Coupon::couponApply($subscriptionId, $coupon);
        if ($subscription) {
            try {
                $detail = array(
                    'txref' => $txRef,
                    'SECKEY' => $paymentSetting['flutterwave_secret_key'],
                );
                $URL = "https://api.ravepay.co/flwv3-pug/getpaidx/api/v2/verify";
                $headersData = array('Content-Type' => 'application/json');
                $bodyData = \Unirest\Request\Body::json($detail);

                $responseData = \Unirest\Request::post($URL, $headersData, $bodyData);
                if (!empty($responseData)) {
                    $responseData = json_decode($responseData->raw_body, true);
                }

                $paid = $responseData['data'] ?? [];
                $paymentOk = isset($responseData['status']) && $responseData['status'] == 'success'
                    && ($paid['status'] ?? '') === 'successful'
                    && $this->minorUnits($paid['amount'] ?? 0) >= $this->minorUnits($amount)
                    && strtoupper($paid['currency'] ?? '') === strtoupper($paymentSetting['CURRENCY'] ?? '');

                if ($this->paymentAlreadyRecorded($txRef)) {
                    return redirect()->back()->with('error', __('This payment has already been used.'));
                }

                if ($paymentOk) {
                    $data['transaction_id'] = $txRef;
                    $packageTransId = uniqid('', true);
                    $data['holder_name'] = $request->name;
                    $data['subscription_id'] = $subscription->id;
                    $data['amount'] = $amount;
                    $data['subscription_transactions_id'] = $packageTransId;
                    $data['payment_type'] = 'Futterwave';
                    PackageTransaction::transactionData($data);

                    if ($subscription->couponCheck() > 0 && !empty($request->coupon)) {
                        $couhis['coupon'] = $request->coupon;
                        $couhis['package'] = $subscription->id;
                        CouponHistory::couponData($couhis);
                    }
                    assignSubscription($subscription->id);

                    return redirect()
                        ->back()
                        ->with('success', __('Subscription payment successfully completed.'));
                } else {
                    return redirect()
                        ->back()
                        ->with('error', $responseData['message'] ?? __('Something went wrong.'));
                }
            } catch (\Exception  $e) {
                return redirect()
                    ->back()
                    ->with('error', $e->getMessage());
            }
        }
    }
     public function PaystackpaymentConfig()
    {
        $payment_setting = settingsById(1);
        $this->secret_key = isset($payment_setting['paystack_secret_key']) ? $payment_setting['paystack_secret_key'] : '';
        $this->public_key = isset($payment_setting['paystack_public_key']) ? $payment_setting['paystack_public_key'] : '';
        $this->is_enabled = isset($payment_setting['paystack_payment']) ? $payment_setting['paystack_payment'] : 'off';
        $this->currency = isset($payment_setting['CURRENCY']) ? $payment_setting['CURRENCY'] : 'INR';
    }

    public function subscriptionPayWithPaystack(Request $request)
    {
        $payment = $this->PaystackpaymentConfig();
        $planID = decrypt($request->plan_id);
        $plan = Subscription::find($planID);
        $authuser = \Auth::user();
        $coupon = $request->coupon;
        $coupon_id = $request->coupon;
        if ($plan) {
            $price = Coupon::couponApply($planID, $coupon);
            if ($price <= 0) {

                $subscription = Subscription::find($planID);
                $packageTransId = uniqid('', true);

                $data['holder_name'] = $request->name;
                $data['subscription_id'] = $subscription->id;
                $data['amount'] = $price;
                $data['subscription_transactions_id'] = $packageTransId;
                $data['payment_type'] = 'Paystack';
                PackageTransaction::transactionData($data);

                if ($subscription->couponCheck() > 0 && !empty($request->coupon)) {
                    $couhis['coupon'] = $request->coupon;
                    $couhis['package'] = $subscription->id;
                    CouponHistory::couponData($couhis);
                }

                assignSubscription($subscription->id);
                return response()->json([
                    'msg' => __("Subscription successfully upgraded."),
                    'flag' => 2,
                    'redirect' => route('subscriptions.index'),
                ]);
            }
            $res_data['email'] = \Auth::user()->email;
            $res_data['total_price'] = $price;
            $res_data['currency'] = $this->currency;
            $res_data['flag'] = 1;
            $res_data['coupon'] = $coupon_id;
            return $res_data;
        } else {
            return redirect()->route('subscriptions.index')->with('error', __('Subscription is deleted.'));
        }
    }
    public function getsubscriptionsPaymentStatus(Request $request, $pay_id, $plan)
    {
        $payment = $this->PaystackpaymentConfig();
        $planID = decrypt($plan);
        $plan = Subscription::find($planID);
        $user = \Auth::user();
        $result = array();

        if ($plan) {
            try {
                $orderID = strtoupper(str_replace('.', '', uniqid('', true)));

                //The parameter after verify/ is the transaction reference to be verified
                $url = "https://api.paystack.co/transaction/verify/$pay_id";
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt(
                    $ch,
                    CURLOPT_HTTPHEADER,
                    [
                        'Authorization: Bearer ' . $this->secret_key,
                    ]
                );
                $responce = curl_exec($ch);
                curl_close($ch);
                if ($responce) {
                    $result = json_decode($responce, true);
                }

                $price = Coupon::couponApply($planID, $request->coupon_id);
                $paid = $result['data'] ?? [];
                $paymentOk = isset($result['status']) && $result['status'] == true
                    && ($paid['status'] ?? '') === 'success'
                    && (int) ($paid['amount'] ?? 0) === $this->minorUnits($price)
                    && strtoupper($paid['currency'] ?? '') === strtoupper($this->currency);

                if ($this->paymentAlreadyRecorded($pay_id)) {
                    return redirect()->route('subscriptions.index')->with('error', __('This payment has already been used.'));
                }

                if ($paymentOk) {
                    $data['transaction_id'] = $pay_id;
                    $subscription = Subscription::find($planID);
                    $packageTransId = uniqid('', true);

                    $data['holder_name'] = $request->name;
                    $data['subscription_id'] = $subscription->id;
                    $data['amount'] = $price;
                    $data['subscription_transactions_id'] = $packageTransId;
                    $data['payment_type'] = 'Paystack';
                    PackageTransaction::transactionData($data);

                    if ($subscription->couponCheck() > 0 && !empty($request->coupon)) {
                        $couhis['coupon'] = $request->coupon;
                        $couhis['package'] = $subscription->id;
                        CouponHistory::couponData($couhis);
                    }

                    $assignPlan = assignSubscription($subscription->id);

                    if ($assignPlan['is_success']) {
                        return redirect()->route('subscriptions.index')->with('success', __('Subscriptions activated Successfully.'));
                    } else {
                        return redirect()->route('subscriptions.index')->with('error', $assignPlan['error']);
                    }
                } else {
                    return redirect()->back()->with('error', __('Transaction Unsuccesfull'));
                }
            } catch (\Exception $e) {
                return redirect()->route('subscriptions.index')->with('error', __('Transaction has been failed.'));
            }
        } else {
            return redirect()->route('subscriptions.index')->with('error', __('Subscriptions is deleted.'));
        }
    }

    public function razorpayPaymentConfig()
    {
        $payment_setting = settingsById(1);
        $this->razorpay_key = isset($payment_setting['razorpay_key']) ? $payment_setting['razorpay_key'] : '';
        $this->razorpay_secret = isset($payment_setting['razorpay_secret']) ? $payment_setting['razorpay_secret'] : '';
        $this->is_enabled = isset($payment_setting['razorpay_payment']) ? $payment_setting['razorpay_payment'] : 'off';
        $this->razorpay_mode = isset($payment_setting['razorpay_mode']) ? $payment_setting['razorpay_mode'] : 'test';
        $this->currency = isset($payment_setting['CURRENCY']) ? $payment_setting['CURRENCY'] : 'INR';
    }

    public function subscriptionPayWithRazorpay(Request $request)
    {
        $this->razorpayPaymentConfig();
        $planID = decrypt($request->plan_id);
        $plan = Subscription::find($planID);
        $coupon = $request->coupon;

        if ($plan) {
            $price = Coupon::couponApply($planID, $coupon);
            if ($price <= 0) {
                $packageTransId = uniqid('', true);
                $data['holder_name'] = \Auth::user()->name;
                $data['subscription_id'] = $plan->id;
                $data['amount'] = $price;
                $data['subscription_transactions_id'] = $packageTransId;
                $data['payment_type'] = 'Razorpay';
                PackageTransaction::transactionData($data);

                if ($plan->couponCheck() > 0 && !empty($request->coupon)) {
                    $couhis['coupon'] = $request->coupon;
                    $couhis['package'] = $plan->id;
                    CouponHistory::couponData($couhis);
                }

                assignSubscription($plan->id);
                return response()->json([
                    'msg' => __("Subscription successfully upgraded."),
                    'flag' => 2,
                    'redirect' => route('subscriptions.index'),
                ]);
            }

            $res_data['email'] = \Auth::user()->email;
            $res_data['total_price'] = $price;
            $res_data['currency'] = $this->currency;
            $res_data['flag'] = 1;
            $res_data['coupon'] = $coupon;
            $res_data['razorpay_key'] = $this->razorpay_key;
            return $res_data;
        } else {
            return redirect()->route('subscriptions.index')->with('error', __('Subscription is deleted.'));
        }
    }

    public function getSubscriptionPaymentStatusRazorpay(Request $request, $payment_id)
    {
        $this->razorpayPaymentConfig();
        $planID = decrypt($request->plan_id);
        $plan = Subscription::find($planID);
        $user = \Auth::user();

        if ($plan) {
            try {
                $api = new \Razorpay\Api\Api($this->razorpay_key, $this->razorpay_secret);
                if ($this->paymentAlreadyRecorded($payment_id)) {
                    return redirect()->route('subscriptions.index')->with('error', __('This payment has already been used.'));
                }
                $payment = $api->payment->fetch($payment_id);
                $price = Coupon::couponApply($planID, $request->coupon_id);

                if ($payment->status == 'captured'
                    && (int) $payment->amount === $this->minorUnits($price)
                    && strtoupper($payment->currency) === strtoupper($this->currency)) {
                    $packageTransId = uniqid('', true);
                    $data['transaction_id'] = $payment_id;

                    $data['holder_name'] = $user->name;
                    $data['subscription_id'] = $plan->id;
                    $data['amount'] = $price;
                    $data['subscription_transactions_id'] = $packageTransId;
                    $data['payment_type'] = 'Razorpay';
                    PackageTransaction::transactionData($data);

                    if ($plan->couponCheck() > 0 && !empty($request->coupon_id)) {
                        $couhis['coupon'] = $request->coupon_id;
                        $couhis['package'] = $plan->id;
                        CouponHistory::couponData($couhis);
                    }

                    assignSubscription($plan->id);
                    return redirect()->route('subscriptions.index')->with('success', __('Subscriptions activated Successfully.'));
                } else {
                    return redirect()->back()->with('error', __('Transaction Unsuccesfull'));
                }
            } catch (\Exception $e) {
                return redirect()->route('subscriptions.index')->with('error', $e->getMessage());
            }
        } else {
            return redirect()->route('subscriptions.index')->with('error', __('Subscriptions is deleted.'));
        }
    }

}
