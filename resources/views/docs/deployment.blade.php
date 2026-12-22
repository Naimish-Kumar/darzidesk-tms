@extends('docs.layout')
@section('title', 'Deploy, Store & QA')

@section('content')
    <span class="hero-badge">Operations &amp; Release</span>
    <h1>Deployment, Store Assets &amp; Verification</h1>
    <p>Production deployment checklist, cron configuration, ready-to-upload Play Store &amp; App Store assets, and latest automated test results.</p>

    <h2>1. Hostinger Production Commits (<code>main</code>)</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Commit</th>
                    <th>Summary</th>
                </tr>
            </thead>
            <tbody>
                <tr><td><code>1b3b051</code></td><td>Passwordless account deletion using <code>confirmation: "DELETE"</code> (backward compatible with legacy password).</td></tr>
                <tr><td><code>00a7d2d</code></td><td>Wave 2 backend (96 files): Photos, Worker Portal, Piece Rates, GST/GSTR-1, UPI/Razorpay, Documents &amp; Reminders.</td></tr>
                <tr><td><code>3cd325a</code></td><td>Allow owners &amp; super admins to manage shop broadcast notifications; remove seeded demo notifications.</td></tr>
                <tr><td><code>54122b8</code></td><td>Server-side MSG91 SendOTP SDK <code>access_token</code> verification.</td></tr>
            </tbody>
        </table>
    </div>

    <h2>2. Post-Deploy Commands &amp; Cron</h2>
    <p>Run once on Hostinger SSH after pulling migrations:</p>
    <pre><code>php artisan migrate --force &amp;&amp; php artisan config:clear &amp;&amp; php artisan route:clear</code></pre>
    <p>Ensure the cron job runs every minute for automated order-ready and payment-due reminders:</p>
    <pre><code>* * * * * cd /path/to/darzidesk-tms &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code></pre>

    <h2>3. Store Assets (<code>darzidesk_app/store_assets/</code>)</h2>
    <div class="grid-2">
        <div class="card" style="text-align:center;">
            <img src="{{ asset('assets/images/docs/app-icon.png') }}" alt="DarziDesk Icon" style="width:120px;height:120px;border-radius:24px;border:1px solid rgba(217,164,65,0.45);margin-bottom:12px;">
            <h3>App Icon</h3>
            <p><code>play_store/icon_512x512.png</code><br>512 × 512 PNG · RGB (no alpha)</p>
        </div>
        <div class="card">
            <h3>Ready-to-Upload Folders</h3>
            <ul>
                <li><strong>Play Store Feature Graphic:</strong> <code>1024 × 500</code> PNG (no alpha)</li>
                <li><strong>Play Store Phone Screenshots (×5):</strong> <code>1080 × 1920</code> PNG (9:16)</li>
                <li><strong>App Store 6.5" Screenshots (×5):</strong> <code>1284 × 2778</code> JPEG (RGB)</li>
                <li><strong>App Store 6.9" Screenshots (×5):</strong> <code>1320 × 2868</code> JPEG (RGB)</li>
            </ul>
        </div>
    </div>

    <h2>4. Automated Verification Matrix</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Suite</th>
                    <th>Result</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <tr><td>Backend PHP Syntax (<code>app/</code>, <code>routes/</code>, <code>database/seeders/</code>)</td><td>0 syntax errors</td><td><span class="pill">Passed</span></td></tr>
                <tr><td><code>AccessControlTest</code></td><td>11 / 11 tests</td><td><span class="pill">Passed</span></td></tr>
                <tr><td><code>DocumentsRemindersTest</code></td><td>15 / 15 tests</td><td><span class="pill">Passed</span></td></tr>
                <tr><td><code>PhotosWorkerTest</code></td><td>12 / 12 tests</td><td><span class="pill">Passed</span></td></tr>
                <tr><td><code>UpiGstTest</code></td><td>14 / 14 tests</td><td><span class="pill">Passed</span></td></tr>
                <tr><td><code>PhoneAuthTest</code> &amp; <code>ProductionManagementTest</code></td><td>9 / 9 tests</td><td><span class="pill">Passed</span></td></tr>
                <tr><td><code>AccountDeletionTest</code></td><td>4 / 4 tests</td><td><span class="pill">Passed</span></td></tr>
                <tr><td>Flutter Analyzer (<code>--no-fatal-infos</code>)</td><td>0 errors, 0 warnings</td><td><span class="pill">Passed</span></td></tr>
                <tr><td>Flutter Test Suite (incl. <code>i18n_keys_test.dart</code>)</td><td>77 / 77 tests</td><td><span class="pill">Passed</span></td></tr>
                <tr><td>EN / HI Translation Key Parity</td><td>2,365 / 2,365 keys</td><td><span class="pill">Passed</span></td></tr>
                <tr><td>Flutter ↔ Laravel API Route Parity</td><td>127 / 127 matched</td><td><span class="pill">Passed</span></td></tr>
            </tbody>
        </table>
    </div>

    <div class="pager">
        <a href="{{ url('/docs/api') }}">← REST API Reference</a>
        <a href="{{ url('/docs') }}">Back to Overview ↺</a>
    </div>
@endsection
