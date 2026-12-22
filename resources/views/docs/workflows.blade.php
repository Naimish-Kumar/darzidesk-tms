@extends('docs.layout')
@section('title', 'Visual Workflows')

@section('content')
    <span class="hero-badge">End-to-End Guides</span>
    <h1>Visual Feature Workflows</h1>
    <p>Step-by-step walkthrough of every core workflow inside DarziDesk—from onboarding and order tracking to GST billing, UPI QR collection, and karigar piece-rate earnings.</p>

    <h2>1. Authentication &amp; Role Selection</h2>
    <div class="mermaid-box">
        <pre class="mermaid">
flowchart LR
    Start["Launch App"] --> Role["Select Role (/select-role)"]
    Role --> Auth["Phone Auth (/login)"]
    Auth -->|"Phone OTP"| OTP["MSG91 SendOTP + Auto-Fetch (/phone-otp)"]
    OTP --> Verify["POST /api/auth/phone/verify-otp"]
    Auth -->|"Google / Apple"| Social["POST /api/auth/google or /apple"]
    Auth -->|"Email"| Email["/login-email"]
    Verify --> Exists{"Existing User?"}
    Exists -->|"Yes"| Home["Dashboard / Customer Home"]
    Exists -->|"No"| Reg["Complete Registration"]
    Reg --> Home
    Social --> Home
    Email --> Home
        </pre>
    </div>

    <h2>2. Shop Owner Dashboard</h2>
    <div class="workflow-split">
        <div>
            <h3>Real-Time Atelier Overview</h3>
            <ul>
                <li><strong>Live KPI Cards:</strong> Active Orders, Ready Today, Monthly Revenue, and Pending Dues fetched directly from backend APIs.</li>
                <li><strong>Revenue Analytics:</strong> Interactive area chart powered by <code>fl_chart</code>.</li>
                <li><strong>Web Admin Shell:</strong> Modern obsidian-navy &amp; champagne-gold UI with centered <code>70px</code> minimized sidebar icons, dark DataTables empty states, and sticky View/Edit/Delete columns.</li>
                <li><strong>Quick Access:</strong> Profile links directly to <strong>Worker Portal</strong> (<code>/worker-tasks</code>), <strong>Business Settings</strong> (<code>/business-settings</code>), and <strong>Delete Account</strong> (<code>/delete-account</code>).</li>
            </ul>
        </div>
        <img src="{{ asset('assets/images/docs/dashboard.jpg') }}" alt="DarziDesk Dashboard">
    </div>

    <h2>3. Order Tracking &amp; Ready Quick Actions</h2>
    <div class="workflow-split">
        <div>
            <h3>From Cut to Delivery</h3>
            <ul>
                <li><strong>Search &amp; Stage Filters:</strong> Filter orders by Pending, In Progress, Ready, or Delivered.</li>
                <li><strong>Photo Gallery (<code>PhotoGallerySheet</code>):</strong> Attach Reference, Fabric, Fitting, or Finished photos via camera/gallery with captions and zoom preview.</li>
                <li><strong>Order Share Sheet (<code>OrderShareSheet</code>):</strong> Prebuilt WhatsApp messages (<em>Confirmation</em>, <em>Status Update</em>, <em>Ready</em>), live tracking link, and signed 7-day PDFs (Ready Slip, Invoice, Payment Receipt).</li>
                <li><strong>One-Tap Ready Actions:</strong> Marking an order <em>Ready for Delivery</em> automatically opens a quick sheet with <strong>Send Ready Slip on WhatsApp</strong> and <strong>Add Finished Photo</strong>.</li>
            </ul>
        </div>
        <img src="{{ asset('assets/images/docs/order-tracking.jpg') }}" alt="DarziDesk Order Tracking">
    </div>

    <h2>4. Digital Measurement Book</h2>
    <div class="workflow-split">
        <div>
            <h3>Redesigned Obsidian Cards</h3>
            <ul>
                <li><strong>Clear Hierarchy:</strong> Bold customer name, compact <code>#ID</code> badge, gold cloth type, and full-width measurement pills with clean unit formatting (no duplicate <code>" inch</code>).</li>
                <li><strong>Live Search:</strong> Filter by customer name, garment type, or measurement code.</li>
                <li><strong>One-Tap Duplicate / Clone:</strong> Clone an existing measurement directly into <code>AddMeasurementScreen</code> as a new entry for repeat orders.</li>
                <li><strong>Photos &amp; Offline Sync:</strong> Attach posture/reference photos; offline creations queue locally and show a <em>Pending Sync</em> badge until online.</li>
            </ul>
        </div>
        <img src="{{ asset('assets/images/docs/measurements.jpg') }}" alt="DarziDesk Measurements">
    </div>

    <h2>5. GST Billing, UPI QR &amp; Razorpay Links</h2>
    <div class="workflow-split">
        <div>
            <h3>Instant Payment Collection</h3>
            <ul>
                <li><strong>UPI QR SVG:</strong> Renders server-generated UPI QR inline via <code>flutter_svg</code> with <strong>Pay via UPI</strong> deep link and <strong>Copy UPI</strong> buttons.</li>
                <li><strong>Razorpay Payment Links:</strong> Create, copy, and share hosted links; webhooks (<code>payment_link.paid</code>) auto-record payments.</li>
                <li><strong>GST &amp; GSTR-1:</strong> Automatic CGST/SGST (intra-state) vs IGST (inter-state), GSTIN format validation, HSN/SAC support, and monthly GSTR-1 preview table.</li>
                <li><strong>Customer Portal Access:</strong> Customers can open UPI QR &amp; PDF receipts directly from their own Order Detail screen.</li>
            </ul>
        </div>
        <img src="{{ asset('assets/images/docs/gst-payments.jpg') }}" alt="DarziDesk GST and UPI Payments">
    </div>

    <h2>6. Karigar / Worker Portal &amp; Piece Rates</h2>
    <div class="workflow-split">
        <div>
            <h3>Simple Workshop Execution</h3>
            <ul>
                <li><strong>My Tasks:</strong> Pending / In Progress / Done filter chips with live counts, garment/stage specs, measurement summary, instructions, and one-tap <strong>Mark Done</strong>.</li>
                <li><strong>My Earnings:</strong> Monthly summary tiles (<em>This Month</em>, <em>Net Payable</em>, <em>Advances</em>, <em>Tasks Done</em>) plus payout ledger entries.</li>
                <li><strong>Piece Rate Card (Owner):</strong> 4th tab inside <strong>Business Settings</strong> (<code>/business-settings</code>) supporting Add, Edit, Delete, and duplicate checks per garment &amp; stage.</li>
            </ul>
        </div>
        <img src="{{ asset('assets/images/docs/karigar-portal.jpg') }}" alt="DarziDesk Karigar Portal">
    </div>

    <h2>7. Payment &amp; Reminder Sequence</h2>
    <div class="mermaid-box">
        <pre class="mermaid">
sequenceDiagram
    participant App as Flutter App
    participant API as Laravel API
    participant RZP as Razorpay
    participant WA as WhatsApp / FCM

    App->>API: GET /api/invoices/{id}/upi
    API-->>App: UPI URI + SVG QR + Amount Due
    App->>API: POST /api/invoices/{id}/payment-link
    API->>RZP: Generate short_url
    RZP-->>API: Link Created
    API-->>App: Copy / Share Link
    RZP->>API: Webhook (payment_link.paid)
    API->>API: Record Payment &amp; Update Balance
    API->>WA: Notify Shop Owner &amp; Customer
        </pre>
    </div>

    <h2>8. Notifications &amp; Passwordless Account Deletion</h2>
    <div class="grid-2">
        <div class="card">
            <h3>Live Notification Center</h3>
            <p>Dark-themed obsidian cards with high-contrast tinted icons, swipe-to-delete, and Mark All Read. Shop owners &amp; super admins can delete or clear their own shop's broadcast alerts (<code>3cd325a</code>) without affecting email templates or other shops.</p>
        </div>
        <div class="card">
            <h3>Account Deletion (Store Compliant)</h3>
            <p>Available for both Customers and Shop Owners/Staff at <code>/delete-account</code>. Users type <code>DELETE</code>—<strong>no password required</strong> (ideal for OTP/Google/Apple accounts). Anonymizes personal data, revokes tokens, and blocks <code>super admin</code> deletion (<code>403</code>).</p>
        </div>
    </div>

    <div class="pager">
        <a href="{{ url('/docs') }}">← Overview</a>
        <a href="{{ url('/docs/api') }}">Next: REST API Reference →</a>
    </div>
@endsection
