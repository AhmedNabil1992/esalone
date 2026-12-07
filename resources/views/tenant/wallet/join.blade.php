@php
    $design = $design ?? \App\Services\Tenant\GoogleWalletDesign::resolveConfig();
    $cardSurfaceCss = match ($design['card_surface']) {
        'metallic' => "background: linear-gradient(135deg, {$design['card_bg']} 0%, {$design['card_bg_2']} 48%, {$design['card_bg']} 100%); box-shadow: inset 0 1px 0 rgba(255,255,255,.25), 0 22px 46px rgba(0,0,0,.22);",
        'glass' => "background: linear-gradient(155deg, {$design['card_bg']}EE, {$design['card_bg_2']}DD); border: 1px solid rgba(255,255,255,.24); backdrop-filter: blur(18px);",
        'minimal' => "background: {$design['card_bg']}; border: 1px solid rgba(255,255,255,.12);",
        default => "background: radial-gradient(circle at 12% 14%, {$design['card_accent']}36, transparent 42%), linear-gradient(145deg, {$design['card_bg']}, {$design['card_bg_2']});",
    };
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $design['welcome_heading'] }} | {{ $shopName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alexandria:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{
            --bg: {{ $design['page_bg'] }};
            --surface: {{ $design['surface'] }};
            --surface-alt: {{ $design['surface_alt'] }};
            --ink: {{ $design['ink'] }};
            --muted: {{ $design['muted'] }};
            --line: {{ $design['line'] }};
            --accent: {{ $design['page_accent'] }};
            --card-bg: {{ $design['card_bg'] }};
            --card-accent: {{ $design['card_accent'] }};
            --card-ink: {{ $design['card_ink'] }};
            --danger: #dc2626;
        }
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;background:var(--bg);color:var(--ink);font-family:"Alexandria",system-ui,sans-serif;line-height:1.7;display:flex;flex-direction:column}
        a{color:inherit;text-decoration:none}
        a:focus-visible,button:focus-visible,input:focus-visible{outline:3px solid var(--accent);outline-offset:3px}
        .wrap{width:min(560px,calc(100% - 28px));margin:auto;padding:24px 0 48px}
        .topbar{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px}
        .brand{display:inline-flex;align-items:center;gap:10px;font-weight:800;font-size:1.05rem}
        .brand-mark{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:var(--card-bg);color:var(--card-accent);overflow:hidden}
        .brand-mark img{width:100%;height:100%;object-fit:cover}
        .back-link{display:inline-flex;align-items:center;min-height:44px;padding:0 12px;font-size:.84rem;font-weight:700;color:var(--accent)}
        .preview-mini{border-radius:20px;padding:18px 20px;color:var(--card-ink);margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;gap:12px;{{ $cardSurfaceCss }}}
        .preview-mini small{display:block;font-size:.72rem;opacity:.8}
        .preview-mini strong{display:block;font-size:1rem;font-weight:800}
        .tier-badge{padding:6px 12px;border-radius:999px;background:rgba(255,255,255,.14);color:var(--card-accent);font-size:.73rem;font-weight:800;white-space:nowrap}
        .card{background:var(--surface);border:1px solid var(--line);border-radius:24px;padding:clamp(22px,5vw,32px);box-shadow:0 22px 55px rgba(0,0,0,.08)}
        .eyebrow{display:inline-flex;align-items:center;gap:8px;padding:5px 12px;border-radius:999px;background:var(--surface-alt);border:1px solid var(--line);color:var(--accent);font-size:.74rem;font-weight:700;margin-bottom:12px}
        h1{margin:0 0 8px;font-size:clamp(1.4rem,4.5vw,1.9rem);line-height:1.3}
        .lead{margin:0 0 20px;color:var(--muted);font-size:.88rem}
        .perks{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:22px}
        .perk{padding:11px;border-radius:14px;background:var(--surface-alt);border:1px solid var(--line);text-align:center}
        .perk svg{width:20px;height:20px;color:var(--accent);margin-bottom:4px}
        .perk span{display:block;font-size:.72rem;font-weight:700}
        .field{margin-bottom:15px}
        label{display:block;font-size:.83rem;font-weight:700;margin-bottom:6px}
        input{width:100%;min-height:48px;padding:10px 14px;border:1px solid var(--line);border-radius:12px;font:600 .92rem/1.4 "Alexandria",sans-serif;color:var(--ink);background:var(--surface-alt)}
        .error-text{margin:6px 0 0;color:var(--danger);font-size:.8rem;font-weight:600}
        .notice{padding:14px 16px;border-radius:14px;margin-bottom:18px;font-size:.84rem;font-weight:600;background:var(--surface-alt);color:var(--ink);border:1px solid var(--accent)}
        .btn{width:100%;min-height:50px;border:0;border-radius:13px;background:var(--accent);color:#fff;font:700 .94rem/1 "Alexandria",sans-serif;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:8px;transition:.15s}
        .btn:hover{opacity:.92;transform:translateY(-1px)}
        .alt-links{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:18px;padding-top:16px;border-top:1px solid var(--line);font-size:.8rem;color:var(--muted)}
        .alt-links a{color:var(--accent);font-weight:700}
        @media(max-width:480px){.perks{grid-template-columns:1fr}}
        @media(prefers-reduced-motion:reduce){*,*::before,*::after{transition-duration:.01ms!important}}
    </style>
</head>
<body>
    <main class="wrap">
        <div class="topbar">
            <a class="brand" href="{{ route('tenant.landing') }}">
                <span class="brand-mark" aria-hidden="true">
                    @if ($design['logo_url'])
                        <img src="{{ $design['logo_url'] }}" alt="">
                    @else
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2z"/></svg>
                    @endif
                </span>
                <span>{{ $design['program_title'] }}</span>
            </a>
            <a class="back-link" href="{{ route('tenant.landing') }}">العودة للموقع</a>
        </div>

        <div class="preview-mini" aria-hidden="true">
            <div>
                <small>{{ $design['card_subtitle'] }}</small>
                <strong>{{ $design['program_title'] }}</strong>
            </div>
            @if ($design['show_tier'])
                <span class="tier-badge">{{ $design['default_tier_label'] }}</span>
            @endif
        </div>

        <section class="card" aria-labelledby="wallet-join-title">
            <span class="eyebrow">تسجيل سريع بدون بريد إلكتروني</span>
            <h1 id="wallet-join-title">{{ $design['welcome_heading'] }}</h1>
            <p class="lead">{{ $design['welcome_subtitle'] }}</p>

            <div class="perks">
                <div class="perk">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M16 12h.01"/></svg>
                    <span>Apple &amp; Google Wallet</span>
                </div>
                <div class="perk">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                    <span>حجز ومكافآت فورية</span>
                </div>
                <div class="perk">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                    <span>دخول مباشر لحسابك</span>
                </div>
            </div>

            @if (session('wallet_existing_phone'))
                <div class="notice" role="status">
                    {{ session('wallet_existing_phone') }}
                </div>
            @endif

            <form method="POST" action="{{ route('tenant.wallet.join.store') }}" novalidate>
                @csrf
                <div class="field">
                    <label for="wallet-name">اسم المستخدم</label>
                    <input id="wallet-name" name="name" type="text" value="{{ old('name') }}" placeholder="اكتب اسمك" required autocomplete="name">
                    @error('name')
                        <p class="error-text" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="field">
                    <label for="wallet-phone">رقم الهاتف</label>
                    <input id="wallet-phone" name="phone" type="tel" dir="ltr" value="{{ old('phone') }}" placeholder="01012345678" required autocomplete="tel">
                    @error('phone')
                        <p class="error-text" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="field">
                    <label for="wallet-pin">رمز الدخول السريع PIN (اختياري — 4 إلى 6 أرقام)</label>
                    <input id="wallet-pin" name="pin" type="password" inputmode="numeric" maxlength="6" dir="ltr" placeholder="••••">
                    @error('pin')
                        <p class="error-text" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <button class="btn" type="submit">تجهيز بطاقة الولاء الآن</button>
            </form>

            <div class="alt-links">
                <span>هل لديك حساب برقم الهاتف ورمز PIN؟</span>
                <a href="/customer/login">تسجيل الدخول</a>
            </div>
        </section>
    </main>
</body>
</html>
