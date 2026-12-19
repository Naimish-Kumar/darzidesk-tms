<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class CheckoutController extends Controller
{
    /**
     * Payment methods a counter checkout can record (keys of Invoice::$paymentMethod).
     */
    private function paymentMethods()
    {
        return Invoice::$paymentMethod;
    }

    /**
     * Display checkout and payment screen for a real invoice of this shop.
     * Accepts ?invoice_id= or ?order_id= (the order's linked invoice).
     * Without one, lists the shop's open invoices to choose from.
     */
    public function index(Request $request)
    {
        if (!\Auth::user()->can('create invoice payment')) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }

        $invoice = null;
        if ($request->filled('invoice_id')) {
            $invoice = Invoice::with(['items.clothTypes', 'payments', 'customers', 'orders'])->find($request->get('invoice_id'));
        } elseif ($request->filled('order_id')) {
            $order = Order::find($request->get('order_id'));
            if ($order && !empty($order->invoice)) {
                $invoice = Invoice::with(['items.clothTypes', 'payments', 'customers', 'orders'])->find($order->invoice);
            }
        }

        $openInvoices = collect();
        if (!$invoice) {
            $openInvoices = Invoice::with(['items', 'payments', 'customers'])
                ->whereIn('status', ['unpaid', 'partial_paid'])
                ->orderBy('id', 'desc')
                ->limit(50)
                ->get()
                ->filter(function ($inv) {
                    return $inv->getInvoiceDueAmount() > 0;
                })
                ->values();
        }

        $paymentMethods = $this->paymentMethods();

        return view('checkout.index', compact('invoice', 'openInvoices', 'paymentMethods'));
    }

    /**
     * Record a counter payment against an invoice.
     */
    public function processPayment(Request $request)
    {
        if (!\Auth::user()->can('create invoice payment')) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }

        $validated = $request->validate([
            'invoice_id' => 'required|integer',
            'payment_method' => 'required|string|in:' . implode(',', array_keys($this->paymentMethods())),
            'amount_received' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string|max:1000',
        ]);

        // Scoped to this shop by ParentScope.
        $invoice = Invoice::with(['items', 'payments'])->findOrFail($validated['invoice_id']);

        $due = round((float) $invoice->getInvoiceDueAmount(), 2);
        if ($due <= 0) {
            return redirect()->route('checkout.index', ['invoice_id' => $invoice->id])
                ->with('error', __('This invoice is already fully paid.'));
        }

        $received = round((float) $validated['amount_received'], 2);
        $applied = min($received, $due);
        $change = round($received - $applied, 2);

        if ($change > 0 && $validated['payment_method'] !== 'cash') {
            return redirect()->back()->withInput()
                ->with('error', __('Amount exceeds the due amount. Only cash payments can return change.'));
        }

        $payment = new InvoicePayment();
        $payment->invoice_id = $invoice->id;
        $payment->transaction_id = 'POS-' . strtoupper(uniqid());
        $payment->payment_type = $validated['payment_method'];
        $payment->amount = $applied;
        $payment->payment_date = now()->format('Y-m-d');
        $payment->notes = trim(($validated['notes'] ?? '') . ($change > 0 ? ' ' . __('Checkout payment. Change given') . ': ' . number_format($change, 2) : ''));
        $payment->payment_status = 'Success';
        $payment->parent_id = parentId();
        $payment->save();

        $invoice = Invoice::with(['items', 'payments'])->find($invoice->id);
        $remaining = $invoice->getInvoiceDueAmount();
        $status = $remaining <= 0 ? 'paid' : 'partial_paid';
        Invoice::statusChange($invoice->id, $status);

        $message = __('Payment recorded successfully.');
        if ($change > 0) {
            $message .= ' ' . __('Change to return') . ': ' . priceFormat($change);
        }

        return redirect()->route('invoice.show', Crypt::encrypt($invoice->id))->with('success', $message);
    }
}
