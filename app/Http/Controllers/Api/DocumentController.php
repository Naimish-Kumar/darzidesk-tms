<?php

namespace App\Http\Controllers\Api;

use App\Helper\WhatsAppService;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Order;
use App\Services\ShopDocuments;
use App\Services\WhatsAppSender;
use App\Support\CommunicationSettings;

/**
 * Customer documents (invoice / payment receipt / order-ready slip PDFs) and WhatsApp share links.
 * Authenticated routes are shop-scoped; the public* actions sit behind the `signed` middleware
 * so a customer can open a PDF from WhatsApp without logging in.
 */
class DocumentController extends Controller
{
    private function shopInvoice($id): ?Invoice
    {
        return Invoice::withoutGlobalScopes()->where('id', $id)->where('parent_id', parentId())->first();
    }

    private function shopOrder($id): ?Order
    {
        return Order::where('id', $id)->where('parent_id', parentId())->first();
    }

    private function notFound(string $what)
    {
        return response()->json(['success' => false, 'message' => $what . ' not found'], 404);
    }

    /** ?download=1 forces a download; otherwise the PDF opens inline. */
    private function pdfResponse($pdf, string $filename)
    {
        return request()->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }

    // ---- Authenticated (shop) ----

    public function invoicePdf($id)
    {
        $invoice = $this->shopInvoice($id);
        if (!$invoice) {
            return $this->notFound('Invoice');
        }

        return $this->pdfResponse(ShopDocuments::invoicePdf($invoice), ShopDocuments::invoiceFilename($invoice));
    }

    public function receiptPdf($id, $paymentId)
    {
        $invoice = $this->shopInvoice($id);
        if (!$invoice) {
            return $this->notFound('Invoice');
        }
        $payment = InvoicePayment::where('id', $paymentId)->where('invoice_id', $invoice->id)->first();
        if (!$payment) {
            return $this->notFound('Payment');
        }

        return $this->pdfResponse(ShopDocuments::receiptPdf($invoice, $payment), ShopDocuments::receiptFilename($invoice, $payment));
    }

    public function readySlipPdf($id)
    {
        $order = $this->shopOrder($id);
        if (!$order) {
            return $this->notFound('Order');
        }

        return $this->pdfResponse(ShopDocuments::readySlipPdf($order), ShopDocuments::readySlipFilename($order));
    }

    /**
     * Prebuilt WhatsApp texts + wa.me links for the order, and signed public PDF links (7 days).
     */
    public function shareLinks($id)
    {
        $order = $this->shopOrder($id);
        if (!$order) {
            return $this->notFound('Order');
        }
        $order->loadMissing(['customers', 'clothTypes', 'productionStage']);

        $phone = (string) ($order->customers->phone_number ?? '');
        $normalized = ShopDocuments::normalizePhone($phone);
        $trackingUrl = ShopDocuments::trackingUrl($order);

        $invoice = !empty($order->invoice)
            ? Invoice::withoutGlobalScopes()->with(['payments'])->where('parent_id', $order->parent_id)->find($order->invoice)
            : null;
        $latestPayment = $invoice ? $invoice->payments->sortByDesc('id')->first() : null;

        $readySlipUrl = ShopDocuments::signedReadySlipUrl($order);
        $invoiceUrl = $invoice ? ShopDocuments::signedInvoiceUrl($invoice) : null;
        $receiptUrl = ($invoice && $latestPayment) ? ShopDocuments::signedReceiptUrl($invoice, $latestPayment) : null;

        $confirmation = WhatsAppService::getOrderConfirmationMessage($order);
        if ($invoiceUrl) {
            $confirmation .= "\n\nInvoice (PDF):\n" . $invoiceUrl;
        }
        $status = WhatsAppService::getStatusUpdateMessage($order);
        $ready = WhatsAppService::getReadyForPickupMessage($order) . "\n\nPickup slip (PDF):\n" . $readySlipUrl;

        $messages = [];
        foreach (['confirmation' => $confirmation, 'status' => $status, 'ready' => $ready] as $key => $text) {
            $messages[$key] = [
                'text' => $text,
                'wa_url' => ShopDocuments::waLink($phone, $text),
            ];
        }

        $expiresAt = now()->addDays(ShopDocuments::LINK_TTL_DAYS);
        $shopId = (int) $order->parent_id;

        return response()->json([
            'success' => true,
            'data' => [
                'order_id' => $order->id,
                'order_number' => $order->order_id,
                'customer_name' => $order->customers->name ?? '',
                'phone' => $phone,
                'phone_normalized' => $normalized,
                'wa_url' => $normalized ? 'https://wa.me/' . $normalized : null,
                'tracking_url' => $trackingUrl,
                'messages' => $messages,
                'documents' => [
                    'invoice_pdf' => $invoiceUrl,
                    'receipt_pdf' => $receiptUrl,
                    'ready_slip_pdf' => $readySlipUrl,
                ],
                'invoice_id' => $invoice->id ?? null,
                'payment_id' => $latestPayment->id ?? null,
                'links_expire_at' => $expiresAt->toIso8601String(),
                'auto_send' => [
                    'server_configured' => app(WhatsAppSender::class)->isConfigured(),
                    'enabled' => CommunicationSettings::enabled($shopId, 'whatsapp_auto_send'),
                ],
            ],
        ]);
    }

    // ---- Public (signed URL, no login) ----

    public function publicInvoicePdf($id)
    {
        $invoice = Invoice::withoutGlobalScopes()->find($id);
        abort_unless($invoice, 404);

        return ShopDocuments::invoicePdf($invoice)->stream(ShopDocuments::invoiceFilename($invoice));
    }

    public function publicReceiptPdf($id, $paymentId)
    {
        $invoice = Invoice::withoutGlobalScopes()->find($id);
        abort_unless($invoice, 404);
        $payment = InvoicePayment::where('id', $paymentId)->where('invoice_id', $invoice->id)->first();
        abort_unless($payment, 404);

        return ShopDocuments::receiptPdf($invoice, $payment)->stream(ShopDocuments::receiptFilename($invoice, $payment));
    }

    public function publicReadySlipPdf($id)
    {
        $order = Order::find($id);
        abort_unless($order, 404);

        return ShopDocuments::readySlipPdf($order)->stream(ShopDocuments::readySlipFilename($order));
    }
}
