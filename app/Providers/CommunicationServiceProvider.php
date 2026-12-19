<?php

namespace App\Providers;

use App\Models\InvoicePayment;
use App\Models\Order;
use App\Services\CustomerAutoMessenger;
use Illuminate\Support\ServiceProvider;

/**
 * Hooks customer auto-messages (WhatsApp) to order and payment events, whichever code path
 * (API, web, POS, checkout) creates or changes them. See App\Services\CustomerAutoMessenger.
 */
class CommunicationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Order::created(function (Order $order) {
            CustomerAutoMessenger::orderCreated($order);
        });

        Order::updated(function (Order $order) {
            CustomerAutoMessenger::orderUpdated($order);
        });

        InvoicePayment::created(function (InvoicePayment $payment) {
            CustomerAutoMessenger::paymentCreated($payment);
        });
    }
}
