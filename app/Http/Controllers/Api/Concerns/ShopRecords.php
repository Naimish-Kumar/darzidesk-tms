<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\ClothType;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\ProductionStage;
use App\Services\DocumentNumber;

/**
 * Shared helpers for API controllers: shop-scoped running numbers and real order amounts.
 * Orders have no amount column, so the value comes from the linked invoice or the cloth type price.
 */
trait ShopRecords
{
    /** Relations that orderAmount() needs, for eager loading on list endpoints. */
    protected function orderAmountRelations(): array
    {
        return ['clothTypes', 'billingInvoice.items'];
    }

    /** Next integer order number for a shop (preview only: creation goes through DocumentNumber). */
    protected function nextOrderNumber(int $shopId): int
    {
        return DocumentNumber::next(DocumentNumber::ORDER, $shopId);
    }

    /** Next integer invoice number for a shop (preview only: creation goes through DocumentNumber). */
    protected function nextInvoiceNumber(int $shopId): int
    {
        return DocumentNumber::next(DocumentNumber::INVOICE, $shopId);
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
            $invoice = $order->relationLoaded('billingInvoice')
                ? $order->billingInvoice
                : Invoice::withoutGlobalScopes()->with('items')->find($order->invoice);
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
