@extends('layouts.app')
@php
    $profile = asset(Storage::url('upload/profile/'));
    $isSuperAdmin = \Auth::user()->type == 'super admin';
@endphp
@section('page-title')
    {{ $isSuperAdmin ? __('Shop Owners') : __('Users') }}
@endsection
@section('breadcrumb')
    <li class="breadcrumb-item">
        <a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a>
    </li>
    <li class="breadcrumb-item" aria-current="page">
        {{ $isSuperAdmin ? __('Shop Owners') : __('Users') }}
    </li>
@endsection

@push('css-page')
    <style>
        .dd-user-name {
            max-width: 240px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .dd-user-email {
            max-width: 210px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .dd-actions {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }
        .dd-act-btn {
            width: 32px;
            height: 32px;
            border-radius: 9px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            border: 1px solid rgba(148, 179, 212, 0.18);
            background: rgba(14, 34, 56, 0.85);
            text-decoration: none;
            transition: all 0.16s ease;
            cursor: pointer;
        }
        .dd-act-btn.is-login { color: #60A5FA; }
        .dd-act-btn.is-login:hover { background: rgba(96, 165, 250, 0.18); border-color: #60A5FA; color: #93C5FD; }
        .dd-act-btn.is-view { color: #F4C861; }
        .dd-act-btn.is-view:hover { background: rgba(244, 200, 97, 0.18); border-color: #F4C861; color: #FDE68A; }
        .dd-act-btn.is-edit { color: #34D399; }
        .dd-act-btn.is-edit:hover { background: rgba(52, 211, 153, 0.18); border-color: #34D399; color: #6EE7B7; }
        .dd-act-btn.is-delete { color: #FB7185; }
        .dd-act-btn.is-delete:hover { background: rgba(251, 113, 133, 0.18); border-color: #FB7185; color: #FDA4AF; }
        .dd-sticky-action {
            position: sticky;
            right: 0;
            background: #0B2239 !important;
            z-index: 2;
            box-shadow: -8px 0 16px -12px rgba(0, 0, 0, 0.8);
        }
        th.dd-sticky-action {
            background: #102B45 !important;
            z-index: 3;
        }
    </style>
@endpush

@section('content')
    <div class="row">
        <div class="col-sm-12">
            <div class="card table-card">
                <div class="card-header">
                    <div class="row align-items-center g-2">
                        <div class="col">
                            <h5 class="mb-0">
                                {{ $isSuperAdmin ? __('Shop Owners List') : __('User List') }}
                            </h5>
                        </div>
                        @if (Gate::check('create user') || $isSuperAdmin)
                            <div class="col-auto">
                                <a href="#" class="btn btn-secondary customModal" data-size="lg"
                                    data-url="{{ route('users.create') }}"
                                    data-title="{{ $isSuperAdmin ? __('Create Shop Owner') : __('Create User') }}">
                                    <i class="ti ti-circle-plus align-text-bottom"></i>
                                    {{ $isSuperAdmin ? __('Create Shop Owner') : __('Create User') }}
                                </a>
                            </div>
                        @endif
                    </div>
                </div>
                <div class="card-body pt-0">
                    <div class="dt-responsive table-responsive">
                        <table class="table table-hover advance-datatable">
                            <thead>
                                <tr>
                                    <th>{{ __('User Profile') }}</th>
                                    <th>{{ __('Email') }}</th>
                                    @if ($isSuperAdmin)
                                        <th>{{ __('Active Package') }}</th>
                                        <th>{{ __('Package Due Date') }}</th>
                                    @else
                                        <th>{{ __('Assign Role') }}</th>
                                    @endif
                                    <th class="text-end dd-sticky-action">{{ __('Action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($users as $user)
                                    @php
                                        $userAvatar = '';
                                        if (!empty($user->profile)) {
                                            if (file_exists(public_path('storage/upload/profile/' . $user->profile))) {
                                                $userAvatar = asset('storage/upload/profile/' . $user->profile);
                                            } elseif (file_exists(storage_path('upload/profile/' . $user->profile))) {
                                                $userAvatar = asset('storage/upload/profile/' . $user->profile);
                                            }
                                        }
                                        if (empty($userAvatar)) {
                                            $userAvatar = asset('storage/upload/profile/avatar.png');
                                        }
                                        $encId = encrypt($user->id);
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="flex-shrink-0 wid-40">
                                                    <img class="img-radius img-fluid wid-40 border"
                                                        src="{{ $userAvatar }}"
                                                        alt="{{ $user->name }}"
                                                        style="width: 40px; height: 40px; object-fit: cover;"
                                                        onerror="this.onerror=null;this.src='{{ asset('storage/upload/profile/avatar.png') }}';">
                                                </div>
                                                <div class="flex-grow-1 ms-3 min-w-0">
                                                    <h6 class="mb-1 dd-user-name" title="{{ $user->name }}">
                                                        {{ $user->name }}
                                                    </h6>
                                                    <p class="text-muted f-12 mb-0">
                                                        {{ !empty($user->phone_number) ? $user->phone_number : '-' }}
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="dd-user-email d-inline-block" title="{{ $user->email }}">{{ $user->email }}</span>
                                        </td>
                                        @if ($isSuperAdmin)
                                            <td>{{ !empty($user->subscriptions) ? $user->subscriptions->title : '-' }}</td>
                                            <td>{{ !empty($user->subscription_expire_date) ? dateFormat($user->subscription_expire_date) : __('Unlimited') }}</td>
                                        @else
                                            <td>{{ ucfirst($user->type) }}</td>
                                        @endif
                                        <td class="text-end dd-sticky-action">
                                            {!! Form::open(['method' => 'DELETE', 'route' => ['users.destroy', $encId], 'class' => 'd-inline']) !!}
                                                <div class="dd-actions">
                                                    @if (Auth::user()->canImpersonate())
                                                        <a class="dd-act-btn is-login"
                                                            data-bs-toggle="tooltip"
                                                            title="{{ __('Login as User') }}"
                                                            href="{{ route('impersonate', $user->id) }}">
                                                            <i class="ti ti-login"></i>
                                                        </a>
                                                    @endif
                                                    @if ($isSuperAdmin || Auth::user()->can('show user'))
                                                        <a class="dd-act-btn is-view"
                                                            data-bs-toggle="tooltip"
                                                            title="{{ __('View') }}"
                                                            href="{{ route('users.show', $encId) }}">
                                                            <i class="ti ti-eye"></i>
                                                        </a>
                                                    @endif
                                                    @if ($isSuperAdmin || Auth::user()->can('edit user'))
                                                        <a class="dd-act-btn is-edit customModal"
                                                            data-bs-toggle="tooltip"
                                                            data-size="lg"
                                                            title="{{ __('Edit') }}"
                                                            href="#"
                                                            data-url="{{ route('users.edit', $encId) }}"
                                                            data-title="{{ __('Edit User') }}">
                                                            <i class="ti ti-edit"></i>
                                                        </a>
                                                    @endif
                                                    @if ($isSuperAdmin || Auth::user()->can('delete user'))
                                                        <a class="dd-act-btn is-delete confirm_dialog"
                                                            data-bs-toggle="tooltip"
                                                            title="{{ __('Delete') }}"
                                                            href="#">
                                                            <i class="ti ti-trash"></i>
                                                        </a>
                                                    @endif
                                                </div>
                                            {!! Form::close() !!}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
