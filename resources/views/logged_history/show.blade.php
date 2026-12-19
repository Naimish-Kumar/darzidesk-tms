@extends('layouts.app')
@section('page-title')
    {{ __('Logged History Details') }}
@endsection
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('logged.history') }}">{{ __('Logged History') }}</a></li>
    <li class="breadcrumb-item" aria-current="page">{{ __('Details') }}</li>
@endsection

@section('content')
    @php
        $historydetail = !empty($histories->details) ? json_decode($histories->details, true) : [];
        $historydetail = is_array($historydetail) ? $historydetail : [];
    @endphp
    <div class="row">
        <div class="col-sm-12">
            <div class="card">
                <div class="card-header">
                    <h5>{{ __('Login Details') }}</h5>
                </div>
                <div class="card-body">
                    <table class="table table-borderless mb-0">
                        <tbody>
                            <tr>
                                <th class="w-25">{{ __('User') }}</th>
                                <td>{{ !empty($histories->user) ? $histories->user->name : '-' }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Email') }}</th>
                                <td>{{ !empty($histories->user) ? $histories->user->email : '-' }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Login Date') }}</th>
                                <td>{{ !empty($histories->date) ? dateFormat($histories->date) : '-' }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('System IP') }}</th>
                                <td>{{ $histories->ip ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Type') }}</th>
                                <td>{{ $histories->type ?? '-' }}</td>
                            </tr>
                            @foreach ($historydetail as $key => $value)
                                @if (is_scalar($value) && $value !== '')
                                    <tr>
                                        <th>{{ ucwords(str_replace('_', ' ', \Illuminate\Support\Str::snake((string) $key))) }}</th>
                                        <td>{{ $value }}</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
