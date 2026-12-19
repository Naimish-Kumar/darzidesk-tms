<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\ShopPaymentSetting;
use App\Support\Qr;
use Illuminate\Support\Facades\DB;

/** UPI collect: "upi://pay" deep links + locally generated QR codes for an invoice's amount due. */
class UpiPayment
{
    /** name@handle, e.g. shop.name-1@okhdfcbank */
    public const VPA_REGEX = '/^[A-Za-z0-9][A-Za-z0-9._-]{1,255}@[A-Za-z][A-Za-z0-9.-]{1,63}$/';

    public static function isValidVpa(?string $vpa): bool
    {
        return $vpa !== null && (bool) preg_match(self::VPA_REGEX, trim($vpa));
    }

    /** Payee name shown in the UPI app: the configured name, else the shop's name. */
    public static function payeeName(int $shopId, ?ShopPaymentSetting $settings = null): string
    {
        $settings = $settings ?? ShopPaymentSetting::forShop($shopId);
        if (!empty($settings->upi_payee_name)) {
            return $settings->upi_payee_name;
        }
        $shop = DB::table('users')->where('id', $shopId)->first(['name', 'shop_name']);
        $name = $shop ? ($shop->shop_name ?: $shop->name) : null;

        return $name ?: 'DarziDesk';
    }

    /** Transaction reference (tr): stable per invoice, alphanumeric, <= 35 chars. */
    public static function reference(Invoice $invoice): string
    {
        return 'DD' . (int) $invoice->parent_id . 'INV' . (int) $invoice->id;
    }

    public static function uri(string $vpa, string $payee, float $amount, string $note, string $reference): string
    {
        // '@' in the VPA is left as is (several UPI apps don't decode %40 in pa).
        return 'upi://pay?pa=' . str_replace('%40', '@', rawurlencode(trim($vpa)))
            . '&pn=' . rawurlencode($payee)
            . '&am=' . number_format(round($amount, 2), 2, '.', '')
            . '&cu=INR'
            . '&tn=' . rawurlencode($note)
            . '&tr=' . rawurlencode($reference);
    }

    /**
     * UPI payload for an invoice's amount due, or null when the shop has no UPI id or nothing is due.
     *
     * @return array{upi_uri: string, qr_svg_data_uri: string, amount_due: float, upi_id: string, payee_name: string, reference: string}|null
     */
    public static function forInvoice(Invoice $invoice, int $qrSize = 220): ?array
    {
        $shopId = (int) $invoice->parent_id;
        $settings = ShopPaymentSetting::forShop($shopId);
        if (!$settings->hasUpi()) {
            return null;
        }
        $due = round((float) $invoice->getInvoiceDueAmount(), 2);
        if ($due <= 0) {
            return null;
        }
        $payee = static::payeeName($shopId, $settings);
        $reference = static::reference($invoice);
        $uri = static::uri($settings->upi_id, $payee, $due, 'Invoice #' . $invoice->invoice_id, $reference);

        return [
            'upi_uri' => $uri,
            'qr_svg_data_uri' => Qr::dataUri($uri, $qrSize),
            'amount_due' => $due,
            'upi_id' => $settings->upi_id,
            'payee_name' => $payee,
            'reference' => $reference,
        ];
    }
}
