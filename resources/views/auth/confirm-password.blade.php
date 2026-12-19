@extends('layouts.auth')
@section('tab-title')
    {{ __('Confirm Password') }}
@endsection

@section('content')
    <div class="card">
        <div class="card-body">
            <div class="row">
                <div class="d-flex justify-content-center">
                    <div class="auth-header">
                        <h2 class="text-secondary"><b>{{ __('Confirm your password') }}</b></h2>
                        <p class="f-16 mt-2">{{ __('This is a secure area of the application. Please confirm your password before continuing.') }}</p>
                    </div>
                </div>
            </div>
            <form method="POST" action="{{ url('confirm-password') }}" id="confirmPasswordForm">
                @csrf
                <div class="form-floating mb-3">
                    <input type="password" class="form-control" id="password" name="password" required
                        autocomplete="current-password" placeholder="{{ __('Password') }}" />
                    <label for="password">{{ __('Password') }}</label>
                    @error('password')
                        <span class="invalid-password text-danger" role="alert">
                            <strong>{{ $message }}</strong>
                        </span>
                    @enderror
                </div>
                <div class="d-grid mt-4">
                    <button type="submit" class="btn btn-secondary p-2">{{ __('Confirm') }}</button>
                </div>
            </form>
        </div>
    </div>
@endsection
