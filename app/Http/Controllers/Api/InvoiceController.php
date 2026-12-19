<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PaginatesResponses;
use App\Http\Controllers\Api\Concerns\ShopRecords;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Services\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    use ShopRecords;
    use PaginatesResponses;

    public function index(Request $request)
    {
        $user = Auth::user();
        $query = Invoice::with(['customers', 'items', 'payments'])->orderBy('id', 'desc');
        $currency_symbol = $this->currencySymbol();

        if ($user->type == 'customer') {
            $query->where('customer_id', $user->id);
        } elseif ($user->type == 'employee') {
            $query->whereHas('orders', function ($q) use ($user) {
                $q->where('responsible', $user->id);
            });
        } else {
            $query->where('parent_id', parentId());
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $term = $this->likeTerm($search);
            $digits = preg_replace('/\D/', '', $search);
            $query->where(function ($q) use ($term, $digits) {
                $q->whereHas('customers', function ($c) use ($term) {
                    $c->where('name', 'like', $term)->orWhere('phone_number', 'like', $term);
                });
                if ($digits !== '') {
                    $q->orWhere('invoice_id', (int) $digits);
                }
            });
        }

        [$rows, $meta] = $this->fetchList($query);

        $invoices = $rows->map(function($i) use ($currency_symbol) {
            $total = (float) $i->getTotal();
            $paid = (float) $i->getPaidAmount();
            $due = $total - $paid;
            return [
                'id' => $i->id,
                'invoice_id' => "#INV" . $i->invoice_id,
                'invoice_number' => (int) $i->invoice_id,
                'customer_id' => $i->customer_id,
                'customer_name' => $i->customers->name ?? 'Unknown',
                'date' => $i->invoice_date,
                'due_date' => $i->due_date,
                'status' => ucfirst($i->status),
                'total_amount' => $currency_symbol . number_format($total, 2),
                'paid_amount' => $currency_symbol . number_format($paid, 2),
                'due_amount' => $currency_symbol . number_format($due, 2),
                'total_amount_value' => $this->moneyValue($total),
                'paid_amount_value' => $this->moneyValue($paid),
                'due_amount_value' => $this->moneyValue($due),
            ];
        });

        return $this->listResponse($invoices, $meta, 'data', ['currency_symbol' => $currency_symbol]);
    }

    public function show($id)
    {
        $invoice = Invoice::with(['customers', 'items.clothTypes', 'payments'])
            ->where('id', $id)
            ->where('parent_id', parentId())
            ->first();

        if (!$invoice) {
            return response()->json(['success' => false, 'message' => 'Invoice not found'], 404);
        }

        $currency_symbol = $this->currencySymbol();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $invoice->id,
                'invoice_id' => "#INV" . $invoice->invoice_id,
                'customer' => $invoice->customers->name ?? 'Unknown',
                'date' => $invoice->invoice_date,
                'due_date' => $invoice->due_date,
                'status' => ucfirst($invoice->status),
                'items' => $invoice->items->map(function($item) use ($currency_symbol) {
                    return [
                        'id' => $item->id,
                        'description' => $item->clothTypes->title ?? ($item->note ?: 'Tailoring Service'),
                        'quantity' => $item->quantity,
                        'rate' => $currency_symbol . number_format($item->amount, 2),
                        'total' => $currency_symbol . number_format($item->amount * $item->quantity, 2),
                        'rate_value' => $this->moneyValue($item->amount),
                        'total_value' => $this->moneyValue($item->amount * $item->quantity),
                    ];
                }),
                'summary' => [
                    'sub_total' => $currency_symbol . number_format($invoice->getInvoiceSubTotalAmount(), 2),
                    'tax' => $currency_symbol . number_format($invoice->getInvoiceTotalTax(), 2),
                    'total' => $currency_symbol . number_format($invoice->getTotal(), 2),
                    'paid' => $currency_symbol . number_format($invoice->getPaidAmount(), 2),
                    'due' => $currency_symbol . number_format($invoice->getDue(), 2),
                    'sub_total_value' => $this->moneyValue($invoice->getInvoiceSubTotalAmount()),
                    'tax_value' => $this->moneyValue($invoice->getInvoiceTotalTax()),
                    'total_value' => round((float) $invoice->getTotal(), 2),
                    'paid_value' => round((float) $invoice->getPaidAmount(), 2),
                    'due_value' => round((float) $invoice->getDue(), 2),
                ],
                'payments' => $invoice->payments->map(function($payment) use ($currency_symbol) {
                    return [
                        'id' => $payment->id,
                        'payment_date' => $payment->payment_date,
                        'amount' => $currency_symbol . number_format($payment->amount, 2),
                        'amount_value' => $this->moneyValue($payment->amount),
                        'payment_type' => ucfirst($payment->payment_type),
                        'notes' => $payment->notes,
                    ];
                }),
                // Wave2B: GST breakdown (registered=false for shops without a GSTIN).
                'gst' => \App\Services\GstCalculator::summary($invoice),
            ],
            'currency_symbol' => $currency_symbol,
        ]);
    }

    public function receipt($id)
    {
        // Explicit shop filter on top of the global scope.
        $invoice = Invoice::where('id', $id)->where('parent_id', parentId())->first();
        if (!$invoice) abort(404);
        
        // Same document as GET /invoices/{id}/pdf (App\Services\ShopDocuments), kept as a download.
        return \App\Services\ShopDocuments::invoicePdf($invoice)->download('Receipt-' . $invoice->invoice_id . '.pdf');
    }
    public function store(Request $request)
    {
        $request->validate([
            'invoice_id' => 'required',
            'customer_id' => 'required',
            'invoice_date' => 'required',
            'due_date' => 'required',
        ]);

        $customer = \App\Models\User::where('id', $request->customer_id)
            ->where('parent_id', parentId())
            ->where('type', 'customer')
            ->first();
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Customer not found.'], 404);
        }

        // Link only the orders that are being billed: the ids the app sends, or else the
        // customer's open orders that are not on an invoice yet. Their status is left alone.
        $ordersQuery = \App\Models\Order::where('customer_id', $customer->id)
            ->whereNotIn('status', ['cancelled'])
            ->where(function ($q) {
                $q->whereNull('invoice')->orWhere('invoice', 0);
            });
        if ($request->filled('order_ids')) {
            $ordersQuery->whereIn('id', (array) $request->order_ids);
        } else {
            $ordersQuery->whereNotIn('status', ['delivered', 'on_hold']);
        }
        $orders = $ordersQuery->get();

        if ($orders->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Customer order not found.'
            ], 404);
        }

        $shopId = (int) parentId();
        // Number allocation and insert share one transaction (DocumentNumber serialises per shop).
        // A numeric invoice_id from the app is kept when free; otherwise the next number is used.
        $invoice = DocumentNumber::createInvoice($shopId, function (int $invoiceNumber) use ($request, $orders, $customer, $shopId) {
            $invoice = new Invoice();
            $invoice->parent_id = $shopId;
            $invoice->invoice_id = $invoiceNumber;
            $invoice->customer_id = $customer->id;
            $invoice->invoice_date = $request->invoice_date;
            $invoice->due_date = $request->due_date;
            $invoice->status = 'unpaid';
            $invoice->save();

            $clothTypes = \App\Models\ClothType::whereIn('id', $orders->pluck('cloth_type')->filter()->unique())->get()->keyBy('id');
            foreach ($orders as $order) {
                $clothType = $clothTypes->get($order->cloth_type);
                $invoiceItem = new \App\Models\InvoiceItem();
                $invoiceItem->invoice_id = $invoice->id;
                $invoiceItem->cloth_type_id = $order->cloth_type ?: 0;
                $invoiceItem->quantity = max(1, (int) $order->quantity);
                $invoiceItem->amount = $clothType ? $clothType->amount : 0;
                $invoiceItem->tax = $clothType ? $clothType->taxes : null;
                $invoiceItem->note = $order->notes;
                $invoiceItem->parent_id = $shopId;
                $invoiceItem->save();

                $order->invoice = $invoice->id;
                $order->save();
            }

            return $invoice;
        }, $request->invoice_id);

        return response()->json([
            'success' => true,
            'message' => 'Invoice created successfully',
            'data' => $invoice,
            'linked_order_ids' => $orders->pluck('id')->values(),
        ]);
    }

    public function update(Request $request, $id)
    {
        $invoice = Invoice::where('id', $id)->where('parent_id', parentId())->first();
        if (!$invoice) {
            return response()->json(['success' => false, 'message' => 'Invoice not found'], 404);
        }

        $request->validate([
            'invoice_id' => 'required',
            'customer_id' => 'required',
            'invoice_date' => 'required',
            'due_date' => 'required',
        ]);

        $number = preg_replace('/\D/', '', (string) $request->invoice_id);
        if ($number !== '' && (int) $number !== (int) $invoice->invoice_id) {
            if (DocumentNumber::isTaken(DocumentNumber::INVOICE, (int) $invoice->parent_id, $number, $invoice->id)) {
                return response()->json(['success' => false, 'message' => 'This invoice number is already used by another invoice.'], 422);
            }
            $invoice->invoice_id = (int) $number;
        }
        $invoice->customer_id = $request->customer_id;
        $invoice->invoice_date = $request->invoice_date;
        $invoice->due_date = $request->due_date;
        $invoice->save();

        return response()->json([
            'success' => true,
            'message' => 'Invoice updated successfully',
            'data' => $invoice
        ]);
    }

    public function destroy($id)
    {
        $invoice = Invoice::where('id', $id)->where('parent_id', parentId())->first();
        if (!$invoice) {
            return response()->json(['success' => false, 'message' => 'Invoice not found'], 404);
        }

        \App\Models\InvoiceItem::where('invoice_id', $invoice->id)->delete();
        $invoice->delete();

        return response()->json(['success' => true, 'message' => 'Invoice deleted successfully']);
    }

    public function invoiceItemStore(Request $request, $id)
    {
        $request->validate([
            'cloth_type_id' => 'required',
            'quantity' => 'required',
            'amount' => 'required',
        ]);

        // Invoice carries the shop scope: another shop's invoice id is simply not found.
        $invoice = Invoice::find($id);
        if (!$invoice) {
            return response()->json(['success' => false, 'message' => 'Invoice not found'], 404);
        }

        // Cloth types carry the shop scope: another shop's id is not found (0 = free-text line).
        if ((int) $request->cloth_type_id !== 0 && !\App\Models\ClothType::find($request->cloth_type_id)) {
            return response()->json(['success' => false, 'message' => 'Cloth type not found'], 422);
        }

        $invoiceItem = new \App\Models\InvoiceItem();
        $invoiceItem->invoice_id = $invoice->id;
        $invoiceItem->cloth_type_id = $request->cloth_type_id;
        $invoiceItem->quantity = $request->quantity;
        $invoiceItem->amount = $request->amount;
        $invoiceItem->tax = $request->tax;
        $invoiceItem->note = $request->note;
        $invoiceItem->parent_id = parentId();
        $invoiceItem->save();

        $invoice = Invoice::find($id);
        if ($invoice->getInvoiceDueAmount() <= 0) {
            $status = 'paid';
        } elseif ($invoice->getPaidAmount() <= 0) {
            $status = 'unpaid';
        } else {
            $status = 'partial_paid';
        }
        Invoice::statusChange($invoice->id, $status);

        return response()->json(['success' => true, 'message' => 'Invoice item added successfully']);
    }

    public function invoiceItemDestroy($invoiceId, $id)
    {
        if (!Invoice::find($invoiceId)) {
            return response()->json(['success' => false, 'message' => 'Invoice not found'], 404);
        }
        $item = \App\Models\InvoiceItem::where('id', $id)->where('invoice_id', $invoiceId)->first();
        if (!$item) {
            return response()->json(['success' => false, 'message' => 'Invoice item not found'], 404);
        }
        
        $item->delete();

        $invoice = Invoice::find($invoiceId);
        if ($invoice->getInvoiceDueAmount() <= 0) {
            $status = 'paid';
        } elseif ($invoice->getPaidAmount() <= 0) {
            $status = 'unpaid';
        } else {
            $status = 'partial_paid';
        }
        Invoice::statusChange($invoice->id, $status);

        return response()->json(['success' => true, 'message' => 'Invoice item deleted successfully']);
    }

    public function invoicePaymentStore(Request $request, $id)
    {
        $invoice = Invoice::find($id);
        if (!$invoice) {
            return response()->json(['success' => false, 'message' => 'Invoice not found'], 404);
        }

        $dueAmount = $invoice->getInvoiceDueAmount();
        $request->validate([
            'payment_date' => 'required',
            'amount' => 'required|numeric|min:1|max:' . $dueAmount,
            'payment_type' => 'required',
        ]);

        $payment = new \App\Models\InvoicePayment();
        $payment->invoice_id = $invoice->id;
        $payment->parent_id = parentId();
        $payment->transaction_id = md5(time());
        $payment->payment_type = $request->payment_type;
        $payment->amount = $request->amount;
        $payment->payment_date = $request->payment_date;
        $payment->notes = $request->notes;
        $payment->payment_status = 'Success';
        $payment->save();

        // Reload items and payments: the relations loaded for the validation above are stale now.
        $invoice->load(['items', 'payments']);
        $status = $invoice->getInvoiceDueAmount() <= 0 ? 'paid' : 'partial_paid';
        Invoice::statusChange($invoice->id, $status);

        return response()->json([
            'success' => true,
            'message' => 'Invoice payment added successfully',
            'status' => $status,
            'due_amount' => round((float) $invoice->getInvoiceDueAmount(), 2),
        ]);
    }

    public function invoicePaymentDestroy($invoiceId, $id)
    {
        if (!Invoice::find($invoiceId)) {
            return response()->json(['success' => false, 'message' => 'Invoice not found'], 404);
        }
        $payment = \App\Models\InvoicePayment::where('id', $id)->where('invoice_id', $invoiceId)->first();
        if (!$payment) {
            return response()->json(['success' => false, 'message' => 'Invoice payment not found'], 404);
        }

        $payment->delete();

        $invoice = Invoice::find($invoiceId);
        if ($invoice->getInvoiceDueAmount() <= 0) {
            $status = 'paid';
        } elseif ($invoice->getPaidAmount() <= 0) {
            $status = 'unpaid';
        } else {
            $status = 'partial_paid';
        }
        Invoice::statusChange($invoice->id, $status);

        return response()->json(['success' => true, 'message' => 'Invoice payment deleted successfully']);
    }
}
