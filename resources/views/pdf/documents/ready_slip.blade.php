<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Order Ready {{ $number }}</title>
    @include('pdf.documents._styles')
</head>
<body>
    @include('pdf.documents._header', [
        'title' => 'ORDER READY',
        'meta' => [
            'Order' => $number,
            'Ordered' => $orderDate,
            'Due' => $deadline,
        ],
    ])

    <div class="box" style="text-align: center; margin-bottom: 12px; background: #f0fdfa;">
        <div style="font-size: 18px; font-weight: bold; color: #006A67;">Your order is ready for pickup!</div>
        <div class="muted">Please bring this slip (or show the QR code) when you collect your garments.</div>
    </div>

    @include('pdf.documents._customer', ['customer' => $customer, 'label' => 'Customer'])

    <table class="items">
        <tr><th>Garment</th><th class="num">Qty</th><th>Fabric</th></tr>
        <tr>
            <td>{{ $garment }}</td>
            <td class="num">{{ (int) $order->quantity }}</td>
            <td>{{ trim(($order->febric ?? '') . ' ' . ($order->febric_color ?? '')) ?: '-' }}</td>
        </tr>
    </table>

    @if ($summary)
        <table class="totals" style="margin-top: 10px;">
            <tr><td>Invoice</td><td class="num">{{ $summary['invoice'] }}</td></tr>
            <tr><td>Total</td><td class="num">{{ $summary['total'] }}</td></tr>
            <tr><td>Paid</td><td class="num">{{ $summary['paid'] }}</td></tr>
            <tr class="grand"><td>Balance Due at Pickup</td><td class="num">{{ $summary['due'] }}</td></tr>
        </table>
    @endif

    @include('pdf.documents._tracking', ['qrSize' => 120])

    <div class="footer">
        <div>{{ $shop['name'] }}@if ($shop['phone'] !== '') &middot; {{ $shop['phone'] }}@endif</div>
    </div>
</body>
</html>
