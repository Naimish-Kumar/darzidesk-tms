<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentLink;
use App\Models\ShopPaymentSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Razorpay Payment Links on the shop's own Razorpay account, and the matching webhook.
 *
 * Every create/verify step mirrors the subscription flow's rigor: amounts are compared in paise,
 * currency must be INR, and a gateway payment id can only ever be recorded once.
 */
class InvoicePaymentLinks
{
    public const PROVIDER = 'razorpay';
    public const CURRENCY = 'INR';

    /** Result: [httpStatus, payload]. */
    public static function create(Invoice $invoice, array $options = []): array
    {
        $shopId = (int) $invoice->parent_id;
        $settings = ShopPaymentSetting::forShop($shopId);
        if (!$settings->hasRazorpay()) {
            return [422, [
                'success' => false,
                'code' => 'razorpay_not_configured',
                'message' => __('Add your Razorpay Key ID and Key Secret in payment settings first.'),
            ]];
        }

        $invoice->load(['items', 'payments']);
        $due = round((float) $invoice->getInvoiceDueAmount(), 2);
        if ($due < 1) {
            return [422, ['success' => false, 'code' => 'nothing_due', 'message' => __('This invoice has no amount due.')]];
        }

        // Same amount still open: hand back the existing link instead of creating a second one.
        $existing = InvoicePaymentLink::where('invoice_id', $invoice->id)
            ->where('parent_id', $shopId)
            ->where('provider', self::PROVIDER)
            ->where('status', 'created')
            ->orderByDesc('id')
            ->first();
        if ($existing && round((float) $existing->amount, 2) === $due && empty($options['force_new'])) {
            return [200, static::payload($existing, true)];
        }

        $attempt = InvoicePaymentLink::where('invoice_id', $invoice->id)->count() + 1;
        // Unique per invoice + attempt (Razorpay rejects a reused reference_id); max 40 chars.
        $referenceId = substr('DD' . $shopId . '-' . $invoice->id . '-' . $attempt . '-' . Str::lower(Str::random(6)), 0, 40);

        $customer = $invoice->customers;
        $shopName = UpiPayment::payeeName($shopId, $settings);
        $payload = [
            'amount' => (int) round($due * 100),
            'currency' => self::CURRENCY,
            'accept_partial' => false,
            'reference_id' => $referenceId,
            'description' => Str::limit($shopName . ' - Invoice #' . $invoice->invoice_id, 2000, ''),
            'notify' => ['sms' => !empty($options['notify']), 'email' => !empty($options['notify'])],
            'reminder_enable' => false,
            'notes' => [
                'shop_id' => (string) $shopId,
                'invoice_id' => (string) $invoice->id,
                'invoice_number' => (string) $invoice->invoice_id,
                'source' => 'darzidesk',
            ],
        ];
        if ($customer) {
            $payload['customer'] = array_filter([
                'name' => (string) $customer->name,
                'contact' => preg_match('/^\+?\d{8,15}$/', (string) $customer->phone_number) && !preg_match('/^0+$/', (string) $customer->phone_number)
                    ? (string) $customer->phone_number : null,
                'email' => filter_var($customer->email, FILTER_VALIDATE_EMAIL) && !str_ends_with((string) $customer->email, '.local')
                    ? (string) $customer->email : null,
            ]);
        }
        if (!empty($options['callback_url'])) {
            $payload['callback_url'] = (string) $options['callback_url'];
            $payload['callback_method'] = 'get';
        }

        try {
            $entity = app(RazorpayGateway::class)->createPaymentLink(
                (string) $settings->razorpay_key_id,
                (string) $settings->razorpay_key_secret,
                $payload
            );
        } catch (\Throwable $e) {
            Log::error('Razorpay payment link creation failed: ' . $e->getMessage(), ['shop' => $shopId, 'invoice' => $invoice->id]);

            return [502, [
                'success' => false,
                'code' => 'gateway_error',
                'message' => __('Razorpay could not create the payment link. Check your Razorpay keys and try again.'),
            ]];
        }

        if (empty($entity['id']) || empty($entity['short_url'])
            || (int) ($entity['amount'] ?? 0) !== $payload['amount']
            || strtoupper((string) ($entity['currency'] ?? '')) !== self::CURRENCY) {
            Log::error('Razorpay payment link response mismatch', ['shop' => $shopId, 'invoice' => $invoice->id]);

            return [502, ['success' => false, 'code' => 'gateway_error', 'message' => __('Unexpected response from Razorpay.')]];
        }

        $link = InvoicePaymentLink::create([
            'invoice_id' => $invoice->id,
            'parent_id' => $shopId,
            'provider' => self::PROVIDER,
            'provider_link_id' => (string) $entity['id'],
            'reference_id' => $referenceId,
            'short_url' => (string) $entity['short_url'],
            'amount' => $due,
            'currency' => self::CURRENCY,
            'status' => (string) ($entity['status'] ?? 'created'),
        ]);

        return [200, static::payload($link, false)];
    }

    public static function payload(InvoicePaymentLink $link, bool $reused): array
    {
        $symbol = '₹';
        $amount = round((float) $link->amount, 2);

        return [
            'success' => true,
            'data' => [
                'id' => $link->id,
                'short_url' => $link->short_url,
                'status' => $link->status,
                'amount' => $symbol . number_format($amount, 2),
                'amount_value' => $amount,
                'reference_id' => $link->reference_id,
                'provider' => $link->provider,
                'reused' => $reused,
                'created_at' => optional($link->created_at)->toIso8601String(),
            ],
            'short_url' => $link->short_url,
            'status' => $link->status,
            'amount' => $symbol . number_format($amount, 2),
            'amount_value' => $amount,
            'currency_symbol' => $symbol,
        ];
    }

    /**
     * Handle a Razorpay webhook for $shopId. Returns [httpStatus, payload].
     * Non-2xx makes Razorpay retry, so only verification failures return errors.
     */
    public static function handleWebhook(int $shopId, string $rawBody, ?string $signature): array
    {
        $settings = ShopPaymentSetting::where('parent_id', $shopId)->first();
        $secret = $settings ? (string) $settings->razorpay_webhook_secret : '';
        if ($secret === '') {
            return [404, ['success' => false, 'message' => 'Webhook not configured.']];
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);
        if (empty($signature) || !hash_equals($expected, (string) $signature)) {
            Log::warning('Razorpay webhook signature mismatch', ['shop' => $shopId]);

            return [400, ['success' => false, 'message' => 'Invalid signature.']];
        }

        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            return [400, ['success' => false, 'message' => 'Invalid payload.']];
        }
        if (($event['event'] ?? null) !== 'payment_link.paid') {
            return [200, ['success' => true, 'status' => 'ignored']];
        }

        $linkEntity = $event['payload']['payment_link']['entity'] ?? [];
        $paymentEntity = $event['payload']['payment']['entity'] ?? [];
        $linkId = (string) ($linkEntity['id'] ?? '');
        $paymentId = (string) ($paymentEntity['id'] ?? '');
        if ($linkId === '' || $paymentId === '') {
            return [400, ['success' => false, 'message' => 'Missing payment link or payment.']];
        }

        $link = InvoicePaymentLink::where('parent_id', $shopId)
            ->where('provider', self::PROVIDER)
            ->where('provider_link_id', $linkId)
            ->first();
        if (!$link) {
            // Signed by this shop's account but not created by DarziDesk: acknowledge and ignore.
            return [200, ['success' => true, 'status' => 'unknown_link']];
        }

        $expectedPaise = (int) round((float) $link->amount * 100);
        $paidPaise = (int) ($paymentEntity['amount'] ?? -1);
        $currencyOk = strtoupper((string) ($paymentEntity['currency'] ?? '')) === self::CURRENCY
            && strtoupper((string) ($linkEntity['currency'] ?? self::CURRENCY)) === self::CURRENCY;
        $notesInvoice = $linkEntity['notes']['invoice_id'] ?? null;
        $statusOk = in_array(strtolower((string) ($paymentEntity['status'] ?? 'captured')), ['captured'], true);
        if ($paidPaise !== $expectedPaise
            || (isset($linkEntity['amount']) && (int) $linkEntity['amount'] !== $expectedPaise)
            || !$currencyOk
            || !$statusOk
            || ($notesInvoice !== null && (string) $notesInvoice !== (string) $link->invoice_id)) {
            Log::warning('Razorpay webhook amount/currency mismatch', [
                'shop' => $shopId, 'link' => $linkId, 'payment' => $paymentId,
                'expected' => $expectedPaise, 'paid' => $paidPaise,
            ]);

            return [422, ['success' => false, 'message' => 'Payment does not match the payment link.']];
        }

        $recorded = DB::transaction(function () use ($link, $paymentId, $paidPaise, $linkId) {
            $locked = InvoicePaymentLink::where('id', $link->id)->lockForUpdate()->first();
            $invoice = Invoice::withoutGlobalScopes()->where('id', $locked->invoice_id)->where('parent_id', $locked->parent_id)->first();
            if (!$invoice) {
                return 'invoice_missing';
            }
            $duplicate = $locked->status === 'paid'
                || InvoicePayment::where('invoice_id', $invoice->id)->where('transaction_id', $paymentId)->exists();
            if ($duplicate) {
                return 'duplicate';
            }

            $amount = round($paidPaise / 100, 2);
            $payment = new InvoicePayment();
            $payment->invoice_id = $invoice->id;
            $payment->parent_id = $locked->parent_id;
            $payment->transaction_id = $paymentId;
            $payment->invoice_transactions_id = $linkId;
            $payment->payment_type = 'Razorpay';
            $payment->amount = $amount;
            $payment->payment_date = now()->toDateString();
            $payment->notes = 'Razorpay payment link ' . $linkId;
            $payment->payment_status = 'Success';
            $payment->save();

            $locked->status = 'paid';
            $locked->provider_payment_id = $paymentId;
            $locked->amount_paid = $amount;
            $locked->paid_at = now();
            $locked->save();

            static::refreshInvoiceStatus($invoice);

            return 'recorded';
        });

        return [200, ['success' => true, 'status' => $recorded]];
    }

    /** paid / partial_paid / unpaid from the amounts (same rules as the invoice controllers). */
    public static function refreshInvoiceStatus(Invoice $invoice): string
    {
        $invoice = Invoice::withoutGlobalScopes()->with(['items', 'payments'])->find($invoice->id);
        if ($invoice->getInvoiceDueAmount() <= 0) {
            $status = 'paid';
        } elseif ($invoice->getPaidAmount() <= 0) {
            $status = 'unpaid';
        } else {
            $status = 'partial_paid';
        }
        if ($invoice->status !== $status) {
            $invoice->status = $status;
            $invoice->save();
        }

        return $status;
    }
}
