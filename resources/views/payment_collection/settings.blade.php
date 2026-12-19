@extends('layouts.app')

@section('page-title')
    {{ __('UPI, Razorpay & GST') }}
@endsection

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a></li>
    <li class="breadcrumb-item" aria-current="page">{{ __('UPI, Razorpay & GST') }}</li>
@endsection

@section('content')
    <form method="POST" action="{{ route('payment.collection.settings.update') }}" autocomplete="off">
        @csrf
        <div class="row">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">{{ __('UPI collect') }}</h5></div>
                    <div class="card-body">
                        <div class="form-group mb-3">
                            <label class="form-label" for="upi_id">{{ __('Shop UPI ID') }}</label>
                            <input type="text" class="form-control" id="upi_id" name="upi_id" value="{{ old('upi_id', $settings->upi_id) }}" placeholder="shopname@okhdfcbank" maxlength="100">
                            <small class="text-muted">{{ __('Shown as a QR code on invoices with an amount due.') }}</small>
                        </div>
                        <div class="form-group mb-0">
                            <label class="form-label" for="upi_payee_name">{{ __('Payee name') }}</label>
                            <input type="text" class="form-control" id="upi_payee_name" name="upi_payee_name" value="{{ old('upi_payee_name', $settings->upi_payee_name) }}" maxlength="100">
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">{{ __('GST registration') }}</h5></div>
                    <div class="card-body">
                        <div class="form-group mb-3">
                            <label class="form-label" for="gstin">{{ __('Shop GSTIN') }}</label>
                            <input type="text" class="form-control text-uppercase" id="gstin" name="gstin" value="{{ old('gstin', $gst['gstin']) }}" maxlength="15" placeholder="27AAAAA0000A1Z5">
                            <small class="text-muted">{{ __('With a GSTIN, new invoices become Tax Invoices with CGST/SGST or IGST. Leave empty if not registered.') }}</small>
                        </div>
                        <div class="form-group mb-0">
                            <label class="form-label" for="state_code">{{ __('State') }}</label>
                            <select class="form-control" id="state_code" name="state_code">
                                <option value="">{{ __('Select state') }}</option>
                                @foreach ($states as $code => $name)
                                    <option value="{{ $code }}" @selected(old('state_code', $gst['state_code']) === (string) $code)>{{ $code }}-{{ $name }}</option>
                                @endforeach
                            </select>
                            <small class="text-muted">{{ __('Taken from the GSTIN when one is entered.') }}</small>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">{{ __('Razorpay payment links (your own account)') }}</h5></div>
                    <div class="card-body">
                        <div class="form-group mb-3">
                            <label class="form-label" for="razorpay_key_id">{{ __('Key ID') }}</label>
                            <input type="text" class="form-control" id="razorpay_key_id" name="razorpay_key_id" value="{{ old('razorpay_key_id', $settings->razorpay_key_id) }}" placeholder="rzp_live_...">
                        </div>
                        <div class="form-group mb-3">
                            <label class="form-label" for="razorpay_key_secret">{{ __('Key Secret') }}</label>
                            <input type="password" class="form-control" id="razorpay_key_secret" name="razorpay_key_secret" value="" placeholder="{{ $maskedSecret ?: __('Not set') }}" autocomplete="new-password">
                            <small class="text-muted">{{ __('Leave empty to keep the saved secret.') }}</small>
                        </div>
                        <div class="form-group mb-3">
                            <label class="form-label" for="razorpay_webhook_secret">{{ __('Webhook Secret') }}</label>
                            <input type="password" class="form-control" id="razorpay_webhook_secret" name="razorpay_webhook_secret" value="" placeholder="{{ $maskedWebhookSecret ?: __('Not set') }}" autocomplete="new-password">
                        </div>
                        <div class="alert alert-secondary mb-3 small">
                            {{ __('In Razorpay Dashboard → Settings → Webhooks, add this URL with the same secret and enable the event') }}
                            <code>payment_link.paid</code>:<br>
                            <code>{{ $webhookUrl }}</code>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="clear_razorpay" name="clear_razorpay">
                            <label class="form-check-label" for="clear_razorpay">{{ __('Remove saved Razorpay keys') }}</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 text-end mb-4">
                <button type="submit" class="btn btn-secondary">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
@endsection
