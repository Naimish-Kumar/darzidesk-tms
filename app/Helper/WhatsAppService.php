<?php

namespace App\Helper;

use App\Models\Order;
use App\Models\Notification;

class WhatsAppService
{
    /**
     * Generate a WhatsApp click-to-chat URL with prefilled message.
     */
    public static function generateClickToChatUrl($phoneNumber, $message)
    {
        // Clean phone number to digits only
        $cleanPhone = preg_replace('/[^0-9]/', '', $phoneNumber);

        if (empty($cleanPhone)) {
            return '#';
        }

        return 'https://wa.me/' . $cleanPhone . '?text=' . urlencode($message);
    }

    /**
     * Generate trial reminder message for WhatsApp.
     */
    public static function getTrialReminderMessage(Order $order)
    {
        $customerName = $order->customers->name ?? 'Valued Customer';
        $orderId = ltrim(orderPrefix() . $order->order_id, '#');
        $trackingUrl = route('order.public.track', $order->ensureTrackingToken());
        $trialDate = !empty($order->trial_date) ? dateFormat($order->trial_date) : 'Soon';

        return "Hello {$customerName},\n\nYour tailoring order #{$orderId} is progressing well! ✂️\nThis is a friendly reminder for your Trial/Fitting date: *{$trialDate}*.\n\nTrack your order status & digital receipt:\n{$trackingUrl}\n\nThank you for choosing DarziDesk!";
    }

    /**
     * Generate order status update message for WhatsApp.
     */
    public static function getStatusUpdateMessage(Order $order)
    {
        $customerName = $order->customers->name ?? 'Valued Customer';
        $orderId = ltrim(orderPrefix() . $order->order_id, '#');
        $stageName = $order->productionStage->name ?? ucfirst($order->status);
        $trackingUrl = route('order.public.track', $order->ensureTrackingToken());

        return "Hi {$customerName},\n\nGreat news! Your tailoring order #{$orderId} status has been updated to: *{$stageName}* 🎉\n\nView live status & order details:\n{$trackingUrl}\n\nDarziDesk Tailoring";
    }

    /**
     * Generate order confirmation & digital receipt message for WhatsApp.
     */
    public static function getOrderConfirmationMessage(Order $order)
    {
        $customerName = $order->customers->name ?? 'Valued Customer';
        $orderId = orderPrefix() . $order->order_id;
        $amount = priceFormat(number_format(self::orderAmount($order), 2));
        $trackingUrl = route('order.public.track', $order->ensureTrackingToken());

        return "Dear {$customerName},\n\nThank you for your order with DarziDesk! 🧾✨\nOrder #: *{$orderId}*\nTotal Amount: *{$amount}*\n\nView your digital invoice & live tracking details here:\n{$trackingUrl}\n\nWe appreciate your business!";
    }

    /**
     * Generate ready for pickup message.
     */
    public static function getReadyForPickupMessage(Order $order)
    {
        $customerName = $order->customers->name ?? 'Valued Customer';
        $orderId = ltrim(orderPrefix() . $order->order_id, '#');
        $trackingUrl = route('order.public.track', $order->ensureTrackingToken());

        return "Dear {$customerName},\n\nYour order #{$orderId} is finished & READY FOR PICKUP! 🛍️✨\n\nPlease visit our shop to try it on and collect your garments.\n\nDigital Receipt & Track Portal:\n{$trackingUrl}\n\nThank you!";
    }

    /**
     * Amount of an order for customer messages: the linked invoice total, else cloth type price x quantity
     * (orders have no amount column).
     */
    public static function orderAmount(Order $order): float
    {
        if (!empty($order->invoice)) {
            $invoice = \App\Models\Invoice::withoutGlobalScopes()->with('items')->find($order->invoice);
            if ($invoice) {
                return round((float) $invoice->getInvoiceTotalAmount(), 2);
            }
        }
        $clothType = \App\Models\ClothType::withoutGlobalScopes()->find($order->cloth_type);

        return $clothType ? round((float) $clothType->amount * max(1, (int) $order->quantity), 2) : 0.0;
    }

    /**
     * Shop-aware message texts for queued jobs and the reminders command, where there is no logged-in
     * user (settings(), orderPrefix() and dateFormat() would read the wrong shop). $shop comes from
     * App\Services\ShopDocuments::shop().
     */
    public static function getPaymentReceivedMessage(\App\Models\Invoice $invoice, \App\Models\InvoicePayment $payment, array $shop, ?string $receiptUrl = null)
    {
        $customerName = $invoice->customers->name ?? 'Valued Customer';
        $number = $shop['invoice_prefix'] . $invoice->invoice_id;
        $amount = $shop['currency_symbol'] . number_format((float) $payment->amount, 2);
        $due = $shop['currency_symbol'] . number_format((float) $invoice->getDue(), 2);
        $text = "Dear {$customerName},\n\nWe have received your payment of *{$amount}* for invoice {$number}. Thank you! 🙏\nBalance due: *{$due}*";
        if ($receiptUrl) {
            $text .= "\n\nPayment receipt:\n{$receiptUrl}";
        }

        return $text . "\n\n{$shop['name']}";
    }

    public static function getTrialReminderText(?Order $order, $trialAt, array $shop, string $customerName)
    {
        $when = $trialAt ? date($shop['date_format'] . ' g:i A', strtotime((string) $trialAt)) : 'soon';
        $text = "Hello {$customerName},\n\nThis is a friendly reminder of your trial / fitting at {$shop['name']} on *{$when}*. ✂️";
        if ($order) {
            $text .= "\nOrder: " . ltrim($shop['order_prefix'] . $order->order_id, '#');
            $text .= "\n\nTrack your order:\n" . route('order.public.track', $order->ensureTrackingToken());
        }

        return $text . "\n\nSee you soon!";
    }

    public static function getDeliveryReminderText(Order $order, array $shop)
    {
        $customerName = $order->customers->name ?? 'Valued Customer';
        $orderId = ltrim($shop['order_prefix'] . $order->order_id, '#');
        $date = $order->deadline_date ? date($shop['date_format'], strtotime((string) $order->deadline_date)) : 'soon';
        $trackingUrl = route('order.public.track', $order->ensureTrackingToken());

        return "Hello {$customerName},\n\nYour order #{$orderId} is due for delivery on *{$date}*. 🛍️\n\nTrack live status:\n{$trackingUrl}\n\n{$shop['name']}";
    }

    /**
     * Dispatch Twilio SMS notification independently if configured.
     */
    public static function dispatchTwilioNotification(Order $order, string $module = 'order_status_update')
    {
        try {
            $notification = Notification::where('parent_id', parentId())->where('module', $module)->first();
            if ($notification && $notification->enabled_sms == 1 && !empty($notification->sms_message)) {
                $twilioSid = getSettingsValByName('twilio_sid');
                $customerPhone = $order->customers->phone_number ?? '';
                if (!empty($twilioSid) && !empty($customerPhone)) {
                    $replaced = MessageReplace($notification, $order->id);
                    send_twilio_msg($customerPhone, $replaced['sms_message']);
                }
            }
        } catch (\Exception $e) {
            \Log::error("Twilio notification dispatch error: " . $e->getMessage());
        }
    }
}
