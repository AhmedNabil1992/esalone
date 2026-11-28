<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>بطاقة الولاء | {{ $shopName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alexandria:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--accent:#97547b;--accent-dark:#783d60;--bg:#faf0f5;--surface:#fffcfd;--ink:#382a33;--muted:#6f5d68;--line:#eadce4;--card:{{ $cardColor }};--danger:#b91c1c;--success:#065f46;--success-bg:#ecfdf5}
        *{box-sizing:border-box}
        body{margin:0;background:var(--bg);color:var(--ink);font-family:"Alexandria",system-ui,sans-serif;line-height:1.7}
        a{color:inherit;text-decoration:none}
        a:focus-visible,button:focus-visible,input:focus-visible{outline:3px solid var(--accent);outline-offset:3px}
        .wrap{width:min(960px,calc(100% - 32px));margin:0 auto;padding:24px 0 56px}
        .topbar{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:22px;flex-wrap:wrap}
        .brand{display:inline-flex;align-items:center;gap:10px;font-weight:800;font-size:1.05rem}
        .brand-mark{display:grid;place-items:center;width:38px;height:38px;border-radius:11px;background:var(--accent);color:#fff}
        .top-actions{display:flex;gap:10px;flex-wrap:wrap}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:46px;padding:0 18px;border-radius:12px;border:1px solid var(--line);background:#fff;color:var(--ink);font:700 .86rem/1 "Alexandria",sans-serif;cursor:pointer;transition:.15s}
        .btn:hover{transform:translateY(-1px)}
        .btn-primary{background:var(--accent);border-color:var(--accent);color:#fff}
        .btn-primary:hover{background:var(--accent-dark)}
        .btn-dark{background:#23162b;border-color:#23162b;color:#fff}
        .alert{padding:14px 18px;border-radius:14px;margin-bottom:18px;font-weight:700;font-size:.88rem}
        .alert-success{background:var(--success-bg);color:var(--success);border:1px solid #a7f3d0}
        .alert-danger{background:#fef2f2;color:var(--danger);border:1px solid #fecaca}
        .grid{display:grid;grid-template-columns:1.1fr .9fr;gap:20px;align-items:start}
        .pass-card{border-radius:24px;padding:24px;color:#fff;background:linear-gradient(145deg,var(--card),#211428);box-shadow:0 24px 55px rgba(53,33,66,.22)}
        .pass-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:22px}
        .pass-head small{display:block;opacity:.8;font-size:.75rem}
        .pass-head h1{margin:2px 0 0;font-size:1.3rem}
        .tier-pill{padding:6px 12px;border-radius:999px;background:rgba(255,255,255,.15);font-size:.76rem;font-weight:700;white-space:nowrap}
        .pass-metrics{display:grid;grid-template-columns:repeat(2,1fr);gap:12px;margin-bottom:18px}
        .metric{padding:14px;border-radius:16px;background:rgba(255,255,255,.09);border:1px solid rgba(255,255,255,.14)}
        .metric small{display:block;opacity:.8;font-size:.73rem}
        .metric strong{display:block;font-size:1.2rem;font-weight:800;margin-top:2px}
        .progress-box{padding:14px;border-radius:16px;background:rgba(255,255,255,.08);margin-bottom:18px}
        .progress-top{display:flex;justify-content:space-between;font-size:.78rem;margin-bottom:8px}
        .progress-bar{height:8px;border-radius:999px;background:rgba(255,255,255,.18);overflow:hidden}
        .progress-fill{height:100%;background:#f9a8d4;border-radius:999px}
        .wallet-cta-row{display:flex;flex-wrap:wrap;gap:10px}
        .panel{background:var(--surface);border:1px solid var(--line);border-radius:20px;padding:22px;margin-bottom:18px}
        .panel h2{margin:0 0 6px;font-size:1.05rem}
        .panel p.muted{margin:0 0 16px;color:var(--muted);font-size:.82rem}
        .field{margin-bottom:14px}
        label{display:block;font-size:.82rem;font-weight:700;margin-bottom:6px}
        input{width:100%;min-height:46px;padding:10px 13px;border:1px solid var(--line);border-radius:11px;font:600 .88rem/1.4 "Alexandria",sans-serif;color:var(--ink)}
        .error-text{margin:5px 0 0;color:var(--danger);font-size:.78rem;font-weight:600}
        .res-list{display:grid;gap:10px}
        .res-item{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 14px;border:1px solid var(--line);border-radius:14px;background:#fdf9fb}
        .res-item strong{display:block;font-size:.9rem}
        .res-item small{color:var(--muted);font-size:.76rem}
        @media(max-width:860px){.grid{grid-template-columns:1fr}}
        @media(max-width:480px){.pass-metrics{grid-template-columns:1fr}}
        @media(prefers-reduced-motion:reduce){*,*::before,*::after{transition-duration:.01ms!important}}
    </style>
</head>
<body>
    <main class="wrap">
        <header class="topbar">
            <a class="brand" href="{{ route('tenant.landing') }}">
                <span class="brand-mark" aria-hidden="true">
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2z"/></svg>
                </span>
                <span>{{ $shopName }}</span>
            </a>
            <div class="top-actions">
                <a class="btn btn-primary" href="{{ route('tenant.wallet.book', ['token' => $token]) }}">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                    احجز موعدك الآن
                </a>
                <a class="btn" href="{{ route('tenant.menu') }}">المنتجات والخدمات</a>
            </div>
        </header>

        @if (session('wallet_success'))
            <div class="alert alert-success" role="status">{{ session('wallet_success') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="grid">
            <div>
                <section class="pass-card" aria-label="بطاقة الولاء الرقمية">
                    <div class="pass-head">
                        <div>
                            <small>بطاقة الولاء — {{ $shopName }}</small>
                            <h1>{{ $summary['name'] }}</h1>
                            <small dir="ltr">{{ $customer->phone }}</small>
                        </div>
                        <span class="tier-pill">{{ $summary['tier'] }}</span>
                    </div>

                    <div class="pass-metrics">
                        <div class="metric">
                            <small>{{ $summary['wallet_balance_label'] }}</small>
                            <strong>{{ $summary['wallet_balance_value'] }}</strong>
                        </div>
                        <div class="metric">
                            <small>نقاط الولاء</small>
                            <strong>{{ number_format((float) $summary['points'], 0) }} نقطة</strong>
                        </div>
                        <div class="metric">
                            <small>زيارات الصالون</small>
                            <strong>{{ $summary['salon_visits'] }} زيارة</strong>
                        </div>
                        <div class="metric">
                            <small>المواعيد القادمة</small>
                            <strong>{{ $summary['upcoming_appointments'] }}</strong>
                        </div>
                    </div>

                    @if ($visitTarget > 0)
                        @php
                            $completed = $summary['salon_visits'] % $visitTarget;
                            $percent = min(100, (int) round($completed * 100 / $visitTarget));
                        @endphp
                        <div class="progress-box">
                            <div class="progress-top">
                                <span>تقدّم مكافأة الزيارات</span>
                                <strong>{{ $completed }} / {{ $visitTarget }}</strong>
                            </div>
                            <div class="progress-bar"><div class="progress-fill" style="width: {{ $percent }}%"></div></div>
                        </div>
                    @endif

                    @if ($walletProviders !== [])
                        <div class="wallet-cta-row">
                            @foreach ($walletProviders as $provider => $wallet)
                                @php
                                    $issued = $alertPreferences->has($provider);
                                    $ctaLabel = $issued ? 'فتح في '.$wallet['name'] : 'أضف إلى '.$wallet['name'];
                                @endphp
                                <a class="btn btn-dark" href="{{ $wallet['route'] }}">{{ $ctaLabel }}</a>
                                @if ($issued)
                                    @php $enabled = (bool) $alertPreferences->get($provider); @endphp
                                    <form method="POST" action="{{ route('tenant.wallet.alerts', ['token' => $token]) }}">
                                        @csrf
                                        <input type="hidden" name="provider" value="{{ $provider }}">
                                        <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
                                        <button type="submit" class="btn">{{ $enabled ? 'إيقاف تنبيهات '.$wallet['name'] : 'تفعيل تنبيهات '.$wallet['name'] }}</button>
                                    </form>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </section>

                <section class="panel" style="margin-top:20px" aria-labelledby="upcoming-appointments-heading">
                    <h2 id="upcoming-appointments-heading">مواعيدك القادمة</h2>
                    <p class="muted">المواعيد المسجلة على بطاقتك تظهر هنا مباشرة.</p>
                    @if ($upcomingAppointments->isEmpty())
                        <p class="muted">لا توجد مواعيد قادمة حاليًا. اضغطي على «احجز موعدك الآن» لاختيار الوقت المناسب.</p>
                    @else
                        <div class="res-list">
                            @foreach ($upcomingAppointments as $appointment)
                                <div class="res-item">
                                    <div>
                                        <strong>{{ $appointment->items->pluck('service_name')->implode('، ') ?: 'موعد صالون' }}</strong>
                                        <small>{{ $appointment->branch?->name }} · {{ $appointment->staffMember?->name }} · {{ $appointment->start_at?->copy()->timezone($timeZone)->format('Y-m-d h:i A') }}</small>
                                    </div>
                                    <span class="tier-pill" style="background:#f7e9f1;color:var(--accent)">{{ $appointment->duration_minutes }} د</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>
            </div>

            <div>
                <section class="panel" aria-labelledby="profile-heading">
                    <h2 id="profile-heading">تعديل بياناتي</h2>
                    <p class="muted">حدّثي اسمك أو أضيفي بريدًا إلكترونيًا اختياريًا. يتحدث كارت المحفظة تلقائيًا.</p>
                    <form method="POST" action="{{ route('tenant.wallet.profile', ['token' => $token]) }}" novalidate>
                        @csrf
                        <div class="field">
                            <label for="profile-name">الاسم</label>
                            <input id="profile-name" name="name" type="text" value="{{ old('name', $customer->name) }}" required>
                            @error('name')
                                <p class="error-text">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="field">
                            <label for="profile-phone">رقم الهاتف</label>
                            <input id="profile-phone" type="tel" dir="ltr" value="{{ $customer->phone }}" disabled>
                        </div>

                        <div class="field">
                            <label for="profile-email">البريد الإلكتروني (اختياري)</label>
                            <input id="profile-email" name="email" type="email" dir="ltr" value="{{ old('email', $customer->email) }}" placeholder="name@example.com">
                            @error('email')
                                <p class="error-text">{{ $message }}</p>
                            @enderror
                        </div>

                        <button class="btn btn-primary" style="width:100%" type="submit">حفظ البيانات</button>
                    </form>
                </section>

                @if ((float) $summary['points'] >= $pointsRate)
                    <section class="panel" aria-labelledby="points-heading">
                        <h2 id="points-heading">استبدال نقاط الولاء</h2>
                        <p class="muted">كل {{ $pointsRate }} نقاط = 1 ج.م تضاف إلى رصيدك المتاح.</p>
                        <form method="POST" action="{{ route('tenant.wallet.convert-points', ['token' => $token]) }}">
                            @csrf
                            <div class="field">
                                <label for="convert-points-input">عدد النقاط</label>
                                <input id="convert-points-input" name="points" type="number" min="{{ $pointsRate }}" max="{{ floor((float) $summary['points']) }}" step="1" value="{{ floor((float) $summary['points']) }}">
                            </div>
                            <button class="btn btn-primary" style="width:100%" type="submit">تحويل النقاط إلى رصيد</button>
                        </form>
                    </section>
                @endif
            </div>
        </div>
    </main>
</body>
</html>
