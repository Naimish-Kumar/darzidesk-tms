<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ShopRecords;
use App\Http\Controllers\Controller;
use App\Models\ClothType;
use App\Models\Expense;
use App\Models\InvoicePayment;
use App\Models\Measurement;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    use ShopRecords;

    public function index()
    {
        $user = Auth::user();
        $result = [];
        $currency_symbol = settings()['CURRENCY_SYMBOL'] ?? '₹';

        if ($user->type == 'super admin') {
            // Super Admin features can be added here if needed
            return response()->json(['success' => false, 'message' => 'Super Admin dashboard not implemented yet for mobile.']);
        } elseif ($user->type == 'employee') {
            $result['stats'] = [
                'total_customer' => [
                    'label' => 'Total Customers',
                    'value' => (string) ($stat = User::where('parent_id', parentId())->where('type', 'customer')->count()),
                    'raw_value' => (float) $stat,
                    'icon' => 'people',
                ],
                'total_measurement' => [
                    'label' => 'My Measurements',
                    'value' => (string) ($stat = Measurement::where('responsible', $user->id)->count()),
                    'raw_value' => (float) $stat,
                    'icon' => 'straighten',
                ],
                'total_order' => [
                    'label' => 'My Orders',
                    'value' => (string) ($stat = Order::where('responsible', $user->id)->count()),
                    'raw_value' => (float) $stat,
                    'icon' => 'shopping_bag',
                ],
                'today_orders' => [
                    'label' => "Today's Orders",
                    'value' => (string) ($stat = Order::where('responsible', $user->id)->whereDate('order_date', Carbon::today())->count()),
                    'raw_value' => (float) $stat,
                    'icon' => 'today',
                ],
            ];
            $result['chart_data'] = $this->totalOrderStatus();
            $result['recent_orders'] = $this->getRecentOrders($user);
        } elseif ($user->type == 'customer') {
            $result['stats'] = [
                'total_measurement' => [
                    'label' => 'My Measurements',
                    'value' => (string) ($stat = Measurement::where('customer', $user->id)->count()),
                    'raw_value' => (float) $stat,
                    'icon' => 'straighten',
                ],
                'total_order' => [
                    'label' => 'My Orders',
                    'value' => (string) ($stat = Order::where('customer_id', $user->id)->count()),
                    'raw_value' => (float) $stat,
                    'icon' => 'shopping_bag',
                ],
                'paid_amount' => [
                    'label' => 'Paid Amount',
                    'value' => $currency_symbol . number_format($stat = (float) $this->getCustomerAmount($user->id, 'paid'), 2),
                    'raw_value' => round($stat, 2),
                    'icon' => 'check_circle',
                ],
                'unpaid_amount' => [
                    'label' => 'Unpaid Amount',
                    'value' => $currency_symbol . number_format($stat = (float) $this->getCustomerAmount($user->id, 'unpaid'), 2),
                    'raw_value' => round($stat, 2),
                    'icon' => 'error_outline',
                ],
            ];
            $result['recent_orders'] = $this->getRecentOrders($user);
        } else {
            // Owner / Manager
            $totalOrders = Order::where('parent_id', parentId())->count();
            $thisMonthOrders = Order::where('parent_id', parentId())
                ->whereMonth('created_at', Carbon::now()->month)
                ->whereYear('created_at', Carbon::now()->year)
                ->count();

            $monthlyIncome = InvoicePayment::whereHas('Invoice', function ($q) {
                    $q->where('parent_id', parentId());
                })
                ->where(function ($q) {
                    $q->whereNull('payment_status')->orWhereNotIn('payment_status', ['pending', 'Pending', 'reject', 'Reject', 'rejected', 'failed']);
                })
                ->whereMonth('payment_date', Carbon::now()->month)
                ->whereYear('payment_date', Carbon::now()->year)
                ->sum('amount');

            $activeFittings = Order::where('parent_id', parentId())
                ->whereIn('status', ['pending', 'in_progress', 'on_hold', 'ready_for_delivery'])
                ->count();
            $scheduledToday = Order::where('parent_id', parentId())
                ->whereDate('deadline_date', Carbon::today())
                ->count();

            $totalCustomers = User::where('parent_id', parentId())->where('type', 'customer')->count();

            $result['stats'] = [
                'total_orders' => [
                    'label' => 'Total Orders',
                    'value' => (string) $totalOrders,
                    'raw_value' => (float) $totalOrders,
                    'subtext' => '+' . $thisMonthOrders . ' this month',
                    'icon' => 'shopping_bag_outlined',
                ],
                'revenue' => [
                    'label' => 'Monthly Revenue',
                    'value' => $currency_symbol . number_format($monthlyIncome, 0),
                    'raw_value' => round((float) $monthlyIncome, 2),
                    'subtext' => 'This month',
                    'icon' => 'account_balance_wallet_outlined',
                ],
                'active_fittings' => [
                    'label' => 'Active Fittings',
                    'value' => (string) $activeFittings,
                    'raw_value' => (float) $activeFittings,
                    'subtext' => $scheduledToday . ' scheduled today',
                    'icon' => 'checkroom_rounded',
                ],
                'customers' => [
                    'label' => 'Total Clients',
                    'value' => (string) $totalCustomers,
                    'raw_value' => (float) $totalCustomers,
                    'subtext' => 'Registered clients',
                    'icon' => 'people_outline_rounded',
                ],
            ];
            $result['chart_data'] = $this->incomeByMonth();
            $result['recent_orders'] = $this->getRecentOrders($user);
        }

        return response()->json([
            'success' => true,
            'data' => array_merge([
                'welcome_message' => "Welcome Back, " . $user->name,
                'currency_symbol' => $currency_symbol,
            ], $result),
            'currency_symbol' => $currency_symbol,
        ]);
    }

    private function getRecentOrders($user)
    {
        $currency_symbol = settings()['CURRENCY_SYMBOL'] ?? '₹';
        $query = Order::with(array_merge(['customers'], $this->orderAmountRelations()))->orderBy('id', 'desc');

        if ($user->type == 'customer') {
            $query->where('customer_id', $user->id);
        } elseif ($user->type == 'employee') {
            $query->where('responsible', $user->id);
        } else {
            $query->where('parent_id', parentId());
        }

        return $query->limit(10)->get()->map(function ($order) use ($currency_symbol) {
            $customerName = $order->customers->name ?? 'Guest Customer';
            $garmentName = $order->clothTypes->title ?? 'Bespoke Garment';
            $amount = $this->orderAmount($order);

            return [
                'id' => $order->id,
                'order_id' => "#DD-" . str_pad($order->order_id ?: $order->id, 3, '0', STR_PAD_LEFT),
                'client_name' => $customerName,
                'customer_name' => $customerName,
                'garment' => $garmentName,
                'date' => $order->created_at ? $order->created_at->format('M d, h:i A') : 'Today',
                'status' => ucfirst(str_replace('_', ' ', $order->status ?? 'pending')),
                'status_slug' => $order->status ?? 'pending',
                'total_amount' => $currency_symbol . number_format($amount, 0),
                'amount' => $currency_symbol . number_format($amount, 0),
                'amount_value' => round((float) $amount, 2),
                'total_amount_value' => round((float) $amount, 2),
                'deadline_date' => $order->deadline_date,
            ];
        });
    }

    private function getCustomerAmount($customerId, $status)
    {
        return \DB::table('invoices')
            ->join('invoice_items', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->leftJoin('taxes', 'invoice_items.tax', '=', 'taxes.id')
            ->where('invoices.customer_id', $customerId)
            ->where('invoices.status', $status)
            ->selectRaw('
                    SUM(invoice_items.amount * invoice_items.quantity)
                    + SUM(COALESCE((invoice_items.amount * invoice_items.quantity) * taxes.rate / 100, 0)) as total
                ')
            ->value('total') ?? 0;
    }

    private function incomeByMonth()
    {
        $start = Carbon::now()->subMonths(5)->startOfMonth();
        $end = Carbon::now()->endOfMonth();

        $currentDate = $start->copy();
        $data = ['labels' => [], 'income' => [], 'expense' => []];

        while ($currentDate <= $end) {
            $data['labels'][] = $currentDate->format('M');
            $data['income'][] = InvoicePayment::whereHas('Invoice', function ($q) {
                    $q->where('parent_id', parentId());
                })
                ->where(function ($q) {
                    $q->whereNull('payment_status')->orWhereNotIn('payment_status', ['pending', 'Pending', 'reject', 'Reject', 'rejected', 'failed']);
                })
                ->whereMonth('payment_date', $currentDate->month)
                ->whereYear('payment_date', $currentDate->year)
                ->sum('amount');
            $data['expense'][] = Expense::where('parent_id', parentId())
                ->whereMonth('date', $currentDate->month)
                ->whereYear('date', $currentDate->year)
                ->sum('amount');
            $currentDate->addMonth();
        }

        return $data;
    }

    private function totalOrderStatus()
    {
        $start = Carbon::now()->subDays(6);
        $end = Carbon::now();

        $currentDate = $start->copy();
        $data = ['labels' => [], 'completed' => [], 'pending' => []];

        while ($currentDate <= $end) {
            $data['labels'][] = $currentDate->format('D');
            $data['completed'][] = Order::where('responsible', Auth::id())
                ->where('status', 'completed')
                ->whereDate('order_date', $currentDate->toDateString())
                ->count();
            $data['pending'][] = Order::where('responsible', Auth::id())
                ->where('status', 'pending')
                ->whereDate('order_date', $currentDate->toDateString())
                ->count();
            $currentDate->addDay();
        }

        return $data;
    }
}
