<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Order;
use App\Models\User;
use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\URL;

/**
 * Customer-facing documents of a shop: invoice PDF, payment receipt PDF and the "order ready" slip,
 * plus the signed public links and WhatsApp share texts for them.
 *
 * Everything is built from the shop id stored on the record (never from the logged-in user), so the
 * same code serves the API, the signed public links (no login) and queued jobs / scheduled commands.
 */
class ShopDocuments
{
    /** Signed public PDF links stay valid this long. */
    public const LINK_TTL_DAYS = 7;

    /** Settings of a shop (cached per shop by settingsById()). */
    public static function settings(int $shopId): array
    {
        return settingsById($shopId);
    }

    /** Shop header block: name, address, phone, email, logo (data: URI or null) and currency symbol. */
    public static function shop(int $shopId): array
    {
        $settings = self::settings($shopId);
        $owner = User::find($shopId);

        $name = trim((string) ($settings['company_name'] ?? '')) ?: (string) ($owner->name ?? 'DarziDesk');
        $address = trim((string) ($settings['company_address'] ?? ''));
        if ($address === '' && $owner) {
            $address = trim(implode(', ', array_filter([$owner->address ?? null, $owner->city ?? null])));
        }

        return [
            'id' => $shopId,
            'name' => $name,
            'address' => $address,
            'phone' => trim((string) ($settings['company_phone'] ?? '')) ?: (string) ($owner->phone_number ?? ''),
            'email' => trim((string) ($settings['company_email'] ?? '')) ?: (string) ($owner->email ?? ''),
            'logo' => self::logoDataUri($owner, $settings),
            'currency_symbol' => $settings['CURRENCY_SYMBOL'] ?? '₹',
            'date_format' => $settings['company_date_format'] ?? 'M j, Y',
            'invoice_prefix' => $settings['invoice_number_prefix'] ?? '#INV-000',
            'order_prefix' => $settings['order_number_prefix'] ?? '#ODR-000',
            'footer_title' => $settings['invoice_footer_title'] ?? '',
            'footer_notes' => $settings['invoice_footer_notes'] ?? '',
        ];
    }

    /** Embeds the shop logo so DomPDF never has to fetch a remote file. */
    private static function logoDataUri(?User $owner, array $settings): ?string
    {
        $candidates = [];
        if ($owner && !empty($owner->shop_logo)) {
            $candidates[] = storage_path('app/public/' . ltrim($owner->shop_logo, '/'));
        }
        // "logo.png" is the platform default (white DarziDesk logo), not the shop's own: skip it.
        if (!empty($settings['company_logo']) && $settings['company_logo'] !== 'logo.png') {
            $candidates[] = storage_path('upload/logo/' . basename($settings['company_logo']));
        }

        foreach ($candidates as $path) {
            if (!is_file($path) || filesize($path) > 1024 * 1024) {
                continue;
            }
            $mime = @mime_content_type($path) ?: '';
            if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
                continue;
            }

            return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
        }

        return null;
    }

    public static function money(array $shop, $amount): string
    {
        return $shop['currency_symbol'] . number_format((float) $amount, 2);
    }

    public static function date(array $shop, $date): string
    {
        if (empty($date)) {
            return '-';
        }
        $time = strtotime((string) $date);

        return $time ? date($shop['date_format'], $time) : (string) $date;
    }

    public static function trackingUrl(?Order $order): ?string
    {
        return $order ? route('order.public.track', $order->ensureTrackingToken()) : null;
    }

    /** First order billed on the invoice (for the tracking link). */
    public static function invoiceOrder(Invoice $invoice): ?Order
    {
        return Order::where('invoice', $invoice->id)->where('parent_id', $invoice->parent_id)->orderBy('id')->first();
    }

    /** Line items of an invoice with numeric and formatted amounts. */
    private static function invoiceLines(Invoice $invoice, array $shop): array
    {
        $invoice->loadMissing(['items.clothTypes']);

        return $invoice->items->map(function ($item) use ($shop) {
            $line = (float) $item->amount * (float) $item->quantity;
            $rate = !empty($item->tax) ? (float) getTaxRate($item->tax) : 0.0;

            return [
                'description' => $item->clothTypes->title ?? ($item->note ?: 'Tailoring Service'),
                'quantity' => (float) $item->quantity,
                'rate' => self::money($shop, $item->amount),
                'tax' => $rate > 0 ? rtrim(rtrim(number_format($rate, 2), '0'), '.') . '%' : '-',
                'total' => self::money($shop, $line + $line * $rate / 100),
            ];
        })->all();
    }

    private static function render(string $view, array $data, string $paper = 'a4')
    {
        $pdf = Pdf::loadView($view, $data);
        $pdf->setPaper($paper, 'portrait');
        $pdf->setOption('defaultFont', 'DejaVu Sans');
        // Embed only the glyphs used: keeps the file small enough to share over WhatsApp.
        $pdf->setOption('isFontSubsettingEnabled', true);

        return $pdf;
    }

    /** @return \Barryvdh\DomPDF\PDF */
    public static function invoicePdf(Invoice $invoice)
    {
        $shop = self::shop((int) $invoice->parent_id);
        $invoice->loadMissing(['customers', 'items', 'payments']);
        $order = self::invoiceOrder($invoice);
        $trackingUrl = self::trackingUrl($order);

        return self::render('pdf.documents.invoice', [
            'shop' => $shop,
            'invoice' => $invoice,
            'number' => $shop['invoice_prefix'] . $invoice->invoice_id,
            'customer' => $invoice->customers,
            'lines' => self::invoiceLines($invoice, $shop),
            'summary' => [
                'sub_total' => self::money($shop, $invoice->getInvoiceSubTotalAmount()),
                'tax' => self::money($shop, $invoice->getInvoiceTotalTax()),
                'total' => self::money($shop, $invoice->getTotal()),
                'paid' => self::money($shop, $invoice->getPaidAmount()),
                'due' => self::money($shop, $invoice->getDue()),
            ],
            'payments' => $invoice->payments->map(function ($p) use ($shop) {
                return [
                    'date' => self::date($shop, $p->payment_date),
                    'type' => ucfirst((string) $p->payment_type),
                    'amount' => self::money($shop, $p->amount),
                    'status' => (string) $p->payment_status,
                ];
            })->all(),
            'status' => Invoice::$status[$invoice->status] ?? ucfirst((string) $invoice->status),
            'trackingUrl' => $trackingUrl,
            'qr' => $trackingUrl ? Qr::dataUri($trackingUrl, 120) : null,
        ]);
    }

    /** @return \Barryvdh\DomPDF\PDF */
    public static function receiptPdf(Invoice $invoice, InvoicePayment $payment)
    {
        $shop = self::shop((int) $invoice->parent_id);
        $invoice->loadMissing(['customers', 'items', 'payments']);
        $order = self::invoiceOrder($invoice);
        $trackingUrl = self::trackingUrl($order);

        return self::render('pdf.documents.receipt', [
            'shop' => $shop,
            'invoice' => $invoice,
            'number' => $shop['invoice_prefix'] . $invoice->invoice_id,
            'receiptNumber' => 'RCPT-' . $invoice->invoice_id . '-' . $payment->id,
            'customer' => $invoice->customers,
            'payment' => [
                'date' => self::date($shop, $payment->payment_date),
                'type' => ucfirst((string) $payment->payment_type),
                'amount' => self::money($shop, $payment->amount),
                'reference' => (string) ($payment->transaction_id ?: ''),
                'notes' => (string) ($payment->notes ?? ''),
                'status' => (string) ($payment->payment_status ?? ''),
            ],
            'summary' => [
                'total' => self::money($shop, $invoice->getTotal()),
                'paid' => self::money($shop, $invoice->getPaidAmount()),
                'due' => self::money($shop, $invoice->getDue()),
            ],
            'trackingUrl' => $trackingUrl,
            'qr' => $trackingUrl ? Qr::dataUri($trackingUrl, 110) : null,
        ], 'a5');
    }

    /** @return \Barryvdh\DomPDF\PDF */
    public static function readySlipPdf(Order $order)
    {
        $shop = self::shop((int) $order->parent_id);
        $order->loadMissing(['customers', 'clothTypes']);
        $trackingUrl = self::trackingUrl($order);

        $invoice = !empty($order->invoice)
            ? Invoice::withoutGlobalScopes()->with(['items', 'payments'])->where('parent_id', $order->parent_id)->find($order->invoice)
            : null;

        return self::render('pdf.documents.ready_slip', [
            'shop' => $shop,
            'order' => $order,
            'number' => $shop['order_prefix'] . $order->order_id,
            'customer' => $order->customers,
            'garment' => $order->clothTypes->title ?? 'Garment',
            'deadline' => self::date($shop, $order->deadline_date),
            'orderDate' => self::date($shop, $order->order_date),
            'summary' => $invoice ? [
                'invoice' => $shop['invoice_prefix'] . $invoice->invoice_id,
                'total' => self::money($shop, $invoice->getTotal()),
                'paid' => self::money($shop, $invoice->getPaidAmount()),
                'due' => self::money($shop, $invoice->getDue()),
            ] : null,
            'trackingUrl' => $trackingUrl,
            'qr' => $trackingUrl ? Qr::dataUri($trackingUrl, 130) : null,
        ], 'a5');
    }

    public static function invoiceFilename(Invoice $invoice): string
    {
        return 'Invoice-' . $invoice->invoice_id . '.pdf';
    }

    public static function receiptFilename(Invoice $invoice, InvoicePayment $payment): string
    {
        return 'Receipt-' . $invoice->invoice_id . '-' . $payment->id . '.pdf';
    }

    public static function readySlipFilename(Order $order): string
    {
        return 'Order-Ready-' . $order->order_id . '.pdf';
    }

    // ---- Signed public links (open from WhatsApp without logging in) ----

    public static function signedInvoiceUrl(Invoice $invoice): string
    {
        return URL::temporarySignedRoute('documents.public.invoice', now()->addDays(self::LINK_TTL_DAYS), ['id' => $invoice->id]);
    }

    public static function signedReceiptUrl(Invoice $invoice, InvoicePayment $payment): string
    {
        return URL::temporarySignedRoute('documents.public.receipt', now()->addDays(self::LINK_TTL_DAYS), [
            'id' => $invoice->id,
            'paymentId' => $payment->id,
        ]);
    }

    public static function signedReadySlipUrl(Order $order): string
    {
        return URL::temporarySignedRoute('documents.public.ready-slip', now()->addDays(self::LINK_TTL_DAYS), ['id' => $order->id]);
    }

    // ---- Phone numbers / WhatsApp ----

    /**
     * Digits-only international number for wa.me / WhatsApp APIs. Indian numbers become 91XXXXXXXXXX:
     * "98765 43210", "098765 43210", "+91 98765-43210", "0091 9876543210" -> "919876543210".
     * Other numbers with a country code (11-15 digits) are kept as digits. Returns null when unusable.
     */
    public static function normalizePhone($phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        if (strlen($digits) === 10) {
            return preg_match('/^[6-9]/', $digits) ? '91' . $digits : null;
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return $digits;
        }

        return (strlen($digits) >= 11 && strlen($digits) <= 15) ? $digits : null;
    }

    public static function waLink($phone, string $text): ?string
    {
        $normalized = self::normalizePhone($phone);

        return $normalized ? 'https://wa.me/' . $normalized . '?text=' . rawurlencode($text) : null;
    }
}
