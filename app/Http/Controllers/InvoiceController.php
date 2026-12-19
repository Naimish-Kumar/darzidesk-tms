<?php

namespace App\Http\Controllers;

use App\Models\ClothType;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Notification;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Srmklive\PayPal\Services\PayPal;
use Stripe\Charge;
use Stripe\Stripe;

class InvoiceController extends Controller
{
    public function index()
    {
        if (\Auth::user()->can('manage invoice')) {
            if (\Auth::user()->type == 'customer') {
                $invoices = Invoice::with(['customers', 'items', 'payments'])->where('customer_id', \Auth::user()->id)
                    ->orderBy('id', 'desc')
                    ->get();
            }elseif (\Auth::user()->type == 'employee') {
                $invoices = Invoice::with(['customers', 'items', 'payments'])->whereHas('orders', function ($query) {
                    $query->where('responsible', \Auth::user()->id);
                })
                    ->orderBy('id', 'desc')
                    ->get();
            } else {
                $invoices = Invoice::with(['customers', 'items', 'payments'])->orderBy('id', 'desc')
                    ->get();
            }
            return view('invoice.index', compact('invoices'));

        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function create(Request $request)
    {
        $customer = User::where('parent_id', parentId())
            ->where('type', 'customer')
            ->pluck('name', 'id');
        $customer->prepend(__('Select Customer'), '');

        $invoiceNumber = $this->invoiceNumber();
        $selectedCustomerId = $request->selectedCustomerId;

        // $orders = collect();

        return view('invoice.create', compact('customer', 'invoiceNumber', 'selectedCustomerId'));
        // return view('invoice.create', compact('customer', 'invoiceNumber', 'selectedCustomerId', 'order_id', 'orders'));
    }

    public function store(Request $request)
    {
        if (\Auth::user()->can('create invoice')) {
            $validator = \Validator::make(
                $request->all(),
                [
                    'invoice_id' => 'required',
                    'customer_id' => 'required',
                    'invoice_date' => 'required',
                    'due_date' => 'required',
                ]
            );
            if ($validator->fails()) {
                $messages = $validator->getMessageBag();
                return redirect()->back()->with('error', $messages->first())->withInput();
            }

            $customer = User::where('parent_id', parentId())->where('type', 'customer')->find($request->customer_id);
            if (!$customer) {
                return redirect()->back()->with('error', __('Customer not found.'))->withInput();
            }

            // Only this customer's open orders that are not invoiced yet; when the form sends
            // order_ids[], only those selected orders are invoiced.
            $ordersQuery = $this->invoiceableOrdersQuery($customer->id);
            $selectedOrderIds = array_filter((array) $request->input('order_ids', []), 'is_numeric');
            if ($request->has('order_ids') || $request->has('order_selection')) {
                $ordersQuery->whereIn('id', $selectedOrderIds ?: [0]);
            }
            $orders = $ordersQuery->get();

            if (!empty($orders) && count($orders) > 0) {
                // Number allocation, invoice, items and order links share one transaction
                // (DocumentNumber serialises per shop); the number on the form is kept when still free.
                $invoice = \App\Services\DocumentNumber::createInvoice((int) parentId(), function (int $number) use ($request, $orders) {
                    $invoice = new Invoice();
                    $invoice->invoice_id = $number;
                    $invoice->customer_id = $request->customer_id;
                    $invoice->invoice_date = $request->invoice_date;
                    $invoice->due_date = $request->due_date;
                    $invoice->status = 'unpaid';
                    $invoice->parent_id = parentId();
                    $invoice->save();

                    foreach ($orders as $order) {
                        $clothType = ClothType::find($order->cloth_type);
                        if (!empty($clothType)) {
                            $invoiceItem = new InvoiceItem();
                            $invoiceItem->invoice_id = $invoice->id;
                            $invoiceItem->cloth_type_id = $order->cloth_type;
                            $invoiceItem->quantity = $order->quantity;
                            $invoiceItem->amount = $clothType->amount;
                            $invoiceItem->tax = $clothType->taxes;
                            $invoiceItem->note = $order->notes;
                            $invoiceItem->parent_id = parentId();
                            $invoiceItem->save();

                            // Link the order to its invoice; delivery status is set separately.
                            $order->invoice = $invoice->id;
                            $order->save();
                        }
                    }

                    return $invoice;
                }, $request->invoice_id);

                $module = 'invoice_create';
                $notification = Notification::where('parent_id', parentId())->where('module', $module)->first();
                $setting = settings();
                $errorMessage = '';

                if (!empty($notification) && $notification->enabled_email == 1) {
                    $notificationResponse = MessageReplace($notification, $invoice->id);


                    $data['subject'] = $notificationResponse['subject'];
                    $data['message'] = $notificationResponse['message'];
                    $data['module'] = $module;
                    $data['logo'] = $setting['company_logo'];
                    $to = $invoice->customers->email;

                    if (!empty($notification) && $notification->enabled_email == 1) {
                        $response = commonEmailSend($to, $data);
                        if ($response['status'] == 'error') {
                            $errorMessage = $response['message'];
                        }
                    }

                    if (!empty($notification) && $notification->enabled_sms == 1 && !empty($notification->sms_message)) {
                        $twilio_sid = getSettingsValByName('twilio_sid');
                        if (!empty($twilio_sid)) {
                            send_twilio_msg($invoice->customers->phone_number, $notificationResponse['sms_message']);
                        }
                    }
                }
            } else {
                return redirect()->back()->with('error', __('Customer order not found.'));
            }

            $errorMessage = !empty($errorMessage) ? $errorMessage : '';
            return redirect()->route('invoice.show', Crypt::encrypt($invoice->id))->with('success', __('Invoice successfully created.') . '</br>' . $errorMessage);
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }


    public function show($ids)
    {
        if (\Auth::user()->can('show order')) {
            $id = Crypt::decrypt($ids);
            $invoice = Invoice::find($id);
            $settings = settings();
            $invoicePaymentSettings = invoicePaymentSettings($invoice->parent_id);
            return view('invoice.show', compact('invoice', 'invoicePaymentSettings', 'settings'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }


    public function edit($id)
    {
        $id = decrypt($id);
        $invoice = Invoice::find($id);
        $customer = User::where('parent_id', parentId())->where('type', 'customer')->get()->pluck('name', 'id');
        $customer->prepend(__('Select Customer'), '');
        $invoiceNumber = $invoice->invoice_id;
        return view('invoice.edit', compact('customer', 'invoiceNumber', 'invoice'));
    }

    public function update(Request $request, $id)
    {
        if (\Auth::user()->can('edit invoice')) {
            $validator = \Validator::make(
                $request->all(),
                [
                    'invoice_id' => 'required',
                    'customer_id' => 'required',
                    'invoice_date' => 'required',
                    'due_date' => 'required',
                ]
            );
            if ($validator->fails()) {
                $messages = $validator->getMessageBag();
                return redirect()->back()->with('error', $messages->first())->withInput();
            }
            $id = decrypt($id);
            $invoice = Invoice::find($id);
            if (!$invoice) {
                return redirect()->back()->with('error', __('Invoice not found.'));
            }
            if (is_numeric($request->invoice_id) && (int) $request->invoice_id !== (int) $invoice->invoice_id
                && \App\Services\DocumentNumber::isTaken(\App\Services\DocumentNumber::INVOICE, (int) $invoice->parent_id, $request->invoice_id, $invoice->id)) {
                return redirect()->back()->with('error', __('This invoice number is already used by another invoice.'))->withInput();
            }
            $invoice->invoice_id = $request->invoice_id;
            $invoice->customer_id = $request->customer_id;
            $invoice->invoice_date = $request->invoice_date;
            $invoice->due_date = $request->due_date;
            $invoice->save();
            return redirect()->route('invoice.index')->with('success', __('Invoice successfully updated.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }


    public function destroy($id)
    {
        $decryptedId = decrypt($id); // decrypt first

        if (\Auth::user()->can('delete invoice')) {
            $invoice = Invoice::find($decryptedId); // use decrypted ID
            if (!$invoice) {
                return redirect()->back()->with('error', 'Invoice not found.');
            }
            InvoiceItem::where('invoice_id', $invoice->id)->delete();
            // Delete invoice
            $invoice->delete();

            return redirect()->back()->with('success', 'Invoice successfully deleted.');
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }
    public function invoiceNumber()
    {
        // Preview only: the number is allocated again (collision-safe) when the invoice is saved.
        return \App\Services\DocumentNumber::peek(\App\Services\DocumentNumber::INVOICE, (int) parentId());
    }

    public function invoicePaymentCreate($invoice_id)
    {
        $invoice = Invoice::find($invoice_id);
        $paymentMethod = Invoice::$paymentMethod;
        $settings = settings();
        if (\Auth::user()->type == 'customer') {
            return view('invoice.customer_payment', compact('invoice_id', 'invoice', 'paymentMethod', 'settings'));
        } else {
            return view('invoice.payment', compact('invoice_id', 'invoice', 'paymentMethod'));
        }
    }

    public function invoicePaymentStore(Request $request, $invoice_id)
    {
        if (\Auth::user()->can('create invoice payment')) {

            $invoice = Invoice::findOrFail($invoice_id);
            $dueAmount = $invoice->getInvoiceDueAmount();
            $validator = \Validator::make(
                $request->all(),
                [
                    'payment_date' => 'required',
                    'amount' => 'required|numeric|min:1|max:' . $dueAmount,
                    'payment_type' => 'required',
                ],

            );

            if ($validator->fails()) {
                $messages = $validator->getMessageBag();
                return redirect()->back()->with('error', $messages->first());
            }

            if ($request->hasFile('receipt')) {
                $receiptFileName = $request->file('receipt')->hashName();
                $request->file('receipt')->storeAs('upload/receipt/', $receiptFileName);
            }

            $payment = new InvoicePayment();
            $payment->invoice_id = $invoice_id;
            $payment->transaction_id = md5(time());
            $payment->payment_type = $request->payment_type;
            $payment->amount = $request->amount;
            $payment->payment_date = $request->payment_date;
            $payment->notes = $request->notes;
            $payment->payment_status = 'Success';
            $payment->parent_id = parentId();

            $payment->save();
            $invoice = Invoice::find($invoice_id);
            if ($invoice->getInvoiceDueAmount() <= 0) {
                $status = 'paid';
            } else {
                $status = 'partial_paid';
            }
            Invoice::statusChange($invoice->id, $status);
            return redirect()->back()->with('success', __('Invoice payment successfully added.'));
        } else {
            return redirect()->back()->with('error', __('Permission Denied!'));
        }
    }

    public function invoicePaymentDestroy($invoice_id, $id)
    {
        if (\Auth::user()->can('delete invoice payment') && \Auth::user()->type !== 'customer') {
            $invoice = Invoice::findOrFail($invoice_id);
            $payment = InvoicePayment::where('invoice_id', $invoice->id)->findOrFail($id);
            $payment->delete();

            if ($invoice->getInvoiceDueAmount() <= 0) {
                $status = 'paid';
            } elseif ($invoice->getInvoiceDueAmount() == $invoice->getInvoiceSubTotalAmount()) {
                $status = 'unpaid';
            } else {
                $status = 'partial_paid';
            }
            Invoice::statusChange($invoice->id, $status);
            return redirect()->back()->with('success', __('Invoice payment successfully deleted.'));
        } else {
            return redirect()->back()->with('error', __('Permission Denied!'));
        }
    }

    public function invoiceItemCreate($invoice_id)
    {
        $items = ClothType::where('parent_id', parentId())->get()->pluck('title', 'id');
        $items->prepend(__('Select Item'), '');
        return view('invoice.item_create', compact('items', 'invoice_id'));
    }

    public function invoiceItemStore(Request $request, $id)
    {

        if (\Auth::user()->can('create invoice item')) {
            $validator = \Validator::make(
                $request->all(),
                [
                    'cloth_type_id' => 'required',
                    'quantity' => 'required',
                    'amount' => 'required',
                ]
            );
            if ($validator->fails()) {
                $messages = $validator->getMessageBag();
                return redirect()->back()->with('error', $messages->first());
            }

            $invoice = Invoice::findOrFail($id); // only this shop's invoices

            $invoiceItem = new InvoiceItem();
            $invoiceItem->invoice_id = $invoice->id;
            $invoiceItem->cloth_type_id = $request->cloth_type_id;
            $invoiceItem->quantity = $request->quantity;
            $invoiceItem->amount = $request->amount;
            $invoiceItem->tax = $request->tax;
            $invoiceItem->note = $request->note;
            $invoiceItem->parent_id = parentId();
            $invoiceItem->save();

            $invoice = Invoice::find($id);
            if ($invoice->getInvoiceDueAmount() <= 0) {
                $status = 'paid';
            } elseif ($invoice->getInvoiceDueAmount() == $invoice->getInvoiceSubTotalAmount()) {
                $status = 'unpaid';
            } else {
                $status = 'partial_paid';
            }
            Invoice::statusChange($invoice->id, $status);

            return redirect()->back()->with('success', __('Invoice item successfully added.'));
        }
    }

    public function invoiceItemDestroy($invoiceId, $id)
    {
        if (\Auth::user()->can('delete invoice item') && \Auth::user()->type !== 'customer') {
            $invoice = Invoice::findOrFail($invoiceId);
            InvoiceItem::where('invoice_id', $invoice->id)->where('id', $id)->delete();

            if ($invoice->getInvoiceDueAmount() <= 0) {
                $status = 'paid';
            } elseif ($invoice->getInvoiceDueAmount() == $invoice->getInvoiceSubTotalAmount()) {
                $status = 'unpaid';
            } else {
                $status = 'partial_paid';
            }
            Invoice::statusChange($invoice->id, $status);
            return redirect()->back()->with('success', __('Invoice item successfully deleted.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function getItemDetails(Request $request)
    {
        $itemDetails = ClothType::find($request->cloth_type_id)->toArray();
        return json_encode($itemDetails);
    }

    /**
     * Orders of a customer (in the current shop, via ParentScope) that can still be invoiced.
     */
    private function invoiceableOrdersQuery($customerId)
    {
        return Order::where('customer_id', $customerId)
            ->whereNotIn('status', ['delivered', 'on_hold', 'cancelled'])
            ->where(function ($q) {
                $q->whereNull('invoice')->orWhere('invoice', 0);
            });
    }

    public function byCustomer(Request $request)
    {
        return $this->invoiceableOrdersQuery($request->customer_id)
            ->get()
            ->mapWithKeys(function ($order) {
                return [$order->id => orderPrefix() . $order->order_id];
            });
    }
    public function banktransferPayment(Request $request, $id)
    {
        $invoiceId = decrypt($id);
        $validator = \Validator::make(
            $request->all(),
            [
                'receipt' => 'required',
                'amount' => 'required',
            ]
        );
        if ($validator->fails()) {
            $messages = $validator->getMessageBag();

            return redirect()->back()->with('error', $messages->first());
        }

        $invoice = Invoice::find($invoiceId);

        $transactionID = uniqid('', true);

        $payment['invoice_id'] = $invoice->id;
        $payment['transaction_id'] = $transactionID;
        $payment['payment_type'] = 'Bank Transfer';
        $payment['amount'] = $request->amount;
        $payment['notes'] = $request->notes;
        $payment['payment_status'] = 'pending';

        if ($request->hasFile('receipt')) {
            $tenantFileName = $request->file('receipt')->hashName();
            $request->file('receipt')->storeAs('upload/receipt/', $tenantFileName);
            $payment['receipt'] = $tenantFileName;
        }

        InvoicePayment::addPayment($payment);
        return redirect()->back()->with('success', __('Invoice payment successfully completed.'));
    }

    public function invoicePaymentStatus(Request $request, $id, $status)
    {
        // Approving a bank transfer is a shop action: never the paying customer.
        if (!\Auth::user()->can('manage invoice payment') || \Auth::user()->type === 'customer') {
            return redirect()->back()->with('error', __('Permission Denied!'));
        }
        $order = InvoicePayment::findOrFail($id);
        $invoice = Invoice::findOrFail($order->invoice_id); // scoped to this shop
        if (strtolower((string) $order->payment_status) !== 'pending') {
            return redirect()->back()->with('error', __('This payment has already been processed.'));
        }
        if ($status == 'accept') {
            $order->payment_status = 'Success';
            $order->save();
            $due = $invoice->getInvoiceDueAmount();
            $total = $invoice->getInvoiceTotalAmount();
            $status = $due <= 0 ? 'paid' : ($due == $total ? 'unpaid' : 'partial_paid');
            Invoice::statusChange($invoice->id, $status);
        } else {
            $order->payment_status = 'Reject';
            $order->save();
        }
        return redirect()->back()->with('success', __('Invoice payment status is ' . $status));
    }

    public function paymentSettings()
    {
        return invoicePaymentSettings(parentId());
    }

    /* Store Invoice Payment Strip */
    public function InvoiceStripePayment(Request $request, $ids)
    {
        $settings = $this->paymentSettings();
        $id = decrypt($ids);
        $invoice = Invoice::find($id);
        $amount = round((float) $request->amount, 2);
        if ($invoice && $amount <= 0) {
            return redirect()->back()->with('error', __('Amount must be greater than 0.'));
        }
        if ($invoice) {
            try {
                $transactionID = uniqid('', true);
                Stripe::setApiKey($settings['STRIPE_SECRET']);
                $data = Charge::create(
                    [
                        "amount" => (int) round(((float) $amount) * 100),
                        "currency" => $settings['CURRENCY'],
                        "source" => $request->stripeToken,
                        "description" => " Invoice - " . invoicePrefix() . $invoice->id,
                        "metadata" => ["order_id" => $transactionID],
                        'shipping' => [
                            'name' => $request->name,
                            'address' => [
                                'line1' => $request->state ?? 'NA',
                                'city' => $request->city ?? 'NA',
                                'postal_code' => $request->zipcode ?? '000000',
                                'country' => $request->country ?? 'NA',
                            ]
                        ],
                    ]
                );

                if ($data['amount_refunded'] == 0 && empty($data['failure_code']) && $data['paid'] == 1 && $data['captured'] == 1) {

                    if ($data['status'] == 'succeeded') {

                        $payment['invoice_id'] = $invoice->id;
                        $payment['transaction_id'] = $transactionID;
                        $payment['payment_type'] = 'Stripe';
                        // Record what Stripe actually charged (smallest currency unit).
                        $payment['amount'] = round(((int) $data['amount']) / 100, 2);
                        $payment['notes'] = $request->notes;
                        $payment['payment_status'] = 'Success';
                        $payment['receipt'] = '';
                        InvoicePayment::addPayment($payment);
                        // Invoice status update
                        $due = $invoice->getInvoiceDueAmount();
                        $total = $invoice->getInvoiceTotalAmount();
                        $status = $due <= 0 ? 'paid' : ($due == $total ? 'unpaid' : 'partial_paid');
                        Invoice::statusChange($invoice->id, $status);

                        return redirect()->back()->with('success', __('Invoice payment successfully completed.'));
                    } else {
                        return redirect()->back()->with('error', __('Your payment has failed.'));
                    }
                } else {
                    return redirect()->back()->with('error', __('Transaction has been failed.'));
                }
            } catch (\Exception $e) {
                return redirect()->back()->with('error', __($e->getMessage()));
            }

        } else {
            return redirect()->back()->with('error', __('Invoice is deleted.'));
        }
    }

    /**
     * Load the shop's PayPal credentials into the paypal config (used by both create and capture).
     */
    private function configurePaypal(array $paypalSetting)
    {
        $mode = ($paypalSetting['paypal_mode'] ?? '') == 'live' ? 'live' : 'sandbox';
        config([
            'paypal.' . $mode . '.client_id' => $paypalSetting['paypal_client_id'] ?? '',
            'paypal.' . $mode . '.client_secret' => $paypalSetting['paypal_secret_key'] ?? '',
            'paypal.mode' => $mode,
            'paypal.currency' => $paypalSetting['CURRENCY'] ?? '',
        ]);
    }

    /**
     * A gateway reference may only ever be recorded once.
     */
    private function transactionAlreadyRecorded($reference)
    {
        return empty($reference) || InvoicePayment::where('transaction_id', (string) $reference)->exists();
    }

    private function refreshInvoiceStatus(Invoice $invoice)
    {
        $invoice = Invoice::with(['items', 'payments'])->find($invoice->id);
        $due = $invoice->getInvoiceDueAmount();
        $total = $invoice->getInvoiceTotalAmount();
        $status = $due <= 0 ? 'paid' : ($due == $total ? 'unpaid' : 'partial_paid');
        Invoice::statusChange($invoice->id, $status);
    }

    private function redirectToInvoice($invoice, $type, $message)
    {
        if ($invoice) {
            return redirect()->route('invoice.show', Crypt::encrypt($invoice->id))->with($type, $message);
        }
        return redirect()->route('invoice.index')->with($type, $message);
    }

    /* Store Invoice Payment Paypal */
    public function invoicePaypal(Request $request, $id)
    {
        $invoiceId = decrypt($id);
        $invoice = Invoice::find($invoiceId);
        if (!$invoice) {
            return redirect()->back()->with('error', __('Invoice not found.'));
        }
        $amount = round((float) $request->amount, 2);
        if ($amount <= 0) {
            return redirect()->back()->with('error', __('Amount must be greater than 0.'));
        }

        $paypalSetting = $this->paymentSettings();
        $this->configurePaypal($paypalSetting);

        $provider = new PayPal;
        $provider->setApiCredentials(config('paypal'));

        $paypalToken = $provider->getAccessToken();

        $response = $provider->createOrder([
            "intent" => "CAPTURE",
            "application_context" => [
                "return_url" => route('invoice.paypal.status', [$invoiceId, 'success', 'amount' => $amount]),
                "cancel_url" => route('invoice.paypal.status', [$invoiceId, 'cancel', 'amount' => $amount]),
            ],
            "purchase_units" => [
                0 => [
                    "amount" => [
                        "currency_code" => $paypalSetting['CURRENCY'] ?? '',
                        "value" => number_format($amount, 2, '.', ''),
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
    }

    public function invoicePaypalStatus(Request $request, $invoiceId, $status)
    {
        $invoice = Invoice::find($invoiceId);
        if (!$invoice) {
            return redirect()->route('invoice.index')->with('error', __('Invoice not found.'));
        }
        if ($status != 'success') {
            return $this->redirectToInvoice($invoice, 'error', __('Transaction has been failed.'));
        }

        $paypalSetting = $this->paymentSettings();
        $this->configurePaypal($paypalSetting);

        $provider = new PayPal();
        $provider->setApiCredentials(config('paypal'));
        $provider->getAccessToken();

        $orderToken = (string) $request->get('token');
        if ($this->transactionAlreadyRecorded($orderToken)) {
            return $this->redirectToInvoice($invoice, 'error', __('This payment has already been recorded.'));
        }

        $response = $provider->capturePaymentOrder($orderToken);
        if (!isset($response['status']) || $response['status'] != 'COMPLETED') {
            return $this->redirectToInvoice($invoice, 'error', $response['message'] ?? __('Something went wrong.'));
        }

        // Use the amount PayPal actually captured, never the query string.
        $capture = $response['purchase_units'][0]['payments']['captures'][0] ?? null;
        $capturedAmount = isset($capture['amount']['value']) ? round((float) $capture['amount']['value'], 2) : 0;
        $capturedCurrency = $capture['amount']['currency_code'] ?? '';
        $captureId = $capture['id'] ?? $orderToken;

        if ($capturedAmount <= 0 || ($capture['status'] ?? 'COMPLETED') !== 'COMPLETED') {
            return $this->redirectToInvoice($invoice, 'error', __('Payment was not captured.'));
        }
        if (!empty($paypalSetting['CURRENCY']) && strtoupper($capturedCurrency) !== strtoupper($paypalSetting['CURRENCY'])) {
            return $this->redirectToInvoice($invoice, 'error', __('Payment currency mismatch.'));
        }
        if ($this->transactionAlreadyRecorded($captureId)) {
            return $this->redirectToInvoice($invoice, 'error', __('This payment has already been recorded.'));
        }

        $payment['invoice_id'] = $invoice->id;
        $payment['transaction_id'] = $orderToken;
        $payment['payment_type'] = 'Paypal';
        $payment['amount'] = $capturedAmount;
        $payment['notes'] = 'PayPal capture ' . $captureId;
        $payment['payment_status'] = 'Success';
        $payment['receipt'] = '';
        InvoicePayment::addPayment($payment);
        $this->refreshInvoiceStatus($invoice);

        return $this->redirectToInvoice($invoice, 'success', __('Invoice payment successfully completed.'));
    }

    /* Store Invoice Payment Flutterwave */
    public function invoiceFlutterwave(Request $request, $invoice_id, $pay_id)
    {
        $invoiceID = decrypt($invoice_id);
        $invoice = Invoice::find($invoiceID);
        $paymentSetting = $this->paymentSettings();

        if (!$invoice) {
            return redirect()->route('invoice.index')->with('error', __('Invoice not found.'));
        }

        if ($this->transactionAlreadyRecorded($pay_id)) {
            return $this->redirectToInvoice($invoice, 'error', __('This payment has already been recorded.'));
        }

        try {
            $detail = [
                'txref' => $pay_id,
                'SECKEY' => $paymentSetting['flutterwave_secret_key'] ?? '',
            ];
            $url = "https://api.ravepay.co/flwv3-pug/getpaidx/api/v2/verify";
            $headersData = ['Content-Type' => 'application/json'];
            $bodyData = \Unirest\Request\Body::json($detail);
            $responseData = \Unirest\Request::post($url, $headersData, $bodyData);

            if (!empty($responseData)) {
                $responseData = json_decode($responseData->raw_body, true);
            }

            $data = $responseData['data'] ?? [];
            $verified = isset($responseData['status']) && $responseData['status'] == 'success'
                && strtolower((string) ($data['status'] ?? '')) === 'successful'
                && in_array((string) ($data['chargecode'] ?? '00'), ['00', '0'], true)
                && (string) ($data['txref'] ?? $pay_id) === (string) $pay_id;

            if (!$verified) {
                return $this->redirectToInvoice($invoice, 'error', __('Transaction failed!'));
            }

            // Amount and currency come from Flutterwave's verification, not from the browser.
            $amountPaid = round((float) ($data['amount'] ?? 0), 2);
            $currency = strtoupper((string) ($data['currency'] ?? ''));
            if ($amountPaid <= 0) {
                return $this->redirectToInvoice($invoice, 'error', __('Transaction failed!'));
            }
            if (!empty($paymentSetting['CURRENCY']) && $currency !== strtoupper($paymentSetting['CURRENCY'])) {
                return $this->redirectToInvoice($invoice, 'error', __('Payment currency mismatch.'));
            }

            $payment['invoice_id'] = $invoice->id;
            $payment['transaction_id'] = $pay_id;
            $payment['payment_type'] = 'Flutterwave';
            $payment['amount'] = $amountPaid;
            $payment['notes'] = $request->notes;
            $payment['payment_status'] = 'Success';
            $payment['receipt'] = '';
            InvoicePayment::addPayment($payment);
            $this->refreshInvoiceStatus($invoice);
            return $this->redirectToInvoice($invoice, 'success', __('Invoice payment successfully completed.'));
        } catch (\Exception $e) {
            \Log::warning('Flutterwave invoice verification failed: ' . $e->getMessage());
            return $this->redirectToInvoice($invoice, 'error', __('Something went wrong while verifying the payment.'));
        }
    }

    /* Store Invoice Payment Paystack */
    public function invoicePaystack(Request $request, $ids)
    {
        $payment_setting = $this->paymentSettings();
        $currency = $payment_setting['CURRENCY'] ?? 'INR';
        $id = Crypt::decrypt($ids);
        $invoice = Invoice::find($id);

        if (!$invoice) {
            return response()->json([
                'flag' => 0,
                'message' => __('Invoice not found.')
            ]);
        }

        $amount = $request->amount;
        if ($amount <= 0) {
            return response()->json([
                'flag' => 0,
                'message' => __('Amount must be greater than 0.')
            ]);
        }

        return response()->json([
            'flag' => 1,
            'email' => auth()->user()->email,
            'total_price' => $amount,
            'currency' => $currency,
        ]);
    }


    public function invoicePaystackStatus(Request $request, $pay_id, $invoice_id_encrypted)
    {
        $invoice = null;
        try {
            $invoice = Invoice::find(Crypt::decrypt($invoice_id_encrypted));
            if (!$invoice) {
                return redirect()->route('invoice.index')->with('error', __('Invoice not found.'));
            }

            if ($this->transactionAlreadyRecorded($pay_id)) {
                return $this->redirectToInvoice($invoice, 'error', __('This payment has already been recorded.'));
            }

            $paymentSetting = $this->paymentSettings();
            $secretKey = $paymentSetting['paystack_secret_key'] ?? '';
            $verifyUrl = "https://api.paystack.co/transaction/verify/" . rawurlencode($pay_id);

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $verifyUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $secretKey],
            ]);
            $response = curl_exec($ch);
            curl_close($ch);
            $result = $response ? json_decode($response, true) : [];
            $data = $result['data'] ?? [];

            if (!($result['status'] ?? false) || ($data['status'] ?? '') !== 'success'
                || (string) ($data['reference'] ?? '') !== (string) $pay_id) {
                return $this->redirectToInvoice($invoice, 'error', __('Transaction failed or cancelled.'));
            }

            // Amount (kobo/paise) and currency come from Paystack's verification.
            $amountPaid = round(((int) ($data['amount'] ?? 0)) / 100, 2);
            $currency = strtoupper((string) ($data['currency'] ?? ''));
            $expectedCurrency = strtoupper((string) ($paymentSetting['CURRENCY'] ?? 'INR'));
            if ($amountPaid <= 0) {
                return $this->redirectToInvoice($invoice, 'error', __('Transaction failed or cancelled.'));
            }
            if ($currency !== $expectedCurrency) {
                return $this->redirectToInvoice($invoice, 'error', __('Payment currency mismatch.'));
            }

            $payment['invoice_id'] = $invoice->id;
            $payment['transaction_id'] = $pay_id;
            $payment['payment_type'] = 'Paystack';
            $payment['amount'] = $amountPaid;
            $payment['notes'] = $request->notes;
            $payment['payment_status'] = 'Success';
            $payment['receipt'] = '';
            InvoicePayment::addPayment($payment);
            $this->refreshInvoiceStatus($invoice);
            return $this->redirectToInvoice($invoice, 'success', __('Invoice payment successfully completed.'));
        } catch (\Exception $e) {
            \Log::warning('Paystack invoice verification failed: ' . $e->getMessage());
            return $this->redirectToInvoice($invoice, 'error', __('Something went wrong while verifying the payment.'));
        }
    }
}
