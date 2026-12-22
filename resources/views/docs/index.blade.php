@extends('docs.layout')
@section('title', 'Overview & Architecture')

@section('content')
    <span class="hero-badge">DarziDesk Documentation</span>
    <h1>Complete System Guide &amp; Architecture</h1>
    <p>DarziDesk is a multi-tenant Tailoring Management System built for bespoke tailoring studios, master tailors, karigars, and customers—combining a <strong>Laravel web platform &amp; REST API</strong> (<code>darzidesk.shop</code>) with a cross-platform <strong>Flutter mobile app</strong> (iOS &amp; Android).</p>

    <img src="{{ asset('assets/images/docs/feature-graphic.png') }}" alt="DarziDesk Feature Graphic" class="banner-img">

    <div class="grid-3">
        <div class="stat-card">
            <div class="stat-value">127 / 127</div>
            <div class="stat-label">Flutter ↔ Laravel API Route Parity</div>
        </div>
        <div class="stat-card">
            <div class="stat-value">2,365</div>
            <div class="stat-label">EN &amp; HI Translation Keys (0 missing)</div>
        </div>
        <div class="stat-card">
            <div class="stat-value">142 Tests</div>
            <div class="stat-label">65 Backend Feature + 77 Flutter Tests Passing</div>
        </div>
    </div>

    <h2>System Architecture</h2>
    <div class="mermaid-box">
        <pre class="mermaid">
flowchart TB
    subgraph Clients["Client Applications"]
        FA["Flutter Mobile App (iOS &amp; Android)"]
        WEB["Web Admin &amp; Owner Dashboard"]
        PUB["Public Order Tracking"]
    end

    subgraph Backend["Laravel Backend (darzidesk.shop)"]
        API["REST API (Sanctum Auth)"]
        SVC["Services: GST · UPI · Media · Worker · PDF · Reminders"]
        DB[("MySQL Database")]
        CRON["Scheduler (SendOrderReminders)"]
    end

    subgraph Integrations["External Services"]
        MSG91["MSG91 SendOTP"]
        OAUTH["Google &amp; Apple Sign-In"]
        RZP["Razorpay Links &amp; Webhooks"]
        FCM["Firebase Cloud Messaging"]
        WA["WhatsApp Links / API"]
    end

    FA --> API
    WEB --> SVC
    PUB --> SVC
    API --> SVC
    SVC --> DB
    CRON --> SVC
    API --> MSG91
    API --> OAUTH
    SVC --> RZP
    SVC --> FCM
    SVC --> WA
        </pre>
    </div>

    <h2>Roles &amp; Multi-Tenant Access Control</h2>
    <p>Every shop is isolated by <code>parent_id</code>, and all API routes enforce Spatie permissions and role checks.</p>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Role</th>
                    <th>Access Scope</th>
                    <th>Key Screens</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>Super Admin</strong></td>
                    <td>Platform-wide analytics, Shop Owners CRUD (including deleting test/spam owners), Plans, Coupons, Taxes, CMS, Global Settings.</td>
                    <td><code>super_admin.blade.php</code>, Shop Owners</td>
                </tr>
                <tr>
                    <td><strong>Shop Owner</strong></td>
                    <td>Full access to own shop: Orders, Measurements, Customers, GST Invoices, UPI/Razorpay, Piece Rates, Automated Reminders, Staff &amp; Roles, Broadcast Notifications.</td>
                    <td>Dashboard, Kanban, Business Settings</td>
                </tr>
                <tr>
                    <td><strong>Staff / Manager</strong></td>
                    <td>Scoped strictly by assigned permissions (unpermitted API calls return <code>403</code>).</td>
                    <td>Assigned modules only</td>
                </tr>
                <tr>
                    <td><strong>Karigar / Worker</strong></td>
                    <td>Assigned garment tasks, one-tap completion, measurements view, and monthly piece-rate earnings ledger.</td>
                    <td><code>/worker-tasks</code></td>
                </tr>
                <tr>
                    <td><strong>Customer</strong></td>
                    <td>Marketplace discovery, appointments, own Orders, Measurements, Live Tracking, UPI/Payment Links, PDF Receipts, Notifications.</td>
                    <td><code>/customer/dashboard</code></td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="callout">
        <strong>Subscription Enforcement:</strong> Expired shop owners stay blocked until renewal on <strong>both</strong> web login and mobile API. Automatic downgrade to the free Starter plan on web login has been removed.
    </div>

    <h2>Technology Stack</h2>
    <div class="grid-2">
        <div class="card">
            <h3>Mobile App (<code>darzidesk_app/</code>)</h3>
            <ul>
                <li>Flutter <code>3.50+</code>, Provider state management, GoRouter</li>
                <li>Dio HTTP client + Sanctum tokens in <code>flutter_secure_storage</code></li>
                <li><code>sendotp_flutter_sdk</code> + <code>sms_autofill</code> (MSG91 OTP auto-fetch)</li>
                <li><code>flutter_svg</code> (UPI QR SVG rendering), <code>image_picker</code>, <code>share_plus</code></li>
                <li>Android: Gradle <code>9.3.1</code>, AGP <code>9.1.1</code>, Kotlin <code>2.4.10</code>, <code>compileSdk = 37</code></li>
            </ul>
        </div>
        <div class="card">
            <h3>Backend &amp; Web (<code>darzidesk-tms/</code>)</h3>
            <ul>
                <li>Laravel + Blade + modern obsidian &amp; gold shell (<code>dd-modern-shell.css</code>)</li>
                <li>MySQL multi-tenant schema with <code>2026_12_20_*</code> Wave 2 migrations</li>
                <li>DomPDF / signed 7-day URLs for Invoice, Receipt &amp; Ready Slip PDFs</li>
                <li>Auto-deploy from GitHub <code>main</code> branch to Hostinger</li>
                <li>Offline-friendly APIs + <code>SendOrderReminders</code> cron scheduler</li>
            </ul>
        </div>
    </div>

    <div class="pager">
        <span></span>
        <a href="{{ url('/docs/workflows') }}">Next: Visual Workflows →</a>
    </div>
@endsection
