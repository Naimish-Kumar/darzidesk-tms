@extends('docs.layout')
@section('title', 'REST API Reference')

@section('content')
    <span class="hero-badge">127 Matched Endpoints</span>
    <h1>REST API Reference</h1>
    <p>Base URL: <code>https://darzidesk.shop/api</code>. Protected endpoints require <code>Authorization: Bearer &lt;token&gt;</code> and <code>Accept: application/json</code>.</p>

    <div style="margin:20px 0;">
        <input
            type="text"
            id="api-search"
            placeholder="Search endpoints, methods, or modules (e.g. upi, photos, worker, delete)..."
            style="width:100%;padding:13px 16px;border-radius:12px;border:1px solid var(--border);background:var(--input);color:var(--text);font-size:0.95rem;outline:none;"
        >
    </div>

    <div class="table-wrap">
        <table id="api-table">
            <thead>
                <tr>
                    <th>Module</th>
                    <th>Method</th>
                    <th>Endpoint</th>
                    <th>Description</th>
                </tr>
            </thead>
            <tbody>
                <tr><td><span class="pill pill-gold">Auth</span></td><td><code>POST</code></td><td><code>/auth/phone/verify-otp</code></td><td>Verify MSG91 SendOTP <code>access_token</code> or OTP code and issue Sanctum token.</td></tr>
                <tr><td><span class="pill pill-gold">Auth</span></td><td><code>POST</code></td><td><code>/auth/google</code></td><td>Google Sign-In token verification &amp; login/registration.</td></tr>
                <tr><td><span class="pill pill-gold">Auth</span></td><td><code>POST</code></td><td><code>/auth/apple</code></td><td>Apple Sign-In token verification &amp; login/registration.</td></tr>
                <tr><td><span class="pill pill-gold">Auth</span></td><td><code>POST</code></td><td><code>/login</code></td><td>Email &amp; password sign-in.</td></tr>
                <tr><td><span class="pill pill-gold">Auth</span></td><td><code>POST</code></td><td><code>/account/delete</code></td><td>Passwordless deletion (<code>confirmation: "DELETE"</code>) or legacy password. Blocks <code>super admin</code> (<code>403</code>).</td></tr>

                <tr><td><span class="pill pill-blue">Orders</span></td><td><code>GET / POST</code></td><td><code>/orders</code></td><td>Paginated list &amp; create order (filterable by status/search).</td></tr>
                <tr><td><span class="pill pill-blue">Orders</span></td><td><code>PUT</code></td><td><code>/orders/{id}/status</code></td><td>Update order status/stage.</td></tr>
                <tr><td><span class="pill pill-blue">Orders</span></td><td><code>GET</code></td><td><code>/orders/{id}/share-links</code></td><td>Prebuilt WhatsApp messages, tracking link &amp; signed 7-day PDF URLs.</td></tr>
                <tr><td><span class="pill pill-blue">Orders</span></td><td><code>GET</code></td><td><code>/orders/{id}/ready-slip-pdf</code></td><td>Download/stream Ready Slip PDF.</td></tr>

                <tr><td><span class="pill">Photos</span></td><td><code>GET / POST</code></td><td><code>/orders/{id}/photos</code></td><td>List or upload multipart photo (<code>photo</code>, <code>kind</code>, <code>caption</code>).</td></tr>
                <tr><td><span class="pill">Photos</span></td><td><code>GET / POST</code></td><td><code>/measurements/{id}/photos</code></td><td>List or upload measurement reference/posture photo.</td></tr>
                <tr><td><span class="pill">Photos</span></td><td><code>GET / POST</code></td><td><code>/customers/{id}/photos</code></td><td>List or upload customer profile/reference photo.</td></tr>
                <tr><td><span class="pill">Photos</span></td><td><code>DELETE</code></td><td><code>/photos/{id}</code></td><td>Delete photo record &amp; stored media file.</td></tr>

                <tr><td><span class="pill pill-gold">Billing &amp; GST</span></td><td><code>GET</code></td><td><code>/invoices/{id}/upi</code></td><td>Returns UPI deep link, base64 SVG QR, amount due &amp; payee info.</td></tr>
                <tr><td><span class="pill pill-gold">Billing &amp; GST</span></td><td><code>GET</code></td><td><code>/invoices/{id}/payment-links</code></td><td>List Razorpay payment links for an invoice.</td></tr>
                <tr><td><span class="pill pill-gold">Billing &amp; GST</span></td><td><code>POST</code></td><td><code>/invoices/{id}/payment-link</code></td><td>Create/reuse Razorpay payment link.</td></tr>
                <tr><td><span class="pill pill-gold">Billing &amp; GST</span></td><td><code>GET</code></td><td><code>/invoices/{id}/pdf</code></td><td>Signed invoice PDF with GST breakdown.</td></tr>
                <tr><td><span class="pill pill-gold">Billing &amp; GST</span></td><td><code>GET</code></td><td><code>/invoices/{id}/payments/{pid}/receipt-pdf</code></td><td>Signed payment receipt PDF.</td></tr>
                <tr><td><span class="pill pill-gold">Billing &amp; GST</span></td><td><code>GET / PUT</code></td><td><code>/settings/payments</code></td><td>Read (masked secrets) or update UPI &amp; Razorpay credentials.</td></tr>
                <tr><td><span class="pill pill-gold">Billing &amp; GST</span></td><td><code>GET / PUT</code></td><td><code>/settings/gst</code></td><td>Read/update GSTIN, Indian state/UT code &amp; state directory.</td></tr>
                <tr><td><span class="pill pill-gold">Billing &amp; GST</span></td><td><code>GET</code></td><td><code>/reports/gstr1</code></td><td>Monthly GSTR-1 JSON preview rows &amp; headers.</td></tr>

                <tr><td><span class="pill pill-blue">Worker Portal</span></td><td><code>GET</code></td><td><code>/worker/tasks</code></td><td>Assigned tasks filtered by <code>pending</code>, <code>in_progress</code>, or <code>done</code> + counts.</td></tr>
                <tr><td><span class="pill pill-blue">Worker Portal</span></td><td><code>POST</code></td><td><code>/worker/tasks/{id}/complete</code></td><td>One-tap task completion &amp; automatic piece-rate earning entry.</td></tr>
                <tr><td><span class="pill pill-blue">Worker Portal</span></td><td><code>GET</code></td><td><code>/worker/earnings</code></td><td>Monthly earnings, advances, settlements, net payable &amp; ledger.</td></tr>
                <tr><td><span class="pill pill-blue">Worker Portal</span></td><td><code>GET / POST / PUT / DELETE</code></td><td><code>/piece-rates</code> &amp; <code>/piece-rates/{id}</code></td><td>Shop piece-rate card CRUD (garment × stage).</td></tr>

                <tr><td><span class="pill">Notifications</span></td><td><code>GET</code></td><td><code>/notifications</code></td><td>Paginated personal + shop-broadcast inbox + <code>unread_count</code>.</td></tr>
                <tr><td><span class="pill">Notifications</span></td><td><code>POST</code></td><td><code>/notifications/read-all</code></td><td>Mark all inbox notifications read (owner includes shop broadcasts).</td></tr>
                <tr><td><span class="pill">Notifications</span></td><td><code>DELETE</code></td><td><code>/notifications/{id}</code></td><td>Delete personal or (for owner) shop-broadcast notification.</td></tr>
                <tr><td><span class="pill">Notifications</span></td><td><code>DELETE</code></td><td><code>/notifications/clear-all</code></td><td>Clear inbox notifications (never touches email templates).</td></tr>
                <tr><td><span class="pill">Notifications</span></td><td><code>GET / PUT</code></td><td><code>/settings/reminders</code></td><td>Configure automated WhatsApp order-ready &amp; payment-due reminders.</td></tr>

                <tr><td><span class="pill">Marketplace</span></td><td><code>GET</code></td><td><code>/marketplace/shops</code></td><td>Public listing of tailor shops, specialties, ratings &amp; categories.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="pager">
        <a href="{{ url('/docs/workflows') }}">← Visual Workflows</a>
        <a href="{{ url('/docs/deployment') }}">Next: Deploy, Store &amp; QA →</a>
    </div>
@endsection

@section('scripts')
<script>
    const input = document.getElementById('api-search');
    const rows = document.querySelectorAll('#api-table tbody tr');
    input.addEventListener('input', () => {
        const q = input.value.trim().toLowerCase();
        rows.forEach(row => {
            row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });
</script>
@endsection
