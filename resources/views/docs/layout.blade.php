<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Documentation') — DarziDesk Docs</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/images/docs/app-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #03111F;
            --bg-elevated: #06182B;
            --card: #0B2239;
            --input: #102B45;
            --border: #29435D;
            --gold: #D9A441;
            --gold-light: #F4C861;
            --text: #FFFFFF;
            --text-secondary: #D8E0E8;
            --text-muted: #8FA1B5;
            --green: #10B981;
            --red: #EF4444;
            --blue: #38BDF8;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }
        body {
            font-family: 'Hanken Grotesk', system-ui, -apple-system, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.65;
            display: flex;
            min-height: 100vh;
        }
        a { color: var(--gold-light); text-decoration: none; }
        a:hover { text-decoration: underline; }
        code, pre { font-family: 'JetBrains Mono', ui-monospace, monospace; }
        code {
            background: var(--input);
            color: var(--gold-light);
            padding: 2px 7px;
            border-radius: 6px;
            font-size: 0.86em;
            border: 1px solid rgba(41,67,93,0.7);
        }
        pre {
            background: #020B15;
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 18px 20px;
            overflow-x: auto;
            font-size: 0.86rem;
            line-height: 1.6;
            color: var(--text-secondary);
            margin: 14px 0;
        }
        pre code { background: none; border: none; padding: 0; color: inherit; }

        /* Sidebar */
        .sidebar {
            width: 270px;
            background: var(--bg-elevated);
            border-right: 1px solid var(--border);
            position: fixed;
            inset: 0 auto 0 0;
            display: flex;
            flex-direction: column;
            padding: 24px 18px;
            z-index: 40;
            overflow-y: auto;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 6px 8px 22px;
            border-bottom: 1px solid var(--border);
            margin-bottom: 20px;
        }
        .brand img { width: 40px; height: 40px; border-radius: 10px; border: 1px solid rgba(217,164,65,0.4); }
        .brand-title { font-size: 1.15rem; font-weight: 800; color: var(--text); line-height: 1.1; }
        .brand-sub { font-size: 0.72rem; color: var(--gold); font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; }
        .nav-label {
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--text-muted);
            padding: 0 10px 8px;
            margin-top: 8px;
        }
        .nav-link {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 12px;
            border-radius: 10px;
            color: var(--text-secondary);
            font-weight: 600;
            font-size: 0.93rem;
            margin-bottom: 4px;
            border: 1px solid transparent;
            transition: all 0.18s ease;
        }
        .nav-link:hover {
            background: rgba(217,164,65,0.08);
            color: var(--gold-light);
            text-decoration: none;
        }
        .nav-link.active {
            background: rgba(217,164,65,0.14);
            color: var(--gold-light);
            border-color: rgba(217,164,65,0.4);
        }
        .sidebar-footer {
            margin-top: auto;
            padding-top: 18px;
            border-top: 1px solid var(--border);
            font-size: 0.82rem;
            color: var(--text-muted);
        }

        /* Mobile header */
        .mobile-bar {
            display: none;
            position: fixed;
            inset: 0 0 auto 0;
            height: 60px;
            background: var(--bg-elevated);
            border-bottom: 1px solid var(--border);
            padding: 0 16px;
            align-items: center;
            justify-content: space-between;
            z-index: 50;
        }
        .menu-btn {
            background: var(--card);
            border: 1px solid var(--border);
            color: var(--gold-light);
            border-radius: 8px;
            padding: 6px 12px;
            font-weight: 700;
            cursor: pointer;
        }

        /* Main */
        .main {
            flex: 1;
            margin-left: 270px;
            padding: 40px 48px 80px;
            max-width: 1180px;
        }
        .hero-badge {
            display: inline-block;
            background: rgba(217,164,65,0.14);
            border: 1px solid rgba(217,164,65,0.45);
            color: var(--gold-light);
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            padding: 5px 12px;
            border-radius: 999px;
            margin-bottom: 14px;
        }
        h1 { font-size: 2.3rem; font-weight: 800; line-height: 1.15; margin-bottom: 12px; }
        h2 {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--gold-light);
            margin: 38px 0 14px;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--border);
        }
        h3 { font-size: 1.12rem; font-weight: 700; color: var(--text); margin: 22px 0 8px; }
        p { color: var(--text-secondary); margin-bottom: 12px; }
        ul { padding-left: 20px; color: var(--text-secondary); margin-bottom: 14px; }
        li { margin-bottom: 6px; }

        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 22px 24px;
            margin: 18px 0;
        }
        .grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
        .grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
        .banner-img {
            width: 100%;
            border-radius: 18px;
            border: 1px solid var(--border);
            margin: 22px 0;
            display: block;
            box-shadow: 0 20px 50px rgba(0,0,0,0.45);
        }
        .workflow-split {
            display: grid;
            grid-template-columns: 1fr 290px;
            gap: 28px;
            align-items: start;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 26px;
            margin: 20px 0;
        }
        .workflow-split img {
            width: 100%;
            border-radius: 16px;
            border: 1px solid rgba(217,164,65,0.35);
            box-shadow: 0 12px 30px rgba(0,0,0,0.45);
        }
        .stat-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 18px 20px;
        }
        .stat-value { font-size: 1.6rem; font-weight: 800; color: var(--gold-light); }
        .stat-label { font-size: 0.82rem; color: var(--text-muted); margin-top: 2px; }
        .callout {
            background: rgba(217,164,65,0.09);
            border-left: 4px solid var(--gold);
            border-radius: 0 12px 12px 0;
            padding: 14px 18px;
            margin: 16px 0;
            color: var(--text-secondary);
        }
        .table-wrap { overflow-x: auto; margin: 16px 0; border: 1px solid var(--border); border-radius: 14px; }
        table { width: 100%; border-collapse: collapse; background: var(--card); font-size: 0.92rem; }
        th {
            text-align: left;
            background: var(--input);
            color: var(--gold-light);
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 12px 14px;
            border-bottom: 1px solid var(--border);
        }
        td { padding: 12px 14px; border-bottom: 1px solid rgba(41,67,93,0.55); color: var(--text-secondary); vertical-align: top; }
        tr:last-child td { border-bottom: none; }
        .pill {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 999px;
            background: rgba(16,185,129,0.16);
            color: #34D399;
            border: 1px solid rgba(16,185,129,0.35);
        }
        .pill-gold {
            background: rgba(217,164,65,0.15);
            color: var(--gold-light);
            border-color: rgba(217,164,65,0.4);
        }
        .pill-blue {
            background: rgba(56,189,248,0.15);
            color: #7DD3FC;
            border-color: rgba(56,189,248,0.35);
        }
        .mermaid-box {
            background: #020B15;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px;
            margin: 18px 0;
            overflow-x: auto;
        }
        .pager {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            margin-top: 48px;
            padding-top: 24px;
            border-top: 1px solid var(--border);
        }
        .pager a {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 12px 18px;
            font-weight: 700;
            color: var(--gold-light);
        }
        .pager a:hover { border-color: var(--gold); text-decoration: none; }

        @media (max-width: 960px) {
            .sidebar { transform: translateX(-100%); transition: transform 0.2s ease; }
            .sidebar.open { transform: translateX(0); }
            .mobile-bar { display: flex; }
            .main { margin-left: 0; padding: 84px 18px 60px; }
            .workflow-split { grid-template-columns: 1fr; }
            .grid-2, .grid-3 { grid-template-columns: 1fr; }
            h1 { font-size: 1.75rem; }
        }
    </style>
</head>
<body>
    <header class="mobile-bar">
        <div style="display:flex;align-items:center;gap:10px;">
            <img src="{{ asset('assets/images/docs/app-icon.png') }}" alt="DarziDesk" style="width:30px;height:30px;border-radius:8px;">
            <strong style="color:var(--gold-light);">DarziDesk Docs</strong>
        </div>
        <button class="menu-btn" onclick="document.getElementById('docs-sidebar').classList.toggle('open')">Menu</button>
    </header>

    <aside class="sidebar" id="docs-sidebar">
        <a href="{{ url('/docs') }}" class="brand" style="text-decoration:none;">
            <img src="{{ asset('assets/images/docs/app-icon.png') }}" alt="DarziDesk">
            <div>
                <div class="brand-title">DarziDesk</div>
                <div class="brand-sub">System Docs</div>
            </div>
        </a>

        <div class="nav-label">Documentation</div>
        <a href="{{ url('/docs') }}" class="nav-link {{ request()->is('docs') ? 'active' : '' }}">Overview &amp; Architecture</a>
        <a href="{{ url('/docs/workflows') }}" class="nav-link {{ request()->is('docs/workflows') ? 'active' : '' }}">Visual Workflows</a>
        <a href="{{ url('/docs/api') }}" class="nav-link {{ request()->is('docs/api') ? 'active' : '' }}">REST API Reference</a>
        <a href="{{ url('/docs/deployment') }}" class="nav-link {{ request()->is('docs/deployment') ? 'active' : '' }}">Deploy, Store &amp; QA</a>

        <div class="nav-label" style="margin-top:20px;">Quick Links</div>
        <a href="{{ url('/') }}" class="nav-link">← Back to Website</a>
        <a href="{{ url('/login') }}" class="nav-link">Owner / Admin Login</a>

        <div class="sidebar-footer">
            <div><strong>Production:</strong> darzidesk.shop</div>
            <div>2,365 EN/HI Keys · 127 API Routes</div>
        </div>
    </aside>

    <main class="main">
        @yield('content')
    </main>

    <script type="module">
        import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@11/dist/mermaid.esm.min.mjs';
        mermaid.initialize({
            startOnLoad: true,
            theme: 'dark',
            themeVariables: {
                darkMode: true,
                background: '#020B15',
                primaryColor: '#0B2239',
                primaryTextColor: '#FFFFFF',
                primaryBorderColor: '#D9A441',
                lineColor: '#D9A441',
                secondaryColor: '#102B45',
                tertiaryColor: '#06182B'
            }
        });
    </script>
    @yield('scripts')
</body>
</html>
