<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\RegisterReconciliation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ReconciliationController extends Controller
{
    /**
     * Payment types grouped into the register buckets (compared case-insensitively).
     */
    const CASH_TYPES = ['cash'];
    const CARD_TYPES = ['card', 'stripe', 'paypal', 'flutterwave', 'paystack'];
    const UPI_TYPES = ['upi'];

    /**
     * This shop's received payments for one day. Pending / rejected payments are excluded.
     * Payments are matched by their own parent_id or by belonging to one of this shop's invoices
     * (older web payments were stored without a parent_id).
     */
    private function paymentsForDate($date)
    {
        $parentId = parentId();
        $invoiceIds = Invoice::withoutGlobalScopes()->where('parent_id', $parentId)->select('id');

        return InvoicePayment::with('Invoice')
            ->where(function ($q) use ($parentId, $invoiceIds) {
                $q->where('parent_id', $parentId)->orWhereIn('invoice_id', $invoiceIds);
            })
            ->whereDate('payment_date', $date)
            ->get()
            ->reject(function ($payment) {
                return in_array(strtolower((string) $payment->payment_status), ['pending', 'reject', 'rejected', 'failed'], true);
            })
            ->values();
    }

    private function splitPayments($payments)
    {
        $bucket = function ($types) use ($payments) {
            return round((float) $payments->filter(function ($p) use ($types) {
                return in_array(strtolower(trim((string) $p->payment_type)), $types, true);
            })->sum('amount'), 2);
        };

        $cash = $bucket(self::CASH_TYPES);
        $card = $bucket(self::CARD_TYPES);
        $upi = $bucket(self::UPI_TYPES);
        $net = round((float) $payments->sum('amount'), 2);
        $other = round($net - $cash - $card - $upi, 2);

        return [$cash, $card, $upi, $other, $net];
    }

    private function normaliseDate($value)
    {
        try {
            return Carbon::parse($value ?: Carbon::today())->format('Y-m-d');
        } catch (\Throwable $e) {
            return Carbon::today()->format('Y-m-d');
        }
    }

    /**
     * Display register reconciliation dashboard.
     */
    public function index(Request $request)
    {
        $date = $this->normaliseDate($request->get('date'));

        $payments = $this->paymentsForDate($date);
        [$cashSales, $cardSales, $upiSales, $creditSales, $netSales] = $this->splitPayments($payments);

        $reconciliation = RegisterReconciliation::where('parent_id', parentId())
            ->whereDate('reconciliation_date', $date)
            ->first();

        $expectedCash = $cashSales;
        $actualCash = is_numeric($request->get('actual_cash'))
            ? (float) $request->get('actual_cash')
            : ($reconciliation ? (float) $reconciliation->actual_cash : $expectedCash);
        $discrepancy = round($actualCash - $expectedCash, 2);

        return view('reconciliation.index', compact(
            'date',
            'expectedCash',
            'actualCash',
            'netSales',
            'discrepancy',
            'cashSales',
            'cardSales',
            'upiSales',
            'creditSales',
            'reconciliation',
            'payments'
        ));
    }

    /**
     * Store register reconciliation audit details.
     * Expected cash and net sales are recomputed server-side; only the counted cash comes from the user.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'reconciliation_date' => 'required|date',
            'actual_cash' => 'required|numeric|min:0',
            'closing_notes' => 'nullable|string|max:5000',
        ]);

        $parentId = parentId();
        $date = $this->normaliseDate($validated['reconciliation_date']);

        $payments = $this->paymentsForDate($date);
        [$cashSales, $cardSales, $upiSales, $otherSales, $netSales] = $this->splitPayments($payments);

        $actualCash = round((float) $validated['actual_cash'], 2);
        $discrepancy = round($actualCash - $cashSales, 2);

        $reconciliation = RegisterReconciliation::where('parent_id', $parentId)
            ->whereDate('reconciliation_date', $date)
            ->first() ?? new RegisterReconciliation();

        $reconciliation->parent_id = $parentId;
        $reconciliation->reconciliation_date = $date;
        $reconciliation->expected_cash = $cashSales;
        $reconciliation->actual_cash = $actualCash;
        $reconciliation->net_sales = $netSales;
        $reconciliation->discrepancy = $discrepancy;
        $reconciliation->payment_method_split = [
            'cash' => $cashSales,
            'card' => $cardSales,
            'upi' => $upiSales,
            'other' => $otherSales,
        ];
        $reconciliation->closing_notes = $validated['closing_notes'] ?? null;
        $reconciliation->status = $discrepancy == 0 ? 'balanced' : 'flagged';
        $reconciliation->finalized_by = auth()->id();
        $reconciliation->save();

        return redirect()->route('reconciliation.index', ['date' => $date])
            ->with('success', __('Register reconciliation submitted and audit trail saved successfully.'));
    }
}
