{{--
    GST "Tax Invoice" block (Wave2B). Reusable in the web invoice page and in PDFs (DomPDF-safe:
    plain tables + inline styles, no Bootstrap/JS needed).

    @include('invoice.partials.gst_summary', [
        'invoice'  => $invoice,           // App\Models\Invoice (required)
        'gst'      => $gst ?? null,       // optional precomputed App\Services\GstCalculator::summary($invoice)
        'currency' => 'Rs. ',             // optional; defaults to '₹' (DomPDF: use a font with ₹, e.g. DejaVu Sans, or 'Rs. ')
        'showTitle'=> true,               // optional; print the "Tax Invoice" heading
    ])

    Renders nothing for invoices without a GST snapshot (shops that are not GST registered).
--}}
@php
    $gst = $gst ?? \App\Services\GstCalculator::summary($invoice);
    $currency = $currency ?? '₹';
    $showTitle = $showTitle ?? true;
    $inter = ($gst['supply_type'] ?? null) === 'inter_state';
    $fmt = function ($v) use ($currency) {
        return $currency . number_format((float) $v, 2);
    };
    $cell = 'border:1px solid #d9d9d9;padding:4px 6px;font-size:12px;';
@endphp
@if (!empty($gst['registered']))
    <div class="gst-summary" style="width:100%;margin:8px 0;">
        @if ($showTitle)
            <h4 style="margin:0 0 6px 0;text-align:center;letter-spacing:1px;">{{ __('TAX INVOICE') }}</h4>
        @endif
        <table style="width:100%;border-collapse:collapse;margin-bottom:8px;">
            <tr>
                <td style="{{ $cell }}"><strong>{{ __('Supplier GSTIN') }}:</strong> {{ $gst['supplier_gstin'] }}</td>
                <td style="{{ $cell }}"><strong>{{ __('Customer GSTIN') }}:</strong> {{ $gst['customer_gstin'] ?: __('Unregistered') }}</td>
            </tr>
            <tr>
                <td style="{{ $cell }}"><strong>{{ __('Place of Supply') }}:</strong> {{ $gst['place_of_supply_label'] }}</td>
                <td style="{{ $cell }}"><strong>{{ __('Reverse Charge') }}:</strong> {{ __('No') }}</td>
            </tr>
        </table>

        <table style="width:100%;border-collapse:collapse;">
            <thead>
                <tr style="background:#f5f5f5;">
                    <th style="{{ $cell }}text-align:left;">#</th>
                    <th style="{{ $cell }}text-align:left;">{{ __('Description') }}</th>
                    <th style="{{ $cell }}text-align:left;">{{ __('HSN/SAC') }}</th>
                    <th style="{{ $cell }}text-align:right;">{{ __('Qty') }}</th>
                    <th style="{{ $cell }}text-align:right;">{{ __('Taxable Value') }}</th>
                    <th style="{{ $cell }}text-align:right;">{{ __('GST %') }}</th>
                    @if ($inter)
                        <th style="{{ $cell }}text-align:right;">{{ __('IGST') }}</th>
                    @else
                        <th style="{{ $cell }}text-align:right;">{{ __('CGST') }}</th>
                        <th style="{{ $cell }}text-align:right;">{{ __('SGST') }}</th>
                    @endif
                    <th style="{{ $cell }}text-align:right;">{{ __('Total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($gst['lines'] as $i => $line)
                    <tr>
                        <td style="{{ $cell }}">{{ $i + 1 }}</td>
                        <td style="{{ $cell }}">{{ $line['description'] }}</td>
                        <td style="{{ $cell }}">{{ $line['hsn_sac'] ?: '-' }}</td>
                        <td style="{{ $cell }}text-align:right;">{{ rtrim(rtrim(number_format($line['quantity'], 2), '0'), '.') }}</td>
                        <td style="{{ $cell }}text-align:right;">{{ $fmt($line['taxable_value']) }}</td>
                        <td style="{{ $cell }}text-align:right;">{{ rtrim(rtrim(number_format($line['rate'], 2), '0'), '.') }}%</td>
                        @if ($inter)
                            <td style="{{ $cell }}text-align:right;">{{ $fmt($line['igst']) }}</td>
                        @else
                            <td style="{{ $cell }}text-align:right;">{{ $fmt($line['cgst']) }}</td>
                            <td style="{{ $cell }}text-align:right;">{{ $fmt($line['sgst']) }}</td>
                        @endif
                        <td style="{{ $cell }}text-align:right;">{{ $fmt($line['total']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table style="width:100%;border-collapse:collapse;margin-top:8px;">
            <tr>
                <td style="vertical-align:top;width:55%;padding-right:8px;">
                    <table style="width:100%;border-collapse:collapse;">
                        <tr style="background:#f5f5f5;">
                            <th style="{{ $cell }}text-align:right;">{{ __('Rate') }}</th>
                            <th style="{{ $cell }}text-align:right;">{{ __('Taxable') }}</th>
                            @if ($inter)
                                <th style="{{ $cell }}text-align:right;">{{ __('IGST') }}</th>
                            @else
                                <th style="{{ $cell }}text-align:right;">{{ __('CGST') }}</th>
                                <th style="{{ $cell }}text-align:right;">{{ __('SGST') }}</th>
                            @endif
                        </tr>
                        @foreach ($gst['rate_summary'] as $row)
                            <tr>
                                <td style="{{ $cell }}text-align:right;">{{ rtrim(rtrim(number_format($row['rate'], 2), '0'), '.') }}%</td>
                                <td style="{{ $cell }}text-align:right;">{{ $fmt($row['taxable_value']) }}</td>
                                @if ($inter)
                                    <td style="{{ $cell }}text-align:right;">{{ $fmt($row['igst']) }}</td>
                                @else
                                    <td style="{{ $cell }}text-align:right;">{{ $fmt($row['cgst']) }}</td>
                                    <td style="{{ $cell }}text-align:right;">{{ $fmt($row['sgst']) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </table>
                </td>
                <td style="vertical-align:top;width:45%;">
                    <table style="width:100%;border-collapse:collapse;">
                        <tr><th style="{{ $cell }}text-align:left;">{{ __('Taxable Value') }}</th><td style="{{ $cell }}text-align:right;">{{ $fmt($gst['taxable_value']) }}</td></tr>
                        @if ($inter)
                            <tr><th style="{{ $cell }}text-align:left;">{{ __('IGST') }}</th><td style="{{ $cell }}text-align:right;">{{ $fmt($gst['igst']) }}</td></tr>
                        @else
                            <tr><th style="{{ $cell }}text-align:left;">{{ __('CGST') }}</th><td style="{{ $cell }}text-align:right;">{{ $fmt($gst['cgst']) }}</td></tr>
                            <tr><th style="{{ $cell }}text-align:left;">{{ __('SGST/UTGST') }}</th><td style="{{ $cell }}text-align:right;">{{ $fmt($gst['sgst']) }}</td></tr>
                        @endif
                        <tr><th style="{{ $cell }}text-align:left;">{{ __('Invoice Total') }}</th><td style="{{ $cell }}text-align:right;"><strong>{{ $fmt($gst['total']) }}</strong></td></tr>
                    </table>
                </td>
            </tr>
        </table>
        <p style="margin:6px 0 0 0;font-size:12px;"><strong>{{ __('Amount in words') }}:</strong> {{ $gst['amount_in_words'] }}</p>
    </div>
@endif
