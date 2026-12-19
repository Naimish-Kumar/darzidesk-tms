@extends('layouts.app')

@section('page-title')
    {{ __('Income Report') }}
@endsection

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a></li>
    <li class="breadcrumb-item" aria-current="page">{{ __('Income Report') }}</li>
@endsection

@push('css-page')
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/css/daterangepicker/daterangepicker.css') }}" />
@endpush

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="card table-card">
                <div class="card-header">
                    <div class="row align-items-center g-2 flex-wrap">
                        <div class="col-12 col-md">
                            <h5>{{ __('Income Report') }}</h5>
                        </div>

                        <div class="col-12 col-md-auto">
                            {{ Form::open(['method' => 'post', 'route' => 'generate.income.report', 'id' => 'income-report-form', 'class' => 'income-date']) }}
                            <div class="d-flex flex-wrap gap-2 align-items-end">
                                <div>
                                    <b>{{ Form::label('customer_id', __('Customer'), ['class' => 'form-label']) }}</b>
                                    {{ Form::select('customer_id', $customers, null, ['class' => 'form-control select2', 'placeholder' => __('Select Customer')]) }}
                                </div>

                                <div>
                                    <b>{{ Form::label('date_range', __('Date'), ['class' => 'form-label']) }}</b>

                                    {{ Form::text('date_range', request()->input('date_range'), ['class' => 'form-control', 'placeholder' => __('Select Date Range')]) }}
                                </div>
                                <div>
                                    <button type="submit" class="btn btn-secondary">
                                        <i class="ti ti-search align-text-bottom"></i> </button>
                                    <button type="button" class="btn btn-secondary btn-rounded"
                                        onclick="window.location.reload();">
                                        <i class="ti ti-refresh align-text-bottom"></i>
                                    </button>
                                </div>
                            </div>
                            {{ Form::close() }}
                        </div>
                    </div>
                </div>
                <div class="card-body pt-0" id="income_table">
                    @if (isset($incomes) && $incomes->count())
                        @include('report.income_table')
                    @else
                        <p class="text-center">{{ __('No income data found.') }}</p>
                    @endif
                </div>
            </div>
        </div>
        {{-- Wave2B: GSTR-1 export (GST portal offline-tool CSV layouts) --}}
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">{{ __('GSTR-1 Export') }}</h5>
                    <small class="text-muted">{{ __('Only invoices issued while your shop had a GSTIN are included.') }}
                        <a href="{{ route('payment.collection.settings') }}">{{ __('GST settings') }}</a></small>
                </div>
                <div class="card-body">
                    <form method="GET" action="{{ route('report.gstr1') }}" class="row g-2 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label" for="gstr1_month">{{ __('Month') }}</label>
                            <input type="month" id="gstr1_month" name="month" class="form-control" value="{{ now()->subMonth()->format('Y-m') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="gstr1_section">{{ __('Section') }}</label>
                            <select id="gstr1_section" name="section" class="form-control">
                                <option value="b2b">{{ __('B2B (registered customers)') }}</option>
                                <option value="b2cl">{{ __('B2CL (large inter-state, unregistered)') }}</option>
                                <option value="b2cs">{{ __('B2CS (other unregistered)') }}</option>
                                <option value="hsn">{{ __('HSN summary') }}</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-secondary w-100"><i class="ti ti-download me-1"></i>{{ __('Download CSV') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script-page')
    <script type="text/javascript" src="{{ asset('assets/js/daterangepicker/moment.min.js') }}"></script>
    <script type="text/javascript" src="{{ asset('assets/js/daterangepicker/daterangepicker.min.js') }}"></script>
    <script>
        $(document).ready(function() {
            $('.select2').select2();

            $('#date_range').daterangepicker({
                autoApply: true,
                autoUpdateInput: false,
                locale: {
                    format: 'MM/DD/YYYY'
                }
            }, function(start, end) {
                var start_date = start.format('MM/DD/YYYY');
                var end_date = end.format('MM/DD/YYYY');
                $('#date_range').val(start_date + ' - ' + end_date);
            });

            $('#income-report-form').on('submit', function(e) {
                e.preventDefault();

                $.ajax({
                    url: '{{ route('generate.income.report') }}',
                    method: 'POST',
                    data: $(this).serialize(),
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(response) {
                        $('#income_table').html(response.html);


                        datatable();
                    },
                    error: function(xhr) {
                        let errorMsg = 'An error occurred while fetching the report.';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMsg = xhr.responseJSON.message;
                        }
                        alert(errorMsg);
                    }
                });
            });
        });
    </script>
@endpush
