<?php

namespace App\Http\Controllers;

use App\Models\ClothType;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Http\Request;

class PosController extends Controller
{
    public function index()
    {
        if (\Auth::user()->type === 'customer'
            || !\App\Http\Middleware\EnsureApiPermission::allows(\Auth::user(), ['manage invoice', 'create invoice'])) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
        $customers = User::where('parent_id', parentId())->where('type', 'customer')->get();
        $clothTypes = ClothType::where('parent_id', parentId())->get();
        $taxes = Tax::where('parent_id', parentId())->get();
        $invoiceNumber = $this->invoiceNumber();

        return view('pos.index', compact('customers', 'clothTypes', 'taxes', 'invoiceNumber'));
    }

    public function store(Request $request)
    {
        if (\Auth::user()->type === 'customer'
            || !\App\Http\Middleware\EnsureApiPermission::allows(\Auth::user(), ['create invoice'])) {
            return response()->json(['success' => false, 'code' => 'forbidden', 'message' => __('Permission denied.')], 403);
        }

        $request->validate([
            'customer_id' => 'nullable',
            'items' => 'required|array|min:1',
            'items.*.cloth_type_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.amount' => 'required|numeric|min:0',
            'items.*.tax' => 'nullable',
            'advance_payment' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:50',
            'payment_notes' => 'nullable|string',
        ]);

        // Cloth types must be this shop's (ClothType carries the shop scope).
        $clothTypeIds = collect($request->items)->pluck('cloth_type_id')->map(function ($id) {
            return (int) $id;
        })->unique();
        if (ClothType::whereIn('id', $clothTypeIds)->count() !== $clothTypeIds->count()) {
            return response()->json(['success' => false, 'message' => __('Cloth type not found.')], 422);
        }

        // The customer must be a customer of this shop.
        $customerId = $request->customer_id;
        if (!empty($customerId)
            && !User::where('id', $customerId)->where('parent_id', parentId())->where('type', 'customer')->exists()) {
            return response()->json(['success' => false, 'message' => __('Customer not found.')], 422);
        }
        if (empty($customerId)) {
            // One walk-in record per shop, with an unusable random password (it must never be able to log in).
            $walkIn = User::firstOrCreate(
                ['email' => 'walkin+' . parentId() . '@darzidesk.local'],
                [
                    'name' => 'Walk-in Client',
                    'parent_id' => parentId(),
                    'password' => \Hash::make(\Illuminate\Support\Str::random(40)),
                    'type' => 'customer',
                    'phone_number' => '0000000000',
                ]
            );
            $customerId = $walkIn->id;
        }

        // Number allocation and every insert of the sale share one transaction (DocumentNumber
        // locks the shop row so two terminals can't take the same invoice number).
        $createdInvoice = \App\Services\DocumentNumber::createInvoice((int) parentId(), function (int $number) use ($request, $customerId) {
            $invoice = Invoice::create([
                'invoice_id' => $number,
                'customer_id' => $customerId,
                'invoice_date' => now()->format('Y-m-d'),
                'due_date' => now()->addDays(7)->format('Y-m-d'),
                'status' => 'unpaid',
            ]);

            $totalAmount = 0;
            foreach ($request->items as $item) {
                $subTotal = floatval($item['amount']) * floatval($item['quantity']);
                $taxAmount = 0;

                if (!empty($item['tax'])) {
                    $taxRate = getTaxRate($item['tax']);
                    $taxAmount = ($taxRate / 100) * $subTotal;
                }

                $totalAmount += ($subTotal + $taxAmount);

                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'cloth_type_id' => $item['cloth_type_id'],
                    'quantity' => $item['quantity'],
                    'amount' => $item['amount'],
                    'tax' => $item['tax'] ?? null,
                    'parent_id' => parentId(),
                ]);
            }

            // Record payment if advance is received
            $advance = floatval($request->advance_payment ?? 0);
            if ($advance > 0) {
                InvoicePayment::addPayment([
                    'invoice_id' => $invoice->id,
                    'amount' => $advance,
                    'payment_type' => $request->payment_method ?? 'Cash',
                    'transaction_id' => 'POS-' . time(),
                    'notes' => $request->payment_notes ?? 'POS Advance Payment',
                    'payment_status' => $advance >= $totalAmount ? 'Completed' : 'Partial',
                ]);

                $invoice->status = $advance >= $totalAmount ? 'paid' : 'partial_paid';
                $invoice->save();
            }

            return $invoice;
        }, null, 1001);

        $customer = User::where('id', $customerId)->where('parent_id', parentId())->first();

        return response()->json([
            'success' => true,
            'message' => __('POS Invoice created and completed successfully.'),
            'invoice_id' => $createdInvoice->id,
            'invoice_number' => invoicePrefix() . $createdInvoice->invoice_id,
            'encrypted_id' => encrypt($createdInvoice->id),
            'customer_name' => $customer ? $customer->name : 'Walk-in Client',
            'customer_phone' => $customer ? $customer->phone_number : '',
            'total_amount' => number_format($createdInvoice->getTotal(), 2),
        ]);
    }

    private function invoiceNumber()
    {
        // Preview only: the sale allocates its number again (collision-safe) when it is saved.
        return \App\Services\DocumentNumber::peek(\App\Services\DocumentNumber::INVOICE, (int) parentId(), 1001);
    }
}
