<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>بطاقة الولاء الفورية | {{ $shopName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alexandria:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--accent:#97547b;--accent-dark:#783d60;--bg:#faf0f5;--surface:#fffcfd;--ink:#382a33;--muted:#6f5d68;--line:#eadce4;--danger:#b91c1c;--info-bg:#f3effb;--info:#5b21b6}
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;background:radial-gradient(circle at 85% 10%,rgba(151,84,123,.12),transparent 36%),var(--bg);color:var(--ink);font-family:"Alexandria",system-ui,sans-serif;line-height:1.7;display:flex;flex-direction:column}
        a{color:inherit;text-decoration:none}
        a:focus-visible,button:focus-visible,input:focus-visible{outline:3px solid var(--accent);outline-offset:3px}
        .wrap{width:min(520px,calc(100% - 32px));margin:auto;padding:28px 0 48px}
        .topbar{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:22px}
        .brand{display:inline-flex;align-items:center;gap:10px;font-weight:800;font-size:1.05rem}
        .brand-mark{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:var(--accent);color:#fff}
        .back-link{display:inline-flex;align-items:center;min-height:44px;padding:0 12px;font-size:.85rem;font-weight:700;color:var(--accent)}
        .card{background:var(--surface);border:1px solid var(--line);border-radius:24px;padding:clamp(22px,5vw,34px);box-shadow:0 22px 60px rgba(56,42,51,.09)}
        .eyebrow{display:inline-flex;align-items:center;gap:8px;padding:5px 12px;border-radius:999px;background:#f7e9f1;color:var(--accent);font-size:.74rem;font-weight:700;margin-bottom:14px}
        h1{margin:0 0 8px;font-size:clamp(1.5rem,4.5vw,2rem);line-height:1.3}
        .lead{margin:0 0 22px;color:var(--muted);font-size:.9rem}
        .perks{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:24px}
        .perk{padding:12px;border-radius:14px;background:#fdf8fa;border:1px solid var(--line);text-align:center}
        .perk svg{width:20px;height:20px;color:var(--accent);margin-bottom:4px}
        .perk span{display:block;font-size:.73rem;font-weight:700}
        .field{margin-bottom:16px}
        label{display:block;font-size:.84rem;font-weight:700;margin-bottom:6px}
        input{width:100%;min-height:48px;padding:10px 14px;border:1px solid var(--line);border-radius:12px;font:600 .94rem/1.4 "Alexandria",sans-serif;color:var(--ink);background:#fff}
        input:focus{border-color:var(--accent)}
        .error-text{margin:6px 0 0;color:var(--danger);font-size:.8rem;font-weight:600}
        .notice{padding:14px 16px;border-radius:14px;margin-bottom:18px;font-size:.84rem;font-weight:600;background:var(--info-bg);color:var(--info);border:1px solid #ddd6fe}
        .btn{width:100%;min-height:50px;border:0;border-radius:13px;background:var(--accent);color:#fff;font:700 .94rem/1 "Alexandria",sans-serif;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:8px;transition:.15s}
        .btn:hover{background:var(--accent-dark);transform:translateY(-1px)}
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
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2z"/></svg>
                </span>
                <span>{{ $shopName }}</span>
            </a>
            <a class="back-link" href="{{ route('tenant.landing') }}">العودة للصالون</a>
        </div>

        <section class="card" aria-labelledby="wallet-join-title">
            <span class="eyebrow">بدون كلمة مرور أو تسجيل مطوّل</span>
            <h1 id="wallet-join-title">بطاقة ولائك الخاصة في ثوانٍ</h1>
            <p class="lead">سجّلي اسمك ورقم هاتفك فقط لإضافة بطاقة الولاء إلى Apple Wallet أو Google Wallet وحجز مواعيدك ومتابعة نقاطك بسهولة.</p>

            <div class="perks">
                <div class="perk">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M16 12h.01"/></svg>
                    <span>Apple &amp; Google Wallet</span>
                </div>
                <div class="perk">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                    <span>حجز موعد سريع</span>
                </div>
                <div class="perk">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2z"/></svg>
                    <span>نقاط ومكافآت الزيارات</span>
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
                    <label for="wallet-name">الاسم</label>
                    <input id="wallet-name" name="name" type="text" value="{{ old('name') }}" placeholder="اكتبي اسمك" required autocomplete="name">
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

                <button class="btn" type="submit">تجهيز بطاقة الولاء الآن</button>
            </form>

            <div class="alt-links">
                <span>هل لديك حساب بالبريد الإلكتروني؟</span>
                <a href="/customer/login">تسجيل الدخول</a>
            </div>
        </section>
    </main>
</body>
</html>
