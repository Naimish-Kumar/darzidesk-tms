<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Expense;
use App\Models\Invoice;
use Illuminate\Http\Request;

class FinancialDashboardController extends Controller
{
    public function index()
    {
        $parentId = parentId();

        $orders = Order::where('parent_id', $parentId)->latest()->get();
        $expenses = Expense::where('parent_id', $parentId)->get();
        $invoices = Invoice::with(['items', 'payments', 'customers'])
            ->where('parent_id', $parentId)
            ->orderBy('id', 'desc')
            ->get();

        // Revenue comes from invoices (items x qty + tax); orders carry no amount.
        $totalRevenue = round((float) $invoices->sum(function ($invoice) {
            return $invoice->getInvoiceTotalAmount();
        }), 2);
        $totalCollected = round((float) $invoices->sum(function ($invoice) {
            return $invoice->getPaidAmount();
        }), 2);
        $totalExpenses = round((float) $expenses->sum('amount'), 2);
        $netProfit = $totalRevenue - $totalExpenses;

        return view('financials.index', compact('totalRevenue', 'totalCollected', 'totalExpenses', 'netProfit', 'orders', 'expenses', 'invoices'));
    }
}
