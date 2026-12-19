{{ Form::open(['url' => 'invoice', 'method' => 'post']) }}
<div class="modal-body">
    <div class="row">
        <div class="form-group">
            {{ Form::label('invoice_id', __('Invoice Number'), ['class' => 'form-label']) }}
            <div class="input-group">
                <span class="input-group-text ">
                    {{ invoicePrefix() }}
                </span>
                {{ Form::text('invoice_id', $invoiceNumber, ['class' => 'form-control', 'placeholder' => __('Enter invoice Number'), 'required' => 'required']) }}
            </div>
        </div>
        <div class="form-group">
            {{ Form::label('invoice_date', __('Invoice Date'), ['class' => 'form-label']) }}
            {{ Form::date('invoice_date', date('Y-m-d'), ['class' => 'form-control', 'required' => 'required']) }}
        </div>

        @if (isset($selectedCustomerId) && !empty($selectedCustomerId))
            {{ Form::hidden('customer_id', $selectedCustomerId) }}
        @else
            <div class="form-group">
                {{ Form::label('customer_id', __('Customer'), ['class' => 'form-label']) }}
                {!! Form::select('customer_id', $customer, null, ['class' => 'form-control select2', 'required']) !!}
            </div>
        @endif

        {{-- @if (!empty($order_id))
            {{ Form::hidden('order_id', $order_id) }}
        @else
            <div class="form-group">
                {{ Form::label('order_id', __('Select Order'), ['class' => 'form-label']) }}
                {!! Form::select('order_id', $orders, null, [
                    'class' => 'form-control select2',
                    'placeholder' => __('Select an Order'),
                ]) !!}
            </div>
        @endif --}}
        <div class="form-group">
            {{ Form::label('order_ids', __('Orders to invoice'), ['class' => 'form-label']) }}
            <div id="order_display" class="mt-2">
                <span class="text-muted">{{ __('No order selected') }}</span>
            </div>
        </div>


        <div class="form-group">
            {{ Form::label('due_date', __('Due Date'), ['class' => 'form-label']) }}
            {{ Form::date('due_date', null, ['class' => 'form-control', 'required' => 'required']) }}
        </div>
    </div>
</div>
<div class="modal-footer">
    {{ Form::submit(__('Create'), ['class' => 'btn btn-secondary ml-10']) }}
</div>
{{ Form::close() }}

<script>
    function loadInvoiceOrders(customerId) {
        let orderDisplay = $('#order_display');
        if (!customerId) {
            orderDisplay.html('<span class="text-muted">{{ __('No order selected') }}</span>');
            return;
        }
        orderDisplay.text("{{ __('Loading...') }}");
        $.ajax({
            url: "{{ route('orders.byCustomer') }}",
            data: {
                customer_id: customerId
            },
            success: function(data) {
                orderDisplay.empty();
                if ($.isEmptyObject(data)) {
                    orderDisplay.html('<span class="text-muted">{{ __('No uninvoiced open orders found') }}</span>');
                    return;
                }
                orderDisplay.append('<input type="hidden" name="order_selection" value="1">');
                $.each(data, function(id, label) {
                    let row = $('<div class="form-check"></div>');
                    let input = $('<input type="checkbox" class="form-check-input" name="order_ids[]" checked>')
                        .val(id).attr('id', 'invoice_order_' + id);
                    let lbl = $('<label class="form-check-label"></label>').attr('for', 'invoice_order_' + id).text(label);
                    row.append(input).append(lbl);
                    orderDisplay.append(row);
                });
            }
        });
    }

    $(document).on('change', '#customer_id', function() {
        loadInvoiceOrders($(this).val());
    });

    @if (isset($selectedCustomerId) && !empty($selectedCustomerId))
        loadInvoiceOrders("{{ $selectedCustomerId }}");
    @endif
</script>
