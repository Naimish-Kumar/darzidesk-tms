<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Carbon;

class ExecutiveAnalyticsController extends Controller
{
    /**
     * Display executive overview consolidated analytics dashboard.
     * Every figure is computed from this shop's own invoices, payments, expenses and orders.
     */
    public function index()
    {
        $parentId = parentId();

        $invoices = Invoice::with(['items', 'payments'])->where('parent_id', $parentId)->get();

        // Invoiced revenue = invoice items (amount x qty) + item taxes.
        $totalRevenue = round((float) $invoices->sum(function ($invoice) {
            return $invoice->getInvoiceTotalAmount();
        }), 2);

        // Money actually received (pending / rejected payments excluded by getPaidAmount()).
        $totalCollected = round((float) $invoices->sum(function ($invoice) {
            return $invoice->getPaidAmount();
        }), 2);

        $totalExpenses = round((float) Expense::where('parent_id', $parentId)->sum('amount'), 2);

        $totalOrders = Order::where('parent_id', $parentId)->count();
        $avgOrderValue = $totalOrders > 0 ? round($totalRevenue / $totalOrders, 2) : 0.00;

        // Net margin on invoiced revenue after recorded expenses.
        $profitMargin = $totalRevenue > 0 ? round((($totalRevenue - $totalExpenses) / $totalRevenue) * 100, 1) : 0.0;
        $collectionRate = $totalRevenue > 0 ? round(min(100, ($totalCollected / $totalRevenue) * 100), 1) : 0.0;

        $activeOrders = Order::where('parent_id', $parentId)
            ->whereNotIn('status', ['delivered', 'cancelled'])
            ->count();

        $branches = Branch::where('parent_id', $parentId)->get();

        // Revenue trend: invoiced revenue per month for the last 6 months.
        $revenueTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = Carbon::now()->startOfMonth()->subMonths($i);
            $revenueTrend[] = [
                'label' => $month->format('M Y'),
                'value' => round((float) $invoices->filter(function ($invoice) use ($month) {
                    return !empty($invoice->invoice_date)
                        && Carbon::parse($invoice->invoice_date)->format('Y-m') === $month->format('Y-m');
                })->sum(function ($invoice) {
                    return $invoice->getInvoiceTotalAmount();
                }), 2),
            ];
        }
        $maxTrend = max(1, max(array_column($revenueTrend, 'value')));

        // Top artisans: staff ranked by the orders they are responsible for, with the invoiced
        // value of those orders' invoices (only orders already linked to an invoice count).
        $invoiceTotals = $invoices->mapWithKeys(function ($invoice) {
            return [$invoice->id => $invoice->getInvoiceTotalAmount()];
        });
        $staffOrders = Order::where('parent_id', $parentId)
            ->where('responsible', '>', 0)
            ->get(['id', 'responsible', 'invoice', 'status']);

        $topArtisans = User::where('parent_id', $parentId)
            ->whereNotIn('type', ['customer', 'owner', 'super admin'])
            ->get()
            ->map(function ($u) use ($staffOrders, $invoiceTotals) {
                $orders = $staffOrders->where('responsible', $u->id);
                $invoiceIds = $orders->pluck('invoice')->filter()->unique();
                return (object) [
                    'name' => $u->name,
                    'title' => ucfirst($u->type),
                    'orders' => $orders->count(),
                    'completed' => $orders->whereIn('status', ['completed', 'ready_for_delivery', 'delivered'])->count(),
                    'revenue' => round((float) $invoiceIds->sum(function ($id) use ($invoiceTotals) {
                        return $invoiceTotals[$id] ?? 0;
                    }), 2),
                    'avatar' => !empty($u->profile) ? asset('storage/upload/profile/' . $u->profile) : asset('assets/images/onboarding_tailor.jpg'),
                ];
            })
            ->filter(function ($a) {
                return $a->orders > 0;
            })
            ->sortByDesc('orders')
            ->values()
            ->take(5)
            ->map(function ($a, $idx) {
                $a->rank = $idx + 1;
                return $a;
            });

        return view('executive.index', compact(
            'totalRevenue',
            'totalCollected',
            'totalExpenses',
            'totalOrders',
            'activeOrders',
            'avgOrderValue',
            'profitMargin',
            'collectionRate',
            'branches',
            'topArtisans',
            'revenueTrend',
            'maxTrend'
        ));
    }
}
