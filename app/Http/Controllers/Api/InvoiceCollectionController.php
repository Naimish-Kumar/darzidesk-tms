<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PaginatesResponses;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoicePaymentLink;
use App\Models\ShopPaymentSetting;
use App\Models\User;
use App\Services\GstCalculator;
use App\Services\Gstr1Exporter;
use App\Services\InvoicePaymentLinks;
use App\Services\UpiPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Wave 2B: UPI collect, Razorpay payment links (shop's own account), payment & GST settings
 * and the GSTR-1 export.
 */
class InvoiceCollectionController extends Controller
{
    use PaginatesResponses;

    private function shopInvoice($id): ?Invoice
    {
        return Invoice::with(['items', 'payments', 'customers'])
            ->where('id', $id)
            ->where('parent_id', parentId())
            ->first();
    }

    private function notFound()
    {
        return response()->json(['success' => false, 'message' => 'Invoice not found'], 404);
    }

    // ------------------------------------------------------------------ UPI

    /** GET /api/invoices/{id}/upi */
    public function upi($id)
    {
        $invoice = $this->shopInvoice($id);
        if (!$invoice) {
            return $this->notFound();
        }

        $settings = ShopPaymentSetting::forShop((int) $invoice->parent_id);
        if (!$settings->hasUpi()) {
            return response()->json([
                'success' => false,
                'code' => 'upi_not_configured',
                'message' => __('Add your shop UPI ID in payment settings first.'),
            ], 422);
        }

        $upi = UpiPayment::forInvoice($invoice);
        if (!$upi) {
            return response()->json(['success' => false, 'code' => 'nothing_due', 'message' => __('This invoice has no amount due.')], 422);
        }

        $symbol = $this->currencySymbol();
        $data = [
            'upi_uri' => $upi['upi_uri'],
            'qr_svg_data_uri' => $upi['qr_svg_data_uri'],
            'amount_due' => $symbol . number_format($upi['amount_due'], 2),
            'amount_due_value' => $this->moneyValue($upi['amount_due']),
            'upi_id' => $upi['upi_id'],
            'payee_name' => $upi['payee_name'],
            'reference' => $upi['reference'],
            'invoice_number' => (int) $invoice->invoice_id,
        ];

        return response()->json(array_merge(['success' => true, 'data' => $data], $data, ['currency_symbol' => $symbol]));
    }

    // ------------------------------------------------------------------ Razorpay payment links

    /** POST /api/invoices/{id}/payment-link  {callback_url?, notify?, force_new?} */
    public function createPaymentLink(Request $request, $id)
    {
        $request->validate([
            'callback_url' => 'nullable|url|starts_with:https://|max:500',
            'notify' => 'nullable|boolean',
            'force_new' => 'nullable|boolean',
        ]);

        $invoice = $this->shopInvoice($id);
        if (!$invoice) {
            return $this->notFound();
        }

        [$status, $payload] = InvoicePaymentLinks::create($invoice, [
            'callback_url' => $request->input('callback_url'),
            'notify' => $request->boolean('notify'),
            'force_new' => $request->boolean('force_new'),
        ]);

        return response()->json($payload, $status);
    }

    /** GET /api/invoices/{id}/payment-links */
    public function paymentLinks($id)
    {
        $invoice = $this->shopInvoice($id);
        if (!$invoice) {
            return $this->notFound();
        }
        $symbol = $this->currencySymbol();
        $links = InvoicePaymentLink::where('invoice_id', $invoice->id)
            ->where('parent_id', $invoice->parent_id)
            ->orderByDesc('id')
            ->get()
            ->map(fn ($l) => [
                'id' => $l->id,
                'short_url' => $l->short_url,
                'status' => $l->status,
                'amount' => $symbol . number_format((float) $l->amount, 2),
                'amount_value' => $this->moneyValue($l->amount),
                'amount_paid_value' => $l->amount_paid !== null ? $this->moneyValue($l->amount_paid) : null,
                'paid_at' => optional($l->paid_at)->toIso8601String(),
                'created_at' => optional($l->created_at)->toIso8601String(),
            ]);

        return response()->json(['success' => true, 'data' => $links, 'currency_symbol' => $symbol]);
    }

    // ------------------------------------------------------------------ settings

    private function paymentSettingsPayload(int $shopId): array
    {
        $s = ShopPaymentSetting::forShop($shopId);

        return [
            'upi_id' => $s->upi_id,
            'upi_payee_name' => $s->upi_payee_name,
            'upi_payee_name_effective' => UpiPayment::payeeName($shopId, $s),
            'upi_configured' => $s->hasUpi(),
            'razorpay_key_id' => $s->razorpay_key_id,
            'razorpay_key_secret' => ShopPaymentSetting::mask($s->razorpay_key_secret),
            'razorpay_key_secret_set' => !empty($s->razorpay_key_secret),
            'razorpay_webhook_secret' => ShopPaymentSetting::mask($s->razorpay_webhook_secret),
            'razorpay_webhook_secret_set' => !empty($s->razorpay_webhook_secret),
            'razorpay_configured' => $s->hasRazorpay(),
            'razorpay_webhook_url' => url('/api/webhooks/razorpay/' . $shopId),
            'razorpay_webhook_events' => ['payment_link.paid'],
        ];
    }

    /** GET /api/settings/payments */
    public function paymentSettings()
    {
        $data = $this->paymentSettingsPayload((int) parentId());

        return response()->json(['success' => true, 'data' => $data]);
    }

    /** POST /api/settings/payments */
    public function updatePaymentSettings(Request $request)
    {
        $request->validate([
            'upi_id' => ['nullable', 'string', 'max:100', function ($attr, $value, $fail) {
                if ($value !== null && $value !== '' && !UpiPayment::isValidVpa($value)) {
                    $fail(__('Enter a valid UPI ID, e.g. shopname@okhdfcbank.'));
                }
            }],
            'upi_payee_name' => 'nullable|string|max:100',
            'razorpay_key_id' => ['nullable', 'string', 'max:100', 'regex:/^rzp_(test|live)_[A-Za-z0-9]+$/'],
            'razorpay_key_secret' => 'nullable|string|min:8|max:100',
            'razorpay_webhook_secret' => 'nullable|string|min:8|max:200',
            'clear_razorpay' => 'nullable|boolean',
        ], [
            'razorpay_key_id.regex' => __('The Razorpay Key ID starts with rzp_live_ or rzp_test_.'),
        ]);

        $shopId = (int) parentId();
        $settings = ShopPaymentSetting::forShop($shopId);
        $settings->parent_id = $shopId;

        if ($request->exists('upi_id')) {
            $settings->upi_id = $request->filled('upi_id') ? trim((string) $request->upi_id) : null;
        }
        if ($request->exists('upi_payee_name')) {
            $settings->upi_payee_name = $request->filled('upi_payee_name') ? trim((string) $request->upi_payee_name) : null;
        }

        if ($request->boolean('clear_razorpay')) {
            $settings->razorpay_key_id = null;
            $settings->razorpay_key_secret = null;
            $settings->razorpay_webhook_secret = null;
        } else {
            if ($request->filled('razorpay_key_id')) {
                $settings->razorpay_key_id = trim((string) $request->razorpay_key_id);
            }
            // Secrets: only overwritten when a new value is sent (the app shows them masked).
            if ($request->filled('razorpay_key_secret')) {
                $settings->razorpay_key_secret = trim((string) $request->razorpay_key_secret);
            }
            if ($request->filled('razorpay_webhook_secret')) {
                $settings->razorpay_webhook_secret = trim((string) $request->razorpay_webhook_secret);
            }
        }
        $settings->save();

        return response()->json([
            'success' => true,
            'message' => __('Payment settings updated successfully'),
            'data' => $this->paymentSettingsPayload($shopId),
        ]);
    }

    private function gstSettingsPayload(int $shopId): array
    {
        $profile = GstCalculator::shopProfile($shopId);
        $states = [];
        foreach (GstCalculator::STATES as $code => $name) {
            $states[] = ['code' => (string) $code, 'name' => $name, 'label' => $code . '-' . $name];
        }

        return [
            'gstin' => $profile['gstin'],
            'state_code' => $profile['state_code'],
            'state_name' => GstCalculator::stateName($profile['state_code']),
            'registered' => $profile['gstin'] !== null,
            'states' => $states,
        ];
    }

    /** GET /api/settings/gst */
    public function gstSettings()
    {
        return response()->json(['success' => true, 'data' => $this->gstSettingsPayload((int) parentId())]);
    }

    /** POST /api/settings/gst {gstin?: string|null, state_code?: "29"} */
    public function updateGstSettings(Request $request)
    {
        $request->validate([
            'gstin' => ['nullable', 'string', 'max:20', GstCalculator::gstinRule()],
            'state_code' => ['nullable', 'string', 'max:2', function ($attr, $value, $fail) {
                if ($value !== null && $value !== '' && GstCalculator::normalizeStateCode($value) === null) {
                    $fail(__('Unknown GST state code.'));
                }
            }],
        ]);

        $shop = User::find((int) parentId());
        if ($request->exists('gstin')) {
            $shop->gstin = GstCalculator::normalizeGstin($request->input('gstin'));
        }
        if ($request->exists('state_code')) {
            $shop->state_code = GstCalculator::normalizeStateCode($request->input('state_code'));
        }
        // A GSTIN fixes the state: keep state_code consistent with it.
        if (!empty($shop->gstin)) {
            $shop->state_code = GstCalculator::stateFromGstin($shop->gstin);
        }
        $shop->save();

        return response()->json([
            'success' => true,
            'message' => __('GST settings updated successfully'),
            'data' => $this->gstSettingsPayload((int) $shop->id),
        ]);
    }

    // ------------------------------------------------------------------ GSTR-1

    /** GET /api/reports/gstr1?month=YYYY-MM&section=b2b|b2cl|b2cs|hsn&format=csv|json */
    public function gstr1(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'month' => 'required|string',
            'section' => 'nullable|in:' . implode(',', Gstr1Exporter::SECTIONS),
            'format' => 'nullable|in:csv,json',
        ]);
        if ($validator->fails() || !Gstr1Exporter::isValidMonth($request->query('month'))) {
            return response()->json([
                'success' => false,
                'message' => __('Pass month=YYYY-MM, section=b2b|b2cl|b2cs|hsn and format=csv|json.'),
                'errors' => $validator->errors(),
            ], 422);
        }

        $month = (string) $request->query('month');
        $section = (string) ($request->query('section') ?: 'b2b');
        $exporter = new Gstr1Exporter((int) parentId(), $month, ltrim((string) invoicePrefix(), '#'));

        if (($request->query('format') ?: 'json') === 'csv') {
            return response($exporter->csv($section), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="gstr1_' . $section . '_' . $month . '.csv"',
            ]);
        }

        $data = $exporter->section($section);

        return response()->json([
            'success' => true,
            'month' => $month,
            'section' => $section,
            'registered' => GstCalculator::isRegistered((int) parentId()),
            'headers' => $data['headers'],
            'data' => $data['rows'],
        ]);
    }
}
