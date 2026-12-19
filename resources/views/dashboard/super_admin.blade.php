@extends('layouts.app')
@section('hide_page_header', true)
@section('page-title')
    {{ __('Super Admin Dashboard') }}
@endsection
@section('breadcrumb')
    <li class="breadcrumb-item" aria-current="page">{{ __('Dashboard') }}</li>
@endsection

@push('css-page')
    <link href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --dd-gold: #D9A441;
            --dd-gold-bright: #F4C861;
            --dd-gold-soft: rgba(217, 164, 65, 0.12);
            --dd-gold-ring: rgba(217, 164, 65, 0.28);
            --dd-bg: #040E1A;
            --dd-surface: #091828;
            --dd-surface-2: #0E2238;
            --dd-border: rgba(148, 179, 212, 0.14);
            --dd-border-strong: rgba(217, 164, 65, 0.34);
            --dd-text: #F8FAFC;
            --dd-text-secondary: #CBD5E1;
            --dd-text-muted: #7F93A8;
            --dd-emerald: #34D399;
            --dd-sky: #60A5FA;
            --dd-violet: #A78BFA;
            --dd-cyan: #22D3EE;
            --dd-rose: #FB7185;
        }

        .dd-dashboard {
            font-family: 'Hanken Grotesk', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--dd-text);
            padding-bottom: 24px;
        }
        .dd-mono { font-family: 'JetBrains Mono', monospace; font-variant-numeric: tabular-nums; }
        .dd-num { font-variant-numeric: tabular-nums; }

        @keyframes ddFadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes ddPulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.55); }
            50% { box-shadow: 0 0 0 6px rgba(52, 211, 153, 0); }
        }
        .dd-anim { animation: ddFadeUp 0.45s cubic-bezier(0.22, 1, 0.36, 1) both; }
        .dd-delay-1 { animation-delay: 0.05s; }
        .dd-delay-2 { animation-delay: 0.1s; }
        .dd-delay-3 { animation-delay: 0.15s; }
        @media (prefers-reduced-motion: reduce) {
            .dd-anim { animation: none; }
            .dd-live-dot { animation: none !important; }
        }

        .dd-live-dot {
            display: inline-block;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--dd-emerald);
            animation: ddPulse 2.2s infinite;
            flex-shrink: 0;
        }

        /* Hero Command Header */
        .dd-hero {
            position: relative;
            overflow: hidden;
            background:
                radial-gradient(640px 260px at 94% -10%, rgba(217, 164, 65, 0.20), transparent 62%),
                radial-gradient(420px 220px at 6% 120%, rgba(59, 130, 246, 0.11), transparent 60%),
                linear-gradient(135deg, #091B2E 0%, #071423 100%);
            border: 1px solid var(--dd-border);
            border-radius: 22px;
            padding: 28px 30px;
            margin-bottom: 22px;
            box-shadow: 0 18px 42px -24px rgba(0, 0, 0, 0.78);
        }
        .dd-hero::after {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: 22px;
            padding: 1px;
            background: linear-gradient(135deg, rgba(217, 164, 65, 0.38), transparent 42%, rgba(148, 179, 212, 0.12));
            -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
            -webkit-mask-composite: xor;
            mask-composite: exclude;
            pointer-events: none;
        }
        .dd-hero-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 10.5px;
            font-weight: 600;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--dd-gold-bright);
            background: var(--dd-gold-soft);
            border: 1px solid var(--dd-gold-ring);
            padding: 4px 11px;
            border-radius: 999px;
            margin-bottom: 12px;
        }
        .dd-hero-title {
            font-size: clamp(22px, 2.4vw, 30px);
            font-weight: 800;
            letter-spacing: -0.025em;
            color: var(--dd-text);
            margin: 0;
        }
        .dd-hero-subtitle { font-size: 14px; color: var(--dd-text-muted); margin: 6px 0 0; }
        .dd-date-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 12px;
            background: rgba(14, 34, 56, 0.72);
            border: 1px solid var(--dd-border);
            color: var(--dd-text-secondary);
            font-size: 12.5px;
            font-weight: 600;
            white-space: nowrap;
        }
        .dd-date-pill i { color: var(--dd-gold); font-size: 15px; }

        .dd-action-dock {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 22px;
            padding-top: 18px;
            border-top: 1px solid var(--dd-border);
        }
        .dd-btn-primary {
            background: linear-gradient(135deg, var(--dd-gold-bright) 0%, var(--dd-gold) 100%);
            color: #061322;
            border: none;
            border-radius: 11px;
            padding: 9px 18px;
            font-size: 13px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            text-decoration: none;
            transition: all 0.18s ease;
            box-shadow: 0 8px 20px -8px rgba(217, 164, 65, 0.65);
        }
        .dd-btn-primary:hover {
            color: #061322;
            text-decoration: none;
            transform: translateY(-1px);
            filter: brightness(1.06);
        }
        .dd-btn-ghost {
            background: rgba(14, 34, 56, 0.78);
            color: var(--dd-text-secondary);
            border: 1px solid var(--dd-border);
            border-radius: 11px;
            padding: 9px 16px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            text-decoration: none;
            transition: all 0.18s ease;
        }
        .dd-btn-ghost i { color: var(--dd-gold); font-size: 16px; }
        .dd-btn-ghost:hover {
            background: var(--dd-surface-2);
            border-color: var(--dd-border-strong);
            color: var(--dd-text);
            text-decoration: none;
            transform: translateY(-1px);
        }

        /* Section labels */
        .dd-section-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
        }
        .dd-section-label {
            font-family: 'JetBrains Mono', monospace;
            font-size: 10.5px;
            font-weight: 700;
            color: var(--dd-text-muted);
            letter-spacing: 0.12em;
            text-transform: uppercase;
            margin: 0;
        }
        .dd-view-all {
            font-size: 12.5px;
            font-weight: 700;
            color: var(--dd-gold-bright);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: gap 0.16s ease;
        }
        .dd-view-all:hover { color: var(--dd-gold); text-decoration: none; gap: 8px; }

        /* 6-card Bento KPI Grid */
        .dd-kpi-grid-6 {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }
        @media (max-width: 1440px) { .dd-kpi-grid-6 { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 900px) { .dd-kpi-grid-6 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 576px) { .dd-kpi-grid-6 { grid-template-columns: 1fr; } }

        .dd-kpi-link { text-decoration: none; color: inherit; display: block; height: 100%; }
        .dd-kpi-link:hover { text-decoration: none; }

        .dd-kpi-card {
            background: var(--dd-surface);
            border: 1px solid var(--dd-border);
            border-radius: 18px;
            padding: 18px 18px;
            height: 100%;
            min-height: 148px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.2s ease, border-color 0.2s ease, background 0.2s ease;
        }
        .dd-kpi-card:hover {
            background: var(--dd-surface-2);
            border-color: var(--dd-border-strong);
            transform: translateY(-2px);
        }
        .dd-kpi-card:hover .dd-kpi-arrow { color: var(--dd-gold-bright); transform: translate(2px, -2px); }

        .dd-kpi-icon {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            border: 1px solid var(--dd-border);
        }
        .dd-kpi-icon.is-gold { color: var(--dd-gold-bright); background: var(--dd-gold-soft); border-color: var(--dd-gold-ring); }
        .dd-kpi-icon.is-emerald { color: var(--dd-emerald); background: rgba(52, 211, 153, 0.1); border-color: rgba(52, 211, 153, 0.24); }
        .dd-kpi-icon.is-sky { color: var(--dd-sky); background: rgba(96, 165, 250, 0.1); border-color: rgba(96, 165, 250, 0.24); }
        .dd-kpi-icon.is-violet { color: var(--dd-violet); background: rgba(167, 139, 250, 0.1); border-color: rgba(167, 139, 250, 0.24); }
        .dd-kpi-icon.is-cyan { color: var(--dd-cyan); background: rgba(34, 211, 238, 0.1); border-color: rgba(34, 211, 238, 0.24); }
        .dd-kpi-arrow { color: var(--dd-text-muted); font-size: 16px; transition: all 0.2s ease; }

        .dd-kpi-value {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -0.025em;
            line-height: 1.15;
            color: var(--dd-text);
            font-variant-numeric: tabular-nums;
            margin-bottom: 3px;
            word-break: break-word;
        }
        .dd-kpi-label { font-size: 12.5px; font-weight: 500; color: var(--dd-text-muted); }
        .dd-kpi-meta {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-top: 8px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 10px;
            font-weight: 600;
        }

        /* Panels */
        .dd-panel {
            background: var(--dd-surface);
            border: 1px solid var(--dd-border);
            border-radius: 20px;
            padding: 22px 24px;
            box-shadow: 0 14px 34px -26px rgba(0, 0, 0, 0.85);
        }
        .dd-panel-flush { padding: 0; overflow: hidden; }
        .dd-panel-head {
            padding: 20px 22px 16px;
            border-bottom: 1px solid var(--dd-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .dd-panel-title { font-size: 16px; font-weight: 700; color: var(--dd-text); margin: 0; }
        .dd-panel-sub { font-size: 12.5px; color: var(--dd-text-muted); margin: 3px 0 0; }
        .dd-pill-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 11px;
            border-radius: 999px;
            background: rgba(14, 34, 56, 0.9);
            border: 1px solid var(--dd-border);
            font-family: 'JetBrains Mono', monospace;
            font-size: 10.5px;
            font-weight: 600;
            color: var(--dd-text-secondary);
        }

        /* Modern Tables */
        .dd-table { width: 100%; margin: 0; border-collapse: separate; border-spacing: 0; }
        .dd-table thead th {
            font-family: 'JetBrains Mono', monospace;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.09em;
            text-transform: uppercase;
            color: var(--dd-text-muted);
            background: rgba(14, 34, 56, 0.72);
            border-bottom: 1px solid var(--dd-border);
            padding: 12px 16px;
            white-space: nowrap;
        }
        .dd-table tbody td {
            padding: 13px 16px;
            border-bottom: 1px solid var(--dd-border);
            vertical-align: middle;
            font-size: 13px;
            color: var(--dd-text-secondary);
            background: transparent;
        }
        .dd-table tbody tr:hover td { background: rgba(14, 34, 56, 0.62); }
        .dd-table tbody tr:last-child td { border-bottom: none; }

        .dd-avatar {
            width: 32px;
            height: 32px;
            border-radius: 10px;
            background: var(--dd-gold-soft);
            border: 1px solid var(--dd-gold-ring);
            color: var(--dd-gold-bright);
            font-size: 11.5px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .dd-trunc {
            max-width: 170px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            display: inline-block;
            vertical-align: bottom;
        }
        .dd-amount {
            font-family: 'JetBrains Mono', monospace;
            font-weight: 700;
            color: var(--dd-emerald);
        }
        .dd-pay-badge {
            font-family: 'JetBrains Mono', monospace;
            font-size: 10px;
            font-weight: 700;
            padding: 4px 9px;
            border-radius: 999px;
            background: rgba(96, 165, 250, 0.14);
            color: #93C5FD;
            border: 1px solid rgba(96, 165, 250, 0.3);
        }
        .dd-actions { display: inline-flex; align-items: center; gap: 5px; }
        .dd-act-btn {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            border: 1px solid var(--dd-border);
            background: rgba(14, 34, 56, 0.85);
            text-decoration: none;
            transition: all 0.16s ease;
        }
        .dd-act-btn.is-view { color: var(--dd-gold-bright); }
        .dd-act-btn.is-view:hover { background: rgba(244, 200, 97, 0.18); border-color: var(--dd-gold-bright); }
        .dd-act-btn.is-edit { color: var(--dd-emerald); }
        .dd-act-btn.is-edit:hover { background: rgba(52, 211, 153, 0.18); border-color: var(--dd-emerald); }
        .dd-act-btn.is-delete { color: var(--dd-rose); }
        .dd-act-btn.is-delete:hover { background: rgba(251, 113, 133, 0.18); border-color: var(--dd-rose); }

        [data-pc-theme="dark"] .dd-panel,
        [data-pc-theme="dark"] .dd-kpi-card {
            background: var(--dd-surface);
            border-color: var(--dd-border);
        }
    </style>
@endpush

@push('script-page')
    <script>
        var options = {
            chart: {
                type: 'area',
                height: 330,
                fontFamily: 'Hanken Grotesk, sans-serif',
                toolbar: { show: false },
                zoom: { enabled: false }
            },
            responsive: [{
                breakpoint: 576,
                options: { chart: { height: 250 }, legend: { position: 'bottom' } }
            }],
            colors: ['#D9A441', '#60A5FA'],
            dataLabels: { enabled: false },
            legend: {
                show: true,
                position: 'top',
                horizontalAlign: 'right',
                fontFamily: 'JetBrains Mono',
                fontSize: '10.5px',
                fontWeight: 600,
                labels: { colors: '#CBD5E1' },
                markers: { width: 8, height: 8, radius: 4 }
            },
            stroke: { width: 2.5, curve: 'smooth' },
            fill: {
                type: 'gradient',
                gradient: { shadeIntensity: 1, type: 'vertical', opacityFrom: 0.32, opacityTo: 0.01 }
            },
            grid: {
                show: true,
                borderColor: 'rgba(148, 179, 212, 0.12)',
                strokeDashArray: 4,
                xaxis: { lines: { show: false } },
                yaxis: { lines: { show: true } }
            },
            series: [{
                name: "{{ __('Total Users') }}",
                data: {!! json_encode($result['organizationByMonth']['data'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
            }, {
                name: "{{ __('Total Payment') }}",
                data: {!! json_encode($result['paymentByMonth']['data'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
            }],
            xaxis: {
                categories: {!! json_encode($result['organizationByMonth']['label'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
                tooltip: { enabled: false },
                labels: { style: { fontFamily: 'JetBrains Mono', fontSize: '10px', fontWeight: 600, colors: '#7F93A8' } },
                axisBorder: { show: false },
                axisTicks: { show: false }
            },
            yaxis: {
                labels: { style: { fontFamily: 'JetBrains Mono', fontSize: '10px', colors: '#7F93A8' } }
            },
            tooltip: { theme: 'dark', style: { fontFamily: 'Hanken Grotesk', fontSize: '12px' } }
        };
        if (document.querySelector('#users_and_payments_overview')) {
            new ApexCharts(document.querySelector('#users_and_payments_overview'), options).render();
        }
    </script>
@endpush

@section('content')
    @php
        $hour = (int) now()->format('H');
        if ($hour >= 5 && $hour < 12) {
            $greeting = __('Good morning');
        } elseif ($hour >= 12 && $hour < 17) {
            $greeting = __('Good afternoon');
        } elseif ($hour >= 17 && $hour < 21) {
            $greeting = __('Good evening');
        } else {
            $greeting = __('Good night');
        }
        $currency = getSettingsValByName('CURRENCY_SYMBOL');
    @endphp

    <div class="dd-dashboard">
        {{-- Hero Command Header --}}
        <div class="dd-hero dd-anim">
            <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3">
                <div>
                    <div class="dd-hero-eyebrow"><span class="dd-live-dot"></span> {{ __('Super Admin Control Center') }}</div>
                    <h2 class="dd-hero-title">{{ $greeting }}, {{ Auth::user()->name }}</h2>
                    <p class="dd-hero-subtitle">{{ __('System-wide overview of tenants, subscription packages, and revenue performance') }}</p>
                </div>
                <div class="dd-date-pill">
                    <i class="ti ti-calendar-event"></i> {{ now()->format('D, d M Y') }}
                </div>
            </div>

            <div class="dd-action-dock">
                <a href="{{ route('users.index') }}" class="dd-btn-primary">
                    <i class="ti ti-users"></i> {{ __('Manage Shop Owners') }}
                </a>
                <a href="{{ route('subscriptions.index') }}" class="dd-btn-ghost">
                    <i class="ti ti-package"></i> {{ __('Pricing Packages') }}
                </a>
                <a href="{{ route('subscription.transaction') }}" class="dd-btn-ghost">
                    <i class="ti ti-receipt"></i> {{ __('Transactions') }}
                </a>
                <a href="{{ route('setting.index') }}" class="dd-btn-ghost">
                    <i class="ti ti-settings"></i> {{ __('System Settings') }}
                </a>
            </div>
        </div>

        {{-- Platform KPIs --}}
        <div class="dd-section-head dd-anim dd-delay-1">
            <span class="dd-section-label">{{ __('Platform Metrics') }}</span>
        </div>

        <div class="dd-kpi-grid-6 dd-anim dd-delay-1">
            <a href="{{ route('users.index') }}" class="dd-kpi-link">
                <div class="dd-kpi-card">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="dd-kpi-icon is-gold"><i class="ti ti-building-store"></i></span>
                        <span class="dd-live-dot"></span>
                    </div>
                    <div class="mt-3">
                        <div class="dd-kpi-value">{{ $result['totalOrganization'] }}</div>
                        <div class="dd-kpi-label">{{ __('Shop Owners') }}</div>
                        <div class="dd-kpi-meta" style="color: var(--dd-gold-bright);">{{ __('Active tenants') }}</div>
                    </div>
                </div>
            </a>

            <a href="{{ route('subscriptions.index') }}" class="dd-kpi-link">
                <div class="dd-kpi-card">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="dd-kpi-icon is-violet"><i class="ti ti-package"></i></span>
                        <i class="ti ti-arrow-up-right dd-kpi-arrow"></i>
                    </div>
                    <div class="mt-3">
                        <div class="dd-kpi-value">{{ $result['totalSubscription'] }}</div>
                        <div class="dd-kpi-label">{{ __('Active Packages') }}</div>
                        <div class="dd-kpi-meta" style="color: var(--dd-violet);">{{ __('Plans available') }}</div>
                    </div>
                </div>
            </a>

            <a href="{{ route('subscription.transaction') }}" class="dd-kpi-link">
                <div class="dd-kpi-card">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="dd-kpi-icon is-sky"><i class="ti ti-receipt"></i></span>
                        <i class="ti ti-arrow-up-right dd-kpi-arrow"></i>
                    </div>
                    <div class="mt-3">
                        <div class="dd-kpi-value">{{ $result['totalTransaction'] }}</div>
                        <div class="dd-kpi-label">{{ __('Transactions') }}</div>
                        <div class="dd-kpi-meta" style="color: var(--dd-sky);">{{ __('Completed billing') }}</div>
                    </div>
                </div>
            </a>

            <a href="{{ route('subscription.transaction') }}" class="dd-kpi-link">
                <div class="dd-kpi-card">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="dd-kpi-icon is-emerald"><i class="ti ti-wallet"></i></span>
                        <i class="ti ti-arrow-up-right dd-kpi-arrow"></i>
                    </div>
                    <div class="mt-3">
                        <div class="dd-kpi-value">{{ $currency . number_format($result['totalIncome'], 2) }}</div>
                        <div class="dd-kpi-label">{{ __('Revenue') }}</div>
                        <div class="dd-kpi-meta" style="color: var(--dd-emerald);">{{ __('Total earnings') }}</div>
                    </div>
                </div>
            </a>

            <div class="dd-kpi-card">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="dd-kpi-icon is-violet"><i class="ti ti-user-check"></i></span>
                </div>
                <div class="mt-3">
                    <div class="dd-kpi-value">{{ $result['totalPlatformCustomers'] }}</div>
                    <div class="dd-kpi-label">{{ __('Total Clients') }}</div>
                    <div class="dd-kpi-meta" style="color: var(--dd-violet);">{{ __('All boutiques') }}</div>
                </div>
            </div>

            <div class="dd-kpi-card">
                <div class="d-flex align-items-center justify-content-between">
                    <span class="dd-kpi-icon is-cyan"><i class="ti ti-cut"></i></span>
                </div>
                <div class="mt-3">
                    <div class="dd-kpi-value">{{ $result['totalPlatformOrders'] }}</div>
                    <div class="dd-kpi-label">{{ __('Total Orders') }}</div>
                    <div class="dd-kpi-meta" style="color: var(--dd-cyan);">{{ __('Order volume') }}</div>
                </div>
            </div>
        </div>

        {{-- Analysis Chart --}}
        <div class="dd-panel mb-4 dd-anim dd-delay-2">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h5 class="dd-panel-title">{{ __('Analysis Report') }}</h5>
                    <p class="dd-panel-sub">{{ __('Monthly overview of user registrations and subscription payments') }}</p>
                </div>
                <span class="dd-pill-badge"><span class="dd-live-dot"></span> {{ __('This Year') }}</span>
            </div>
            <div id="users_and_payments_overview"></div>
        </div>

        {{-- Recent Activity Bento Row --}}
        <div class="row g-3 dd-anim dd-delay-3">
            {{-- Recent Boutique Registrations with View / Edit / Delete --}}
            <div class="col-xl-7 col-12">
                <div class="dd-panel dd-panel-flush h-100">
                    <div class="dd-panel-head">
                        <div>
                            <h5 class="dd-panel-title"><i class="ti ti-building-store me-2" style="color: var(--dd-gold-bright);"></i>{{ __('Recent Boutique Registrations') }}</h5>
                            <p class="dd-panel-sub">{{ __('Latest shop owners onboarded to DarziDesk') }}</p>
                        </div>
                        <a href="{{ route('users.index') }}" class="dd-view-all">{{ __('View All') }} <i class="ti ti-arrow-right"></i></a>
                    </div>
                    <div class="table-responsive">
                        <table class="dd-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Owner') }}</th>
                                    <th>{{ __('Email') }}</th>
                                    <th>{{ __('Joined') }}</th>
                                    <th class="text-end">{{ __('Action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($result['recentOwners'] as $owner)
                                    @php $encOwnerId = encrypt($owner->id); @endphp
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="dd-avatar">{{ strtoupper(mb_substr($owner->name, 0, 2)) }}</span>
                                                <span class="dd-trunc fw-semibold text-white" title="{{ $owner->name }}">{{ $owner->name }}</span>
                                            </div>
                                        </td>
                                        <td><span class="dd-trunc text-muted" title="{{ $owner->email }}">{{ $owner->email }}</span></td>
                                        <td class="dd-mono" style="font-size: 11.5px;">{{ $owner->created_at->format('M d, Y') }}</td>
                                        <td class="text-end">
                                            {!! Form::open(['method' => 'DELETE', 'route' => ['users.destroy', $encOwnerId], 'class' => 'd-inline']) !!}
                                                <div class="dd-actions">
                                                    <a class="dd-act-btn is-view" data-bs-toggle="tooltip" title="{{ __('View') }}" href="{{ route('users.show', $encOwnerId) }}">
                                                        <i class="ti ti-eye"></i>
                                                    </a>
                                                    <a class="dd-act-btn is-edit customModal" data-bs-toggle="tooltip" data-size="lg" title="{{ __('Edit') }}" href="#" data-url="{{ route('users.edit', $encOwnerId) }}" data-title="{{ __('Edit User') }}">
                                                        <i class="ti ti-edit"></i>
                                                    </a>
                                                    <a class="dd-act-btn is-delete confirm_dialog" data-bs-toggle="tooltip" title="{{ __('Delete') }}" href="#">
                                                        <i class="ti ti-trash"></i>
                                                    </a>
                                                </div>
                                            {!! Form::close() !!}
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center py-4 text-muted">{{ __('No recent owners registered.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Recent Subscription Billing --}}
            <div class="col-xl-5 col-12">
                <div class="dd-panel dd-panel-flush h-100">
                    <div class="dd-panel-head">
                        <div>
                            <h5 class="dd-panel-title"><i class="ti ti-receipt me-2" style="color: var(--dd-emerald);"></i>{{ __('Recent Subscription Billing') }}</h5>
                            <p class="dd-panel-sub">{{ __('Latest transactions processed on platform') }}</p>
                        </div>
                        <a href="{{ route('subscription.transaction') }}" class="dd-view-all">{{ __('View All') }} <i class="ti ti-arrow-right"></i></a>
                    </div>
                    <div class="table-responsive">
                        <table class="dd-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Owner') }}</th>
                                    <th>{{ __('Amount') }}</th>
                                    <th>{{ __('Method') }}</th>
                                    <th>{{ __('Date') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($result['recentTransactions'] as $txn)
                                    <tr>
                                        <td><span class="dd-trunc fw-semibold text-white">{{ $txn->user ? $txn->user->name : 'N/A' }}</span></td>
                                        <td class="dd-amount">{{ $currency . number_format($txn->amount, 2) }}</td>
                                        <td><span class="dd-pay-badge">{{ $txn->payment_type ?? 'Stripe' }}</span></td>
                                        <td class="dd-mono" style="font-size: 11.5px;">{{ $txn->created_at->format('M d, Y') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center py-4 text-muted">{{ __('No recent transactions recorded.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
