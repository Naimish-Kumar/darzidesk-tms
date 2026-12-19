<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment & Checkout - {{ env('APP_NAME', 'DarziDesk') }}</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;500;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0" rel="stylesheet">
    <style>
        :root {
            --primary-teal: #006A67;
            --accent-teal: #26A69A;
            --dark-navy: #0B1C30;
            --bg-light: #F4F7F9;
            --card-border: #E2E8F0;
            --text-dark: #1E293B;
            --text-muted: #64748B;
            --font-main: 'Hanken Grotesk', sans-serif;
            --font-code: 'JetBrains Mono', monospace;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: var(--font-main);
            background: var(--bg-light);
            color: var(--text-dark);
            display: flex;
            min-height: 100vh;
        }

        .sidebar {
            width: 240px; background: #FFFFFF; border-right: 1px solid var(--card-border);
            display: flex; flex-direction: column; justify-content: space-between;
            padding: 24px 16px; position: fixed; top: 0; bottom: 0; left: 0; z-index: 100;
        }

        .brand-box h2 { font-size: 20px; font-weight: 800; color: var(--primary-teal); }
        .brand-box span { font-size: 9px; font-weight: 800; letter-spacing: 1.5px; color: var(--text-muted); display: block; margin-top: 2px; }

        .nav-list { list-style: none; margin-top: 24px; }
        .nav-item { margin-bottom: 4px; }

        .nav-link {
            display: flex; align-items: center; gap: 12px;
            padding: 10px 12px; border-radius: 10px; font-size: 13.5px; font-weight: 600;
            color: var(--text-dark); text-decoration: none; transition: all 0.2s;
        }

        .nav-link.active { background: #E6FFFA; color: var(--primary-teal); font-weight: 700; border-left: 3px solid var(--primary-teal); }

        .main-wrapper { margin-left: 240px; flex: 1; display: flex; flex-direction: column; }

        .top-header {
            height: 64px; background: #FFFFFF; border-bottom: 1px solid var(--card-border);
            display: flex; align-items: center; justify-content: space-between; padding: 0 28px;
            position: sticky; top: 0; z-index: 90;
        }

        .search-bar {
            background: #F1F5F9; border-radius: 20px; padding: 6px 16px;
            display: flex; align-items: center; gap: 8px; width: 340px;
        }

        .search-bar input { border: none; background: transparent; outline: none; font-family: var(--font-main); font-size: 12.5px; width: 100%; }

        .header-right { display: flex; align-items: center; gap: 16px; }

        .content-area { padding: 24px 28px; flex: 1; }

        .checkout-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 28px; }

        .order-review-card {
            background: #FFFFFF; border: 1px solid var(--card-border);
            border-radius: 18px; padding: 24px; display: flex; flex-direction: column; justify-content: space-between;
        }

        .order-review-top { margin-bottom: 20px; }
        .order-title-row { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px; }
        .order-title-row h3 { font-size: 15px; font-weight: 800; }
        .order-meta { font-size: 12px; color: var(--text-muted); margin-top: 2px; }

        .tag-pills { display: flex; gap: 6px; }
        .t-pill { font-size: 9.5px; font-weight: 800; padding: 3px 8px; border-radius: 6px; }
        .t-pill-draft { background: #EDF2F7; color: #4A5568; }
        .t-pill-txn { background: #E6FFFA; color: var(--primary-teal); }

        .customer-mini-box {
            background: #F8FAFC; border: 1px solid var(--card-border);
            border-radius: 12px; padding: 14px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;
        }

        .cust-left { display: flex; align-items: center; gap: 12px; }
        .cust-avatar { width: 38px; height: 38px; border-radius: 50%; background: #E2E8F0; color: var(--primary-teal); display: flex; align-items: center; justify-content: center; }

        .cust-name { font-size: 13.5px; font-weight: 800; }
        .cust-sub { font-size: 11.5px; color: var(--text-muted); }

        .edit-link { font-size: 12px; font-weight: 700; color: var(--primary-teal); text-decoration: none; }

        .items-header { font-size: 13px; font-weight: 800; margin-bottom: 12px; }

        .order-items-list { display: flex; flex-direction: column; gap: 12px; margin-bottom: 24px; }

        .item-row-card {
            border: 1px solid var(--card-border); border-radius: 12px; padding: 14px;
            display: flex; gap: 14px; justify-content: space-between; align-items: center;
        }

        .item-img { width: 52px; height: 52px; border-radius: 8px; object-fit: cover; }

        .item-info h5 { font-size: 13.5px; font-weight: 800; margin-bottom: 2px; }
        .item-info p { font-size: 11.5px; color: var(--text-muted); margin-bottom: 6px; }

        .measure-tags { display: flex; gap: 6px; }
        .m-tag { font-size: 9.5px; font-weight: 800; background: #E2E8F0; color: var(--text-dark); padding: 2px 6px; border-radius: 4px; }

        .item-price-qty { text-align: right; }
        .item-price { font-family: var(--font-code); font-size: 14px; font-weight: 800; color: var(--text-dark); }
        .item-qty { font-size: 11px; color: var(--text-muted); margin-top: 2px; }

        .coupon-box {
            background: #F8FAFC; border: 1px solid var(--card-border); border-radius: 12px;
            padding: 12px 16px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;
        }

        .toggle-switch { width: 36px; height: 20px; background: #CBD5E1; border-radius: 10px; position: relative; cursor: pointer; }
        .toggle-switch.on { background: var(--primary-teal); }
        .toggle-knob { width: 16px; height: 16px; background: #FFF; border-radius: 50%; position: absolute; top: 2px; left: 2px; transition: all 0.2s; }
        .toggle-switch.on .toggle-knob { left: 18px; }

        .totals-breakdown { border-top: 1px solid var(--card-border); padding-top: 16px; }
        .t-line { display: flex; justify-content: space-between; font-size: 12.5px; margin-bottom: 8px; }

        .grand-total-line { display: flex; justify-content: space-between; align-items: flex-end; pt-3; border-top: 1px solid var(--card-border); margin-top: 12px; }
        .grand-val { font-family: var(--font-code); font-size: 22px; font-weight: 800; color: var(--primary-teal); }

        .payment-methods-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 20px; }

        .pm-card {
            background: #FFFFFF; border: 1.5px solid var(--card-border);
            border-radius: 14px; padding: 20px 14px; text-align: center; cursor: pointer; transition: all 0.2s;
        }

        .pm-card.selected { border-color: var(--primary-teal); background: #FAFDFD; box-shadow: 0 0 0 1px var(--primary-teal); }

        .pm-icon { font-size: 24px; color: var(--primary-teal); margin-bottom: 8px; }
        .pm-label { font-size: 12.5px; font-weight: 700; color: var(--text-dark); }

        .numpad-box {
            background: #FFFFFF; border: 1px solid var(--card-border);
            border-radius: 18px; padding: 20px; margin-bottom: 20px;
        }

        .amt-received-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; }
        .amt-received-label { font-size: 12px; font-weight: 700; color: var(--text-muted); }
        .amt-received-val { font-family: var(--font-code); font-size: 26px; font-weight: 800; color: var(--primary-teal); }

        .preset-btns-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 16px; }
        .btn-preset {
            background: #F8FAFC; border: 1px solid var(--card-border); border-radius: 8px;
            padding: 8px; font-size: 12px; font-weight: 700; cursor: pointer; text-align: center;
        }

        .keypad-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }

        .key-btn {
            background: #F8FAFC; border: 1px solid var(--card-border); border-radius: 10px;
            height: 48px; font-size: 16px; font-weight: 800; font-family: var(--font-code);
            display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.1s;
        }

        .key-btn:active { background: #E2E8F0; }
        .key-btn-backspace { background: #FEE2E2; color: #E53E3E; }

        .change-return-box {
            background: #EBF8FF; border: 1px solid #BAE6FD; border-radius: 12px;
            padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;
        }

        .change-lbl { font-size: 13px; font-weight: 700; color: var(--text-dark); }
        .change-val { font-family: var(--font-code); font-size: 20px; font-weight: 800; color: var(--primary-teal); }

        .btn-complete-txn {
            width: 100%; background: var(--primary-teal); color: #FFF; border: none;
            padding: 14px; border-radius: 12px; font-size: 14px; font-weight: 800;
            display: flex; align-items: center; justify-content: center; gap: 8px; cursor: pointer; margin-bottom: 14px;
        }

        .print-email-links { display: flex; justify-content: center; gap: 20px; font-size: 12px; font-weight: 700; color: var(--text-muted); }
        .print-email-links a { color: var(--text-muted); text-decoration: none; display: flex; align-items: center; gap: 4px; }
    </style>
</head>
<body>

    <!-- Sidebar Nav -->
    <aside class="sidebar">
        <div>
            <div class="brand-box">
                <img src="{{ asset('assets/images/logo_wide.png') }}" alt="DarziDesk" style="height: 32px;">
                <span>ENTERPRISE SUITE</span>
            </div>

            <ul class="nav-list">
                <li class="nav-item">
                    <a href="{{ route('dashboard') }}" class="nav-link">
                        <span class="material-symbols-outlined">dashboard</span>
                        Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('profile.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">storefront</span>
                        Business Profile
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('pos.index') }}" class="nav-link active">
                        <span class="material-symbols-outlined">shopping_cart</span>
                        Orders
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('production.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">cut</span>
                        Production
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('inventory.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">inventory_2</span>
                        Inventory
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('staff.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">group</span>
                        Staff
                    </a>
                </li>
            </ul>
        </div>
    </aside>

    <!-- Main Wrapper -->
    <div class="main-wrapper">
        <!-- Top Header -->
        <header class="top-header">
            <div style="font-size:15px; font-weight:800;">{{ __('Counter Checkout') }}</div>
        </header>

        <!-- Content Area -->
        <main class="content-area">
            @if (session('success'))
                <div style="background:#E6FFFA; color:#006A67; padding:10px 14px; border-radius:8px; font-weight:700; font-size:13px; margin-bottom:16px;">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div style="background:#FEE2E2; color:#E53E3E; padding:10px 14px; border-radius:8px; font-weight:700; font-size:13px; margin-bottom:16px;">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div style="background:#FEE2E2; color:#E53E3E; padding:10px 14px; border-radius:8px; font-weight:700; font-size:13px; margin-bottom:16px;">{{ $errors->first() }}</div>
            @endif

            @if (!$invoice)
                <div class="order-review-card">
                    <div class="order-review-top">
                        <h3>{{ __('Select an invoice to collect payment') }}</h3>
                        @if ($openInvoices->isEmpty())
                            <div style="padding:30px 0; text-align:center; color:var(--text-muted); font-size:13px;">
                                {{ __('There are no unpaid invoices. Create an invoice for an order first.') }}
                                <div style="margin-top:12px;"><a href="{{ route('invoice.index') }}" class="edit-link">{{ __('Go to invoices') }}</a></div>
                            </div>
                        @else
                            <div class="order-items-list" style="margin-top:14px;">
                                @foreach ($openInvoices as $inv)
                                    <a href="{{ route('checkout.index', ['invoice_id' => $inv->id]) }}" class="item-row-card" style="text-decoration:none; color:inherit;">
                                        <div class="item-info">
                                            <h5>{{ invoicePrefix() . $inv->invoice_id }}</h5>
                                            <p>{{ $inv->customers->name ?? __('Walk-in Client') }} &bull; {{ !empty($inv->invoice_date) ? dateFormat($inv->invoice_date) : '' }}</p>
                                        </div>
                                        <div class="item-price-qty">
                                            <div class="item-price">{{ priceFormat($inv->getInvoiceDueAmount()) }}</div>
                                            <div class="item-qty">{{ __('Due') }}</div>
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @else
                @php
                    $subTotal = $invoice->getInvoiceSubTotalAmount();
                    $taxTotal = $invoice->getInvoiceTotalTax();
                    $grandTotal = $invoice->getInvoiceTotalAmount();
                    $paidTotal = $invoice->getPaidAmount();
                    $dueTotal = max(0, $invoice->getInvoiceDueAmount());
                @endphp
                <div class="checkout-grid">
                    <!-- Left: Invoice Review -->
                    <div class="order-review-card">
                        <div class="order-review-top">
                            <div class="order-title-row">
                                <div>
                                    <h3>{{ __('Invoice Review') }}</h3>
                                    <div class="order-meta">{{ invoicePrefix() . $invoice->invoice_id }} &bull; {{ !empty($invoice->invoice_date) ? dateFormat($invoice->invoice_date) : '' }}</div>
                                </div>
                                <div class="tag-pills">
                                    <span class="t-pill t-pill-txn">{{ strtoupper(\App\Models\Invoice::$status[$invoice->status] ?? $invoice->status) }}</span>
                                </div>
                            </div>

                            <div class="customer-mini-box">
                                <div class="cust-left">
                                    <div class="cust-avatar">
                                        <span class="material-symbols-outlined">person</span>
                                    </div>
                                    <div>
                                        <div class="cust-name">{{ $invoice->customers->name ?? __('Walk-in Client') }}</div>
                                        <div class="cust-sub">{{ $invoice->customers->phone_number ?? '' }}</div>
                                    </div>
                                </div>
                                <a href="{{ route('checkout.index') }}" class="edit-link">{{ __('Change') }}</a>
                            </div>

                            <div class="items-header">{{ __('Items') }} ({{ $invoice->items->count() }})</div>
                            <div class="order-items-list">
                                @forelse ($invoice->items as $item)
                                    <div class="item-row-card">
                                        <div class="item-info">
                                            <h5>{{ $item->clothTypes->title ?? __('Item') }}</h5>
                                            <p>{{ $item->note }}</p>
                                        </div>
                                        <div class="item-price-qty">
                                            <div class="item-price">{{ priceFormat($item->amount * $item->quantity) }}</div>
                                            <div class="item-qty">{{ __('Qty') }}: {{ $item->quantity }}</div>
                                        </div>
                                    </div>
                                @empty
                                    <div style="color:var(--text-muted); font-size:13px;">{{ __('This invoice has no items yet.') }}</div>
                                @endforelse
                            </div>
                        </div>

                        <div class="totals-breakdown">
                            <div class="t-line">
                                <span style="color:var(--text-muted);">{{ __('Subtotal') }}</span>
                                <span style="font-weight:700;">{{ priceFormat($subTotal) }}</span>
                            </div>
                            <div class="t-line">
                                <span style="color:var(--text-muted);">{{ __('Tax') }}</span>
                                <span style="font-weight:700;">{{ priceFormat($taxTotal) }}</span>
                            </div>
                            <div class="t-line">
                                <span style="color:var(--text-muted);">{{ __('Already Paid') }}</span>
                                <span style="font-weight:700;">{{ priceFormat($paidTotal) }}</span>
                            </div>
                            <div class="grand-total-line">
                                <span style="font-size:13px; font-weight:800; color:var(--text-dark);">{{ __('Amount Due') }}</span>
                                <span class="grand-val">{{ priceFormat($dueTotal) }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Payment -->
                    <div>
                        @if ($dueTotal <= 0)
                            <div class="numpad-box" style="text-align:center; font-weight:700;">{{ __('This invoice is fully paid.') }}</div>
                        @else
                            <form action="{{ route('checkout.process') }}" method="POST">
                                @csrf
                                <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">

                                <div style="font-size:13px; font-weight:800; margin-bottom:10px;">{{ __('Payment Method') }}</div>
                                <select name="payment_method" class="notes-textarea" style="width:100%; height:42px; margin-bottom:16px; padding:8px;" required>
                                    @foreach ($paymentMethods as $key => $label)
                                        <option value="{{ $key }}" @selected(old('payment_method', 'cash') == $key)>{{ __($label) }}</option>
                                    @endforeach
                                </select>

                                <div class="numpad-box">
                                    <div class="amt-received-row">
                                        <span class="amt-received-label">{{ __('Amount Received') }}</span>
                                    </div>
                                    <input type="number" name="amount_received" id="amount_received" step="0.01" min="0.01" required
                                        value="{{ old('amount_received', number_format($dueTotal, 2, '.', '')) }}"
                                        style="width:100%; height:46px; font-size:20px; font-weight:800; padding:6px 10px; border:1px solid #E2E8F0; border-radius:8px;">
                                </div>

                                <div class="change-return-box">
                                    <span class="change-lbl">{{ __('Change to Return') }}</span>
                                    <span class="change-val" id="change_val">0.00</span>
                                </div>

                                <textarea name="notes" class="notes-textarea" placeholder="{{ __('Notes (optional)') }}" style="width:100%; margin-bottom:12px;">{{ old('notes') }}</textarea>

                                <button type="submit" class="btn-complete-txn">
                                    <span class="material-symbols-outlined">check_circle</span>
                                    {{ __('Record Payment') }}
                                </button>
                            </form>
                            <script>
                                (function () {
                                    var due = {{ json_encode(round($dueTotal, 2)) }};
                                    var input = document.getElementById('amount_received');
                                    var out = document.getElementById('change_val');
                                    function update() {
                                        var v = parseFloat(input.value || '0');
                                        out.textContent = Math.max(0, v - due).toFixed(2);
                                    }
                                    input.addEventListener('input', update);
                                    update();
                                })();
                            </script>
                        @endif

                        <div class="print-email-links">
                            <a href="{{ route('invoice.show', \Illuminate\Support\Facades\Crypt::encrypt($invoice->id)) }}">{{ __('Open Invoice') }}</a>
                        </div>
                    </div>
                </div>
            @endif
        </main>
    </div>

</body>
</html>
