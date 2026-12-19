<table class="brand">
    <tr>
        <td style="width: 60%;">
            @if (!empty($shop['logo']))
                <img class="logo" src="{{ $shop['logo'] }}" alt="logo"><br>
            @endif
            <div class="shop-name">{{ $shop['name'] }}</div>
            @if ($shop['address'] !== '')<div class="muted">{{ $shop['address'] }}</div>@endif
            <div class="muted">
                @if ($shop['phone'] !== '') {{ $shop['phone'] }} @endif
                @if ($shop['phone'] !== '' && $shop['email'] !== '') &middot; @endif
                @if ($shop['email'] !== '') {{ $shop['email'] }} @endif
            </div>
        </td>
        <td style="width: 40%;">
            <div class="doc-title">{{ $title }}</div>
            @foreach ($meta as $label => $value)
                <div style="text-align: right;"><span class="muted">{{ $label }}:</span> <strong>{{ $value }}</strong></div>
            @endforeach
        </td>
    </tr>
</table>
<div class="rule"></div>
