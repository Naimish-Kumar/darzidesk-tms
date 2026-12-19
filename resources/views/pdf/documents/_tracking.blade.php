@if (!empty($trackingUrl))
    <table class="qr" style="margin-top: 14px;">
        <tr>
            <td style="width: {{ $qrSize ?? 110 }}px;">
                @if (!empty($qr))<img src="{{ $qr }}" width="{{ $qrSize ?? 110 }}" height="{{ $qrSize ?? 110 }}" alt="QR">@endif
            </td>
            <td style="padding-left: 10px;">
                <div style="font-weight: bold;">Track your order live</div>
                <div class="muted">Scan the QR code or open:</div>
                <div class="link">{{ $trackingUrl }}</div>
            </td>
        </tr>
    </table>
@endif
