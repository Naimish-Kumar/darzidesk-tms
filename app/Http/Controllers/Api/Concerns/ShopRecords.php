<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\ClothType;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\ProductionStage;

/**
 * Shared helpers for API controllers: shop-scoped running numbers and real order amounts.
 * Orders have no amount column, so the value comes from the linked invoice or the cloth type price.
 */
trait ShopRecords
{
    /** Next integer order number for a shop (orders.order_id is an integer column). */
    protected function nextOrderNumber(int $shopId): int
    {
        return ((int) Order::withoutGlobalScopes()->where('parent_id', $shopId)->max('order_id')) + 1;
    }

    /** Next integer invoice number for a shop (invoices.invoice_id is an integer column). */
    protected function nextInvoiceNumber(int $shopId): int
    {
        return ((int) Invoice::withoutGlobalScopes()->where('parent_id', $shopId)->max('invoice_id')) + 1;
    }

    /** First kanban stage of a shop, so new orders show up on the production board. */
    protected function firstProductionStageId(int $shopId): ?int
    {
        $stage = ProductionStage::withoutGlobalScopes()
            ->where('parent_id', $shopId)
            ->orderBy('order_index')
            ->orderBy('id')
            ->first();

        return $stage ? $stage->id : null;
    }

    /**
     * Amount of an order: its line on the linked invoice (with tax), else the whole linked
     * invoice, else cloth type price x quantity.
     */
    protected function orderAmount(Order $order): float
    {
        if (!empty($order->invoice)) {
            $invoice = Invoice::withoutGlobalScopes()->with('items')->find($order->invoice);
            if ($invoice) {
                $item = $invoice->items->firstWhere('cloth_type_id', $order->cloth_type);
                if ($item) {
                    $line = (float) $item->amount * (float) $item->quantity;
                    $rate = !empty($item->tax) ? (float) getTaxRate($item->tax) : 0;
                    return round($line + ($line * $rate / 100), 2);
                }
                return round((float) $invoice->getInvoiceTotalAmount(), 2);
            }
        }

        $clothType = $order->relationLoaded('clothTypes')
            ? $order->clothTypes
            : ClothType::withoutGlobalScopes()->find($order->cloth_type);

        if (!$clothType) {
            return 0.0;
        }

        return round((float) $clothType->amount * max(1, (int) $order->quantity), 2);
    }
}
