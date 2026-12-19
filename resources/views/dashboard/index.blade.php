@extends('layouts.app')
@section('hide_page_header', true)
@section('page-title')
    {{ __('Dashboard') }}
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
            --dd-surface-glass: rgba(9, 24, 40, 0.82);
            --dd-border: rgba(148, 179, 212, 0.14);
            --dd-border-strong: rgba(217, 164, 65, 0.34);
            --dd-text: #F8FAFC;
            --dd-text-secondary: #CBD5E1;
            --dd-text-muted: #7F93A8;
            --dd-emerald: #34D399;
            --dd-sky: #60A5FA;
            --dd-violet: #A78BFA;
            --dd-rose: #FB7185;
            --dd-cyan: #22D3EE;
            --dd-radius-lg: 20px;
            --dd-radius-md: 14px;
            --dd-radius-sm: 10px;
        }

        .dd-dashboard {
            font-family: 'Hanken Grotesk', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--dd-text);
            padding-bottom: 24px;
        }

        .dd-mono {
            font-family: 'JetBrains Mono', monospace;
            font-variant-numeric: tabular-nums;
        }

        .dd-num {
            font-variant-numeric: tabular-nums;
        }

        /* Subtle entrance animation */
        @keyframes ddFadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes ddPulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.55); }
            50% { box-shadow: 0 0 0 6px rgba(52, 211, 153, 0); }
        }
        .dd-anim {
            animation: ddFadeUp 0.45s cubic-bezier(0.22, 1, 0.36, 1) both;
        }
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

        /* ── Hero Command Header ───────────────────────────────────────── */
        .dd-hero {
            position: relative;
            overflow: hidden;
            background:
                radial-gradient(620px 260px at 92% -10%, rgba(217, 164, 65, 0.18), transparent 62%),
                radial-gradient(420px 220px at 8% 120%, rgba(59, 130, 246, 0.10), transparent 60%),
                linear-gradient(135deg, #091B2E 0%, #071423 100%);
            border: 1px solid var(--dd-border);
            border-radius: 22px;
            padding: 28px 30px;
            margin-bottom: 22px;
            box-shadow: 0 18px 42px -24px rgba(0, 0, 0, 0.75);
        }
        .dd-hero::after {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: 22px;
            padding: 1px;
            background: linear-gradient(135deg, rgba(217, 164, 65, 0.35), transparent 42%, rgba(148, 179, 212, 0.12));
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
            line-height: 1.18;
            color: var(--dd-text);
            margin: 0;
        }
        .dd-hero-subtitle {
            font-size: 14px;
            color: var(--dd-text-muted);
            margin: 6px 0 0;
        }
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

        /* Action dock */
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
            transition: transform 0.18s ease, box-shadow 0.18s ease, filter 0.18s ease;
            box-shadow: 0 8px 20px -8px rgba(217, 164, 65, 0.65);
        }
        .dd-btn-primary:hover {
            color: #061322;
            text-decoration: none;
            transform: translateY(-1px);
            filter: brightness(1.06);
            box-shadow: 0 12px 24px -8px rgba(244, 200, 97, 0.75);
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

        /* ── Section Headers ───────────────────────────────────────────── */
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
            transition: gap 0.18s ease;
        }
        .dd-view-all:hover { color: var(--dd-gold); text-decoration: none; gap: 8px; }

        /* ── Bento KPI Grid ────────────────────────────────────────────── */
        .dd-kpi-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }
        .dd-kpi-grid-4 {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }
        @media (max-width: 1400px) {
            .dd-kpi-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }
        @media (max-width: 1100px) {
            .dd-kpi-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 900px) {
            .dd-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 576px) {
            .dd-kpi-grid, .dd-kpi-grid-4 { grid-template-columns: 1fr; }
        }

        .dd-kpi-link { text-decoration: none; color: inherit; display: block; height: 100%; }
        .dd-kpi-link:hover { text-decoration: none; }

        .dd-kpi-card {
            position: relative;
            background: var(--dd-surface);
            border: 1px solid var(--dd-border);
            border-radius: 18px;
            padding: 18px 20px;
            height: 100%;
            min-height: 148px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.2s ease, border-color 0.2s ease, background 0.2s ease;
            overflow: hidden;
        }
        .dd-kpi-card:hover {
            background: var(--dd-surface-2);
            border-color: var(--dd-border-strong);
            transform: translateY(-2px);
        }
        .dd-kpi-card:hover .dd-kpi-arrow {
            color: var(--dd-gold-bright);
            transform: translate(2px, -2px);
        }
        .dd-kpi-icon {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            background: rgba(14, 34, 56, 0.95);
            border: 1px solid var(--dd-border);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            color: var(--dd-gold-bright);
        }
        .dd-kpi-icon.is-emerald { color: var(--dd-emerald); background: rgba(52, 211, 153, 0.1); border-color: rgba(52, 211, 153, 0.22); }
        .dd-kpi-icon.is-sky { color: var(--dd-sky); background: rgba(96, 165, 250, 0.1); border-color: rgba(96, 165, 250, 0.22); }
        .dd-kpi-icon.is-rose { color: var(--dd-rose); background: rgba(251, 113, 133, 0.1); border-color: rgba(251, 113, 133, 0.22); }
        .dd-kpi-icon.is-violet { color: var(--dd-violet); background: rgba(167, 139, 250, 0.1); border-color: rgba(167, 139, 250, 0.22); }

        .dd-kpi-arrow {
            color: var(--dd-text-muted);
            font-size: 17px;
            transition: transform 0.2s ease, color 0.2s ease;
        }
        .dd-kpi-value {
            font-size: 26px;
            font-weight: 800;
            letter-spacing: -0.025em;
            line-height: 1.15;
            color: var(--dd-text);
            font-variant-numeric: tabular-nums;
            margin-bottom: 3px;
            word-break: break-word;
        }
        .dd-kpi-label {
            font-size: 13px;
            font-weight: 500;
            color: var(--dd-text-muted);
        }
        .dd-kpi-meta {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-top: 8px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 10.5px;
            font-weight: 600;
            color: var(--dd-text-secondary);
        }

        /* Featured Subscription Plan Card */
        .dd-plan-card {
            position: relative;
            overflow: hidden;
            background:
                radial-gradient(220px 140px at 100% 0%, rgba(244, 200, 97, 0.26), transparent 65%),
                linear-gradient(155deg, #132A43 0%, #0A1D30 100%);
            border: 1px solid rgba(217, 164, 65, 0.42);
            border-radius: 18px;
            padding: 18px 20px;
            min-height: 148px;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.2s ease, border-color 0.2s ease;
        }
        .dd-plan-card:hover {
            transform: translateY(-2px);
            border-color: var(--dd-gold-bright);
        }
        .dd-plan-label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: var(--dd-gold-bright);
        }
        .dd-plan-name {
            font-size: 22px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #FFFFFF;
            margin: 4px 0 10px;
        }
        .dd-plan-cta {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 13px;
            border-radius: 999px;
            background: rgba(217, 164, 65, 0.18);
            border: 1px solid rgba(217, 164, 65, 0.45);
            color: var(--dd-gold-bright);
            font-size: 11.5px;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.18s ease;
        }
        .dd-plan-cta:hover {
            background: var(--dd-gold);
            color: #061322;
            text-decoration: none;
        }

        /* ── Bento Panels (Charts / Tables) ────────────────────────────── */
        .dd-panel {
            background: var(--dd-surface);
            border: 1px solid var(--dd-border);
            border-radius: var(--dd-radius-lg);
            padding: 22px 24px;
            box-shadow: 0 14px 34px -26px rgba(0, 0, 0, 0.85);
        }
        .dd-panel-flush {
            padding: 0;
            overflow: hidden;
        }
        .dd-panel-title {
            font-size: 16.5px;
            font-weight: 700;
            letter-spacing: -0.015em;
            color: var(--dd-text);
            margin: 0;
        }
        .dd-panel-sub {
            font-size: 12.5px;
            color: var(--dd-text-muted);
            margin: 3px 0 0;
        }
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
            white-space: nowrap;
        }
        .dd-net-strip {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            padding: 12px 16px;
            margin-bottom: 14px;
            border-radius: 12px;
            background: rgba(14, 34, 56, 0.55);
            border: 1px solid var(--dd-border);
        }
        .dd-net-item-label {
            font-size: 11px;
            color: var(--dd-text-muted);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .dd-net-item-val {
            font-size: 15px;
            font-weight: 800;
            color: var(--dd-text);
            font-variant-numeric: tabular-nums;
            margin-top: 2px;
        }

        /* Status breakdown chips */
        .dd-status-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
            margin-top: 12px;
            padding-top: 14px;
            border-top: 1px solid var(--dd-border);
        }
        .dd-status-chip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 7px 10px;
            border-radius: 10px;
            background: rgba(14, 34, 56, 0.55);
            border: 1px solid var(--dd-border);
            transition: border-color 0.16s ease;
        }
        .dd-status-chip:hover { border-color: rgba(148, 179, 212, 0.3); }

        /* ── Modern Table ──────────────────────────────────────────────── */
        .dd-table {
            width: 100%;
            margin: 0;
            border-collapse: separate;
            border-spacing: 0;
        }
        .dd-table thead th {
            font-family: 'JetBrains Mono', monospace;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.09em;
            text-transform: uppercase;
            color: var(--dd-text-muted);
            background: rgba(14, 34, 56, 0.72);
            border-bottom: 1px solid var(--dd-border);
            padding: 13px 18px;
            white-space: nowrap;
        }
        .dd-table tbody td {
            padding: 14px 18px;
            border-bottom: 1px solid var(--dd-border);
            vertical-align: middle;
            font-size: 13.5px;
            color: var(--dd-text-secondary);
            background: transparent;
        }
        .dd-table tbody tr {
            transition: background 0.16s ease;
        }
        .dd-table tbody tr:hover td {
            background: rgba(14, 34, 56, 0.65);
        }
        .dd-table tbody tr:last-child td {
            border-bottom: none;
        }

        .dd-order-id {
            display: inline-block;
            font-family: 'JetBrains Mono', monospace;
            font-size: 11.5px;
            font-weight: 700;
            color: var(--dd-gold-bright);
            background: var(--dd-gold-soft);
            border: 1px solid var(--dd-gold-ring);
            padding: 3px 8px;
            border-radius: 7px;
            white-space: nowrap;
        }
        .dd-cust-cell {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .dd-cust-avatar {
            width: 30px;
            height: 30px;
            border-radius: 9px;
            background: linear-gradient(135deg, rgba(217, 164, 65, 0.22), rgba(96, 165, 250, 0.18));
            border: 1px solid var(--dd-border);
            color: var(--dd-text);
            font-size: 12px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .dd-cust-name {
            font-weight: 600;
            color: var(--dd-text);
        }
        .dd-meta {
            color: var(--dd-text-muted);
            font-size: 13px;
        }

        /* Status Pills */
        .dd-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 10px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 999px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            white-space: nowrap;
        }
        .dd-badge::before {
            content: '';
            width: 5px;
            height: 5px;
            border-radius: 50%;
            background: currentColor;
        }
        .dd-badge-pending { background: rgba(244, 200, 97, 0.14); color: #F4C861; border: 1px solid rgba(244, 200, 97, 0.35); }
        .dd-badge-in-progress { background: rgba(96, 165, 250, 0.14); color: #60A5FA; border: 1px solid rgba(96, 165, 250, 0.35); }
        .dd-badge-completed { background: rgba(52, 211, 153, 0.14); color: #34D399; border: 1px solid rgba(52, 211, 153, 0.35); }
        .dd-badge-delivered { background: rgba(167, 139, 250, 0.14); color: #A78BFA; border: 1px solid rgba(167, 139, 250, 0.35); }

        .dd-view-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 12px;
            border-radius: 9px;
            background: rgba(14, 34, 56, 0.9);
            border: 1px solid var(--dd-border);
            color: var(--dd-text-secondary);
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.16s ease;
        }
        .dd-view-btn:hover {
            background: var(--dd-gold);
            border-color: var(--dd-gold);
            color: #061322;
            text-decoration: none;
        }

        /* Notification cards (customer portal) */
        .dd-notify-card {
            background: var(--dd-surface);
            border: 1px solid var(--dd-border);
            border-left: 3px solid var(--dd-gold);
            border-radius: 14px;
            padding: 15px 18px;
            margin-bottom: 10px;
            transition: background 0.16s ease, border-color 0.16s ease;
        }
        .dd-notify-card:hover {
            background: var(--dd-surface-2);
            border-color: var(--dd-border-strong);
        }

        /* Override legacy dark theme flat background rules */
        [data-pc-theme="dark"] .dd-panel,
        [data-pc-theme="dark"] .dd-kpi-card,
        [data-pc-theme="dark"] .dd-notify-card {
            background: var(--dd-surface);
            border-color: var(--dd-border);
        }
        [data-pc-theme="dark"] .dd-table thead th {
            background: rgba(14, 34, 56, 0.72);
            border-color: var(--dd-border);
            color: var(--dd-text-muted);
        }
    </style>
@endpush

@push('script-page')
    @if (\Auth::user()->type == 'owner')
        <script>
            var incomeSeries = {!! json_encode($result['incomeExpenseByMonth']['income'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
            var expenseSeries = {!! json_encode($result['incomeExpenseByMonth']['expense'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};

            var options = {
                chart: {
                    type: 'area',
                    height: 300,
                    fontFamily: 'Hanken Grotesk, sans-serif',
                    toolbar: { show: false },
                    zoom: { enabled: false }
                },
                responsive: [{
                    breakpoint: 576,
                    options: {
                        chart: { height: 240 },
                        legend: { position: 'bottom' }
                    }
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
                    gradient: {
                        shadeIntensity: 1,
                        type: 'vertical',
                        opacityFrom: 0.32,
                        opacityTo: 0.01
                    }
                },
                grid: {
                    show: true,
                    borderColor: 'rgba(148, 179, 212, 0.12)',
                    strokeDashArray: 4,
                    xaxis: { lines: { show: false } },
                    yaxis: { lines: { show: true } }
                },
                series: [{
                    name: 'Income',
                    data: incomeSeries
                }, {
                    name: 'Expense',
                    data: expenseSeries
                }],
                xaxis: {
                    categories: {!! json_encode(@$result['incomeExpenseByMonth']['label'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
                    tooltip: { enabled: false },
                    labels: {
                        style: { fontFamily: 'JetBrains Mono', fontSize: '10px', fontWeight: 600, colors: '#7F93A8' }
                    },
                    axisBorder: { show: false },
                    axisTicks: { show: false }
                },
                yaxis: {
                    labels: {
                        style: { fontFamily: 'JetBrains Mono', fontSize: '10px', colors: '#7F93A8' }
                    }
                },
                tooltip: {
                    theme: 'dark',
                    style: { fontFamily: 'Hanken Grotesk', fontSize: '12px' }
                }
            };
            if (document.querySelector('#incomeExpenseByMonth')) {
                new ApexCharts(document.querySelector('#incomeExpenseByMonth'), options).render();
            }

            var rawCounts = {!! json_encode($result['orderStatusDistribution']['counts'] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
            var rawLabels = {!! json_encode($result['orderStatusDistribution']['labels'] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
            var totalOrders = rawCounts.reduce(function(a, b) { return a + Number(b); }, 0);

            var donutOptions = totalOrders > 0 ? {
                chart: { type: 'donut', height: 235, fontFamily: 'Hanken Grotesk, sans-serif' },
                colors: ['#F4C861', '#60A5FA', '#34D399', '#22D3EE', '#D9A441', '#A78BFA', '#FB7185'],
                series: rawCounts,
                labels: rawLabels,
                stroke: { width: 3, colors: ['#091828'] },
                plotOptions: {
                    pie: {
                        donut: {
                            size: '76%',
                            labels: {
                                show: true,
                                name: { show: true, fontSize: '11.5px', color: '#7F93A8', offsetY: -4 },
                                value: { show: true, fontSize: '24px', fontWeight: '800', color: '#F8FAFC', offsetY: 6 },
                                total: {
                                    show: true,
                                    label: 'Total Orders',
                                    fontSize: '11px',
                                    color: '#7F93A8',
                                    formatter: function (w) {
                                        return w.globals.seriesTotals.reduce(function(a, b) { return a + b; }, 0);
                                    }
                                }
                            }
                        }
                    }
                },
                legend: { show: false },
                dataLabels: { enabled: false },
                tooltip: {
                    theme: 'dark',
                    y: { formatter: function(val) { return val + ' Orders'; } }
                }
            } : {
                chart: { type: 'donut', height: 235, fontFamily: 'Hanken Grotesk, sans-serif' },
                colors: ['rgba(148, 179, 212, 0.22)'],
                series: [1],
                labels: ['No Orders Yet'],
                stroke: { width: 3, colors: ['#091828'] },
                plotOptions: {
                    pie: {
                        donut: {
                            size: '76%',
                            labels: {
                                show: true,
                                name: { show: true, fontSize: '11px', color: '#7F93A8', offsetY: -4 },
                                value: { show: true, fontSize: '24px', fontWeight: '800', color: '#7F93A8', offsetY: 6, formatter: function() { return '0'; } },
                                total: { show: true, label: 'Total Orders', fontSize: '11px', color: '#7F93A8', formatter: function() { return '0'; } }
                            }
                        }
                    }
                },
                legend: { show: false },
                dataLabels: { enabled: false },
                tooltip: { enabled: false }
            };

            if (document.querySelector('#orderStatusDonut')) {
                new ApexCharts(document.querySelector('#orderStatusDonut'), donutOptions).render();
            }
        </script>
    @elseif (\Auth::user()->type == 'employee')
        <script>
            var options = {
                chart: { type: 'bar', height: 300, fontFamily: 'Hanken Grotesk, sans-serif', toolbar: { show: false } },
                colors: ['#D9A441', '#60A5FA'],
                plotOptions: { bar: { borderRadius: 7, columnWidth: '44%' } },
                dataLabels: { enabled: false },
                legend: {
                    show: true,
                    position: 'top',
                    horizontalAlign: 'right',
                    fontFamily: 'JetBrains Mono',
                    fontSize: '10.5px',
                    fontWeight: 600,
                    labels: { colors: '#CBD5E1' }
                },
                grid: { show: true, borderColor: 'rgba(148, 179, 212, 0.12)', strokeDashArray: 4 },
                series: [{
                    name: 'Completed',
                    data: {!! json_encode($result['totalOrderStatus']['completed'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
                }, {
                    name: 'Pending',
                    data: {!! json_encode($result['totalOrderStatus']['pending'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
                }],
                xaxis: {
                    categories: {!! json_encode(@$result['totalOrderStatus']['label'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
                    labels: { style: { fontFamily: 'JetBrains Mono', fontSize: '10px', colors: '#7F93A8' } },
                    axisBorder: { show: false },
                    axisTicks: { show: false }
                },
                yaxis: {
                    labels: { style: { fontFamily: 'JetBrains Mono', fontSize: '10px', colors: '#7F93A8' } }
                },
                tooltip: { theme: 'dark' }
            };
            if (document.querySelector('#totalOrderStatus')) {
                new ApexCharts(document.querySelector('#totalOrderStatus'), options).render();
            }
        </script>
    @endif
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
        @if (\Auth::user()->type == 'owner')
            {{-- ══ OWNER DASHBOARD ══ --}}
            <div class="dd-hero dd-anim">
                <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3">
                    <div>
                        <div class="dd-hero-eyebrow">
                            <span class="dd-live-dot"></span>
                            {{ __('Atelier Command Center') }}
                        </div>
                        <h2 class="dd-hero-title">{{ $greeting }}, {{ Auth::user()->name }}</h2>
                        <p class="dd-hero-subtitle">{{ __('Here\'s your tailoring business overview for today') }}</p>
                    </div>
                    <div class="dd-date-pill">
                        <i class="ti ti-calendar-event"></i>
                        {{ now()->format('D, d M Y') }}
                    </div>
                </div>

                <div class="dd-action-dock">
                    <a href="{{ route('order.create') }}" class="dd-btn-primary">
                        <i class="ti ti-plus"></i> {{ __('New Custom Order') }}
                    </a>
                    <a href="{{ route('pos.index') }}" class="dd-btn-ghost">
                        <i class="ti ti-calculator"></i> {{ __('POS Billing') }}
                    </a>
                    <a href="{{ route('production.index') }}" class="dd-btn-ghost">
                        <i class="ti ti-timeline"></i> {{ __('Production Pipeline') }}
                    </a>
                    <a href="{{ route('customer.index') }}" class="dd-btn-ghost">
                        <i class="ti ti-users"></i> {{ __('Clients Directory') }}
                    </a>
                </div>
            </div>

            <div class="dd-section-head dd-anim dd-delay-1">
                <span class="dd-section-label">{{ __('Business Metrics') }}</span>
            </div>

            <div class="dd-kpi-grid dd-anim dd-delay-1">
                {{-- Subscription Plan --}}
                <div class="dd-plan-card">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="dd-plan-label"><i class="ti ti-crown"></i> {{ __('Active Plan') }}</span>
                        <span class="dd-live-dot"></span>
                    </div>
                    <div>
                        <div class="dd-plan-name">
                            {{ !empty($result['subscription']) ? $result['subscription']->title : __('No Plan') }}
                        </div>
                        <a href="{{ route('subscriptions.index') }}" class="dd-plan-cta">
                            {{ __('Upgrade') }} <i class="ti ti-arrow-up-right"></i>
                        </a>
                    </div>
                </div>

                {{-- Total Clients --}}
                <a href="{{ route('customer.index') }}" class="dd-kpi-link">
                    <div class="dd-kpi-card">
                        <div class="d-flex align-items-center justify-content-between">
                            <span class="dd-kpi-icon is-sky"><i class="ti ti-users"></i></span>
                            <i class="ti ti-arrow-up-right dd-kpi-arrow"></i>
                        </div>
                        <div class="mt-3">
                            <div class="dd-kpi-value">{{ $result['totalCustomer'] }}</div>
                            <div class="dd-kpi-label">{{ __('Total Clients') }}</div>
                            <div class="dd-kpi-meta" style="color: var(--dd-sky);"><i class="ti ti-trending-up"></i> {{ __('Active clients') }}</div>
                        </div>
                    </div>
                </a>

                {{-- Cloth Types --}}
                <a href="{{ route('cloth-type.index') }}" class="dd-kpi-link">
                    <div class="dd-kpi-card">
                        <div class="d-flex align-items-center justify-content-between">
                            <span class="dd-kpi-icon is-violet"><i class="ti ti-hanger"></i></span>
                            <i class="ti ti-arrow-up-right dd-kpi-arrow"></i>
                        </div>
                        <div class="mt-3">
                            <div class="dd-kpi-value">{{ $result['totalClothType'] }}</div>
                            <div class="dd-kpi-label">{{ __('Cloth Types') }}</div>
                            <div class="dd-kpi-meta" style="color: var(--dd-violet);"><i class="ti ti-category"></i> {{ __('Categories') }}</div>
                        </div>
                    </div>
                </a>

                {{-- Total Income --}}
                <a href="{{ route('income.data') }}" class="dd-kpi-link">
                    <div class="dd-kpi-card">
                        <div class="d-flex align-items-center justify-content-between">
                            <span class="dd-kpi-icon is-emerald"><i class="ti ti-wallet"></i></span>
                            <i class="ti ti-arrow-up-right dd-kpi-arrow"></i>
                        </div>
                        <div class="mt-3">
                            <div class="dd-kpi-value">{{ $currency . number_format($result['totalIncome'], 2) }}</div>
                            <div class="dd-kpi-label">{{ __('Total Income') }}</div>
                            <div class="dd-kpi-meta" style="color: var(--dd-emerald);"><i class="ti ti-trending-up"></i> {{ __('Revenue earned') }}</div>
                        </div>
                    </div>
                </a>

                {{-- Total Expense --}}
                <a href="{{ route('expense.data') }}" class="dd-kpi-link">
                    <div class="dd-kpi-card">
                        <div class="d-flex align-items-center justify-content-between">
                            <span class="dd-kpi-icon is-rose"><i class="ti ti-credit-card"></i></span>
                            <i class="ti ti-arrow-up-right dd-kpi-arrow"></i>
                        </div>
                        <div class="mt-3">
                            <div class="dd-kpi-value">{{ $currency . number_format($result['totalExpense'], 2) }}</div>
                            <div class="dd-kpi-label">{{ __('Total Expense') }}</div>
                            <div class="dd-kpi-meta" style="color: var(--dd-rose);"><i class="ti ti-arrow-down-right"></i> {{ __('Costs incurred') }}</div>
                        </div>
                    </div>
                </a>
            </div>

            {{-- Analytics Bento Row --}}
            <div class="row g-3 mb-4 dd-anim dd-delay-2">
                <div class="col-lg-8">
                    <div class="dd-panel h-100">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <div>
                                <h5 class="dd-panel-title">{{ __('Income vs Expense') }}</h5>
                                <p class="dd-panel-sub">{{ __('Monthly overview of your financial performance') }}</p>
                            </div>
                            <span class="dd-pill-badge">
                                <span class="dd-live-dot"></span> {{ __('This Year') }}
                            </span>
                        </div>

                        @php
                            $netProfit = (float) ($result['totalIncome'] ?? 0) - (float) ($result['totalExpense'] ?? 0);
                        @endphp
                        <div class="dd-net-strip">
                            <div>
                                <div class="dd-net-item-label"><span style="width:7px;height:7px;border-radius:50%;background:var(--dd-gold);display:inline-block;"></span> {{ __('Income') }}</div>
                                <div class="dd-net-item-val">{{ $currency . number_format($result['totalIncome'], 2) }}</div>
                            </div>
                            <div>
                                <div class="dd-net-item-label"><span style="width:7px;height:7px;border-radius:50%;background:var(--dd-sky);display:inline-block;"></span> {{ __('Expense') }}</div>
                                <div class="dd-net-item-val">{{ $currency . number_format($result['totalExpense'], 2) }}</div>
                            </div>
                            <div>
                                <div class="dd-net-item-label"><span style="width:7px;height:7px;border-radius:50%;background:{{ $netProfit >= 0 ? 'var(--dd-emerald)' : 'var(--dd-rose)' }};display:inline-block;"></span> {{ __('Net Profit') }}</div>
                                <div class="dd-net-item-val" style="color: {{ $netProfit >= 0 ? 'var(--dd-emerald)' : 'var(--dd-rose)' }};">{{ $currency . number_format($netProfit, 2) }}</div>
                            </div>
                        </div>

                        <div id="incomeExpenseByMonth"></div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="dd-panel h-100 d-flex flex-column">
                        <div class="mb-2">
                            <h5 class="dd-panel-title">{{ __('Order Status Breakdown') }}</h5>
                            <p class="dd-panel-sub">{{ __('Real-time status distribution') }}</p>
                        </div>
                        <div id="orderStatusDonut" class="flex-grow-1 d-flex align-items-center justify-content-center" style="min-height: 235px;"></div>

                        @php
                            $statusDots = [
                                'pending' => '#F4C861',
                                'in_progress' => '#60A5FA',
                                'completed' => '#34D399',
                                'ready_for_delivery' => '#22D3EE',
                                'delivered' => '#D9A441',
                                'on_hold' => '#A78BFA',
                                'cancelled' => '#FB7185',
                            ];
                            $labels = $result['orderStatusDistribution']['labels'] ?? [];
                            $counts = $result['orderStatusDistribution']['counts'] ?? [];
                            $statusKeys = array_keys(\App\Models\Order::$status);
                        @endphp

                        <div class="dd-status-list">
                            @foreach ($statusKeys as $idx => $sKey)
                                @php
                                    $sLabel = $labels[$idx] ?? ucwords(str_replace('_', ' ', $sKey));
                                    $sCount = $counts[$idx] ?? 0;
                                    $dotColor = $statusDots[$sKey] ?? '#94A3B8';
                                @endphp
                                <div class="dd-status-chip">
                                    <div class="d-flex align-items-center gap-2 overflow-hidden">
                                        <span style="width:7px;height:7px;border-radius:50%;background:{{ $dotColor }};flex-shrink:0;"></span>
                                        <span class="text-truncate" style="font-size:11.5px;font-weight:600;color:var(--dd-text-secondary);">{{ $sLabel }}</span>
                                    </div>
                                    <span class="dd-mono" style="font-size:11.5px;font-weight:700;color:var(--dd-text);">{{ $sCount }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            {{-- Recent Orders Table --}}
            @if (isset($result['recentOrders']) && count($result['recentOrders']) > 0)
                <div class="dd-section-head dd-anim dd-delay-3">
                    <span class="dd-section-label">{{ __('Recent Orders') }}</span>
                    <a href="{{ route('order.index') }}" class="dd-view-all">
                        {{ __('View All') }} <i class="ti ti-arrow-right"></i>
                    </a>
                </div>

                <div class="dd-panel dd-panel-flush dd-anim dd-delay-3">
                    <div class="table-responsive">
                        <table class="dd-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Order ID') }}</th>
                                    <th>{{ __('Customer') }}</th>
                                    <th class="d-none d-md-table-cell">{{ __('Order Date') }}</th>
                                    <th>{{ __('Deadline') }}</th>
                                    <th class="d-none d-lg-table-cell">{{ __('Cloth Type') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th class="text-end">{{ __('Action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($result['recentOrders'] as $order)
                                    @php
                                        $custName = !empty($order->customers) ? $order->customers->name : '-';
                                        $initial = $custName !== '-' ? strtoupper(mb_substr($custName, 0, 1)) : '?';
                                        $badgeClass = match($order->status) {
                                            'pending' => 'dd-badge-pending',
                                            'completed' => 'dd-badge-completed',
                                            'delivered' => 'dd-badge-delivered',
                                            default => 'dd-badge-in-progress',
                                        };
                                    @endphp
                                    <tr>
                                        <td><span class="dd-order-id">{{ orderPrefix() . $order->order_id }}</span></td>
                                        <td>
                                            <div class="dd-cust-cell">
                                                <span class="dd-cust-avatar">{{ $initial }}</span>
                                                <span class="dd-cust-name">{{ $custName }}</span>
                                            </div>
                                        </td>
                                        <td class="d-none d-md-table-cell"><span class="dd-meta dd-num">{{ dateFormat($order->order_date) }}</span></td>
                                        <td><span class="dd-meta dd-num">{{ dateFormat($order->deadline_date) }}</span></td>
                                        <td class="d-none d-lg-table-cell"><span class="dd-meta">{{ !empty($order->clothTypes) ? $order->clothTypes->title : '-' }}</span></td>
                                        <td>
                                            <span class="dd-badge {{ $badgeClass }}">
                                                {{ \App\Models\Order::$status[$order->status] ?? ucwords(str_replace('_', ' ', $order->status)) }}
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            @can('show order')
                                                <a class="dd-view-btn" href="{{ route('order.show', \Illuminate\Support\Facades\Crypt::encrypt($order->id)) }}">
                                                    <i class="ti ti-eye"></i> {{ __('View') }}
                                                </a>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

        @elseif (\Auth::user()->type == 'employee')
            {{-- ══ EMPLOYEE DASHBOARD ══ --}}
            <div class="dd-hero dd-anim">
                <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3">
                    <div>
                        <div class="dd-hero-eyebrow"><span class="dd-live-dot"></span> {{ __('Staff Workspace') }}</div>
                        <h2 class="dd-hero-title">{{ $greeting }}, {{ Auth::user()->name }}</h2>
                        <p class="dd-hero-subtitle">{{ __('Your work overview and assigned tasks') }}</p>
                    </div>
                    <div class="dd-date-pill">
                        <i class="ti ti-calendar-event"></i> {{ now()->format('D, d M Y') }}
                    </div>
                </div>
            </div>

            <div class="dd-section-head dd-anim dd-delay-1">
                <span class="dd-section-label">{{ __('My Work Metrics') }}</span>
            </div>

            <div class="dd-kpi-grid-4 dd-anim dd-delay-1">
                <div class="dd-kpi-card">
                    <span class="dd-kpi-icon is-sky"><i class="ti ti-users"></i></span>
                    <div class="mt-3">
                        <div class="dd-kpi-value">{{ $result['totalCustomer'] }}</div>
                        <div class="dd-kpi-label">{{ __('Total Customers') }}</div>
                        <div class="dd-kpi-meta" style="color: var(--dd-sky);">{{ __('Assigned clients') }}</div>
                    </div>
                </div>
                <div class="dd-kpi-card">
                    <span class="dd-kpi-icon is-violet"><i class="ti ti-ruler-2"></i></span>
                    <div class="mt-3">
                        <div class="dd-kpi-value">{{ $result['totalMeasurement'] }}</div>
                        <div class="dd-kpi-label">{{ __('Total Measurements') }}</div>
                        <div class="dd-kpi-meta" style="color: var(--dd-violet);">{{ __('Recorded') }}</div>
                    </div>
                </div>
                <div class="dd-kpi-card">
                    <span class="dd-kpi-icon"><i class="ti ti-shopping-cart"></i></span>
                    <div class="mt-3">
                        <div class="dd-kpi-value">{{ $result['totalOrder'] }}</div>
                        <div class="dd-kpi-label">{{ __('Total Orders') }}</div>
                        <div class="dd-kpi-meta" style="color: var(--dd-gold-bright);">{{ __('All assigned') }}</div>
                    </div>
                </div>
                <div class="dd-kpi-card">
                    <span class="dd-kpi-icon is-emerald"><i class="ti ti-calendar-event"></i></span>
                    <div class="mt-3">
                        <div class="dd-kpi-value">{{ $result['totalTodayOrder'] }}</div>
                        <div class="dd-kpi-label">{{ __('Today\'s Orders') }}</div>
                        <div class="dd-kpi-meta" style="color: var(--dd-emerald);"><span class="dd-live-dot"></span> {{ __('Live') }}</div>
                    </div>
                </div>
            </div>

            <div class="dd-panel mb-4 dd-anim dd-delay-2">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <h5 class="dd-panel-title">{{ __('Order Status Overview') }}</h5>
                        <p class="dd-panel-sub">{{ __('Completed vs Pending orders this week') }}</p>
                    </div>
                    <span class="dd-pill-badge"><span class="dd-live-dot"></span> {{ __('This Week') }}</span>
                </div>
                <div id="totalOrderStatus"></div>
            </div>

            <div class="dd-section-head dd-anim dd-delay-3">
                <span class="dd-section-label">{{ __('Order List') }}</span>
                <a href="{{ route('order.index') }}" class="dd-view-all">{{ __('View All') }} <i class="ti ti-arrow-right"></i></a>
            </div>

            <div class="dd-panel dd-panel-flush dd-anim dd-delay-3">
                <div class="table-responsive">
                    <table class="dd-table">
                        <thead>
                            <tr>
                                <th>{{ __('Order ID') }}</th>
                                <th>{{ __('Customer') }}</th>
                                <th class="d-none d-md-table-cell">{{ __('Order Date') }}</th>
                                <th>{{ __('Deadline') }}</th>
                                <th class="d-none d-lg-table-cell">{{ __('Cloth Type') }}</th>
                                <th class="d-none d-lg-table-cell">{{ __('Gender') }}</th>
                                <th class="d-none d-lg-table-cell">{{ __('Responsible') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th class="text-end">{{ __('Action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($result['notifyOrder'] as $order)
                                @php
                                    $custName = !empty($order->customers) ? $order->customers->name : '-';
                                    $initial = $custName !== '-' ? strtoupper(mb_substr($custName, 0, 1)) : '?';
                                    $badgeClass = match($order->status) {
                                        'pending' => 'dd-badge-pending',
                                        'completed' => 'dd-badge-completed',
                                        'delivered' => 'dd-badge-delivered',
                                        default => 'dd-badge-in-progress',
                                    };
                                @endphp
                                <tr>
                                    <td><span class="dd-order-id">{{ orderPrefix() . $order->order_id }}</span></td>
                                    <td>
                                        <div class="dd-cust-cell">
                                            <span class="dd-cust-avatar">{{ $initial }}</span>
                                            <span class="dd-cust-name">{{ $custName }}</span>
                                        </div>
                                    </td>
                                    <td class="d-none d-md-table-cell"><span class="dd-meta dd-num">{{ dateFormat($order->order_date) }}</span></td>
                                    <td><span class="dd-meta dd-num">{{ dateFormat($order->deadline_date) }}</span></td>
                                    <td class="d-none d-lg-table-cell"><span class="dd-meta">{{ !empty($order->clothTypes) ? $order->clothTypes->title : '-' }}</span></td>
                                    <td class="d-none d-lg-table-cell"><span class="dd-meta">{{ $order->gender }}</span></td>
                                    <td class="d-none d-lg-table-cell"><span class="dd-meta">{{ !empty($order->users) ? $order->users->name : '-' }}</span></td>
                                    <td>
                                        <span class="dd-badge {{ $badgeClass }}">
                                            {{ \App\Models\Order::$status[$order->status] ?? ucwords(str_replace('_', ' ', $order->status)) }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        @can('show order')
                                            <a class="dd-view-btn" href="{{ route('order.show', \Illuminate\Support\Facades\Crypt::encrypt($order->id)) }}">
                                                <i class="ti ti-eye"></i> {{ __('View') }}
                                            </a>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

        @elseif (Auth::user()->type == 'customer')
            {{-- ══ CUSTOMER DASHBOARD ══ --}}
            <div class="dd-hero dd-anim">
                <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3">
                    <div>
                        <div class="dd-hero-eyebrow"><span class="dd-live-dot"></span> {{ __('My Portal') }}</div>
                        <h2 class="dd-hero-title">{{ $greeting }}, {{ Auth::user()->name }}</h2>
                        <p class="dd-hero-subtitle">{{ __('Track your orders, measurements and invoices') }}</p>
                    </div>
                    <div class="dd-date-pill">
                        <i class="ti ti-calendar-event"></i> {{ now()->format('D, d M Y') }}
                    </div>
                </div>

                <div class="dd-action-dock">
                    <a href="{{ route('customer.orders') }}" class="dd-btn-primary">
                        <i class="ti ti-shopping-cart"></i> {{ __('View My Orders') }}
                    </a>
                    <a href="{{ route('customer.measurements') }}" class="dd-btn-ghost">
                        <i class="ti ti-ruler"></i> {{ __('My Measurements') }}
                    </a>
                    <a href="{{ route('customer.invoices') }}" class="dd-btn-ghost">
                        <i class="ti ti-receipt"></i> {{ __('My Invoices') }}
                    </a>
                    <a href="{{ route('customer.track') }}" class="dd-btn-ghost">
                        <i class="ti ti-search"></i> {{ __('Track Order') }}
                    </a>
                </div>
            </div>

            <div class="dd-section-head dd-anim dd-delay-1">
                <span class="dd-section-label">{{ __('Your Overview') }}</span>
            </div>

            <div class="dd-kpi-grid-4 dd-anim dd-delay-1">
                <a href="{{ route('customer.measurements') }}" class="dd-kpi-link">
                    <div class="dd-kpi-card">
                        <div class="d-flex align-items-center justify-content-between">
                            <span class="dd-kpi-icon is-violet"><i class="ti ti-ruler"></i></span>
                            <i class="ti ti-arrow-up-right dd-kpi-arrow"></i>
                        </div>
                        <div class="mt-3">
                            <div class="dd-kpi-value">{{ $result['totalMeasurement'] }}</div>
                            <div class="dd-kpi-label">{{ __('Total Measurements') }}</div>
                            <div class="dd-kpi-meta" style="color: var(--dd-violet);">{{ __('Saved profiles') }}</div>
                        </div>
                    </div>
                </a>
                <a href="{{ route('customer.orders') }}" class="dd-kpi-link">
                    <div class="dd-kpi-card">
                        <div class="d-flex align-items-center justify-content-between">
                            <span class="dd-kpi-icon is-sky"><i class="ti ti-shopping-cart"></i></span>
                            <i class="ti ti-arrow-up-right dd-kpi-arrow"></i>
                        </div>
                        <div class="mt-3">
                            <div class="dd-kpi-value">{{ $result['totalOrder'] }}</div>
                            <div class="dd-kpi-label">{{ __('Total Orders') }}</div>
                            <div class="dd-kpi-meta" style="color: var(--dd-sky);">{{ __('All orders') }}</div>
                        </div>
                    </div>
                </a>
                <a href="{{ route('customer.invoices') }}" class="dd-kpi-link">
                    <div class="dd-kpi-card">
                        <div class="d-flex align-items-center justify-content-between">
                            <span class="dd-kpi-icon is-emerald"><i class="ti ti-cash"></i></span>
                            <i class="ti ti-arrow-up-right dd-kpi-arrow"></i>
                        </div>
                        <div class="mt-3">
                            <div class="dd-kpi-value">{{ priceFormat($result['totalPaidAmount'] ?? 0) }}</div>
                            <div class="dd-kpi-label">{{ __('Total Paid') }}</div>
                            <div class="dd-kpi-meta" style="color: var(--dd-emerald);">{{ __('Settled') }}</div>
                        </div>
                    </div>
                </a>
                <a href="{{ route('customer.invoices') }}" class="dd-kpi-link">
                    <div class="dd-kpi-card">
                        <div class="d-flex align-items-center justify-content-between">
                            <span class="dd-kpi-icon is-rose"><i class="ti ti-alert-circle"></i></span>
                            <i class="ti ti-arrow-up-right dd-kpi-arrow"></i>
                        </div>
                        <div class="mt-3">
                            <div class="dd-kpi-value">{{ priceFormat($result['totalUnpaidAmount'] ?? 0) }}</div>
                            <div class="dd-kpi-label">{{ __('Unpaid Amount') }}</div>
                            <div class="dd-kpi-meta" style="color: var(--dd-rose);">{{ __('Outstanding') }}</div>
                        </div>
                    </div>
                </a>
            </div>

            @if(isset($result['recentOrders']) && count($result['recentOrders']) > 0)
                <div class="dd-section-head dd-anim dd-delay-2">
                    <span class="dd-section-label">{{ __('Recent Tailoring Orders') }}</span>
                    <a href="{{ route('customer.orders') }}" class="dd-view-all">{{ __('View All') }} <i class="ti ti-arrow-right"></i></a>
                </div>
                <div class="dd-panel dd-panel-flush mb-4 dd-anim dd-delay-2">
                    <div class="table-responsive">
                        <table class="dd-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Order #') }}</th>
                                    <th>{{ __('Cloth Type') }}</th>
                                    <th>{{ __('Order Date') }}</th>
                                    <th>{{ __('Delivery Date') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th class="text-end">{{ __('Action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($result['recentOrders'] as $rOrder)
                                    @php
                                        $badgeClass = match($rOrder->status) {
                                            'pending' => 'dd-badge-pending',
                                            'completed', 'ready_for_delivery', 'delivered' => 'dd-badge-completed',
                                            default => 'dd-badge-in-progress',
                                        };
                                    @endphp
                                    <tr>
                                        <td><span class="dd-order-id">{{ orderPrefix() . $rOrder->id }}</span></td>
                                        <td>{{ $rOrder->clothTypes->title ?? $rOrder->clothTypes->name ?? '-' }}</td>
                                        <td><span class="dd-meta dd-num">{{ $rOrder->order_date ? \Carbon\Carbon::parse($rOrder->order_date)->format('d M Y') : '-' }}</span></td>
                                        <td><span class="dd-meta dd-num">{{ $rOrder->deadline_date ? \Carbon\Carbon::parse($rOrder->deadline_date)->format('d M Y') : '-' }}</span></td>
                                        <td><span class="dd-badge {{ $badgeClass }}">{{ ucwords(str_replace('_', ' ', $rOrder->status)) }}</span></td>
                                        <td class="text-end">
                                            <a href="{{ route('customer.orders.show', $rOrder->id) }}" class="dd-view-btn">
                                                <i class="ti ti-eye"></i> {{ __('View') }}
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if (count($result['notifyOrder']) > 0)
                <div class="dd-section-head dd-anim dd-delay-3">
                    <span class="dd-section-label">{{ __('Order Notifications') }}</span>
                </div>
                @foreach ($result['notifyOrder'] as $order)
                    @php
                        if (!in_array($order->status, ['pending', 'in_progress', 'completed'])) {
                            continue;
                        }
                        $badgeClass = match($order->status) {
                            'pending' => 'dd-badge-pending',
                            'completed' => 'dd-badge-completed',
                            default => 'dd-badge-in-progress',
                        };
                    @endphp
                    <div class="dd-notify-card dd-anim dd-delay-3">
                        <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-2">
                            <div class="d-flex align-items-center gap-3">
                                <span class="dd-kpi-icon"><i class="ti ti-shopping-cart"></i></span>
                                <div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <span class="dd-order-id">{{ orderPrefix() . $order->id }}</span>
                                        <span class="dd-badge {{ $badgeClass }}">{{ ucwords(str_replace('_', ' ', $order->status)) }}</span>
                                    </div>
                                    <div class="dd-meta mt-1">
                                        <span><i class="ti ti-calendar me-1"></i>{{ __('Order') }}: {{ \Carbon\Carbon::parse($order->order_date)->format('d M Y') }}</span>
                                        <span class="ms-3"><i class="ti ti-clock me-1"></i>{{ __('Deadline') }}: {{ \Carbon\Carbon::parse($order->deadline_date)->format('d M Y') }}</span>
                                    </div>
                                </div>
                            </div>
                            <a href="{{ route('customer.orders.show', $order->id) }}" class="dd-view-btn">
                                <i class="ti ti-eye"></i> {{ __('View Order') }}
                            </a>
                        </div>
                    </div>
                @endforeach
            @endif
        @endif
    </div>
@endsection

@push('script-page')
<script>
    window.fetchDashboardStats = function() {
        $.get("{{ route('dashboard') }}", function(html) {
            var $newContent = $(html).find('.dd-dashboard');
            if ($newContent.length) {
                $('.dd-dashboard').html($newContent.html());
            }
        });
    };
</script>
@endpush
