<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DarziDesk — User Guide</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/images/docs/app-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:wght@400;500;600;700;800&family=Noto+Sans+Devanagari:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #03111F;
            --bg-soft: #06182B;
            --card: #0B2239;
            --input: #102B45;
            --border: #29435D;
            --gold: #D9A441;
            --gold-light: #F4C861;
            --text: #FFFFFF;
            --text-soft: #D8E0E8;
            --text-muted: #8FA1B5;
            --green: #10B981;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }
        body {
            font-family: 'Hanken Grotesk', 'Noto Sans Devanagari', system-ui, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.7;
            overflow-x: hidden;
        }
        a { color: var(--gold-light); text-decoration: none; }

        /* Sticky Header */
        .topbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: rgba(3, 17, 31, 0.92);
            backdrop-filter: blur(14px);
            border-bottom: 1px solid var(--border);
        }
        .topbar-inner {
            max-width: 1220px;
            margin: 0 auto;
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .brand img {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            border: 1px solid rgba(217, 164, 65, 0.45);
        }
        .brand-name { font-weight: 800; font-size: 1.15rem; color: #fff; line-height: 1.1; }
        .brand-tag { font-size: 0.72rem; font-weight: 700; color: var(--gold); letter-spacing: 0.06em; text-transform: uppercase; }

        .lang-switch {
            display: inline-flex;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 999px;
            padding: 3px;
            gap: 2px;
        }
        .lang-btn {
            border: none;
            background: transparent;
            color: var(--text-soft);
            font-weight: 700;
            font-size: 0.84rem;
            padding: 6px 14px;
            border-radius: 999px;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .lang-btn.active {
            background: var(--gold);
            color: var(--bg);
        }

        .jump-bar {
            max-width: 1220px;
            margin: 0 auto;
            padding: 0 24px 10px;
            display: flex;
            gap: 8px;
            overflow-x: auto;
            scrollbar-width: none;
        }
        .jump-bar::-webkit-scrollbar { display: none; }
        .jump-pill {
            white-space: nowrap;
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--text-soft);
            background: var(--card);
            border: 1px solid var(--border);
            padding: 5px 13px;
            border-radius: 999px;
            transition: all 0.18s ease;
        }
        .jump-pill:hover {
            border-color: var(--gold);
            color: var(--gold-light);
        }

        /* Layout */
        .container {
            max-width: 1140px;
            margin: 0 auto;
            padding: 36px 24px 80px;
        }
        .section {
            margin: 56px 0;
            scroll-margin-top: 120px;
        }
        .badge {
            display: inline-block;
            background: rgba(217, 164, 65, 0.14);
            border: 1px solid rgba(217, 164, 65, 0.45);
            color: var(--gold-light);
            font-size: 0.74rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            padding: 5px 14px;
            border-radius: 999px;
            margin-bottom: 14px;
        }
        h1 {
            font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 800;
            line-height: 1.15;
            margin-bottom: 14px;
        }
        h2 {
            font-size: clamp(1.5rem, 2.8vw, 2.05rem);
            font-weight: 800;
            color: var(--gold-light);
            margin-bottom: 10px;
            line-height: 1.25;
        }
        h3 { font-size: 1.12rem; font-weight: 700; color: #fff; margin-bottom: 6px; }
        .lead { font-size: 1.12rem; color: var(--text-soft); max-width: 780px; }

        .hero {
            text-align: center;
            padding: 20px 0 10px;
        }
        .hero .lead { margin: 0 auto 28px; }
        .wide-img {
            width: 100%;
            border-radius: 20px;
            border: 1px solid var(--border);
            box-shadow: 0 22px 60px rgba(0, 0, 0, 0.5);
            display: block;
            margin: 22px 0;
        }

        /* Feature split */
        .split {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 32px;
            align-items: center;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 22px;
            padding: 32px;
            margin-top: 18px;
        }
        .split.reverse { grid-template-columns: 0.85fr 1.15fr; }
        .split.reverse .split-media { order: -1; }
        .split-media img {
            width: 100%;
            max-width: 310px;
            margin: 0 auto;
            display: block;
            border-radius: 18px;
            border: 1px solid rgba(217, 164, 65, 0.4);
            box-shadow: 0 16px 40px rgba(0, 0, 0, 0.45);
        }

        .step-list { list-style: none; margin-top: 16px; display: grid; gap: 12px; }
        .step-item {
            display: flex;
            gap: 14px;
            align-items: flex-start;
            background: rgba(16, 43, 69, 0.55);
            border: 1px solid rgba(41, 67, 93, 0.7);
            border-radius: 14px;
            padding: 13px 16px;
        }
        .step-num {
            flex-shrink: 0;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: var(--gold);
            color: var(--bg);
            font-weight: 800;
            font-size: 0.86rem;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-top: 2px;
        }
        .step-text { color: var(--text-soft); font-size: 0.96rem; }
        .step-text strong { color: #fff; display: block; margin-bottom: 2px; }

        .tip-box {
            margin-top: 18px;
            background: rgba(217, 164, 65, 0.1);
            border-left: 4px solid var(--gold);
            border-radius: 0 12px 12px 0;
            padding: 12px 16px;
            color: var(--text-soft);
            font-size: 0.93rem;
        }

        .grid-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; margin-top: 20px; }
        .grid-2 { display: grid; grid-template-columns: repeat(2, 1fr); gap: 18px; margin-top: 20px; }
        .info-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 22px;
        }
        .info-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: rgba(217, 164, 65, 0.15);
            border: 1px solid rgba(217, 164, 65, 0.35);
            color: var(--gold-light);
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
        }
        .info-card p { color: var(--text-soft); font-size: 0.95rem; }

        /* FAQ */
        details.faq {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 16px 20px;
            margin-bottom: 12px;
        }
        details.faq summary {
            cursor: pointer;
            font-weight: 700;
            color: #fff;
            font-size: 1.02rem;
            list-style: none;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        details.faq summary::after {
            content: '+';
            color: var(--gold-light);
            font-size: 1.4rem;
            font-weight: 700;
        }
        details.faq[open] summary::after { content: '−'; }
        details.faq p { color: var(--text-soft); margin-top: 10px; font-size: 0.96rem; }

        footer {
            border-top: 1px solid var(--border);
            padding: 32px 24px 50px;
            text-align: center;
            color: var(--text-muted);
            font-size: 0.9rem;
        }
        .cta-btn {
            display: inline-block;
            background: var(--gold);
            color: var(--bg);
            font-weight: 800;
            padding: 12px 26px;
            border-radius: 12px;
            margin-top: 14px;
            transition: transform 0.15s ease;
        }
        .cta-btn:hover { transform: translateY(-1px); text-decoration: none; }

        @media (max-width: 860px) {
            .split, .split.reverse { grid-template-columns: 1fr; padding: 22px; }
            .split.reverse .split-media { order: 0; }
            .grid-3, .grid-2 { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a href="{{ url('/') }}" class="brand">
                <img src="{{ asset('assets/images/docs/app-icon.png') }}" alt="DarziDesk">
                <div>
                    <div class="brand-name">DarziDesk</div>
                    <div class="brand-tag" data-i18n="brand_tag">User Guide</div>
                </div>
            </a>

            <div class="lang-switch" role="group" aria-label="Language">
                <button type="button" class="lang-btn active" data-lang="en">English</button>
                <button type="button" class="lang-btn" data-lang="hi">हिंदी</button>
            </div>
        </div>
        <nav class="jump-bar">
            <a href="#start" class="jump-pill" data-i18n="nav_start">How It Works</a>
            <a href="#dashboard" class="jump-pill" data-i18n="nav_dashboard">Dashboard</a>
            <a href="#orders" class="jump-pill" data-i18n="nav_orders">Orders</a>
            <a href="#measurements" class="jump-pill" data-i18n="nav_measurements">Measurements</a>
            <a href="#payments" class="jump-pill" data-i18n="nav_payments">Bills &amp; UPI</a>
            <a href="#karigar" class="jump-pill" data-i18n="nav_karigar">Karigar Portal</a>
            <a href="#customers" class="jump-pill" data-i18n="nav_customers">For Customers</a>
            <a href="#settings" class="jump-pill" data-i18n="nav_settings">Alerts &amp; Settings</a>
            <a href="#faq" class="jump-pill" data-i18n="nav_faq">FAQs</a>
        </nav>
    </header>

    <main class="container">
        <!-- HERO -->
        <section class="hero">
            <span class="badge" data-i18n="hero_badge">Simple Everyday Guide</span>
            <h1 data-i18n="hero_title">How DarziDesk Works for Your Tailoring Shop</h1>
            <p class="lead" data-i18n="hero_lead">No notebooks, no missed delivery dates, no confusion. Manage orders, measurements, karigars, GST bills, and UPI payments—all from one simple app and website.</p>
            <img src="{{ asset('assets/images/docs/feature-graphic.png') }}" alt="DarziDesk App Preview" class="wide-img">
        </section>

        <!-- WHO IT'S FOR -->
        <section class="section" id="start">
            <span class="badge" data-i18n="roles_badge">One Connected Studio</span>
            <h2 data-i18n="roles_title">Everyone Stays in Sync Automatically</h2>
            <p class="lead" data-i18n="roles_lead">Whether you run the shop, stitch garments, or ordered a new outfit—DarziDesk gives each person their own simple view.</p>
            <img src="{{ asset('assets/images/docs/workflow-roles.jpg') }}" alt="Shop Owner, Master Karigar, and Customer connected" class="wide-img">

            <div class="grid-3">
                <div class="info-card">
                    <div class="info-icon">🏪</div>
                    <h3 data-i18n="role_owner_t">Shop Owner</h3>
                    <p data-i18n="role_owner_d">See today's orders, money earned, pending dues, staff work, GST bills, and reminders in one place.</p>
                </div>
                <div class="info-card">
                    <div class="info-icon">✂️</div>
                    <h3 data-i18n="role_karigar_t">Master Karigar</h3>
                    <p data-i18n="role_karigar_d">View assigned garments, check exact measurements, tap "Mark Done" when finished, and track earnings.</p>
                </div>
                <div class="info-card">
                    <div class="info-icon">👤</div>
                    <h3 data-i18n="role_cust_t">Customer</h3>
                    <p data-i18n="role_cust_d">Find tailors nearby, track stitching progress live, receive WhatsApp updates, pay by UPI, and download bills.</p>
                </div>
            </div>

            <div style="margin-top:42px;">
                <span class="badge" data-i18n="steps_badge">4 Simple Steps</span>
                <h2 data-i18n="steps_title">Your Daily Order Flow in 4 Easy Steps</h2>
                <img src="{{ asset('assets/images/docs/workflow-4steps.jpg') }}" alt="4-step tailoring workflow" class="wide-img">
            </div>
        </section>

        <!-- DASHBOARD -->
        <section class="section" id="dashboard">
            <span class="badge" data-i18n="dash_badge">Your Control Center</span>
            <h2 data-i18n="dash_title">Understanding Your Dashboard</h2>
            <div class="split">
                <div>
                    <p data-i18n="dash_intro">The moment you open DarziDesk, the Dashboard shows you how your shop is doing today—no math or registers needed.</p>
                    <ul class="step-list">
                        <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong data-i18n="dash_s1_t">Active Orders</strong><span data-i18n="dash_s1_d">Total outfits currently being cut, stitched, or finished in your shop.</span></div></li>
                        <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong data-i18n="dash_s2_t">Ready Today</strong><span data-i18n="dash_s2_d">Garments ready for pickup so you can remind customers before evening.</span></div></li>
                        <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong data-i18n="dash_s3_t">Monthly Revenue &amp; Pending Dues</strong><span data-i18n="dash_s3_d">See exactly how much money came in and how much is still to be collected.</span></div></li>
                        <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong data-i18n="dash_s4_t">Weekly Revenue Chart</strong><span data-i18n="dash_s4_d">Quick visual graph showing which days your shop earned the most.</span></div></li>
                    </ul>
                    <div class="tip-box" data-i18n="dash_tip">💡 Tip: The same dashboard works beautifully on both your mobile phone and your computer web browser.</div>
                </div>
                <div class="split-media">
                    <img src="{{ asset('assets/images/docs/dashboard.jpg') }}" alt="DarziDesk Dashboard">
                </div>
            </div>
        </section>

        <!-- ORDERS -->
        <section class="section" id="orders">
            <span class="badge" data-i18n="ord_badge">Zero Missed Deliveries</span>
            <h2 data-i18n="ord_title">Managing Orders &amp; WhatsApp Updates</h2>
            <div class="split reverse">
                <div>
                    <p data-i18n="ord_intro">Follow every garment smoothly from the day the customer drops fabric to the moment they walk out smiling.</p>
                    <ul class="step-list">
                        <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong data-i18n="ord_s1_t">Search &amp; Filter Instantly</strong><span data-i18n="ord_s1_d">Find any order in seconds by name or number. Tap Pending, Ready, or Delivered to focus.</span></div></li>
                        <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong data-i18n="ord_s2_t">Attach Fabric &amp; Reference Photos</strong><span data-i18n="ord_s2_d">Snap a photo of the cloth, design reference, fitting trial, or finished garment right inside the order.</span></div></li>
                        <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong data-i18n="ord_s3_t">One-Tap "Ready" Actions</strong><span data-i18n="ord_s3_d">When you mark an order as Ready, DarziDesk immediately offers to send the Ready Slip on WhatsApp and add a finished photo.</span></div></li>
                        <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong data-i18n="ord_s4_t">Share PDFs &amp; Live Tracking</strong><span data-i18n="ord_s4_d">Send ready slips, invoices, receipts, and a live tracking link straight to the customer's WhatsApp.</span></div></li>
                    </ul>
                </div>
                <div class="split-media">
                    <img src="{{ asset('assets/images/docs/order-tracking.jpg') }}" alt="DarziDesk Order Tracking">
                </div>
            </div>
        </section>

        <!-- MEASUREMENTS -->
        <section class="section" id="measurements">
            <span class="badge" data-i18n="meas_badge">No More Paper Diaries</span>
            <h2 data-i18n="meas_title">Digital Measurement Book &amp; Photos</h2>
            <div class="split">
                <div>
                    <p data-i18n="meas_intro">Never lose a customer's fit again. Every chest, shoulder, sleeve, waist, and note stays neatly saved under their name.</p>
                    <ul class="step-list">
                        <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong data-i18n="meas_s1_t">Clean, Easy-to-Read Cards</strong><span data-i18n="meas_s1_d">Customer name on top, garment type in gold, and every measurement clearly laid out in bold pills.</span></div></li>
                        <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong data-i18n="meas_s2_t">Duplicate in One Tap</strong><span data-i18n="meas_s2_d">Repeat customer ordering another suit or kurta? Tap the Copy icon to reuse their saved fit in seconds.</span></div></li>
                        <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong data-i18n="meas_s3_t">Reference &amp; Posture Photos</strong><span data-i18n="meas_s3_d">Save collar styles, pocket photos, or fitting pictures so your karigar stitches it right the first time.</span></div></li>
                        <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong data-i18n="meas_s4_t">Works Even Without Internet</strong><span data-i18n="meas_s4_d">Save measurements offline during network drops—DarziDesk syncs them automatically when you're back online.</span></div></li>
                    </ul>
                </div>
                <div class="split-media">
                    <img src="{{ asset('assets/images/docs/measurements.jpg') }}" alt="DarziDesk Measurements">
                </div>
            </div>
        </section>

        <!-- PAYMENTS -->
        <section class="section" id="payments">
            <span class="badge" data-i18n="pay_badge">Get Paid Faster</span>
            <h2 data-i18n="pay_title">GST Bills, UPI QR &amp; Payment Links</h2>
            <div class="split reverse">
                <div>
                    <p data-i18n="pay_intro">Professional billing made effortless. Share clean GST invoices and let customers pay instantly from any UPI app.</p>
                    <ul class="step-list">
                        <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong data-i18n="pay_s1_t">Instant UPI QR Code</strong><span data-i18n="pay_s1_d">Open any invoice and tap the QR icon to show a ready-to-scan UPI code with the exact due amount.</span></div></li>
                        <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong data-i18n="pay_s2_t">Shareable Payment Links</strong><span data-i18n="pay_s2_d">Create a Razorpay payment link and send it on WhatsApp—paid orders update automatically.</span></div></li>
                        <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong data-i18n="pay_s3_t">Automatic GST &amp; Receipts</strong><span data-i18n="pay_s3_d">Add your GSTIN once in Settings. DarziDesk handles CGST/SGST/IGST, printable receipts, and monthly GSTR-1 summaries.</span></div></li>
                    </ul>
                    <div class="tip-box" data-i18n="pay_tip">💡 Tip: Set your shop's UPI ID in Profile → Business Settings → Payments to start accepting QR payments immediately.</div>
                </div>
                <div class="split-media">
                    <img src="{{ asset('assets/images/docs/gst-payments.jpg') }}" alt="DarziDesk GST & UPI Payments">
                </div>
            </div>
        </section>

        <!-- KARIGAR PORTAL -->
        <section class="section" id="karigar">
            <span class="badge" data-i18n="kar_badge">Simple for Your Team</span>
            <h2 data-i18n="kar_title">Karigar Portal &amp; Earnings</h2>
            <div class="split">
                <div>
                    <p data-i18n="kar_intro">Give your tailors and karigars a super simple screen—no confusing menus, just the garments assigned to them and their earnings.</p>
                    <ul class="step-list">
                        <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong data-i18n="kar_s1_t">My Tasks List</strong><span data-i18n="kar_s1_d">Switch between Pending, In Progress, and Done to see what needs stitching next.</span></div></li>
                        <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong data-i18n="kar_s2_t">One-Tap "Mark Done"</strong><span data-i18n="kar_s2_d">Finish a garment? Tap Mark Done, add an optional note, and the owner is updated instantly.</span></div></li>
                        <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong data-i18n="kar_s3_t">Automatic Piece-Rate Earnings</strong><span data-i18n="kar_s3_d">Owners set rates per garment &amp; stage once in Business Settings → Piece Rates. Every completed task updates the karigar's monthly total automatically.</span></div></li>
                    </ul>
                </div>
                <div class="split-media">
                    <img src="{{ asset('assets/images/docs/karigar-portal.jpg') }}" alt="DarziDesk Karigar Portal">
                </div>
            </div>
        </section>

        <!-- CUSTOMERS -->
        <section class="section" id="customers">
            <span class="badge" data-i18n="cust_badge">Great Customer Experience</span>
            <h2 data-i18n="cust_title">What Your Customers Can Do</h2>
            <div class="grid-3">
                <div class="info-card">
                    <div class="info-icon">🔎</div>
                    <h3 data-i18n="cust_c1_t">Discover Your Studio</h3>
                    <p data-i18n="cust_c1_d">Customers can browse tailoring shops, see specialties and ratings, and request fittings online.</p>
                </div>
                <div class="info-card">
                    <div class="info-icon">📍</div>
                    <h3 data-i18n="cust_c2_t">Track Orders Live</h3>
                    <p data-i18n="cust_c2_d">No more "bhaiya suit ready hua kya?" calls—customers see every stage right on their phone or via the tracking link.</p>
                </div>
                <div class="info-card">
                    <div class="info-icon">🧾</div>
                    <h3 data-i18n="cust_c3_t">Pay &amp; Save Receipts</h3>
                    <p data-i18n="cust_c3_d">Customers can pay via UPI QR or payment links and download their invoice &amp; payment receipt PDFs anytime.</p>
                </div>
            </div>
        </section>

        <!-- ALERTS, SETTINGS & PRIVACY -->
        <section class="section" id="settings">
            <span class="badge" data-i18n="set_badge">Easy Setup &amp; Privacy</span>
            <h2 data-i18n="set_title">Alerts, Settings &amp; Account Privacy</h2>
            <div class="grid-2">
                <div class="info-card">
                    <div class="info-icon">🔔</div>
                    <h3 data-i18n="set_c1_t">Notifications &amp; Auto Reminders</h3>
                    <p data-i18n="set_c1_d">Receive instant alerts for orders and updates in Notification Center. Swipe left or tap × to clear any alert, and turn on automatic Ready &amp; Payment Due reminders in Business Settings.</p>
                </div>
                <div class="info-card">
                    <div class="info-icon">⚙️</div>
                    <h3 data-i18n="set_c2_t">Simple Sign-In &amp; Multi-Language</h3>
                    <p data-i18n="set_c2_d">Sign in quickly with just your phone number &amp; OTP (auto-detected), Google, Apple, or Email. Switch between English and हिंदी anytime from Profile → App Language.</p>
                </div>
                <div class="info-card">
                    <div class="info-icon">🛡️</div>
                    <h3 data-i18n="set_c3_t">Easy Account Deletion</h3>
                    <p data-i18n="set_c3_d">Both Customers and Shop Owners can delete their account anytime from Profile → Delete Account. Simply type <strong>DELETE</strong>—no password needed.</p>
                </div>
                <div class="info-card">
                    <div class="info-icon">💻</div>
                    <h3 data-i18n="set_c4_t">Use on Phone or Computer</h3>
                    <p data-i18n="set_c4_d">Everything stays synced between the Android/iOS mobile app and the web dashboard at <strong>darzidesk.shop</strong>.</p>
                </div>
            </div>
        </section>

        <!-- FAQ -->
        <section class="section" id="faq">
            <span class="badge" data-i18n="faq_badge">Quick Help</span>
            <h2 data-i18n="faq_title">Frequently Asked Questions</h2>

            <details class="faq" open>
                <summary data-i18n="faq1_q">Do I need to remember a password to log in?</summary>
                <p data-i18n="faq1_a">No! You can sign in using your phone number and a quick OTP, or with Google or Apple Sign-In.</p>
            </details>
            <details class="faq">
                <summary data-i18n="faq2_q">Can I use DarziDesk in Hindi?</summary>
                <p data-i18n="faq2_a">Yes! DarziDesk supports both English and हिंदी across the app. Just open Profile → App Language to switch anytime.</p>
            </details>
            <details class="faq">
                <summary data-i18n="faq3_q">What if the internet stops while I'm taking measurements?</summary>
                <p data-i18n="faq3_a">Your measurements are saved safely on your phone and show a "Pending Sync" badge. As soon as internet returns, DarziDesk uploads them automatically.</p>
            </details>
            <details class="faq">
                <summary data-i18n="faq4_q">How do I start accepting UPI QR payments?</summary>
                <p data-i18n="faq4_a">Go to Profile → Business Settings → Payments, enter your UPI ID and Shop Name, and tap Save. Every invoice will then show a scannable QR code.</p>
            </details>
            <details class="faq">
                <summary data-i18n="faq5_q">How do I delete my account?</summary>
                <p data-i18n="faq5_a">Open Profile → Delete Account, type DELETE in the box, and tap Permanently Delete Account. No password is required.</p>
            </details>
        </section>

        <section style="text-align:center;margin-top:50px;">
            <a href="{{ url('/login') }}" class="cta-btn" data-i18n="footer_cta">Open DarziDesk Studio</a>
        </section>
    </main>

    <footer>
        <p data-i18n="footer_copy">© DarziDesk — Simple, modern software for tailoring studios.</p>
    </footer>

    <script>
        const i18n = {
            en: {
                brand_tag: 'User Guide',
                nav_start: 'How It Works',
                nav_dashboard: 'Dashboard',
                nav_orders: 'Orders',
                nav_measurements: 'Measurements',
                nav_payments: 'Bills & UPI',
                nav_karigar: 'Karigar Portal',
                nav_customers: 'For Customers',
                nav_settings: 'Alerts & Settings',
                nav_faq: 'FAQs',
                hero_badge: 'Simple Everyday Guide',
                hero_title: 'How DarziDesk Works for Your Tailoring Shop',
                hero_lead: 'No notebooks, no missed delivery dates, no confusion. Manage orders, measurements, karigars, GST bills, and UPI payments—all from one simple app and website.',
                roles_badge: 'One Connected Studio',
                roles_title: 'Everyone Stays in Sync Automatically',
                roles_lead: 'Whether you run the shop, stitch garments, or ordered a new outfit—DarziDesk gives each person their own simple view.',
                role_owner_t: 'Shop Owner',
                role_owner_d: "See today's orders, money earned, pending dues, staff work, GST bills, and reminders in one place.",
                role_karigar_t: 'Master Karigar',
                role_karigar_d: 'View assigned garments, check exact measurements, tap "Mark Done" when finished, and track earnings.',
                role_cust_t: 'Customer',
                role_cust_d: 'Find tailors nearby, track stitching progress live, receive WhatsApp updates, pay by UPI, and download bills.',
                steps_badge: '4 Simple Steps',
                steps_title: 'Your Daily Order Flow in 4 Easy Steps',
                dash_badge: 'Your Control Center',
                dash_title: 'Understanding Your Dashboard',
                dash_intro: 'The moment you open DarziDesk, the Dashboard shows you how your shop is doing today—no math or registers needed.',
                dash_s1_t: 'Active Orders',
                dash_s1_d: 'Total outfits currently being cut, stitched, or finished in your shop.',
                dash_s2_t: 'Ready Today',
                dash_s2_d: 'Garments ready for pickup so you can remind customers before evening.',
                dash_s3_t: 'Monthly Revenue & Pending Dues',
                dash_s3_d: 'See exactly how much money came in and how much is still to be collected.',
                dash_s4_t: 'Weekly Revenue Chart',
                dash_s4_d: 'Quick visual graph showing which days your shop earned the most.',
                dash_tip: '💡 Tip: The same dashboard works beautifully on both your mobile phone and your computer web browser.',
                ord_badge: 'Zero Missed Deliveries',
                ord_title: 'Managing Orders & WhatsApp Updates',
                ord_intro: 'Follow every garment smoothly from the day the customer drops fabric to the moment they walk out smiling.',
                ord_s1_t: 'Search & Filter Instantly',
                ord_s1_d: 'Find any order in seconds by name or number. Tap Pending, Ready, or Delivered to focus.',
                ord_s2_t: 'Attach Fabric & Reference Photos',
                ord_s2_d: 'Snap a photo of the cloth, design reference, fitting trial, or finished garment right inside the order.',
                ord_s3_t: 'One-Tap "Ready" Actions',
                ord_s3_d: 'When you mark an order as Ready, DarziDesk immediately offers to send the Ready Slip on WhatsApp and add a finished photo.',
                ord_s4_t: 'Share PDFs & Live Tracking',
                ord_s4_d: "Send ready slips, invoices, receipts, and a live tracking link straight to the customer's WhatsApp.",
                meas_badge: 'No More Paper Diaries',
                meas_title: 'Digital Measurement Book & Photos',
                meas_intro: "Never lose a customer's fit again. Every chest, shoulder, sleeve, waist, and note stays neatly saved under their name.",
                meas_s1_t: 'Clean, Easy-to-Read Cards',
                meas_s1_d: 'Customer name on top, garment type in gold, and every measurement clearly laid out in bold pills.',
                meas_s2_t: 'Duplicate in One Tap',
                meas_s2_d: 'Repeat customer ordering another suit or kurta? Tap the Copy icon to reuse their saved fit in seconds.',
                meas_s3_t: 'Reference & Posture Photos',
                meas_s3_d: 'Save collar styles, pocket photos, or fitting pictures so your karigar stitches it right the first time.',
                meas_s4_t: 'Works Even Without Internet',
                meas_s4_d: "Save measurements offline during network drops—DarziDesk syncs them automatically when you're back online.",
                pay_badge: 'Get Paid Faster',
                pay_title: 'GST Bills, UPI QR & Payment Links',
                pay_intro: 'Professional billing made effortless. Share clean GST invoices and let customers pay instantly from any UPI app.',
                pay_s1_t: 'Instant UPI QR Code',
                pay_s1_d: 'Open any invoice and tap the QR icon to show a ready-to-scan UPI code with the exact due amount.',
                pay_s2_t: 'Shareable Payment Links',
                pay_s2_d: 'Create a Razorpay payment link and send it on WhatsApp—paid orders update automatically.',
                pay_s3_t: 'Automatic GST & Receipts',
                pay_s3_d: 'Add your GSTIN once in Settings. DarziDesk handles CGST/SGST/IGST, printable receipts, and monthly GSTR-1 summaries.',
                pay_tip: "💡 Tip: Set your shop's UPI ID in Profile → Business Settings → Payments to start accepting QR payments immediately.",
                kar_badge: 'Simple for Your Team',
                kar_title: 'Karigar Portal & Earnings',
                kar_intro: 'Give your tailors and karigars a super simple screen—no confusing menus, just the garments assigned to them and their earnings.',
                kar_s1_t: 'My Tasks List',
                kar_s1_d: 'Switch between Pending, In Progress, and Done to see what needs stitching next.',
                kar_s2_t: 'One-Tap "Mark Done"',
                kar_s2_d: 'Finish a garment? Tap Mark Done, add an optional note, and the owner is updated instantly.',
                kar_s3_t: 'Automatic Piece-Rate Earnings',
                kar_s3_d: "Owners set rates per garment & stage once in Business Settings → Piece Rates. Every completed task updates the karigar's monthly total automatically.",
                cust_badge: 'Great Customer Experience',
                cust_title: 'What Your Customers Can Do',
                cust_c1_t: 'Discover Your Studio',
                cust_c1_d: 'Customers can browse tailoring shops, see specialties and ratings, and request fittings online.',
                cust_c2_t: 'Track Orders Live',
                cust_c2_d: 'No more status calls—customers see every stitching stage right on their phone or via the tracking link.',
                cust_c3_t: 'Pay & Save Receipts',
                cust_c3_d: 'Customers can pay via UPI QR or payment links and download their invoice & payment receipt PDFs anytime.',
                set_badge: 'Easy Setup & Privacy',
                set_title: 'Alerts, Settings & Account Privacy',
                set_c1_t: 'Notifications & Auto Reminders',
                set_c1_d: 'Receive instant alerts for orders and updates in Notification Center. Swipe left or tap × to clear any alert, and turn on automatic Ready & Payment Due reminders in Business Settings.',
                set_c2_t: 'Simple Sign-In & Multi-Language',
                set_c2_d: 'Sign in quickly with just your phone number & OTP (auto-detected), Google, Apple, or Email. Switch between English and हिंदी anytime from Profile → App Language.',
                set_c3_t: 'Easy Account Deletion',
                set_c3_d: 'Both Customers and Shop Owners can delete their account anytime from Profile → Delete Account. Simply type DELETE—no password needed.',
                set_c4_t: 'Use on Phone or Computer',
                set_c4_d: 'Everything stays synced between the Android/iOS mobile app and the web dashboard at darzidesk.shop.',
                faq_badge: 'Quick Help',
                faq_title: 'Frequently Asked Questions',
                faq1_q: 'Do I need to remember a password to log in?',
                faq1_a: 'No! You can sign in using your phone number and a quick OTP, or with Google or Apple Sign-In.',
                faq2_q: 'Can I use DarziDesk in Hindi?',
                faq2_a: 'Yes! DarziDesk supports both English and हिंदी across the app. Just open Profile → App Language to switch anytime.',
                faq3_q: "What if the internet stops while I'm taking measurements?",
                faq3_a: 'Your measurements are saved safely on your phone and show a "Pending Sync" badge. As soon as internet returns, DarziDesk uploads them automatically.',
                faq4_q: 'How do I start accepting UPI QR payments?',
                faq4_a: 'Go to Profile → Business Settings → Payments, enter your UPI ID and Shop Name, and tap Save. Every invoice will then show a scannable QR code.',
                faq5_q: 'How do I delete my account?',
                faq5_a: 'Open Profile → Delete Account, type DELETE in the box, and tap Permanently Delete Account. No password is required.',
                footer_cta: 'Open DarziDesk Studio',
                footer_copy: '© DarziDesk — Simple, modern software for tailoring studios.'
            },
            hi: {
                brand_tag: 'उपयोगकर्ता गाइड',
                nav_start: 'कैसे काम करता है',
                nav_dashboard: 'डैशबोर्ड',
                nav_orders: 'ऑर्डर',
                nav_measurements: 'नाप',
                nav_payments: 'बिल और UPI',
                nav_karigar: 'कारीगर पोर्टल',
                nav_customers: 'ग्राहकों के लिए',
                nav_settings: 'अलर्ट और सेटिंग्स',
                nav_faq: 'सवाल-जवाब',
                hero_badge: 'आसान दैनिक गाइड',
                hero_title: 'DarziDesk आपकी सिलाई दुकान के लिए कैसे काम करता है',
                hero_lead: 'अब कोई डायरी नहीं, कोई छूटी हुई डिलीवरी नहीं, कोई उलझन नहीं। ऑर्डर, नाप, कारीगर, GST बिल और UPI भुगतान—सब कुछ एक ही आसान ऐप और वेबसाइट से संभालें।',
                roles_badge: 'एक जुड़ा हुआ स्टूडियो',
                roles_title: 'हर कोई अपने आप अपडेट रहता है',
                roles_lead: 'चाहे आप दुकान चलाते हों, सिलाई करते हों, या नया सूट बनवा रहे हों—DarziDesk हर किसी को आसान और साफ़ स्क्रीन देता है।',
                role_owner_t: 'दुकान मालिक',
                role_owner_d: 'आज के ऑर्डर, कमाई, बकाया राशि, स्टाफ का काम, GST बिल और रिमाइंडर—सब एक ही जगह देखें।',
                role_karigar_t: 'मास्टर कारीगर',
                role_karigar_d: 'अपने दिए गए कपड़े देखें, सही नाप जांचें, काम पूरा होने पर "Mark Done" दबाएं और अपनी कमाई देखें।',
                role_cust_t: 'ग्राहक',
                role_cust_d: 'आस-पास के दर्ज़ी खोजें, सिलाई की लाइव स्थिति देखें, WhatsApp अपडेट पाएं, UPI से भुगतान करें और बिल डाउनलोड करें।',
                steps_badge: '4 आसान कदम',
                steps_title: '4 आसान कदमों में आपका रोज़ का ऑर्डर फ़्लो',
                dash_badge: 'आपका कंट्रोल सेंटर',
                dash_title: 'अपना डैशबोर्ड समझें',
                dash_intro: 'DarziDesk खोलते ही डैशबोर्ड आपको बता देता है कि आज आपकी दुकान कैसा काम कर रही है—बिना किसी हिसाब-किताब की कॉपी के।',
                dash_s1_t: 'सक्रिय ऑर्डर (Active Orders)',
                dash_s1_d: 'अभी दुकान में कितने कपड़े कटिंग, सिलाई या फिनिशिंग में चल रहे हैं।',
                dash_s2_t: 'आज तैयार (Ready Today)',
                dash_s2_d: 'आज डिलीवरी के लिए तैयार कपड़े, ताकि शाम से पहले ग्राहक को याद दिला सकें।',
                dash_s3_t: 'महीने की कमाई और बकाया',
                dash_s3_d: 'कितना पैसा आ गया है और कितना पैसा अभी ग्राहकों से लेना बाकी है।',
                dash_s4_t: 'साप्ताहिक कमाई ग्राफ़',
                dash_s4_d: 'एक नज़र में देखें कि सप्ताह के किन दिनों में दुकान की कमाई सबसे ज़्यादा रही।',
                dash_tip: '💡 सुझाव: यही डैशबोर्ड आपके मोबाइल फोन और कंप्यूटर वेब ब्राउज़र दोनों पर आसानी से चलता है।',
                ord_badge: 'कोई डिलीवरी नहीं छूटेगी',
                ord_title: 'ऑर्डर और WhatsApp अपडेट संभालें',
                ord_intro: 'कपड़ा आने से लेकर ग्राहक के खुश होकर ले जाने तक हर ऑर्डर को आसानी से ट्रैक करें।',
                ord_s1_t: 'तुरंत खोजें और फ़िल्टर करें',
                ord_s1_d: 'नाम या नंबर से कोई भी ऑर्डर सेकंडों में खोजें। लंबित, तैयार या डिलीवर पर टैप करें।',
                ord_s2_t: 'कपड़े और डिज़ाइन की फ़ोटो जोड़ें',
                ord_s2_d: 'ऑर्डर के अंदर ही कपड़े, डिज़ाइन रेफ़रेंस, फिटिंग या तैयार पोशाक की फ़ोटो सेव करें।',
                ord_s3_t: 'एक-टैप "Ready" विकल्प',
                ord_s3_d: 'जैसे ही आप ऑर्डर को तैयार चिह्नित करते हैं, DarziDesk तुरंत WhatsApp पर रेडी स्लिप भेजने और तैयार फ़ोटो जोड़ने का विकल्प देता है।',
                ord_s4_t: 'PDF और लाइव ट्रैकिंग भेजें',
                ord_s4_d: 'रेडी स्लिप, इनवॉइस, भुगतान रसीद और लाइव ट्रैकिंग लिंक सीधे ग्राहक के WhatsApp पर भेजें।',
                meas_badge: 'कागज़ की डायरी की ज़रूरत नहीं',
                meas_title: 'डिजिटल नाप पुस्तिका और फ़ोटो',
                meas_intro: 'अब किसी ग्राहक का नाप कभी न खोएं। छाती, कंधा, आस्तीन, कमर और हर नोट उनके नाम से सुरक्षित रहता है।',
                meas_s1_t: 'साफ़ और आसान कार्ड',
                meas_s1_d: 'ऊपर ग्राहक का नाम, सुनहरे रंग में कपड़े का प्रकार और साफ़-सुथरे बॉक्स में हर नाप।',
                meas_s2_t: 'एक टैप में कॉपी करें',
                meas_s2_d: 'पुराने ग्राहक ने फिर से सूट या कुर्ता बनवाया? कॉपी आइकन दबाएं और सेकंडों में उनका नाप दोबारा उपयोग करें।',
                meas_s3_t: 'रेफ़रेंस और फिटिंग फ़ोटो',
                meas_s3_d: 'कॉलर, जेब या फिटिंग की फ़ोटो सेव करें ताकि कारीगर पहली बार में सही सिलाई करे।',
                meas_s4_t: 'बिना इंटरनेट के भी काम करे',
                meas_s4_d: 'नेटवर्क न होने पर भी नाप सेव हो जाता है—इंटरनेट आते ही यह अपने आप सिंक हो जाता है।',
                pay_badge: 'तेज़ी से भुगतान पाएं',
                pay_title: 'GST बिल, UPI QR और पेमेंट लिंक',
                pay_intro: 'प्रोफ़ेशनल बिलिंग अब बेहद आसान। साफ़ GST इनवॉइस भेजें और किसी भी UPI ऐप से तुरंत भुगतान लें।',
                pay_s1_t: 'तुरंत UPI QR कोड',
                pay_s1_d: 'किसी भी बिल में QR आइकन दबाएं और सही बकाया राशि वाला स्कैन करने लायक QR कोड दिखाएं।',
                pay_s2_t: 'शेयर करने योग्य पेमेंट लिंक',
                pay_s2_d: 'Razorpay पेमेंट लिंक बनाकर WhatsApp पर भेजें—भुगतान होते ही बिल अपने आप अपडेट हो जाता है।',
                pay_s3_t: 'ऑटो GST और रसीद',
                pay_s3_d: 'सेटिंग्स में एक बार GSTIN जोड़ें। CGST/SGST/IGST, प्रिंट रसीद और मासिक GSTR-1 सारांश अपने आप तैयार।',
                pay_tip: '💡 सुझाव: QR भुगतान तुरंत शुरू करने के लिए प्रोफ़ाइल → व्यवसाय सेटिंग्स → भुगतान में अपनी UPI आईडी सेव करें।',
                kar_badge: 'आपकी टीम के लिए आसान',
                kar_title: 'कारीगर पोर्टल और कमाई',
                kar_intro: 'अपने दर्जियों और कारीगरों को बेहद आसान स्क्रीन दें—कोई उलझन नहीं, सिर्फ़ उनके काम और कमाई का हिसाब।',
                kar_s1_t: 'मेरे काम की सूची',
                kar_s1_d: 'लंबित, चालू और पूरे काम के बीच आसानी से बदलकर देखें कि आगे क्या सिलना है।',
                kar_s2_t: 'एक टैप में "Mark Done"',
                kar_s2_d: 'काम पूरा हुआ? Mark Done दबाएं, चाहें तो छोटा नोट जोड़ें—मालिक को तुरंत पता चल जाएगा।',
                kar_s3_t: 'ऑटो पीस-रेट कमाई',
                kar_s3_d: 'मालिक व्यवसाय सेटिंग्स → पीस रेट में एक बार दर तय कर दें। हर पूरा काम कारीगर की मासिक कमाई में अपने आप जुड़ जाता है।',
                cust_badge: 'बेहतर ग्राहक अनुभव',
                cust_title: 'आपके ग्राहक क्या कर सकते हैं',
                cust_c1_t: 'आपका स्टूडियो खोजें',
                cust_c1_d: 'ग्राहक सिलाई दुकानें देख सकते हैं, रेटिंग जांच सकते हैं और ऑनलाइन फिटिंग बुक कर सकते हैं।',
                cust_c2_t: 'लाइव ऑर्डर ट्रैक करें',
                cust_c2_d: 'बार-बार फोन करने की ज़रूरत नहीं—ग्राहक अपने फोन या ट्रैकिंग लिंक पर हर सिलाई स्टेज देख सकते हैं।',
                cust_c3_t: 'भुगतान और रसीद सेव करें',
                cust_c3_d: 'ग्राहक UPI QR या लिंक से भुगतान कर सकते हैं और कभी भी बिल व रसीद PDF डाउनलोड कर सकते हैं।',
                set_badge: 'आसान सेटअप और सुरक्षा',
                set_title: 'अलर्ट, सेटिंग्स और खाता गोपनीयता',
                set_c1_t: 'सूचनाएं और ऑटो रिमाइंडर',
                set_c1_d: 'नोटिफिकेशन सेंटर में तुरंत ऑर्डर अलर्ट पाएं। बाएं स्वाइप करें या × दबाकर हटाएं, और व्यवसाय सेटिंग्स में ऑटो रिमाइंडर चालू करें।',
                set_c2_t: 'आसान लॉगिन और दो भाषाएं',
                set_c2_d: 'सिर्फ़ मोबाइल नंबर और OTP (ऑटो-फ़ेच), Google, Apple या ईमेल से लॉगिन करें। प्रोफ़ाइल → ऐप भाषा से कभी भी English और हिंदी बदलें।',
                set_c3_t: 'आसान खाता हटाने की सुविधा',
                set_c3_d: 'ग्राहक और दुकान मालिक दोनों प्रोफ़ाइल → खाता हटाएं से कभी भी खाता हटा सकते हैं। बस DELETE टाइप करें—पासवर्ड की ज़रूरत नहीं।',
                set_c4_t: 'मोबाइल या कंप्यूटर पर उपयोग करें',
                set_c4_d: 'Android/iOS ऐप और darzidesk.shop वेब डैशबोर्ड पर आपका सारा डेटा हमेशा सिंक रहता है।',
                faq_badge: 'त्वरित मदद',
                faq_title: 'अक्सर पूछे जाने वाले सवाल',
                faq1_q: 'क्या लॉगिन करने के लिए पासवर्ड याद रखना ज़रूरी है?',
                faq1_a: 'नहीं! आप अपने मोबाइल नंबर और OTP से, या Google / Apple से तुरंत लॉगिन कर सकते हैं।',
                faq2_q: 'क्या मैं DarziDesk हिंदी में उपयोग कर सकता हूँ?',
                faq2_a: 'हाँ! DarziDesk English और हिंदी दोनों में उपलब्ध है। प्रोफ़ाइल → ऐप भाषा से कभी भी बदलें।',
                faq3_q: 'अगर नाप लेते समय इंटरनेट बंद हो जाए तो क्या होगा?',
                faq3_a: 'आपका नाप फोन में सुरक्षित सेव हो जाता है और "Pending Sync" दिखाता है। इंटरनेट आते ही यह अपने आप अपलोड हो जाएगा।',
                faq4_q: 'UPI QR भुगतान कैसे शुरू करें?',
                faq4_a: 'प्रोफ़ाइल → व्यवसाय सेटिंग्स → भुगतान में जाकर अपनी UPI आईडी और दुकान का नाम सेव करें। इसके बाद हर बिल पर QR कोड दिखेगा।',
                faq5_q: 'मैं अपना खाता कैसे हटाऊं?',
                faq5_a: 'प्रोफ़ाइल → खाता हटाएं खोलें, बॉक्स में DELETE टाइप करें और बटन दबाएं। पासवर्ड की आवश्यकता नहीं है।',
                footer_cta: 'DarziDesk स्टूडियो खोलें',
                footer_copy: '© DarziDesk — सिलाई दुकानों के लिए सरल और आधुनिक सॉफ़्टवेयर।'
            }
        };

        function applyLang(lang) {
            const dict = i18n[lang] || i18n.en;
            document.documentElement.lang = lang;
            document.querySelectorAll('[data-i18n]').forEach(el => {
                const key = el.getAttribute('data-i18n');
                if (dict[key]) el.textContent = dict[key];
            });
            document.querySelectorAll('.lang-btn').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.lang === lang);
            });
            try { localStorage.setItem('dd_docs_lang', lang); } catch (_) {}
        }

        document.querySelectorAll('.lang-btn').forEach(btn => {
            btn.addEventListener('click', () => applyLang(btn.dataset.lang));
        });

        const params = new URLSearchParams(window.location.search);
        const saved = (() => { try { return localStorage.getItem('dd_docs_lang'); } catch (_) { return null; } })();
        const initial = params.get('lang') === 'hi' ? 'hi' : (params.get('lang') === 'en' ? 'en' : (saved === 'hi' ? 'hi' : 'en'));
        applyLang(initial);
    </script>
</body>
</html>
