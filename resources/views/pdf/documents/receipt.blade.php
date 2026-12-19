<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Payment Receipt {{ $receiptNumber }}</title>
    @include('pdf.documents._styles')
</head>
<body>
    @include('pdf.documents._header', [
        'title' => 'PAYMENT RECEIPT',
        'meta' => [
            'Receipt' => $receiptNumber,
            'Invoice' => $number,
            'Date' => $payment['date'],
        ],
    ])

    @include('pdf.documents._customer', ['customer' => $customer, 'label' => 'Received From'])

    <div class="box" style="text-align: center; margin-bottom: 12px;">
        <div class="muted">Amount Received</div>
        <div style="font-size: 22px; font-weight: bold; color: #006A67;">{{ $payment['amount'] }}</div>
        <div><span class="badge">{{ $payment['type'] ?: 'Payment' }}</span></div>
    </div>

    <table class="totals">
        @if ($payment['reference'] !== '')
            <tr><td class="muted">Reference</td><td class="num">{{ $payment['reference'] }}</td></tr>
        @endif
        @if ($payment['notes'] !== '')
            <tr><td class="muted">Notes</td><td class="num">{{ $payment['notes'] }}</td></tr>
        @endif
        <tr><td>Invoice Total</td><td class="num">{{ $summary['total'] }}</td></tr>
        <tr><td>Total Paid</td><td class="num">{{ $summary['paid'] }}</td></tr>
        <tr class="grand"><td>Balance Due</td><td class="num">{{ $summary['due'] }}</td></tr>
    </table>

    @include('pdf.documents._tracking', ['qrSize' => 100])

    <div class="footer">
        <div>This is a computer generated receipt. &middot; {{ $shop['name'] }}</div>
    </div>
</body>
</html>
