<div class="box" style="margin-bottom: 12px;">
    <div class="muted" style="font-size: 9px; text-transform: uppercase;">{{ $label ?? 'Bill To' }}</div>
    <div style="font-weight: bold; font-size: 12px;">{{ $customer->name ?? 'Customer' }}</div>
    @if (!empty($customer->phone_number))<div>{{ $customer->phone_number }}</div>@endif
    @if (!empty($customer->email))<div class="muted">{{ $customer->email }}</div>@endif
</div>
