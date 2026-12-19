<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Executive Overview - {{ env('APP_NAME', 'DarziDesk') }}</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;500;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0" rel="stylesheet">
    <style>
        :root {
            --primary-teal: #006A67;
            --accent-teal: #26A69A;
            --dark-navy: #0B1C30;
            --bg-light: #F4F7F9;
            --card-border: #E2E8F0;
            --text-dark: #1E293B;
            --text-muted: #64748B;
            --font-main: 'Hanken Grotesk', sans-serif;
            --font-code: 'JetBrains Mono', monospace;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: var(--font-main);
            background: var(--bg-light);
            color: var(--text-dark);
            display: flex;
            min-height: 100vh;
        }

        .sidebar {
            width: 240px; background: #FFFFFF; border-right: 1px solid var(--card-border);
            display: flex; flex-direction: column; justify-content: space-between;
            padding: 24px 16px; position: fixed; top: 0; bottom: 0; left: 0; z-index: 100;
        }

        .brand-box { display: flex; align-items: center; gap: 10px; }
        .brand-box h2 { font-size: 16px; font-weight: 800; color: var(--primary-teal); }
        .brand-box span { font-size: 9px; font-weight: 800; letter-spacing: 1.5px; color: var(--text-muted); display: block; }

        .nav-section-label { font-size: 10px; font-weight: 800; letter-spacing: 1px; color: var(--text-muted); uppercase; margin: 16px 0 6px 12px; }

        .nav-list { list-style: none; }
        .nav-item { margin-bottom: 2px; }

        .nav-link {
            display: flex; align-items: center; gap: 12px;
            padding: 8px 12px; border-radius: 10px; font-size: 13px; font-weight: 600;
            color: var(--text-dark); text-decoration: none; transition: all 0.2s;
        }

        .nav-link.active { background: #E6FFFA; color: var(--primary-teal); font-weight: 700; border-left: 3px solid var(--primary-teal); }

        .sidebar-user-widget {
            background: #F8FAFC; border-radius: 12px; padding: 10px; display: flex; align-items: center; gap: 10px;
        }
        .user-avatar { width: 34px; height: 34px; border-radius: 50%; object-fit: cover; }

        .main-wrapper { margin-left: 240px; flex: 1; display: flex; flex-direction: column; }

        .top-header {
            height: 64px; background: #FFFFFF; border-bottom: 1px solid var(--card-border);
            display: flex; align-items: center; justify-content: space-between; padding: 0 28px;
            position: sticky; top: 0; z-index: 90;
        }

        .search-bar {
            background: #F1F5F9; border-radius: 20px; padding: 6px 16px;
            display: flex; align-items: center; gap: 8px; width: 340px;
        }

        .search-bar input { border: none; background: transparent; outline: none; font-family: var(--font-main); font-size: 12.5px; width: 100%; }

        .btn-export-report {
            background: var(--primary-teal); color: #FFF; border: none;
            padding: 8px 16px; border-radius: 8px; font-size: 12.5px; font-weight: 700; cursor: pointer; display: flex; align-items: center; gap: 6px;
        }

        .content-area { padding: 28px; max-width: 1250px; margin: 0 auto; width: 100%; position: relative; }

        .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 18px; margin-bottom: 28px; }

        .stat-card {
            background: #FFFFFF; border: 1px solid var(--card-border);
            border-radius: 16px; padding: 20px; position: relative;
        }

        .stat-card-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 8px; }
        .stat-title { font-size: 12px; font-weight: 700; color: var(--text-muted); }
        .stat-icon { font-size: 28px; opacity: 0.25; color: var(--text-dark); }

        .stat-val { font-size: 28px; font-weight: 800; font-family: var(--font-code); margin-bottom: 4px; }
        .stat-sub { font-size: 11px; font-weight: 700; }

        .grid-2col { display: grid; grid-template-columns: 1.8fr 1fr; gap: 24px; margin-bottom: 28px; }

        .card-box { background: #FFFFFF; border: 1px solid var(--card-border); border-radius: 18px; padding: 24px; }
        .card-box-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .card-box-title { font-size: 15px; font-weight: 800; }

        .branch-table { width: 100%; border-collapse: collapse; text-align: left; }
        .branch-table th { font-size: 10.5px; font-weight: 800; letter-spacing: 0.8px; color: var(--text-muted); uppercase; padding-bottom: 12px; border-bottom: 1px solid var(--card-border); }
        .branch-table td { padding: 14px 0; font-size: 13px; border-bottom: 1px solid var(--card-border); }

        .branch-avatar-circle {
            width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
            font-size: 11px; font-weight: 800; color: #FFF; flex-shrink: 0;
        }

        .growth-pill-green { background: #E6FFFA; color: var(--primary-teal); font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 6px; }
        .growth-pill-red { background: #FEE2E2; color: #E53E3E; font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 6px; }

        .capacity-dot { width: 6px; height: 6px; border-radius: 50%; display: inline-block; margin-right: 4px; }

        .artisan-list { display: flex; flex-direction: column; gap: 14px; margin-bottom: 20px; }

        .artisan-row { display: flex; justify-content: space-between; align-items: center; }
        .artisan-left { display: flex; align-items: center; gap: 10px; }

        .rank-badge {
            width: 20px; height: 20px; border-radius: 50%; font-size: 10px; font-weight: 800;
            display: flex; align-items: center; justify-content: center; color: #FFF; position: absolute; bottom: -2px; right: -2px;
        }

        .artisan-avatar-wrap { position: relative; }
        .artisan-avatar { width: 38px; height: 38px; border-radius: 50%; object-fit: cover; }

        .artisan-name { font-size: 13px; font-weight: 800; }
        .artisan-sub { font-size: 11px; color: var(--text-muted); }

        .artisan-rev { font-family: var(--font-code); font-weight: 800; font-size: 14px; color: var(--primary-teal); text-align: right; }

        .btn-view-leaderboard {
            width: 100%; background: #F8FAFC; border: 1px solid var(--card-border);
            padding: 10px; border-radius: 10px; font-size: 12.5px; font-weight: 700; cursor: pointer; text-align: center; color: var(--text-dark);
        }

        .bottom-grid-2col { display: grid; grid-template-columns: 1.8fr 1fr; gap: 24px; }

        .chart-placeholder-box {
            height: 140px; border: 1px dashed var(--card-border); border-radius: 12px;
            display: flex; align-items: center; justify-content: center; color: var(--text-muted); font-size: 12px; font-weight: 700; margin-top: 10px;
        }

        .target-cluster-row { margin-bottom: 14px; }
        .target-header { display: flex; justify-content: space-between; font-size: 12px; font-weight: 700; margin-bottom: 6px; }

        .bar-bg { height: 8px; background: #E2E8F0; border-radius: 4px; overflow: hidden; }
        .bar-fill { height: 100%; background: var(--primary-teal); border-radius: 4px; }

        .fab-add-btn {
            position: absolute; bottom: 28px; right: 28px; width: 48px; height: 48px;
            border-radius: 50%; background: var(--primary-teal); color: #FFF;
            border: none; display: flex; align-items: center; justify-content: center;
            box-shadow: 0 4px 12px rgba(0,106,103,0.3); cursor: pointer;
        }
    </style>
</head>
<body>

    <!-- Sidebar Nav -->
    <aside class="sidebar">
        <div>
            <div class="brand-box">
                <span class="material-symbols-outlined" style="font-size:28px; color:var(--primary-teal);">view_in_ar</span>
                <div>
                    <h2>Bespoke Enterprise</h2>
                    <span>Management Suite</span>
                </div>
            </div>

            <ul class="nav-list" style="margin-top:20px;">
                <li class="nav-item">
                    <a href="{{ route('executive.index') }}" class="nav-link active">
                        <span class="material-symbols-outlined">dashboard</span>
                        Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('pos.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">receipt</span>
                        Transactions
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('inventory.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">inventory_2</span>
                        Inventory
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('orders.create.step3') }}" class="nav-link">
                        <span class="material-symbols-outlined">straighten</span>
                        Measurements
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('reconciliation.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">point_of_sale</span>
                        Reconciliation
                    </a>
                </li>
            </ul>

            <div class="nav-section-label">OPERATIONS</div>
            <ul class="nav-list">
                <li class="nav-item">
                    <a href="{{ route('staff.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">group</span>
                        Staff
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('profile.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">storefront</span>
                        Business Profile
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('branches.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">account_tree</span>
                        Branch Management
                    </a>
                </li>
            </ul>

            <div class="nav-section-label">SYSTEM</div>
            <ul class="nav-list">
                <li class="nav-item">
                    <a href="{{ route('roles.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">verified_user</span>
                        Roles & Permissions
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('promotions.index') }}" class="nav-link">
                        <span class="material-symbols-outlined">receipt_long</span>
                        Billing
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <span class="material-symbols-outlined">settings</span>
                        Settings
                    </a>
                </li>
            </ul>
        </div>

        <div class="sidebar-user-widget">
            <img src="{{ asset('assets/images/onboarding_tailor.jpg') }}" class="user-avatar" alt="Julian">
            <div>
                <h5 style="font-size:12.5px; font-weight:800;">Julian Thorne</h5>
                <p style="font-size:10px; color:var(--text-muted);">Global Administrator</p>
            </div>
        </div>
    </aside>

    <!-- Main Wrapper -->
    <div class="main-wrapper">
        <!-- Top Header -->
        <header class="top-header">
            <h3 style="font-size:18px; font-weight:800;">Executive Overview</h3>

            <div class="search-bar">
                <span class="material-symbols-outlined" style="font-size: 16px; color: var(--text-muted);">search</span>
                <input type="text" placeholder="Search consolidated data...">
            </div>

            <div style="display:flex; align-items:center; gap:14px;">
                <span class="material-symbols-outlined" style="font-size: 20px; color: var(--text-muted); cursor: pointer;">notifications</span>
                <span class="material-symbols-outlined" style="font-size: 20px; color: var(--text-muted); cursor: pointer;">history</span>
                <button class="btn-export-report">
                    <span class="material-symbols-outlined" style="font-size:16px;">download</span>
                    Export Report
                </button>
            </div>
        </header>

        <!-- Content Area -->
        <main class="content-area">
            <!-- 4 Top Stat Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-card-header">
                        <div class="stat-title">{{ __('Total Revenue (Invoiced)') }}</div>
                        <span class="material-symbols-outlined stat-icon">payments</span>
                    </div>
                    <div class="stat-val">{{ priceFormat($totalRevenue) }}</div>
                    <div class="stat-sub" style="color:var(--text-muted);">{{ __('Collected') }}: {{ priceFormat($totalCollected) }}</div>
                </div>

                <div class="stat-card">
                    <div class="stat-card-header">
                        <div class="stat-title">{{ __('Total Orders') }}</div>
                        <span class="material-symbols-outlined stat-icon">shopping_bag</span>
                    </div>
                    <div class="stat-val">{{ number_format($totalOrders) }}</div>
                    <div class="stat-sub" style="color:var(--text-muted);">{{ number_format($activeOrders) }} {{ __('active') }}</div>
                </div>

                <div class="stat-card">
                    <div class="stat-card-header">
                        <div class="stat-title">{{ __('Avg. Order Value') }}</div>
                        <span class="material-symbols-outlined stat-icon">bar_chart</span>
                    </div>
                    <div class="stat-val">{{ priceFormat($avgOrderValue) }}</div>
                    <div class="stat-sub" style="color:var(--text-muted);">{{ __('Invoiced revenue / orders') }}</div>
                </div>

                <div class="stat-card">
                    <div class="stat-card-header">
                        <div class="stat-title">{{ __('Net Profit Margin') }}</div>
                        <span class="material-symbols-outlined stat-icon">show_chart</span>
                    </div>
                    <div class="stat-val">{{ number_format($profitMargin, 1) }}%</div>
                    <div class="stat-sub" style="color:var(--text-muted);">{{ __('Expenses') }}: {{ priceFormat($totalExpenses) }}</div>
                </div>
            </div>

            <!-- Middle Split 2 Columns -->
            <div class="grid-2col">
                <!-- Branches -->
                <div class="card-box">
                    <div class="card-box-header">
                        <div class="card-box-title">{{ __('Branches') }}</div>
                    </div>

                    @if ($branches->isEmpty())
                        <div style="padding:24px 0; text-align:center; color:var(--text-muted); font-size:13px;">
                            {{ __('No branches added yet.') }}
                            <a href="{{ route('branches.index') }}" style="color:var(--primary-teal); font-weight:700;">{{ __('Add a branch') }}</a>
                        </div>
                    @else
                        <table class="branch-table">
                            <thead>
                                <tr>
                                    <th>{{ __('BRANCH NAME') }}</th>
                                    <th>{{ __('CODE') }}</th>
                                    <th>{{ __('PHONE') }}</th>
                                    <th>{{ __('STATUS') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($branches as $branch)
                                    <tr>
                                        <td>
                                            <div style="display:flex; align-items:center; gap:10px;">
                                                <div class="branch-avatar-circle" style="background:#26A69A;">{{ strtoupper(mb_substr($branch->name ?? '-', 0, 2)) }}</div>
                                                <strong>{{ $branch->name }}</strong>
                                            </div>
                                        </td>
                                        <td>{{ $branch->code ?? '-' }}</td>
                                        <td>{{ $branch->phone ?? '-' }}</td>
                                        <td>
                                            @if ($branch->is_active ?? true)
                                                <span class="capacity-dot" style="background:#10B981;"></span> {{ __('Active') }}
                                            @else
                                                <span class="capacity-dot" style="background:#718096;"></span> {{ __('Inactive') }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div style="font-size:11px; color:var(--text-muted); margin-top:10px;">
                            {{ __('Per-branch revenue is not available because orders are not linked to branches yet.') }}
                        </div>
                    @endif
                </div>

                <!-- Top Artisans -->
                <div class="card-box">
                    <div class="card-box-header">
                        <div class="card-box-title" style="display:flex; align-items:center; gap:6px;">
                            <span class="material-symbols-outlined" style="color:var(--primary-teal);">military_tech</span>
                            {{ __('Top Artisans') }}
                        </div>
                    </div>

                    <div class="artisan-list">
                        @forelse ($topArtisans as $artisan)
                            <div class="artisan-row">
                                <div class="artisan-left">
                                    <div class="artisan-avatar-wrap">
                                        <img src="{{ $artisan->avatar }}" class="artisan-avatar" alt="{{ $artisan->name }}">
                                        <div class="rank-badge" style="background:#006A67;">{{ $artisan->rank }}</div>
                                    </div>
                                    <div>
                                        <div class="artisan-name">{{ $artisan->name }}</div>
                                        <div class="artisan-sub">{{ $artisan->title }} &bull; {{ $artisan->orders }} {{ __('orders') }}, {{ $artisan->completed }} {{ __('completed') }}</div>
                                    </div>
                                </div>
                                <div>
                                    <div class="artisan-rev">{{ priceFormat($artisan->revenue) }}</div>
                                    <div style="font-size:9.5px; color:var(--text-muted); text-align:right;">{{ __('INVOICED') }}</div>
                                </div>
                            </div>
                        @empty
                            <div style="padding:24px 0; text-align:center; color:var(--text-muted); font-size:13px;">
                                {{ __('No staff have been assigned orders yet.') }}
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>

            <!-- Bottom Section (Revenue Trends & Collections) -->
            <div class="bottom-grid-2col">
                <div class="card-box">
                    <div class="card-box-header">
                        <div>
                            <div class="card-box-title">{{ __('Revenue Trends') }}</div>
                            <div style="font-size:11.5px; color:var(--text-muted);">{{ __('Invoiced revenue, last 6 months') }}</div>
                        </div>
                    </div>

                    @foreach ($revenueTrend as $point)
                        <div class="target-cluster-row">
                            <div class="target-header">
                                <span>{{ $point['label'] }}</span>
                                <span>{{ priceFormat($point['value']) }}</span>
                            </div>
                            <div class="bar-bg"><div class="bar-fill" style="width:{{ round(($point['value'] / $maxTrend) * 100) }}%;"></div></div>
                        </div>
                    @endforeach
                </div>

                <div class="card-box">
                    <div class="card-box-title" style="margin-bottom:6px;">{{ __('Collections') }}</div>
                    <div style="font-size:11.5px; color:var(--text-muted); margin-bottom:16px;">{{ __('Payments received against invoiced revenue') }}</div>

                    <div class="target-cluster-row" style="margin-bottom:0;">
                        <div class="target-header">
                            <span>{{ __('Collected') }}</span>
                            <span>{{ number_format($collectionRate, 1) }}% ({{ priceFormat($totalCollected) }} / {{ priceFormat($totalRevenue) }})</span>
                        </div>
                        <div class="bar-bg"><div class="bar-fill" style="width:{{ $collectionRate }}%; background:#26A69A;"></div></div>
                    </div>
                </div>
            </div>

            <!-- FAB Button -->
            <button class="fab-add-btn">
                <span class="material-symbols-outlined">add</span>
            </button>
        </main>
    </div>

</body>
</html>
