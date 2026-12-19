<?php

namespace App\Services;

use App\Helper\WhatsAppService;
use App\Jobs\SendWhatsAppMessage;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Order;
use App\Models\OrderReminder;
use App\Models\ProductionStage;
use App\Support\CommunicationSettings;
use Illuminate\Support\Facades\Log;

/**
 * Automatic WhatsApp messages to customers on order events, hooked to the Order / InvoicePayment
 * model events (App\Providers\CommunicationServiceProvider), so the API, web and POS paths all use it.
 *
 * Sends only when: the server sender is configured (WHATSAPP_DRIVER), the shop has
 * whatsapp_auto_send = on, the event toggle is on, and the customer has a usable phone number.
 * Every failure is logged and swallowed: an order or payment is never lost because of messaging.
 */
class CustomerAutoMessenger
{
    public const EVENT_ORDER_CONFIRMED = 'order_confirmed';
    public const EVENT_ORDER_READY = 'order_ready';
    public const EVENT_PAYMENT_RECEIVED = 'payment_received';

    private const PAYMENT_SKIP_STATUSES = ['pending', 'reject', 'rejected', 'failed'];

    public static function shouldSend(int $shopId, string $event): bool
    {
        if ($shopId <= 0 || !app(WhatsAppSender::class)->isConfigured()) {
            return false;
        }

        $settings = CommunicationSettings::get($shopId);

        return CommunicationSettings::isOn($settings['whatsapp_auto_send'])
            && CommunicationSettings::isOn($settings['whatsapp_auto_' . $event] ?? 'off');
    }

    public static function orderCreated(Order $order): void
    {
        self::guard(function () use ($order) {
            $shopId = (int) $order->parent_id;
            if (!self::shouldSend($shopId, self::EVENT_ORDER_CONFIRMED)) {
                return;
            }
            $phone = optional($order->customers)->phone_number;
            if (!ShopDocuments::normalizePhone($phone)) {
                return;
            }
            if (!OrderReminder::claim((int) $order->id, self::EVENT_ORDER_CONFIRMED, 'whatsapp', $shopId)) {
                return;
            }

            SendWhatsAppMessage::dispatch(
                $shopId,
                (string) $phone,
                WhatsAppService::getOrderConfirmationMessage($order),
                null,
                null,
                (int) $order->id,
                self::EVENT_ORDER_CONFIRMED
            )->afterCommit();
        });
    }

    /** Status moved to "ready for delivery", or the order entered the "ready" production stage. */
    public static function orderUpdated(Order $order): void
    {
        self::guard(function () use ($order) {
            if (!self::becameReady($order)) {
                return;
            }
            $shopId = (int) $order->parent_id;
            if (!self::shouldSend($shopId, self::EVENT_ORDER_READY)) {
                return;
            }
            $phone = optional($order->customers)->phone_number;
            if (!ShopDocuments::normalizePhone($phone)) {
                return;
            }
            if (!OrderReminder::claim((int) $order->id, self::EVENT_ORDER_READY, 'whatsapp', $shopId)) {
                return;
            }

            SendWhatsAppMessage::dispatch(
                $shopId,
                (string) $phone,
                WhatsAppService::getReadyForPickupMessage($order),
                ShopDocuments::signedReadySlipUrl($order),
                ShopDocuments::readySlipFilename($order),
                (int) $order->id,
                self::EVENT_ORDER_READY
            )->afterCommit();
        });
    }

    public static function becameReady(Order $order): bool
    {
        if ($order->wasChanged('status') && $order->status === 'ready_for_delivery') {
            return true;
        }
        if ($order->wasChanged('production_stage_id') && $order->production_stage_id) {
            $stage = ProductionStage::withoutGlobalScopes()->find($order->production_stage_id);

            return $stage && ($stage->slug === 'ready-for-delivery' || stripos((string) $stage->name, 'ready') !== false);
        }

        return false;
    }

    public static function paymentCreated(InvoicePayment $payment): void
    {
        self::guard(function () use ($payment) {
            if (in_array(strtolower((string) $payment->payment_status), self::PAYMENT_SKIP_STATUSES, true)) {
                return;
            }
            $invoice = Invoice::withoutGlobalScopes()->with(['customers', 'items', 'payments'])->find($payment->invoice_id);
            if (!$invoice) {
                return;
            }
            $shopId = (int) $invoice->parent_id;
            if (!self::shouldSend($shopId, self::EVENT_PAYMENT_RECEIVED)) {
                return;
            }
            $phone = optional($invoice->customers)->phone_number;
            if (!ShopDocuments::normalizePhone($phone)) {
                return;
            }

            $receiptUrl = ShopDocuments::signedReceiptUrl($invoice, $payment);
            SendWhatsAppMessage::dispatch(
                $shopId,
                (string) $phone,
                WhatsAppService::getPaymentReceivedMessage($invoice, $payment, ShopDocuments::shop($shopId), $receiptUrl),
                $receiptUrl,
                ShopDocuments::receiptFilename($invoice, $payment)
            )->afterCommit();
        });
    }

    private static function guard(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            Log::error('WhatsApp auto-send skipped: ' . $e->getMessage());
        }
    }
}
