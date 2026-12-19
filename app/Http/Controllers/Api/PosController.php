<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PaginatesResponses;
use App\Http\Controllers\Api\Concerns\ShopRecords;
use App\Http\Controllers\Controller;
use App\Models\ClothType;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Material;
use App\Models\User;
use App\Services\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PosController extends Controller
{
    use ShopRecords;
    use PaginatesResponses;

    /**
     * Get unified POS product catalog (garment services & fabrics/materials)
     */
    public function catalog(Request $request)
    {
        try {
            $parentId = parentId();
            $clothTypes = ClothType::where('parent_id', $parentId)->get();
            $materials = Material::where('parent_id', $parentId)->get();

            $catalog = [];

            foreach ($clothTypes as $c) {
                $catalog[] = [
                    'id' => 'ct_' . $c->id,
                    'real_id' => $c->id,
                    'type' => 'cloth_type',
                    'title' => $c->title,
                    'subtitle' => ($c->gender ? $c->gender . ' Stitching' : 'Custom Tailoring'),
                    'category' => $c->gender ? ucfirst($c->gender) : 'Suits',
                    'price' => (float) ($c->amount ?? 0),
                    'stock' => 'In Stock',
                    'qty' => 999,
                    'image' => null,
                ];
            }

            foreach ($materials as $m) {
                $catalog[] = [
                    'id' => 'mat_' . $m->id,
                    'real_id' => $m->id,
                    'type' => 'material',
                    'title' => $m->name,
                    'subtitle' => $m->code ? 'Code: ' . $m->code : 'Fabric & Trim',
                    'category' => $m->category ? strtoupper($m->category) : 'FABRIC',
                    'price' => (float) ($m->unit_cost ?? 0),
                    'stock' => $m->quantity > 0 ? 'In Stock' : 'Low Stock',
                    'qty' => (float) ($m->quantity ?? 0),
                    'image' => null,
                ];
            }

            return response()->json([
                'success' => true,
                'catalog' => $catalog,
                'data' => $catalog,
                'currency_symbol' => $this->currencySymbol(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch catalog: ' . $e->getMessage(),
                'catalog' => [],
                'data' => [],
            ], 500);
        }
    }

    /**
     * Get active POS open queue / hold orders
     */
    public function queue(Request $request)
    {
        try {
            $parentId = parentId();
            $invoices = Invoice::with(['customers', 'items', 'payments'])
                ->where('parent_id', $parentId)
                ->whereIn('status', ['unpaid', 'partial_paid'])
                ->orderBy('id', 'desc')
                ->take(30)
                ->get();

            $queue = $invoices->map(function ($inv) {
                return [
                    'id' => $inv->id,
                    'invoice_id' => $inv->invoice_id ?? ('POS-' . $inv->id),
                    'customer_name' => $inv->customers->name ?? 'Walk-in Client',
                    'customer_phone' => $inv->customers->phone_number ?? '',
                    'items_count' => $inv->items->count(),
                    'total_amount' => round((float) $inv->getInvoiceTotalAmount(), 2),
                    'paid_amount' => round((float) $inv->getPaidAmount(), 2),
                    'due_amount' => round((float) $inv->getInvoiceDueAmount(), 2),
                    'status' => ucfirst($inv->status),
                    'date' => $inv->invoice_date ?? $inv->created_at->format('Y-m-d'),
                    'time' => $inv->created_at->format('h:i A'),
                ];
            });

            return response()->json([
                'success' => true,
                'queue' => $queue,
                'data' => $queue,
                'currency_symbol' => $this->currencySymbol(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch queue: ' . $e->getMessage(),
                'queue' => [],
                'data' => [],
            ], 500);
        }
    }

    /**
     * Get POS completed transaction history
     */
    public function history(Request $request)
    {
        try {
            $parentId = parentId();
            $query = Invoice::with(['customers', 'items.clothTypes', 'payments'])
                ->where('parent_id', $parentId)
                ->orderBy('id', 'desc');
            // Without ?page the latest 50 sales are returned (as before); with ?page the full history pages.
            if ($this->wantsPagination()) {
                [$invoices, $meta] = $this->fetchList($query);
            } else {
                $invoices = $query->take(50)->get();
                $meta = null;
            }

            $history = $invoices->map(function ($inv) {
                $total = round((float) $inv->getInvoiceTotalAmount(), 2);
                $paidAmount = round((float) $inv->getPaidAmount(), 2);
                $lastPayment = $inv->payments->last();

                return [
                    'id' => $inv->id,
                    'invoice_id' => $inv->invoice_id ?? ('POS-' . $inv->id),
                    'customer_name' => $inv->customers->name ?? 'Walk-in Client',
                    'customer_phone' => $inv->customers->phone_number ?? '',
                    'total_amount' => $total,
                    'paid_amount' => $paidAmount,
                    'payment_method' => $lastPayment ? $lastPayment->payment_type : 'Cash',
                    'status' => ucfirst($inv->status),
                    'due_amount' => round($total - $paidAmount, 2),
                    'items_summary' => $inv->items->map(function ($it) {
                        return $it->clothTypes->title ?? $it->note;
                    })->filter()->join(', ') ?: 'General Bespoke Order',
                    'date' => $inv->invoice_date ?? $inv->created_at->format('Y-m-d'),
                    'time' => $inv->created_at->format('h:i A'),
                ];
            });

            return $this->listResponse($history, $meta, 'history', ['currency_symbol' => $this->currencySymbol()]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch transaction history: ' . $e->getMessage(),
                'history' => [],
                'data' => [],
            ], 500);
        }
    }

    /**
     * Complete POS sale transaction
     */
    public function store(Request $request)
    {
        $request->validate([
            'customer_id' => 'nullable|integer',
            'items' => 'required|array|min:1',
            'items.*.quantity' => 'nullable|numeric|min:0.01',
            'items.*.amount' => 'nullable|numeric|min:0',
            'items.*.price' => 'nullable|numeric|min:0',
            'advance_payment' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:50',
            'discount' => 'nullable|numeric|min:0',
        ]);

        $shopId = parentId();

        // Walk-in sales (the app sends customer_id 1 or nothing) are stored with customer_id 0:
        // never attach a sale to a user who is not a customer of this shop.
        $customer = null;
        if (!empty($request->customer_id)) {
            $customer = User::where('id', $request->customer_id)
                ->where('parent_id', $shopId)
                ->where('type', 'customer')
                ->first();
        }

        // Build invoice lines. invoice_items has no price/title columns: amount is the unit price,
        // the title goes in note, and fractional quantities (fabric metres) become one line of qty 1.
        $lines = [];
        $totalAmount = 0;
        foreach ($request->items as $item) {
            $price = (float) ($item['amount'] ?? $item['price'] ?? 0);
            $qty = (float) ($item['quantity'] ?? 1);
            $title = $item['title'] ?? $item['name'] ?? null;

            $clothTypeId = 0;
            $isMaterial = ($item['type'] ?? null) === 'material';
            if (!$isMaterial && !empty($item['cloth_type_id'])) {
                $clothType = ClothType::where('parent_id', $shopId)->find($item['cloth_type_id']);
                if ($clothType) {
                    $clothTypeId = $clothType->id;
                    $title = $title ?? $clothType->title;
                }
            }

            if (floor($qty) != $qty) {
                $price = round($price * $qty, 2);
                $title = trim(($title ?? 'POS item') . ' x ' . $qty);
                $qty = 1;
            }
            $qty = max(1, (int) $qty);

            $lines[] = [
                'cloth_type_id' => $clothTypeId,
                'quantity' => $qty,
                'amount' => $price,
                'note' => $title ?? 'POS item',
            ];
            $totalAmount += $price * $qty;
        }

        $discount = min((float) ($request->discount ?? 0), $totalAmount);
        $finalTotal = round(max(0, $totalAmount - $discount), 2);
        $paidAmount = $request->has('advance_payment') && $request->advance_payment !== null
            ? (float) $request->advance_payment
            : $finalTotal;
        $paidAmount = round(min(max(0, $paidAmount), $finalTotal), 2);

        $status = ($paidAmount >= $finalTotal) ? 'paid' : (($paidAmount > 0) ? 'partial_paid' : 'unpaid');
        $paymentMethod = $request->payment_method ?: 'Cash';

        try {
            // Number allocation and every insert of the sale share one transaction (DocumentNumber
            // locks the shop row so two terminals can't take the same invoice number).
            $invoice = DocumentNumber::createInvoice($shopId, function (int $number) use ($shopId, $customer, $status, $lines, $discount, $paidAmount, $paymentMethod) {
                $invoice = new Invoice();
                $invoice->invoice_id = $number;
                $invoice->customer_id = $customer ? $customer->id : 0;
                $invoice->invoice_date = now()->format('Y-m-d');
                $invoice->due_date = now()->addDays(14)->format('Y-m-d');
                $invoice->status = $status;
                $invoice->parent_id = $shopId;
                $invoice->save();

                foreach ($lines as $line) {
                    $invoiceItem = new InvoiceItem();
                    $invoiceItem->invoice_id = $invoice->id;
                    $invoiceItem->cloth_type_id = $line['cloth_type_id'];
                    $invoiceItem->quantity = $line['quantity'];
                    $invoiceItem->amount = $line['amount'];
                    $invoiceItem->tax = null; // POS prices are final (tax inclusive)
                    $invoiceItem->note = $line['note'];
                    $invoiceItem->parent_id = $shopId;
                    $invoiceItem->save();
                }

                // invoice_items has no discount column: a negative line keeps the invoice total right.
                if ($discount > 0) {
                    $discountItem = new InvoiceItem();
                    $discountItem->invoice_id = $invoice->id;
                    $discountItem->cloth_type_id = 0;
                    $discountItem->quantity = 1;
                    $discountItem->amount = -round($discount, 2);
                    $discountItem->tax = null;
                    $discountItem->note = 'Discount';
                    $discountItem->parent_id = $shopId;
                    $discountItem->save();
                }

                if ($paidAmount > 0) {
                    $payment = new InvoicePayment();
                    $payment->invoice_id = $invoice->id;
                    $payment->transaction_id = 'POS-' . $invoice->id . '-' . substr(md5(uniqid('', true)), 0, 8);
                    $payment->payment_type = $paymentMethod;
                    $payment->amount = $paidAmount;
                    $payment->payment_date = now()->format('Y-m-d');
                    $payment->notes = 'POS Terminal Sale Payment';
                    $payment->payment_status = 'Success';
                    $payment->parent_id = $shopId;
                    $payment->save();
                }

                return $invoice;
            });
        } catch (\Exception $e) {
            \Log::error('POS checkout failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'POS Checkout failed. Please try again.',
            ], 500);
        }

        // Notify the customer after the sale is saved.
        if ($customer && $paidAmount > 0) {
            try {
                NotificationController::createNotification(
                    $customer->id,
                    'invoice',
                    'Payment Received',
                    "Payment of {$paidAmount} received for Invoice #{$invoice->invoice_id} via {$paymentMethod}.",
                    $shopId
                );
            } catch (\Throwable $e) {
                \Log::warning('FCM POS sale push error: ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'POS Checkout completed successfully',
            'invoice_id' => $invoice->id,
            'currency_symbol' => $this->currencySymbol(),
            'transaction' => [
                'id' => $invoice->id,
                'invoice_id' => $invoice->invoice_id,
                'invoice_number' => '#INV' . $invoice->invoice_id,
                'customer_name' => $customer->name ?? 'Walk-in Client',
                'subtotal' => round($totalAmount, 2),
                'discount' => round($discount, 2),
                'total_amount' => $finalTotal,
                'total' => $finalTotal,
                'paid_amount' => $paidAmount,
                'due_amount' => round($finalTotal - $paidAmount, 2),
                'payment_method' => $paymentMethod,
                'status' => ucfirst($status),
                'date' => now()->format('Y-m-d'),
                'time' => now()->format('h:i A'),
            ],
        ]);
    }
}
