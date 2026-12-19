<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $number }}</title>
    @include('pdf.documents._styles')
</head>
<body>
    @include('pdf.documents._header', [
        'title' => \App\Services\GstCalculator::isTaxInvoice($invoice) ? 'TAX INVOICE' : 'INVOICE',
        'meta' => [
            'Invoice' => $number,
            'Date' => \App\Services\ShopDocuments::date($shop, $invoice->invoice_date),
            'Due' => \App\Services\ShopDocuments::date($shop, $invoice->due_date),
            'Status' => $status,
        ],
    ])

    @include('pdf.documents._customer', ['customer' => $customer, 'label' => 'Bill To'])

    <table class="items">
        <thead>
            <tr>
                <th style="width: 5%;">#</th>
                <th>Item</th>
                <th class="num" style="width: 9%;">Qty</th>
                <th class="num" style="width: 16%;">Rate</th>
                <th class="num" style="width: 10%;">Tax</th>
                <th class="num" style="width: 18%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($lines as $i => $line)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $line['description'] }}</td>
                    <td class="num">{{ rtrim(rtrim(number_format($line['quantity'], 2), '0'), '.') }}</td>
                    <td class="num">{{ $line['rate'] }}</td>
                    <td class="num">{{ $line['tax'] }}</td>
                    <td class="num">{{ $line['total'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted" style="text-align: center;">No items</td></tr>
            @endforelse
        </tbody>
    </table>

    <table style="margin-top: 10px;">
        <tr>
            <td style="width: 55%; vertical-align: top;">
                @if (count($payments))
                    <div style="font-weight: bold; margin-bottom: 4px;">Payments</div>
                    <table class="items">
                        <tr><th>Date</th><th>Mode</th><th class="num">Amount</th></tr>
                        @foreach ($payments as $p)
                            <tr><td>{{ $p['date'] }}</td><td>{{ $p['type'] }}</td><td class="num">{{ $p['amount'] }}</td></tr>
                        @endforeach
                    </table>
                @endif
            </td>
            <td style="width: 45%; vertical-align: top;">
                <table class="totals">
                    <tr><td>Subtotal</td><td class="num">{{ $summary['sub_total'] }}</td></tr>
                    <tr><td>Tax</td><td class="num">{{ $summary['tax'] }}</td></tr>
                    <tr class="grand"><td>Total</td><td class="num">{{ $summary['total'] }}</td></tr>
                    <tr><td>Paid</td><td class="num">{{ $summary['paid'] }}</td></tr>
                    <tr><td><strong>Balance Due</strong></td><td class="num"><strong>{{ $summary['due'] }}</strong></td></tr>
                </table>
            </td>
        </tr>
    </table>

    @include('invoice.partials.gst_summary', ['invoice' => $invoice, 'currency' => '₹', 'showTitle' => false])

    @php($upi = \App\Services\UpiPayment::forInvoice($invoice, 110))
    @if ($upi)
        <table style="width:100%;margin-top:8px;">
            <tr>
                <td style="width:120px;vertical-align:top;"><img src="{{ $upi['qr_svg_data_uri'] }}" width="110" height="110" alt="UPI QR"></td>
                <td style="vertical-align:middle;font-size:12px;">
                    <strong>Pay {{ $upi['amount_due'] }} by UPI</strong><br>
                    Scan with any UPI app &middot; {{ $upi['upi_id'] }}
                </td>
            </tr>
        </table>
    @endif

    @include('pdf.documents._tracking', ['qrSize' => 110])

    <div class="footer">
        @if ($shop['footer_title'] !== '')<div><strong>{{ $shop['footer_title'] }}</strong></div>@endif
        @if ($shop['footer_notes'] !== '')<div>{{ $shop['footer_notes'] }}</div>@endif
        <div>Thank you for your business! &middot; {{ $shop['name'] }}</div>
    </div>
</body>
</html>
