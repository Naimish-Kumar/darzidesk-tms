<?php

namespace App\Services;

use App\Models\ClothType;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Indian GST helper.
 *
 * - GSTIN validation (format + mod-36 checksum) and state code derivation.
 * - Splits the tax an invoice already charges (the shop's Tax rates on each line, exactly as
 *   Invoice::getInvoiceTotalTax() computes it) into CGST + SGST (intra-state supply) or IGST
 *   (inter-state supply). Totals are never changed: GST only describes how the tax is split.
 * - Snapshots the split on the invoice (supplier/customer GSTIN, place of supply, taxable value,
 *   CGST/SGST/IGST) and the HSN/SAC + rate on each line, so historical invoices don't change when
 *   the shop later edits its state, GSTIN, tax rates or HSN codes.
 *
 * Shops without a GSTIN are "not registered": nothing is snapshotted and invoices render exactly
 * as before.
 */
class GstCalculator
{
    /** GST state codes as used by the GST portal ("29-Karnataka"). */
    public const STATES = [
        '01' => 'Jammu & Kashmir',
        '02' => 'Himachal Pradesh',
        '03' => 'Punjab',
        '04' => 'Chandigarh',
        '05' => 'Uttarakhand',
        '06' => 'Haryana',
        '07' => 'Delhi',
        '08' => 'Rajasthan',
        '09' => 'Uttar Pradesh',
        '10' => 'Bihar',
        '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh',
        '13' => 'Nagaland',
        '14' => 'Manipur',
        '15' => 'Mizoram',
        '16' => 'Tripura',
        '17' => 'Meghalaya',
        '18' => 'Assam',
        '19' => 'West Bengal',
        '20' => 'Jharkhand',
        '21' => 'Odisha',
        '22' => 'Chhattisgarh',
        '23' => 'Madhya Pradesh',
        '24' => 'Gujarat',
        '26' => 'Dadra & Nagar Haveli & Daman & Diu',
        '27' => 'Maharashtra',
        '29' => 'Karnataka',
        '30' => 'Goa',
        '31' => 'Lakshadweep',
        '32' => 'Kerala',
        '33' => 'Tamil Nadu',
        '34' => 'Puducherry',
        '35' => 'Andaman & Nicobar Islands',
        '36' => 'Telangana',
        '37' => 'Andhra Pradesh',
        '38' => 'Ladakh',
        '97' => 'Other Territory',
    ];

    private const GSTIN_CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** Default SAC for tailoring services (9988: manufacturing services on inputs owned by others). */
    public const DEFAULT_SAC = '998821';

    // ------------------------------------------------------------------ GSTIN

    public static function normalizeGstin(?string $gstin): ?string
    {
        $gstin = strtoupper(preg_replace('/\s+/', '', (string) $gstin));

        return $gstin === '' ? null : $gstin;
    }

    /** 15 chars: 2-digit state, 10-char PAN, entity number, 'Z', checksum. */
    public static function isValidGstinFormat(?string $gstin): bool
    {
        $gstin = static::normalizeGstin($gstin);

        return $gstin !== null
            && (bool) preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin)
            && isset(self::STATES[substr($gstin, 0, 2)]);
    }

    /** Format and checksum. */
    public static function isValidGstin(?string $gstin): bool
    {
        $gstin = static::normalizeGstin($gstin);
        if (!static::isValidGstinFormat($gstin)) {
            return false;
        }

        return static::checksumChar(substr($gstin, 0, 14)) === $gstin[14];
    }

    /** Mod-36 checksum character for the first 14 characters of a GSTIN. */
    public static function checksumChar(string $first14): string
    {
        $sum = 0;
        for ($i = 0; $i < 14; $i++) {
            $value = strpos(self::GSTIN_CHARS, $first14[$i]);
            $product = $value * (($i % 2) ? 2 : 1);
            $sum += intdiv($product, 36) + ($product % 36);
        }

        return self::GSTIN_CHARS[(36 - ($sum % 36)) % 36];
    }

    public static function stateFromGstin(?string $gstin): ?string
    {
        $gstin = static::normalizeGstin($gstin);
        if ($gstin === null || strlen($gstin) < 2) {
            return null;
        }
        $code = substr($gstin, 0, 2);

        return isset(self::STATES[$code]) ? $code : null;
    }

    public static function normalizeStateCode($code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }
        $code = str_pad((string) (int) preg_replace('/\D/', '', (string) $code), 2, '0', STR_PAD_LEFT);

        return isset(self::STATES[$code]) ? $code : null;
    }

    public static function stateName(?string $code): ?string
    {
        return $code !== null ? (self::STATES[$code] ?? null) : null;
    }

    /** "29-Karnataka" (the GST portal's Place Of Supply format). */
    public static function stateLabel(?string $code): ?string
    {
        $name = static::stateName($code);

        return $name ? $code . '-' . $name : null;
    }

    /** Laravel validation closure for an optional GSTIN field. */
    public static function gstinRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if ($value !== null && $value !== '' && !static::isValidGstin((string) $value)) {
                $fail(__('The :attribute is not a valid GSTIN (check the format and the last check digit).', ['attribute' => str_replace('_', ' ', $attribute)]));
            }
        };
    }

    // ------------------------------------------------------------------ split

    /**
     * Place of supply for a sale of services/goods delivered at the shop:
     * the customer's registered state (from GSTIN), else the customer's state, else the shop's state.
     */
    public static function placeOfSupply(?string $shopState, ?string $customerGstin, ?string $customerState): ?string
    {
        return static::stateFromGstin($customerGstin)
            ?? static::normalizeStateCode($customerState)
            ?? static::normalizeStateCode($shopState);
    }

    public static function isInterState(?string $shopState, ?string $placeOfSupply): bool
    {
        return $shopState !== null && $placeOfSupply !== null && $shopState !== $placeOfSupply;
    }

    /**
     * Split a tax amount: IGST for inter-state, otherwise half CGST and half SGST
     * (SGST takes the rounding remainder so CGST + SGST == the rounded tax).
     *
     * @return array{cgst: float, sgst: float, igst: float}
     */
    public static function split(float $tax, bool $interState): array
    {
        $tax = round($tax, 2);
        if ($interState) {
            return ['cgst' => 0.0, 'sgst' => 0.0, 'igst' => $tax];
        }
        $cgst = round($tax / 2, 2);

        return ['cgst' => $cgst, 'sgst' => round($tax - $cgst, 2), 'igst' => 0.0];
    }

    // ------------------------------------------------------------------ shop / customer

    /** @return array{gstin: ?string, state_code: ?string} */
    public static function shopProfile(int $shopId): array
    {
        $row = DB::table('users')->where('id', $shopId)->first(['gstin', 'state_code']);
        $gstin = $row ? static::normalizeGstin($row->gstin) : null;

        return [
            'gstin' => $gstin,
            'state_code' => static::stateFromGstin($gstin) ?? ($row ? static::normalizeStateCode($row->state_code) : null),
        ];
    }

    public static function isRegistered(int $shopId): bool
    {
        return static::shopProfile($shopId)['gstin'] !== null;
    }

    /** @return array{gstin: ?string, state_code: ?string} */
    public static function customerProfile(?int $customerUserId, int $shopId): array
    {
        if (empty($customerUserId)) {
            return ['gstin' => null, 'state_code' => null];
        }
        $row = DB::table('customers')
            ->where('user_id', $customerUserId)
            ->where('parent_id', $shopId)
            ->orderByDesc('id')
            ->first(['gstin', 'state_code']);

        $gstin = $row ? static::normalizeGstin($row->gstin) : null;

        return [
            'gstin' => $gstin,
            'state_code' => static::stateFromGstin($gstin) ?? ($row ? static::normalizeStateCode($row->state_code) : null),
        ];
    }

    // ------------------------------------------------------------------ invoices

    /** Total tax rate (%) of a line, as Invoice::getInvoiceTotalTax() applies it. */
    public static function lineRate(InvoiceItem $item): float
    {
        if ($item->gst_rate !== null) {
            return (float) $item->gst_rate;
        }

        return !empty($item->tax) ? (float) getTaxRate($item->tax) : 0.0;
    }

    /** HSN/SAC of a line: its snapshot, else its cloth type's, else null. */
    public static function lineHsn(InvoiceItem $item): ?string
    {
        if (!empty($item->hsn_sac)) {
            return $item->hsn_sac;
        }
        if (!empty($item->cloth_type_id)) {
            $hsn = ClothType::withoutGlobalScopes()->where('id', $item->cloth_type_id)->value('hsn_sac');
            if (!empty($hsn)) {
                return $hsn;
            }
        }

        return null;
    }

    /** Fill the HSN/SAC + rate snapshot of a line being saved (only for GST-registered shops). */
    public static function fillItemSnapshot(InvoiceItem $item): void
    {
        $shopId = (int) $item->parent_id;
        if ($shopId <= 0 || !static::isRegistered($shopId)) {
            return;
        }
        if (empty($item->hsn_sac)) {
            $item->hsn_sac = static::lineHsn($item);
        }
        if ($item->isDirty('tax') || $item->gst_rate === null) {
            $item->gst_rate = !empty($item->tax) ? round((float) getTaxRate($item->tax), 2) : 0;
        }
    }

    /**
     * Compute (and persist) the GST snapshot of an invoice. No-op for shops without a GSTIN.
     * Never throws: a GST problem must not block a sale.
     */
    public static function applyToInvoice($invoice): ?Invoice
    {
        try {
            if (!$invoice instanceof Invoice) {
                $invoice = Invoice::withoutGlobalScopes()->find($invoice);
            }
            if (!$invoice) {
                return null;
            }
            $shopId = (int) $invoice->parent_id;
            $shop = static::shopProfile($shopId);
            if ($shop['gstin'] === null) {
                return $invoice;
            }

            $customer = static::customerProfile((int) $invoice->customer_id, $shopId);
            $pos = static::placeOfSupply($shop['state_code'], $customer['gstin'], $customer['state_code']);
            $inter = static::isInterState($shop['state_code'], $pos);

            $items = InvoiceItem::where('invoice_id', $invoice->id)->get();
            $taxable = 0.0;
            $byRate = [];
            foreach ($items as $item) {
                if ($item->gst_rate === null || ($item->hsn_sac === null && !empty($item->cloth_type_id))) {
                    // Line saved before the shop registered: snapshot it now.
                    static::fillItemSnapshot($item);
                    if ($item->isDirty()) {
                        $item->saveQuietly();
                    }
                }
                $line = (float) $item->amount * (float) $item->quantity;
                $rate = static::lineRate($item);
                $taxable += $line;
                $key = number_format($rate, 2, '.', '');
                $byRate[$key] = ($byRate[$key] ?? 0) + $line * $rate / 100;
            }

            $totals = ['cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0];
            foreach ($byRate as $tax) {
                foreach (static::split($tax, $inter) as $k => $v) {
                    $totals[$k] += $v;
                }
            }

            $invoice->supplier_gstin = $shop['gstin'];
            $invoice->customer_gstin = $customer['gstin'];
            $invoice->place_of_supply = $pos;
            $invoice->taxable_value = round($taxable, 2);
            $invoice->cgst = round($totals['cgst'], 2);
            $invoice->sgst = round($totals['sgst'], 2);
            $invoice->igst = round($totals['igst'], 2);
            if ($invoice->isDirty()) {
                $invoice->saveQuietly();
            }

            return $invoice;
        } catch (\Throwable $e) {
            Log::warning('GST snapshot failed: ' . $e->getMessage(), ['invoice' => is_object($invoice) ? $invoice->id : $invoice]);

            return $invoice instanceof Invoice ? $invoice : null;
        }
    }

    /** True when the invoice carries a GST snapshot (i.e. it is a GST "Tax Invoice"). */
    public static function isTaxInvoice(Invoice $invoice): bool
    {
        return !empty($invoice->supplier_gstin);
    }

    /**
     * Everything a compliant invoice view / PDF / API needs. Uses the snapshot only, so a
     * historical invoice renders the same forever. Returns ['registered' => false, ...] for
     * non-GST invoices.
     */
    public static function summary(Invoice $invoice): array
    {
        $registered = static::isTaxInvoice($invoice);
        $supplierState = static::stateFromGstin($invoice->supplier_gstin);
        $pos = $invoice->place_of_supply;
        $inter = $registered && static::isInterState($supplierState, $pos);

        $items = $invoice->relationLoaded('items') ? $invoice->items : $invoice->items()->get();
        $lines = [];
        $rateSummary = [];
        foreach ($items as $item) {
            $taxableLine = round((float) $item->amount * (float) $item->quantity, 2);
            $rate = $registered ? static::lineRate($item) : (!empty($item->tax) ? (float) getTaxRate($item->tax) : 0.0);
            $taxLine = $taxableLine * $rate / 100;
            $split = static::split($taxLine, $inter);
            $description = optional($item->clothTypes)->title ?: ($item->note ?: 'Tailoring Service');
            $lines[] = [
                'id' => $item->id,
                'description' => $description,
                'hsn_sac' => $registered ? ($item->hsn_sac ?: static::lineHsn($item)) : null,
                'quantity' => (float) $item->quantity,
                'unit_price' => round((float) $item->amount, 2),
                'taxable_value' => $taxableLine,
                'rate' => round($rate, 2),
                'cgst' => $split['cgst'],
                'sgst' => $split['sgst'],
                'igst' => $split['igst'],
                'tax' => round($taxLine, 2),
                'total' => round($taxableLine + $taxLine, 2),
            ];
            $key = number_format($rate, 2, '.', '');
            $rateSummary[$key] = $rateSummary[$key] ?? ['rate' => round($rate, 2), 'taxable_value' => 0.0, 'tax' => 0.0];
            $rateSummary[$key]['taxable_value'] += $taxableLine;
            $rateSummary[$key]['tax'] += $taxLine;
        }
        foreach ($rateSummary as $key => $row) {
            $split = static::split($row['tax'], $inter);
            $rateSummary[$key] = [
                'rate' => $row['rate'],
                'taxable_value' => round($row['taxable_value'], 2),
                'cgst_rate' => $inter ? 0 : round($row['rate'] / 2, 2),
                'sgst_rate' => $inter ? 0 : round($row['rate'] / 2, 2),
                'igst_rate' => $inter ? $row['rate'] : 0,
            ] + $split;
        }

        $taxable = $registered && $invoice->taxable_value !== null
            ? (float) $invoice->taxable_value
            : round(array_sum(array_column($lines, 'taxable_value')), 2);
        $cgst = $registered ? (float) $invoice->cgst : 0.0;
        $sgst = $registered ? (float) $invoice->sgst : 0.0;
        $igst = $registered ? (float) $invoice->igst : 0.0;
        $total = round((float) $invoice->getInvoiceTotalAmount(), 2);

        return [
            'registered' => $registered,
            'document_title' => $registered ? 'Tax Invoice' : 'Invoice',
            'supplier_gstin' => $registered ? $invoice->supplier_gstin : null,
            'supplier_state_code' => $supplierState,
            'supplier_state' => static::stateName($supplierState),
            'customer_gstin' => $registered ? $invoice->customer_gstin : null,
            'place_of_supply' => $registered ? $pos : null,
            'place_of_supply_label' => $registered ? static::stateLabel($pos) : null,
            'supply_type' => $registered ? ($inter ? 'inter_state' : 'intra_state') : null,
            'reverse_charge' => 'N',
            'lines' => $lines,
            'rate_summary' => array_values($rateSummary),
            'taxable_value' => round($taxable, 2),
            'cgst' => round($cgst, 2),
            'sgst' => round($sgst, 2),
            'igst' => round($igst, 2),
            'total_tax' => $registered ? round($cgst + $sgst + $igst, 2) : round((float) $invoice->getInvoiceTotalTax(), 2),
            'total' => $total,
            'amount_in_words' => \App\Support\AmountInWords::inr($total),
        ];
    }
}
