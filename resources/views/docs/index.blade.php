<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DarziDesk — Complete App &amp; Dashboard Handbook</title>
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
            --amber: #F59E0B;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }
        body {
            font-family: 'Hanken Grotesk', 'Noto Sans Devanagari', system-ui, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.72;
            overflow-x: hidden;
        }
        a { color: var(--gold-light); text-decoration: none; }

        /* Sticky Header */
        .topbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: rgba(3, 17, 31, 0.94);
            backdrop-filter: blur(14px);
            border-bottom: 1px solid var(--border);
        }
        .topbar-inner {
            max-width: 1260px;
            margin: 0 auto;
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }
        .brand { display: flex; align-items: center; gap: 12px; }
        .brand img { width: 38px; height: 38px; border-radius: 10px; border: 1px solid rgba(217,164,65,0.45); }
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
        .lang-btn.active { background: var(--gold); color: var(--bg); }

        .jump-bar {
            max-width: 1260px;
            margin: 0 auto;
            padding: 0 24px 10px;
            display: flex;
            gap: 7px;
            overflow-x: auto;
            scrollbar-width: none;
        }
        .jump-bar::-webkit-scrollbar { display: none; }
        .jump-pill {
            white-space: nowrap;
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--text-soft);
            background: var(--card);
            border: 1px solid var(--border);
            padding: 5px 12px;
            border-radius: 999px;
            transition: all 0.16s ease;
        }
        .jump-pill:hover { border-color: var(--gold); color: var(--gold-light); }

        /* Container & Typography */
        .container { max-width: 1160px; margin: 0 auto; padding: 34px 24px 90px; }
        .section { margin: 58px 0; scroll-margin-top: 125px; }
        .badge {
            display: inline-block;
            background: rgba(217, 164, 65, 0.14);
            border: 1px solid rgba(217, 164, 65, 0.45);
            color: var(--gold-light);
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            padding: 4px 13px;
            border-radius: 999px;
            margin-bottom: 12px;
        }
        h1 { font-size: clamp(2rem, 4vw, 2.95rem); font-weight: 800; line-height: 1.15; margin-bottom: 14px; }
        h2 { font-size: clamp(1.45rem, 2.8vw, 2rem); font-weight: 800; color: var(--gold-light); margin-bottom: 10px; line-height: 1.25; }
        h3 { font-size: 1.08rem; font-weight: 700; color: #fff; margin-bottom: 6px; }
        p { color: var(--text-soft); }
        .lead { font-size: 1.08rem; color: var(--text-soft); max-width: 820px; margin-bottom: 14px; }

        .hero { text-align: center; padding: 18px 0 6px; }
        .hero .lead { margin: 0 auto 24px; }
        .wide-img {
            width: 100%;
            border-radius: 20px;
            border: 1px solid var(--border);
            box-shadow: 0 22px 60px rgba(0, 0, 0, 0.5);
            display: block;
            margin: 20px 0;
        }

        /* Split Cards */
        .split {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 30px;
            align-items: start;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 22px;
            padding: 30px;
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

        /* Step lists */
        .step-list { list-style: none; margin-top: 14px; display: grid; gap: 11px; }
        .step-item {
            display: flex;
            gap: 13px;
            align-items: flex-start;
            background: rgba(16, 43, 69, 0.58);
            border: 1px solid rgba(41, 67, 93, 0.72);
            border-radius: 14px;
            padding: 12px 15px;
        }
        .step-num {
            flex-shrink: 0;
            width: 27px;
            height: 27px;
            border-radius: 50%;
            background: var(--gold);
            color: var(--bg);
            font-weight: 800;
            font-size: 0.84rem;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-top: 2px;
        }
        .step-text { color: var(--text-soft); font-size: 0.94rem; }
        .step-text strong { color: #fff; display: block; margin-bottom: 2px; font-size: 0.97rem; }

        .tip-box {
            margin-top: 16px;
            background: rgba(217, 164, 65, 0.1);
            border-left: 4px solid var(--gold);
            border-radius: 0 12px 12px 0;
            padding: 12px 16px;
            color: var(--text-soft);
            font-size: 0.92rem;
        }
        .path-tag {
            display: inline-block;
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--gold-light);
            background: var(--input);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 3px 10px;
            margin: 6px 0 4px;
        }

        .grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; margin-top: 18px; }
        .grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin-top: 18px; }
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
        .info-card p { font-size: 0.94rem; }
        .info-card ul { margin: 10px 0 0 18px; color: var(--text-soft); font-size: 0.93rem; }
        .info-card li { margin-bottom: 5px; }

        /* Comparison / Table */
        .table-wrap { overflow-x: auto; border: 1px solid var(--border); border-radius: 16px; margin-top: 18px; }
        table { width: 100%; border-collapse: collapse; background: var(--card); font-size: 0.93rem; }
        th {
            background: var(--input);
            color: var(--gold-light);
            text-align: left;
            padding: 12px 15px;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.07em;
            border-bottom: 1px solid var(--border);
        }
        td { padding: 12px 15px; border-bottom: 1px solid rgba(41,67,93,0.55); color: var(--text-soft); vertical-align: top; }
        tr:last-child td { border-bottom: none; }

        /* FAQ */
        details.faq {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 16px 20px;
            margin-bottom: 11px;
        }
        details.faq summary {
            cursor: pointer;
            font-weight: 700;
            color: #fff;
            font-size: 1rem;
            list-style: none;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        details.faq summary::after { content: '+'; color: var(--gold-light); font-size: 1.4rem; font-weight: 700; }
        details.faq[open] summary::after { content: '−'; }
        details.faq p { margin-top: 10px; font-size: 0.95rem; }

        .cta-btn {
            display: inline-block;
            background: var(--gold);
            color: var(--bg);
            font-weight: 800;
            padding: 13px 28px;
            border-radius: 12px;
            margin-top: 12px;
            font-size: 1rem;
        }
        .cta-btn:hover { opacity: 0.94; text-decoration: none; }
        footer {
            border-top: 1px solid var(--border);
            padding: 30px 24px 50px;
            text-align: center;
            color: var(--text-muted);
            font-size: 0.9rem;
        }

        /* Language toggle visibility */
        [data-lang-block="hi"] { display: none; }
        html[lang="hi"] [data-lang-block="en"] { display: none; }
        html[lang="hi"] [data-lang-block="hi"] { display: block; }
        span[data-lang-block="hi"], a[data-lang-block="hi"], strong[data-lang-block="hi"], summary[data-lang-block="hi"] { display: none; }
        html[lang="hi"] span[data-lang-block="en"], html[lang="hi"] a[data-lang-block="en"], html[lang="hi"] strong[data-lang-block="en"], html[lang="hi"] summary[data-lang-block="en"] { display: none; }
        html[lang="hi"] span[data-lang-block="hi"], html[lang="hi"] a[data-lang-block="hi"], html[lang="hi"] strong[data-lang-block="hi"], html[lang="hi"] summary[data-lang-block="hi"] { display: inline; }
        html[lang="hi"] .jump-pill[data-lang-block="hi"] { display: inline-block; }

        @media (max-width: 860px) {
            .split, .split.reverse { grid-template-columns: 1fr; padding: 22px; }
            .split.reverse .split-media { order: 0; }
            .grid-3, .grid-2 { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <!-- STICKY HEADER -->
    <header class="topbar">
        <div class="topbar-inner">
            <a href="{{ url('/') }}" class="brand">
                <img src="{{ asset('assets/images/docs/app-icon.png') }}" alt="DarziDesk">
                <div>
                    <div class="brand-name">DarziDesk</div>
                    <div class="brand-tag">
                        <span data-lang-block="en">Complete User Handbook</span>
                        <span data-lang-block="hi">संपूर्ण उपयोगकर्ता गाइड</span>
                    </div>
                </div>
            </a>

            <div class="lang-switch" role="group" aria-label="Language">
                <button type="button" class="lang-btn active" data-lang="en">English</button>
                <button type="button" class="lang-btn" data-lang="hi">हिंदी</button>
            </div>
        </div>

        <nav class="jump-bar">
            <a href="#getting-started" class="jump-pill" data-lang-block="en">1. Sign In</a>
            <a href="#getting-started" class="jump-pill" data-lang-block="hi">1. लॉगिन</a>
            <a href="#dashboard" class="jump-pill" data-lang-block="en">2. Dashboard &amp; Web</a>
            <a href="#dashboard" class="jump-pill" data-lang-block="hi">2. डैशबोर्ड और वेब</a>
            <a href="#customers" class="jump-pill" data-lang-block="en">3. Customers</a>
            <a href="#customers" class="jump-pill" data-lang-block="hi">3. ग्राहक</a>
            <a href="#measurements" class="jump-pill" data-lang-block="en">4. Measurements</a>
            <a href="#measurements" class="jump-pill" data-lang-block="hi">4. नाप</a>
            <a href="#orders" class="jump-pill" data-lang-block="en">5. Orders &amp; Kanban</a>
            <a href="#orders" class="jump-pill" data-lang-block="hi">5. ऑर्डर और कैनबैन</a>
            <a href="#payments" class="jump-pill" data-lang-block="en">6. Bills &amp; UPI</a>
            <a href="#payments" class="jump-pill" data-lang-block="hi">6. बिल और UPI</a>
            <a href="#inventory" class="jump-pill" data-lang-block="en">7. Expenses &amp; Stock</a>
            <a href="#inventory" class="jump-pill" data-lang-block="hi">7. खर्च और स्टॉक</a>
            <a href="#staff" class="jump-pill" data-lang-block="en">8. Staff &amp; Karigars</a>
            <a href="#staff" class="jump-pill" data-lang-block="hi">8. स्टाफ और कारीगर</a>
            <a href="#settings" class="jump-pill" data-lang-block="en">9. Settings</a>
            <a href="#settings" class="jump-pill" data-lang-block="hi">9. सेटिंग्स</a>
            <a href="#customers-portal" class="jump-pill" data-lang-block="en">10. Customer App</a>
            <a href="#customers-portal" class="jump-pill" data-lang-block="hi">10. ग्राहक ऐप</a>
            <a href="#routine" class="jump-pill" data-lang-block="en">11. Daily Routine</a>
            <a href="#routine" class="jump-pill" data-lang-block="hi">11. रोज़ की दिनचर्या</a>
            <a href="#faq" class="jump-pill" data-lang-block="en">12. FAQs</a>
            <a href="#faq" class="jump-pill" data-lang-block="hi">12. सवाल-जवाब</a>
        </nav>
    </header>

    <main class="container">
        <!-- HERO -->
        <section class="hero">
            <div data-lang-block="en">
                <span class="badge">Complete App &amp; Web Handbook</span>
                <h1>Everything You Need to Run Your Tailoring Studio with DarziDesk</h1>
                <p class="lead">A complete, plain-language guide explaining every button, screen, and workflow across the <strong>DarziDesk Mobile App</strong> (Android &amp; iOS) and the <strong>Web Dashboard</strong> (darzidesk.shop).</p>
            </div>
            <div data-lang-block="hi">
                <span class="badge">संपूर्ण ऐप और वेब गाइड</span>
                <h1>DarziDesk के साथ अपनी सिलाई दुकान चलाने की पूरी जानकारी</h1>
                <p class="lead"><strong>DarziDesk मोबाइल ऐप</strong> (Android व iOS) और <strong>वेब डैशबोर्ड</strong> (darzidesk.shop) के हर बटन, हर स्क्रीन और हर काम को आसान भाषा में समझें।</p>
            </div>
            <img src="{{ asset('assets/images/docs/feature-graphic.png') }}" alt="DarziDesk App Preview" class="wide-img">
        </section>

        <!-- OVERVIEW WORKFLOW IMAGES -->
        <section class="section">
            <div data-lang-block="en">
                <span class="badge">How Everything Fits Together</span>
                <h2>One Connected Studio in 4 Simple Steps</h2>
                <p class="lead">No more paper registers, lost measurements, or endless customer phone calls. Everyone in your studio works from the same live information.</p>
            </div>
            <div data-lang-block="hi">
                <span class="badge">सब कुछ एक साथ कैसे काम करता है</span>
                <h2>4 आसान कदमों में पूरा जुड़ा हुआ स्टूडियो</h2>
                <p class="lead">अब कोई कागज़ की कॉपी नहीं, कोई खोया नाप नहीं और न ही ग्राहकों के बार-बार कॉल। आपकी पूरी दुकान एक ही लाइव जानकारी से चलती है।</p>
            </div>
            <img src="{{ asset('assets/images/docs/workflow-roles.jpg') }}" alt="Shop Owner, Master Karigar, and Customer" class="wide-img">
            <img src="{{ asset('assets/images/docs/workflow-4steps.jpg') }}" alt="4-step tailoring workflow" class="wide-img">
        </section>

        <!-- 1. GETTING STARTED -->
        <section class="section" id="getting-started">
            <div data-lang-block="en">
                <span class="badge">Step 1 · Getting Started</span>
                <h2>How to Sign In, Choose Your Role &amp; Switch Language</h2>
                <p class="lead">Starting with DarziDesk takes less than one minute—no long forms or hard passwords to remember.</p>
                <div class="grid-2">
                    <div class="info-card">
                        <div class="info-icon">📱</div>
                        <h3>First Time Opening the Mobile App</h3>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>Choose Who You Are</strong>On the Role Selection screen, tap <em>Shop Owner / Staff</em> if you run or work at a tailoring shop, or <em>Customer</em> if you want to browse shops and track your outfits.</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>Sign In Quickly</strong>Enter your 10-digit mobile number and verify the 6-digit OTP (auto-detected on Android). You can also tap <em>Continue with Google</em>, <em>Continue with Apple</em>, or use Email login.</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>Complete Your Profile (New Users)</strong>Enter your name and shop name once. Next time, you go straight to your Dashboard!</div></li>
                        </ul>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">🧭</div>
                        <h3>App Tabs &amp; Language Switch</h3>
                        <ul>
                            <li><strong>Shop Owner / Staff Bottom Tabs:</strong> <em>Home</em> (Dashboard) · <em>Orders</em> · <em>Measure</em> · <em>Customers</em> · <em>Profile</em> (Settings, Staff, Reports, Worker Portal, Business Settings).</li>
                            <li><strong>Customer Bottom Tabs:</strong> <em>Discover</em> (Find Tailors) · <em>Orders</em> (Track &amp; Pay) · <em>Studio</em> (Profile, Measurements, Saved Addresses).</li>
                            <li><strong>Switch English / हिंदी Anytime:</strong> Open <em>Profile → App Language</em> and select your preferred language. Every screen updates immediately.</li>
                        </ul>
                        <div class="tip-box">💡 Tip: If your shop plan expires, renew it from Subscription to keep adding orders and bills on both the app and web.</div>
                    </div>
                </div>
            </div>
            <div data-lang-block="hi">
                <span class="badge">कदम 1 · शुरुआत</span>
                <h2>लॉगिन कैसे करें, अपनी भूमिका चुनें और भाषा बदलें</h2>
                <p class="lead">DarziDesk शुरू करने में एक मिनट से भी कम समय लगता है—कोई लंबा फॉर्म या कठिन पासवर्ड याद रखने की ज़रूरत नहीं।</p>
                <div class="grid-2">
                    <div class="info-card">
                        <div class="info-icon">📱</div>
                        <h3>पहली बार मोबाइल ऐप खोलना</h3>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>अपनी भूमिका चुनें</strong>दुकान चलाते या काम करते हैं तो <em>Shop Owner / Staff</em> चुनें, और कपड़े सिलवाने व ट्रैक करने के लिए <em>Customer</em> चुनें।</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>तुरंत लॉगिन करें</strong>अपना 10 अंकों का मोबाइल नंबर डालें और 6 अंकों का OTP सत्यापित करें। आप <em>Google</em>, <em>Apple</em> या ईमेल से भी लॉगिन कर सकते हैं।</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>प्रोफ़ाइल पूरी करें (नए उपयोगकर्ता)</strong>अपना नाम और दुकान का नाम एक बार डालें। अगली बार सीधे आपका डैशबोर्ड खुलेगा!</div></li>
                        </ul>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">🧭</div>
                        <h3>ऐप टैब और भाषा बदलना</h3>
                        <ul>
                            <li><strong>दुकान मालिक / स्टाफ टैब:</strong> <em>Home</em> (डैशबोर्ड) · <em>Orders</em> · <em>Measure</em> · <em>Customers</em> · <em>Profile</em> (सेटिंग्स, स्टाफ, रिपोर्ट, कारीगर पोर्टल, व्यवसाय सेटिंग्स)।</li>
                            <li><strong>ग्राहक टैब:</strong> <em>Discover</em> (दर्ज़ी खोजें) · <em>Orders</em> (ट्रैक व भुगतान) · <em>Studio</em> (प्रोफ़ाइल, नाप, पते)।</li>
                            <li><strong>English / हिंदी बदलें:</strong> <em>Profile → App Language</em> खोलें और अपनी भाषा चुनें।</li>
                        </ul>
                        <div class="tip-box">💡 सुझाव: यदि आपका प्लान समाप्त हो जाए, तो ऐप और वेब दोनों पर काम जारी रखने के लिए सब्सक्रिप्शन रिन्यू करें।</div>
                    </div>
                </div>
            </div>
        </section>

        <!-- 2. DASHBOARD & WEB -->
        <section class="section" id="dashboard">
            <div class="split">
                <div>
                    <div data-lang-block="en">
                        <span class="badge">Step 2 · Dashboard &amp; Web Panel</span>
                        <h2>How to Use Your Dashboard (Mobile &amp; Web)</h2>
                        <p>Your Dashboard gives you a morning snapshot of the entire shop in 5 seconds.</p>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>Active Orders</strong>Count of garments currently being cut, stitched, or finished.</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>Ready Today</strong>Garments waiting for pickup so you can message customers before closing time.</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>Monthly Revenue &amp; Pending Dues</strong>Money already collected vs. balances still pending from customers.</div></li>
                            <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong>Weekly Revenue Graph</strong>Shows which days earned the most so you can spot busy weekends and festivals.</div></li>
                        </ul>
                    </div>
                    <div data-lang-block="hi">
                        <span class="badge">कदम 2 · डैशबोर्ड और वेब पैनल</span>
                        <h2>डैशबोर्ड का उपयोग (मोबाइल और वेब)</h2>
                        <p>आपका डैशबोर्ड सिर्फ़ 5 सेकंड में पूरी दुकान का ताज़ा हाल दिखा देता है।</p>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>सक्रिय ऑर्डर (Active Orders)</strong>अभी कितने कपड़े कटिंग, सिलाई या फिनिशिंग में चल रहे हैं।</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>आज तैयार (Ready Today)</strong>डिलीवरी के लिए तैयार कपड़े, ताकि शाम से पहले ग्राहकों को संदेश भेज सकें।</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>महीने की कमाई और बकाया</strong>कितनी राशि आ चुकी है और कितनी अभी ग्राहकों से लेनी बाकी है।</div></li>
                            <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong>साप्ताहिक कमाई ग्राफ़</strong>देखें कि सप्ताह के किन दिनों में दुकान की सबसे अच्छी कमाई हुई।</div></li>
                        </ul>
                    </div>
                </div>
                <div class="split-media">
                    <img src="{{ asset('assets/images/docs/dashboard.jpg') }}" alt="DarziDesk Dashboard">
                </div>
            </div>

            <div data-lang-block="en" class="grid-3">
                <div class="info-card">
                    <div class="info-icon">⬅️</div>
                    <h3>Web Sidebar Menu</h3>
                    <p>Use the left sidebar on <strong>darzidesk.shop</strong> to jump between Dashboard, Customers, Measurements, Orders, Calendar, Invoices, Expenses, Reports, Cloth Types, Tax, Staff &amp; Settings. Tap the top toggle button to collapse it into clean centered icons for more screen space.</p>
                </div>
                <div class="info-card">
                    <div class="info-icon">📊</div>
                    <h3>Smart Data Tables</h3>
                    <p>Every web list includes instant <strong>Search</strong>, <strong>Excel</strong>, <strong>PDF</strong>, and <strong>Copy</strong> export buttons, <strong>Column Visibility</strong> toggles, and sticky <strong>View · Edit · Delete</strong> icons on the right so you never have to scroll blindly.</p>
                </div>
                <div class="info-card">
                    <div class="info-icon">👑</div>
                    <h3>Super Admin View</h3>
                    <p>Platform administrators see total Shop Owners, Subscriptions, Plans, Coupons, and platform revenue—with direct View, Edit, and Delete actions for every shop owner account.</p>
                </div>
            </div>
            <div data-lang-block="hi" class="grid-3">
                <div class="info-card">
                    <div class="info-icon">⬅️</div>
                    <h3>वेब साइडबार मेनू</h3>
                    <p><strong>darzidesk.shop</strong> पर बाएं साइडबार से डैशबोर्ड, ग्राहक, नाप, ऑर्डर, कैलेंडर, इनवॉइस, खर्च, रिपोर्ट, कपड़े के प्रकार, टैक्स, स्टाफ और सेटिंग्स खोलें। ऊपर के बटन से आप इसे छोटे आइकन बार में बदल सकते हैं।</p>
                </div>
                <div class="info-card">
                    <div class="info-icon">📊</div>
                    <h3>स्मार्ट टेबल और एक्सपोर्ट</h3>
                    <p>हर वेब सूची में <strong>Search</strong>, <strong>Excel</strong>, <strong>PDF</strong>, <strong>Copy</strong> बटन, कॉलम चुनने का विकल्प और दाईं ओर साफ़ <strong>देखें · संपादित करें · हटाएं</strong> बटन मिलते हैं।</p>
                </div>
                <div class="info-card">
                    <div class="info-icon">👑</div>
                    <h3>सुपर एडमिन दृश्य</h3>
                    <p>प्लेटफ़ॉर्म एडमिन सभी दुकान मालिक, सब्सक्रिप्शन, प्लान, कूपन और कुल कमाई देख सकते हैं तथा हर खाते को सीधे देख, बदल या हटा सकते हैं।</p>
                </div>
            </div>
        </section>

        <!-- 3. CUSTOMERS -->
        <section class="section" id="customers">
            <div data-lang-block="en">
                <span class="badge">Step 3 · Customers</span>
                <h2>Managing Your Customer Directory</h2>
                <div class="grid-2">
                    <div class="info-card">
                        <h3>Adding a New Customer</h3>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>Open Customers Tab</strong>Tap the gold <em>Add New Customer</em> button (mobile) or <em>+ Create Customer</em> (web).</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>Enter Contact Details</strong>Save Name, Phone/WhatsApp Number, Email (optional), Address, and GSTIN (optional, for B2B GST invoices).</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>Attach Reference Photos</strong>Optionally save customer profile or fitting photos directly on their card.</div></li>
                        </ul>
                    </div>
                    <div class="info-card">
                        <h3>Finding &amp; Updating Customers</h3>
                        <ul>
                            <li><strong>Instant Search:</strong> Type any name, phone number, or email to find a client immediately.</li>
                            <li><strong>Full History:</strong> Tap any customer to see all their past orders, saved measurements, and invoices.</li>
                            <li><strong>Quick Contact:</strong> Use their saved WhatsApp number to send order slips and payment links in one tap.</li>
                            <li><strong>Edit or Delete:</strong> Update details anytime without losing past records.</li>
                        </ul>
                    </div>
                </div>
            </div>
            <div data-lang-block="hi">
                <span class="badge">कदम 3 · ग्राहक</span>
                <h2>अपने ग्राहकों की सूची संभालें</h2>
                <div class="grid-2">
                    <div class="info-card">
                        <h3>नया ग्राहक जोड़ना</h3>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>Customers टैब खोलें</strong>मोबाइल पर सुनहरा <em>Add New Customer</em> बटन या वेब पर <em>+ Create Customer</em> दबाएं।</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>संपर्क जानकारी भरें</strong>नाम, मोबाइल/WhatsApp नंबर, ईमेल (वैकल्पिक), पता और GSTIN (वैकल्पिक, B2B बिल के लिए) सेव करें।</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>फ़ोटो जोड़ें</strong>चाहें तो ग्राहक की प्रोफ़ाइल या फिटिंग फ़ोटो भी सीधे उनके कार्ड पर सेव करें।</div></li>
                        </ul>
                    </div>
                    <div class="info-card">
                        <h3>ग्राहक खोजना और अपडेट करना</h3>
                        <ul>
                            <li><strong>तुरंत खोजें:</strong> नाम, फोन नंबर या ईमेल लिखकर किसी भी ग्राहक को सेकंडों में खोजें।</li>
                            <li><strong>पूरा इतिहास:</strong> किसी भी ग्राहक पर टैप करके उनके पुराने ऑर्डर, नाप और बिल देखें।</li>
                            <li><strong>एक-टैप WhatsApp:</strong> सेव नंबर से तुरंत ऑर्डर स्लिप और पेमेंट लिंक भेजें।</li>
                            <li><strong>अपडेट या हटाएं:</strong> पुराने रिकॉर्ड खोए बिना जानकारी कभी भी बदलें।</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <!-- 4. MEASUREMENTS -->
        <section class="section" id="measurements">
            <div class="split reverse">
                <div>
                    <div data-lang-block="en">
                        <span class="badge">Step 4 · Measurements</span>
                        <h2>Digital Measurement Book &amp; Reference Photos</h2>
                        <p>Every customer's exact fit stays saved forever—no torn pages or faded ink.</p>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>Add a Measurement</strong>Tap the gold <strong>+</strong> button, pick the Customer and Cloth Type (Shirt, Bandhgala, Sherwani, Suit, Kurta, etc.), and enter each value (Chest, Shoulder, Sleeve, Waist, Length, Neck, etc.).</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>Search Anytime</strong>Use the top search bar to filter instantly by Customer Name, Garment Type, or Measurement ID.</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>Duplicate in One Tap</strong>Tap the <strong>Copy icon</strong> on any card to clone a saved measurement for a repeat order or similar garment—just tweak what changed and save!</div></li>
                            <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong>Attach Photos</strong>Tap the <strong>Gallery icon</strong> to add collar, cuff, posture, or design reference photos from camera or gallery.</div></li>
                            <li class="step-item"><div class="step-num">5</div><div class="step-text"><strong>Works Offline Too</strong>No internet inside the workshop? Save anyway—the card shows a <em>Pending Sync</em> badge and uploads automatically when signal returns.</div></li>
                        </ul>
                        <div class="tip-box">💡 Swipe left on any measurement card (Shop Owner/Staff) to delete it with a safety confirmation popup.</div>
                    </div>
                    <div data-lang-block="hi">
                        <span class="badge">कदम 4 · नाप</span>
                        <h2>डिजिटल नाप पुस्तिका और रेफ़रेंस फ़ोटो</h2>
                        <p>हर ग्राहक का सटीक नाप हमेशा के लिए सुरक्षित रहता है—अब कोई फटा पन्ना या मिटती स्याही नहीं।</p>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>नया नाप जोड़ें</strong>सुनहरा <strong>+</strong> बटन दबाएं, ग्राहक व कपड़े का प्रकार चुनें और छाती, कंधा, आस्तीन, कमर, लंबाई, गला आदि भरें।</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>तुरंत खोजें</strong>ऊपर के सर्च बार में ग्राहक के नाम, कपड़े के प्रकार या नाप कोड से तुरंत खोजें।</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>एक टैप में कॉपी करें</strong>किसी भी कार्ड पर <strong>Copy आइकन</strong> दबाकर पुराना नाप दोबारा उपयोग करें—सिर्फ़ बदली हुई संख्या अपडेट करके सेव करें!</div></li>
                            <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong>फ़ोटो जोड़ें</strong><strong>Gallery आइकन</strong> दबाकर कॉलर, कफ, फिटिंग या डिज़ाइन रेफ़रेंस फ़ोटो सेव करें।</div></li>
                            <li class="step-item"><div class="step-num">5</div><div class="step-text"><strong>ऑफ़लाइन भी काम करे</strong>इंटरनेट न होने पर भी नाप सेव होता है—सिग्नल आते ही <em>Pending Sync</em> वाला नाप अपने आप अपलोड हो जाता है।</div></li>
                        </ul>
                        <div class="tip-box">💡 किसी नाप को हटाने के लिए कार्ड को बाएं स्वाइप करें—हटाने से पहले पुष्टि मांगी जाएगी।</div>
                    </div>
                </div>
                <div class="split-media">
                    <img src="{{ asset('assets/images/docs/measurements.jpg') }}" alt="DarziDesk Measurements">
                </div>
            </div>
        </section>

        <!-- 5. ORDERS & KANBAN -->
        <section class="section" id="orders">
            <div class="split">
                <div>
                    <div data-lang-block="en">
                        <span class="badge">Step 5 · Orders &amp; Production</span>
                        <h2>Managing Orders, Photos, WhatsApp &amp; Kanban</h2>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>Create an Order</strong>Select Customer, Cloth Type, Fabric/Color, Quantity, Due Date, Price, Advance Paid, and special stitching notes.</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>Assign a Karigar</strong>Inside Order Detail, tap <em>Assign</em> to hand the garment to a specific tailor with due date and instructions.</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>Add Fabric &amp; Finished Photos</strong>Tap the <strong>Photos icon</strong> in the top bar to save Reference, Fabric, Fitting, or Finished photos with captions.</div></li>
                            <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong>One-Tap "Ready" Quick Actions</strong>When you change an order status to <em>Ready for Delivery</em>, DarziDesk pops up two instant buttons: <strong>Send Ready Slip on WhatsApp</strong> and <strong>Add Finished Photo</strong>.</div></li>
                            <li class="step-item"><div class="step-num">5</div><div class="step-text"><strong>Share Documents &amp; Tracking</strong>Tap the <strong>Share icon</strong> to send pre-written WhatsApp messages (Confirmation / Status / Ready), printable PDFs (Ready Slip, Invoice, Receipt), and a live tracking link.</div></li>
                        </ul>
                        <div class="tip-box">💡 <strong>Kanban Board:</strong> Use <em>Production Kanban</em> on the web or app to drag/move orders visually across stages like <em>New Order → Cutting → Stitching → Trial → Ready</em>.</div>
                    </div>
                    <div data-lang-block="hi">
                        <span class="badge">कदम 5 · ऑर्डर और प्रोडक्शन</span>
                        <h2>ऑर्डर, फ़ोटो, WhatsApp और कैनबैन बोर्ड</h2>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>नया ऑर्डर बनाएं</strong>ग्राहक, कपड़े का प्रकार, फैब्रिक/रंग, मात्रा, डिलीवरी तारीख, कीमत, एडवांस राशि और विशेष निर्देश भरें।</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>कारीगर को काम दें</strong>ऑर्डर विवरण में <em>Assign</em> दबाकर कपड़े को किसी खास कारीगर को निर्देश व तारीख के साथ सौंपें।</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>कपड़े और तैयार फ़ोटो जोड़ें</strong>ऊपर के <strong>Photos आइकन</strong> से रेफ़रेंस, कपड़ा, फिटिंग या तैयार पोशाक की फ़ोटो सेव करें।</div></li>
                            <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong>एक-टैप "Ready" विकल्प</strong>ऑर्डर को <em>Ready for Delivery</em> करते ही तुरंत दो बटन दिखते हैं: <strong>WhatsApp पर रेडी स्लिप भेजें</strong> और <strong>तैयार फ़ोटो जोड़ें</strong>।</div></li>
                            <li class="step-item"><div class="step-num">5</div><div class="step-text"><strong>PDF और लाइव ट्रैकिंग भेजें</strong><strong>Share आइकन</strong> से तैयार WhatsApp संदेश, PDF (रेडी स्लिप, इनवॉइस, रसीद) और लाइव ट्रैकिंग लिंक भेजें।</div></li>
                        </ul>
                        <div class="tip-box">💡 <strong>कैनबैन बोर्ड:</strong> वेब या ऐप पर <em>Production Kanban</em> से हर ऑर्डर को <em>New Order → Cutting → Stitching → Trial → Ready</em> स्टेज में आगे बढ़ाएं।</div>
                    </div>
                </div>
                <div class="split-media">
                    <img src="{{ asset('assets/images/docs/order-tracking.jpg') }}" alt="DarziDesk Order Tracking">
                </div>
            </div>
        </section>

        <!-- 6. BILLS, GST & UPI -->
        <section class="section" id="payments">
            <div class="split reverse">
                <div>
                    <div data-lang-block="en">
                        <span class="badge">Step 6 · Billing &amp; Payments</span>
                        <h2>Invoices, GST, UPI QR &amp; Payment Links</h2>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>Generate &amp; Manage Invoices</strong>Create clean itemized bills with discounts, advance deductions, and automatic balance calculation. Record cash, card, bank, or UPI payments anytime.</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>Collect via Instant UPI QR</strong>Inside any invoice, tap the <strong>QR Code icon</strong> in the top bar. Show the scannable QR to the customer—or tap <em>Pay via UPI</em> / <em>Copy UPI</em>.</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>Create Payment Links</strong>Tap <em>Create Link</em> inside the same sheet to generate a Razorpay link you can copy or share on WhatsApp. When paid, the invoice updates automatically.</div></li>
                            <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong>Automatic GST &amp; GSTR-1</strong>Add your 15-character GSTIN and State once in Settings. DarziDesk automatically calculates CGST+SGST (same state) or IGST (other state) and shows a monthly GSTR-1 preview table.</div></li>
                            <li class="step-item"><div class="step-num">5</div><div class="step-text"><strong>Print or Share Receipts</strong>Print thermal receipts directly via the Print icon or send signed PDF invoices &amp; payment receipts.</div></li>
                        </ul>
                    </div>
                    <div data-lang-block="hi">
                        <span class="badge">कदम 6 · बिलिंग और भुगतान</span>
                        <h2>इनवॉइस, GST, UPI QR और पेमेंट लिंक</h2>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>बिल बनाएं और भुगतान दर्ज करें</strong>छूट, एडवांस कटौती और बकाया राशि के साथ साफ़ बिल बनाएं। नकद, कार्ड, बैंक या UPI भुगतान कभी भी दर्ज करें।</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>तुरंत UPI QR से पैसे लें</strong>किसी भी इनवॉइस में ऊपर <strong>QR आइकन</strong> दबाएं। ग्राहक को स्कैन करने वाला QR दिखाएं या <em>Pay via UPI</em> / <em>Copy UPI</em> चुनें।</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>पेमेंट लिंक बनाएं</strong>उसी स्क्रीन में <em>Create Link</em> दबाकर Razorpay लिंक बनाएं और WhatsApp पर भेजें। भुगतान होते ही बिल अपने आप अपडेट हो जाता है।</div></li>
                            <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong>ऑटो GST और GSTR-1</strong>सेटिंग्स में एक बार 15 अंकों का GSTIN व राज्य सेव करें। CGST/SGST या IGST अपने आप जुड़ता है और मासिक GSTR-1 सारांश दिखता है।</div></li>
                            <li class="step-item"><div class="step-num">5</div><div class="step-text"><strong>रसीद प्रिंट या शेयर करें</strong>प्रिंट आइकन से थर्मल रसीद निकालें या PDF इनवॉइस व भुगतान रसीद ग्राहक को भेजें।</div></li>
                        </ul>
                    </div>
                </div>
                <div class="split-media">
                    <img src="{{ asset('assets/images/docs/gst-payments.jpg') }}" alt="DarziDesk GST & UPI Payments">
                </div>
            </div>
        </section>

        <!-- 7. EXPENSES, INVENTORY & REPORTS -->
        <section class="section" id="inventory">
            <div data-lang-block="en">
                <span class="badge">Step 7 · Shop Accounts &amp; Stock</span>
                <h2>Expenses, Fabric Inventory, Suppliers &amp; Reports</h2>
                <div class="grid-3">
                    <div class="info-card">
                        <div class="info-icon">🧵</div>
                        <h3>Fabric &amp; Material Inventory</h3>
                        <p>Track fabric rolls, buttons, zippers, and threads. See low-stock warnings early and record restocks so work never stops mid-order.</p>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">💸</div>
                        <h3>Expenses &amp; Suppliers</h3>
                        <p>Organize shop costs (rent, electricity, threads, salaries) using Categories and Sub-Categories, and keep your Supplier Directory handy.</p>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">📈</div>
                        <h3>Financial Reports</h3>
                        <p>Review Income, Expense, Order, and Yearly Profit &amp; Loss reports anytime to know exactly how profitable your studio is.</p>
                    </div>
                </div>
            </div>
            <div data-lang-block="hi">
                <span class="badge">कदम 7 · हिसाब और स्टॉक</span>
                <h2>खर्च, कपड़ा स्टॉक, सप्लायर और रिपोर्ट</h2>
                <div class="grid-3">
                    <div class="info-card">
                        <div class="info-icon">🧵</div>
                        <h3>कपड़ा और सामग्री स्टॉक</h3>
                        <p>कपड़े, बटन, ज़िप और धागे का स्टॉक ट्रैक करें। कम स्टॉक अलर्ट समय पर पाएं ताकि काम कभी बीच में न रुके।</p>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">💸</div>
                        <h3>खर्च और सप्लायर</h3>
                        <p>किराया, बिजली, धागे, वेतन आदि खर्चों को कैटेगरी और सब-कैटेगरी में रखें, और सप्लायर की सूची हमेशा तैयार रखें।</p>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">📈</div>
                        <h3>वित्तीय रिपोर्ट</h3>
                        <p>आय, खर्च, ऑर्डर और वार्षिक लाभ-हानि (Profit &amp; Loss) रिपोर्ट कभी भी देखें और दुकान का सही मुनाफ़ा जानें।</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- 8. STAFF & KARIGAR PORTAL -->
        <section class="section" id="staff">
            <div class="split">
                <div>
                    <div data-lang-block="en">
                        <span class="badge">Step 8 · Team &amp; Karigar Portal</span>
                        <h2>Managing Staff &amp; Using the Karigar Portal</h2>
                        <div class="path-tag">Profile → Worker Portal</div>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>Add Staff &amp; Roles</strong>Add tailors, cutters, or managers and choose exactly which screens they can access (Orders, Measurements, Billing, etc.).</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>My Tasks (Karigar View)</strong>Switch between <em>Pending</em>, <em>In Progress</em>, and <em>Done</em> chips with live task counts. Each card shows garment type, customer first name, stage, measurement summary, instructions, and payout rate.</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>One-Tap "Mark Done"</strong>When stitching is finished, tap <strong>Mark Done</strong> and optionally add a short note. The task moves to Done and updates the owner immediately.</div></li>
                            <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong>My Earnings &amp; Tailor Ledger</strong>View <em>This Month</em>, <em>Net Payable</em>, <em>Advances</em>, and <em>Tasks Done</em> totals along with every itemized payout entry.</div></li>
                        </ul>
                    </div>
                    <div data-lang-block="hi">
                        <span class="badge">कदम 8 · टीम और कारीगर पोर्टल</span>
                        <h2>स्टाफ प्रबंधन और कारीगर पोर्टल का उपयोग</h2>
                        <div class="path-tag">Profile → Worker Portal</div>
                        <ul class="step-list">
                            <li class="step-item"><div class="step-num">1</div><div class="step-text"><strong>स्टाफ और रोल जोड़ें</strong>दर्ज़ी, कटर या मैनेजर जोड़ें और तय करें कि वे कौन-सी स्क्रीन देख सकते हैं।</div></li>
                            <li class="step-item"><div class="step-num">2</div><div class="step-text"><strong>मेरे काम (कारीगर दृश्य)</strong><em>Pending</em>, <em>In Progress</em> और <em>Done</em> में गिनती के साथ काम देखें। हर कार्ड में कपड़ा, स्टेज, नाप सारांश, निर्देश और दर दिखती है।</div></li>
                            <li class="step-item"><div class="step-num">3</div><div class="step-text"><strong>एक-टैप "Mark Done"</strong>काम पूरा होने पर <strong>Mark Done</strong> दबाएं और चाहें तो छोटा नोट जोड़ें—मालिक को तुरंत अपडेट मिल जाता है।</div></li>
                            <li class="step-item"><div class="step-num">4</div><div class="step-text"><strong>मेरी कमाई और लेजर</strong><em>इस माह</em>, <em>कुल देय</em>, <em>एडवांस</em> और <em>पूरे काम</em> के साथ हर प्रविष्टि देखें।</div></li>
                        </ul>
                    </div>
                </div>
                <div class="split-media">
                    <img src="{{ asset('assets/images/docs/karigar-portal.jpg') }}" alt="DarziDesk Karigar Portal">
                </div>
            </div>
        </section>

        <!-- 9. BUSINESS SETTINGS -->
        <section class="section" id="settings">
            <div data-lang-block="en">
                <span class="badge">Step 9 · Business Settings</span>
                <h2>All 4 Tabs Inside Business Settings</h2>
                <div class="path-tag">Profile → Business Settings</div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>Tab</th><th>What You Set Up Here</th><th>Why It Helps</th></tr>
                        </thead>
                        <tbody>
                            <tr><td><strong>Payments</strong></td><td>UPI ID, Shop Payee Name, optional Razorpay Key ID, Key Secret &amp; Webhook Secret.</td><td>Turns on instant QR code payments and shareable online payment links on every invoice.</td></tr>
                            <tr><td><strong>GST &amp; GSTR-1</strong></td><td>15-character GSTIN, State / UT selection, and monthly GSTR-1 preview table.</td><td>Automatically applies correct CGST/SGST or IGST and prepares clean monthly tax data.</td></tr>
                            <tr><td><strong>Reminders</strong></td><td>Toggle Automated WhatsApp Reminders, Order Ready Alert, and Payment Due Reminder.</td><td>Reminds customers politely without you having to message everyone manually.</td></tr>
                            <tr><td><strong>Piece Rates</strong></td><td>Add, Edit, or Delete payout rates per Garment Type &amp; Stage (or <em>Any</em>).</td><td>Automatically calculates karigar earnings whenever they tap <em>Mark Done</em>.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="grid-2" style="margin-top:20px;">
                    <div class="info-card">
                        <div class="info-icon">🔔</div>
                        <h3>Notification Center</h3>
                        <p>Tap the bell icon anytime to see order alerts and shop updates. Tap the double-tick icon to <strong>Mark All Read</strong>, swipe left or tap <strong>×</strong> to delete one alert, or tap the trash icon to clear all alerts.</p>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">🛡️</div>
                        <h3>Delete Account (No Password Needed)</h3>
                        <p>Both Customers and Shop Owners can permanently delete their account from <strong>Profile → Delete Account</strong>. Simply type <strong>DELETE</strong> and tap the red button—no password required.</p>
                    </div>
                </div>
            </div>
            <div data-lang-block="hi">
                <span class="badge">कदम 9 · व्यवसाय सेटिंग्स</span>
                <h2>व्यवसाय सेटिंग्स के चारों टैब</h2>
                <div class="path-tag">Profile → Business Settings</div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>टैब</th><th>यहाँ क्या सेट करें</th><th>इससे क्या फायदा होता है</th></tr>
                        </thead>
                        <tbody>
                            <tr><td><strong>Payments (भुगतान)</strong></td><td>UPI आईडी, दुकान का नाम, और वैकल्पिक Razorpay Key / Secret।</td><td>हर बिल पर तुरंत QR कोड और ऑनलाइन पेमेंट लिंक चालू हो जाते हैं।</td></tr>
                            <tr><td><strong>GST &amp; GSTR-1</strong></td><td>15 अंकों का GSTIN, राज्य चुनें और मासिक GSTR-1 तालिका देखें।</td><td>सही CGST/SGST या IGST अपने आप जुड़ता है और मासिक टैक्स डेटा तैयार रहता है।</td></tr>
                            <tr><td><strong>Reminders (रिमाइंडर)</strong></td><td>ऑटो WhatsApp रिमाइंडर, ऑर्डर तैयार अलर्ट और बकाया भुगतान रिमाइंडर चालू/बंद करें।</td><td>ग्राहकों को समय पर संदेश भेजने की झंझट खत्म होती है।</td></tr>
                            <tr><td><strong>Piece Rates (पीस रेट)</strong></td><td>कपड़े और स्टेज के अनुसार कारीगर की दर जोड़ें, बदलें या हटाएं।</td><td><em>Mark Done</em> दबाते ही कारीगर की कमाई अपने आप जुड़ जाती है।</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="grid-2" style="margin-top:20px;">
                    <div class="info-card">
                        <div class="info-icon">🔔</div>
                        <h3>नोटिफिकेशन सेंटर</h3>
                        <p>घंटी आइकन दबाकर सभी ऑर्डर अलर्ट देखें। डबल-टिक से सभी पढ़ें, बाएं स्वाइप या <strong>×</strong> से कोई अलर्ट हटाएं, और कचरा आइकन से सभी साफ करें।</p>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">🛡️</div>
                        <h3>खाता हटाएं (बिना पासवर्ड के)</h3>
                        <p>ग्राहक और दुकान मालिक दोनों <strong>Profile → Delete Account</strong> से अपना खाता हटा सकते हैं। बस <strong>DELETE</strong> टाइप करें—पासवर्ड नहीं चाहिए।</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- 10. CUSTOMER PORTAL -->
        <section class="section" id="customers-portal">
            <div data-lang-block="en">
                <span class="badge">Step 10 · Customer Experience</span>
                <h2>How Customers Use DarziDesk</h2>
                <div class="grid-3">
                    <div class="info-card">
                        <div class="info-icon">🔎</div>
                        <h3>Browse &amp; Discover</h3>
                        <p>Find tailoring studios by specialty and rating, view services, and book fittings online from the <em>Discover</em> tab.</p>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">📍</div>
                        <h3>Live Order Tracking</h3>
                        <p>Open any order (or tap the WhatsApp tracking link) to see real-time stitching progress from Cutting to Ready for Pickup.</p>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">🧾</div>
                        <h3>Pay &amp; Download PDFs</h3>
                        <p>Right inside Order Detail, customers can tap the <strong>QR icon</strong> to pay via UPI / payment link and the <strong>Share icon</strong> to open their invoice &amp; receipt PDFs.</p>
                    </div>
                </div>
            </div>
            <div data-lang-block="hi">
                <span class="badge">कदम 10 · ग्राहक अनुभव</span>
                <h2>ग्राहक DarziDesk का उपयोग कैसे करते हैं</h2>
                <div class="grid-3">
                    <div class="info-card">
                        <div class="info-icon">🔎</div>
                        <h3>दर्ज़ी खोजें और बुक करें</h3>
                        <p><em>Discover</em> टैब में रेटिंग और विशेषता के अनुसार सिलाई स्टूडियो देखें और ऑनलाइन फिटिंग बुक करें।</p>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">📍</div>
                        <h3>लाइव ऑर्डर ट्रैकिंग</h3>
                        <p>कोई भी ऑर्डर खोलकर या WhatsApp लिंक दबाकर कटिंग से लेकर डिलीवरी तक लाइव स्थिति देखें।</p>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">🧾</div>
                        <h3>भुगतान और PDF रसीद</h3>
                        <p>ऑर्डर विवरण में <strong>QR आइकन</strong> से UPI भुगतान करें और <strong>Share आइकन</strong> से इनवॉइस व रसीद PDF डाउनलोड करें।</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- 11. DAILY ROUTINE -->
        <section class="section" id="routine">
            <div data-lang-block="en">
                <span class="badge">Step 11 · Best Practices</span>
                <h2>Simple Daily Routine for Your Shop</h2>
                <div class="grid-3">
                    <div class="info-card">
                        <div class="info-icon">🌅</div>
                        <h3>Morning (2 mins)</h3>
                        <ul>
                            <li>Check <strong>Dashboard → Active Orders</strong> &amp; <strong>Ready Today</strong>.</li>
                            <li>Assign any new garments to karigars.</li>
                            <li>Check low-stock fabric alerts.</li>
                        </ul>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">☀️</div>
                        <h3>During the Day</h3>
                        <ul>
                            <li>Save new measurements with reference photos (works offline too!).</li>
                            <li>Tap <strong>Mark Ready</strong> when finished and send the WhatsApp Ready Slip.</li>
                            <li>Collect balance payments using the <strong>UPI QR</strong> code.</li>
                        </ul>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">🌙</div>
                        <h3>Evening (3 mins)</h3>
                        <ul>
                            <li>Record daily shop expenses.</li>
                            <li>Check karigar completed tasks in <strong>Worker Portal</strong> / Ledger.</li>
                            <li>Glance at <strong>Pending Dues</strong> and send quick payment links.</li>
                        </ul>
                    </div>
                </div>
            </div>
            <div data-lang-block="hi">
                <span class="badge">कदम 11 · बेहतरीन तरीका</span>
                <h2>दुकान के लिए आसान रोज़ाना दिनचर्या</h2>
                <div class="grid-3">
                    <div class="info-card">
                        <div class="info-icon">🌅</div>
                        <h3>सुबह (2 मिनट)</h3>
                        <ul>
                            <li><strong>डैशबोर्ड</strong> पर <em>Active Orders</em> और <em>Ready Today</em> देखें।</li>
                            <li>नए कपड़े कारीगरों को सौंपें।</li>
                            <li>कम स्टॉक वाले कपड़ों की जांच करें।</li>
                        </ul>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">☀️</div>
                        <h3>दिन के दौरान</h3>
                        <ul>
                            <li>रेफ़रेंस फ़ोटो के साथ नए नाप सेव करें (ऑफ़लाइन भी)।</li>
                            <li>तैयार होते ही <strong>Ready</strong> चिह्नित करें और WhatsApp स्लिप भेजें।</li>
                            <li><strong>UPI QR</strong> से बकाया भुगतान लें।</li>
                        </ul>
                    </div>
                    <div class="info-card">
                        <div class="info-icon">🌙</div>
                        <h3>शाम (3 मिनट)</h3>
                        <ul>
                            <li>दिन के दुकान खर्च दर्ज करें।</li>
                            <li><strong>Worker Portal</strong> / लेजर में कारीगरों का काम देखें।</li>
                            <li><em>Pending Dues</em> जांचकर ज़रूरी पेमेंट लिंक भेजें।</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <!-- 12. FAQ -->
        <section class="section" id="faq">
            <div data-lang-block="en">
                <span class="badge">Step 12 · Quick Help</span>
                <h2>Frequently Asked Questions</h2>
                <details class="faq" open>
                    <summary>Do I need a password to sign in or delete my account?</summary>
                    <p>No! Sign in using your phone number + OTP, Google, or Apple. To delete your account, just open Profile → Delete Account and type DELETE—no password needed.</p>
                </details>
                <details class="faq">
                    <summary>Can I use DarziDesk in Hindi on both app and this guide?</summary>
                    <p>Yes! On this page click <strong>हिंदी</strong> at the top right. Inside the app, go to <strong>Profile → App Language</strong>.</p>
                </details>
                <details class="faq">
                    <summary>What happens if my internet stops while taking measurements?</summary>
                    <p>Measurements are saved safely on your device with a <em>Pending Sync</em> badge and upload automatically once internet returns.</p>
                </details>
                <details class="faq">
                    <summary>How do I set up UPI QR payments and Razorpay links?</summary>
                    <p>Open <strong>Profile → Business Settings → Payments</strong>, enter your UPI ID and Shop Name (and optional Razorpay keys), and tap Save. Every invoice will then display a scannable QR code.</p>
                </details>
                <details class="faq">
                    <summary>How are karigar earnings calculated?</summary>
                    <p>Set rates once under <strong>Profile → Business Settings → Piece Rates</strong>. Whenever a karigar taps <em>Mark Done</em> on a task, the matching rate is added to their monthly earnings automatically.</p>
                </details>
                <details class="faq">
                    <summary>Does my data stay synced between phone and computer?</summary>
                    <p>Yes! Changes made in the Android/iOS app appear immediately on the web dashboard at <strong>darzidesk.shop</strong>, and vice versa.</p>
                </details>
            </div>
            <div data-lang-block="hi">
                <span class="badge">कदम 12 · त्वरित मदद</span>
                <h2>अक्सर पूछे जाने वाले सवाल</h2>
                <details class="faq" open>
                    <summary>क्या लॉगिन करने या खाता हटाने के लिए पासवर्ड चाहिए?</summary>
                    <p>नहीं! मोबाइल नंबर + OTP, Google या Apple से लॉगिन करें। खाता हटाने के लिए Profile → Delete Account में सिर्फ़ DELETE टाइप करें—पासवर्ड नहीं चाहिए।</p>
                </details>
                <details class="faq">
                    <summary>क्या मैं DarziDesk और यह गाइड हिंदी में देख सकता हूँ?</summary>
                    <p>हाँ! इस पेज पर ऊपर दाईं ओर <strong>हिंदी</strong> चुनें। ऐप में <strong>Profile → App Language</strong> से भाषा बदलें।</p>
                </details>
                <details class="faq">
                    <summary>अगर नाप लेते समय इंटरनेट बंद हो जाए तो?</summary>
                    <p>आपका नाप फोन में सुरक्षित सेव रहता है और <em>Pending Sync</em> दिखाता है। इंटरनेट आते ही यह अपने आप अपलोड हो जाता है।</p>
                </details>
                <details class="faq">
                    <summary>UPI QR भुगतान और Razorpay लिंक कैसे चालू करें?</summary>
                    <p><strong>Profile → Business Settings → Payments</strong> में अपनी UPI आईडी और दुकान का नाम (व वैकल्पिक Razorpay कुंजियाँ) सेव करें। इसके बाद हर बिल पर QR कोड दिखेगा।</p>
                </details>
                <details class="faq">
                    <summary>कारीगर की कमाई कैसे जुड़ती है?</summary>
                    <p><strong>Profile → Business Settings → Piece Rates</strong> में एक बार दर तय करें। जैसे ही कारीगर <em>Mark Done</em> दबाता है, सही राशि उनकी मासिक कमाई में अपने आप जुड़ जाती है।</p>
                </details>
                <details class="faq">
                    <summary>क्या मेरा डेटा फोन और कंप्यूटर दोनों पर सिंक रहता है?</summary>
                    <p>हाँ! Android/iOS ऐप और <strong>darzidesk.shop</strong> वेब डैशबोर्ड पर सब कुछ तुरंत सिंक रहता है।</p>
                </details>
            </div>
        </section>

        <section style="text-align:center;margin-top:46px;">
            <a href="{{ url('/login') }}" class="cta-btn">
                <span data-lang-block="en">Open DarziDesk Studio</span>
                <span data-lang-block="hi">DarziDesk स्टूडियो खोलें</span>
            </a>
        </section>
    </main>

    <footer>
        <p data-lang-block="en">© DarziDesk — Simple, modern software for tailoring studios.</p>
        <p data-lang-block="hi">© DarziDesk — सिलाई दुकानों के लिए सरल और आधुनिक सॉफ़्टवेयर।</p>
    </footer>

    <script>
        function applyLang(lang) {
            const target = lang === 'hi' ? 'hi' : 'en';
            document.documentElement.lang = target;
            document.querySelectorAll('.lang-btn').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.lang === target);
            });
            try { localStorage.setItem('dd_docs_lang', target); } catch (_) {}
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
