@php
    $design = $design ?? \App\Services\Tenant\GoogleWalletDesign::resolveConfig();
    $currency = $currencySymbol ?? \App\Support\Tenant\TenantLocale::currencySymbol();
    $cardSurfaceCss = match ($design['card_surface']) {
        'metallic' => "background: linear-gradient(135deg, {$design['card_bg']} 0%, {$design['card_bg_2']} 48%, {$design['card_bg']} 100%); box-shadow: inset 0 1px 0 rgba(255,255,255,.28), 0 28px 60px rgba(0,0,0,.28);",
        'glass' => "background: linear-gradient(155deg, {$design['card_bg']}EE, {$design['card_bg_2']}DD); border: 1px solid rgba(255,255,255,.24); backdrop-filter: blur(20px); box-shadow: 0 26px 56px rgba(0,0,0,.24);",
        'minimal' => "background: {$design['card_bg']}; border: 1px solid rgba(255,255,255,.14); box-shadow: 0 18px 42px rgba(0,0,0,.18);",
        default => "background: radial-gradient(circle at 12% 14%, {$design['card_accent']}3A, transparent 42%), radial-gradient(circle at 88% 88%, {$design['card_accent']}22, transparent 46%), linear-gradient(145deg, {$design['card_bg']}, {$design['card_bg_2']}); box-shadow: 0 28px 60px rgba(0,0,0,.28);",
    };
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $design['program_title'] }} | {{ $shopName }}</title>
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
            --card-bg-2: {{ $design['card_bg_2'] }};
            --card-accent: {{ $design['card_accent'] }};
            --card-ink: {{ $design['card_ink'] }};
            --danger: #dc2626;
            --success: #059669;
        }
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;background:var(--bg);color:var(--ink);font-family:"Alexandria",system-ui,sans-serif;line-height:1.65;-webkit-font-smoothing:antialiased}
        a{color:inherit;text-decoration:none}
        a:focus-visible,button:focus-visible,input:focus-visible{outline:3px solid var(--accent);outline-offset:3px}
        .wrap{width:min(1060px,calc(100% - 28px));margin:0 auto;padding:20px 0 60px}
        .topbar{position:sticky;top:12px;z-index:20;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:12px 16px;margin-bottom:24px;border-radius:18px;background:var(--surface);border:1px solid var(--line);box-shadow:0 12px 32px rgba(0,0,0,.06);backdrop-filter:blur(12px)}
        .brand{display:inline-flex;align-items:center;gap:11px;font-weight:800;font-size:1.02rem}
        .brand-mark{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:var(--card-bg);color:var(--card-accent);overflow:hidden;font-weight:800}
        .brand-mark img{width:100%;height:100%;object-fit:cover}
        .top-actions{display:flex;gap:8px;flex-wrap:wrap}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:0 16px;border-radius:12px;border:1px solid var(--line);background:var(--surface-alt);color:var(--ink);font:700 .83rem/1 "Alexandria",sans-serif;cursor:pointer;transition:transform .16s ease,opacity .16s ease}
        .btn:hover{transform:translateY(-1px)}
        .btn-primary{background:var(--accent);border-color:var(--accent);color:#fff}
        .btn-card{background:var(--card-bg);border-color:var(--card-bg);color:var(--card-ink)}
        .btn-glass{background:rgba(255,255,255,.14);border-color:rgba(255,255,255,.22);color:var(--card-ink);backdrop-filter:blur(8px)}
        .btn-glass:hover{background:rgba(255,255,255,.22)}
        .alert{padding:14px 18px;border-radius:14px;margin-bottom:18px;font-weight:700;font-size:.86rem}
        .alert-success{background:rgba(16,185,129,.12);color:var(--success);border:1px solid rgba(16,185,129,.35)}
        .alert-danger{background:rgba(220,38,38,.12);color:var(--danger);border:1px solid rgba(220,38,38,.35)}
        .layout{display:grid;grid-template-columns:1.12fr .88fr;gap:22px;align-items:start}
        .pass-card{position:relative;overflow:hidden;border-radius:26px;padding:26px;color:var(--card-ink);{{ $cardSurfaceCss }}}
        .pass-head{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;margin-bottom:22px}
        .pass-brand{display:flex;align-items:center;gap:12px}
        .pass-logo{width:46px;height:46px;border-radius:14px;display:grid;place-items:center;background:rgba(255,255,255,.14);color:var(--card-accent);font-weight:800;font-size:1.1rem;overflow:hidden;border:1px solid rgba(255,255,255,.22)}
        .pass-logo img{width:100%;height:100%;object-fit:cover}
        .pass-subtitle{display:block;font-size:.73rem;opacity:.8}
        .pass-program{margin:2px 0 0;font-size:1.05rem;font-weight:800}
        .tier-pill{display:inline-flex;align-items:center;gap:6px;padding:7px 13px;border-radius:999px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.22);color:var(--card-accent);font-size:.75rem;font-weight:800;white-space:nowrap}
        .member-bar{display:flex;justify-content:space-between;align-items:flex-end;gap:12px;margin-bottom:18px;padding-bottom:16px;border-bottom:1px solid rgba(255,255,255,.14)}
        .member-bar h1{margin:0;font-size:clamp(1.25rem,3vw,1.55rem);line-height:1.25}
        .member-phone{font-size:.82rem;opacity:.82;font-weight:600}
        .metrics{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-bottom:18px}
        .metric{padding:13px 15px;border-radius:16px;background:rgba(255,255,255,.09);border:1px solid rgba(255,255,255,.14)}
        .metric small{display:block;opacity:.78;font-size:.72rem}
        .metric strong{display:block;font-size:1.15rem;font-weight:800;margin-top:3px}
        .stamp-box{padding:16px;border-radius:18px;background:rgba(0,0,0,.20);border:1px solid rgba(255,255,255,.12);margin-bottom:18px}
        .stamp-head{display:flex;justify-content:space-between;align-items:center;font-size:.78rem;margin-bottom:12px}
        .stamp-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(40px,1fr));gap:8px;margin-bottom:12px}
        .stamp-slot{height:44px;border-radius:12px;display:grid;place-items:center;border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.06);color:rgba(255,255,255,.45)}
        .stamp-slot.filled{background:var(--card-accent);border-color:var(--card-accent);color:var(--card-bg);box-shadow:0 6px 18px rgba(0,0,0,.25)}
        .progress-bar{height:8px;border-radius:999px;background:rgba(255,255,255,.16);overflow:hidden}
        .progress-fill{height:100%;background:var(--card-accent);border-radius:999px}
        .qr-strip{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:14px;border-radius:18px;background:#fff;color:#111827;margin-bottom:18px}
        .qr-strip small{display:block;color:#6b7280;font-size:.72rem}
        .qr-strip strong{display:block;font-size:.95rem;margin-top:2px}
        .qr-box{width:104px;height:104px;flex-shrink:0;display:grid;place-items:center;border-radius:12px;background:#fff;border:1px solid #e5e7eb;padding:4px}
        .qr-box svg{width:100%;height:100%}
        .wallet-cta-row{display:flex;flex-wrap:wrap;gap:10px}
        .panel{background:var(--surface);border:1px solid var(--line);border-radius:22px;padding:22px;margin-bottom:18px}
        .panel h2{margin:0 0 6px;font-size:1.03rem}
        .panel p.muted{margin:0 0 16px;color:var(--muted);font-size:.82rem}
        .field{margin-bottom:14px}
        label{display:block;font-size:.82rem;font-weight:700;margin-bottom:6px}
        input{width:100%;min-height:46px;padding:10px 13px;border:1px solid var(--line);border-radius:12px;font:600 .88rem/1.4 "Alexandria",sans-serif;color:var(--ink);background:var(--surface-alt)}
        input:disabled{opacity:.68}
        .error-text{margin:5px 0 0;color:var(--danger);font-size:.78rem;font-weight:600}
        .res-list{display:grid;gap:10px}
        .res-item{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:13px 14px;border:1px solid var(--line);border-radius:14px;background:var(--surface-alt)}
        .res-item strong{display:block;font-size:.88rem}
        .res-item small{color:var(--muted);font-size:.75rem}
        .duration-pill{padding:5px 11px;border-radius:999px;background:var(--card-bg);color:var(--card-accent);font-size:.74rem;font-weight:700;white-space:nowrap}
        .terms-box{font-size:.79rem;color:var(--muted);display:grid;gap:6px}
        @media(max-width:880px){.layout{grid-template-columns:1fr}}
        @media(max-width:480px){.metrics{grid-template-columns:1fr}.qr-strip{flex-direction:column;text-align:center}}
        @media(prefers-reduced-motion:reduce){*,*::before,*::after{transition-duration:.01ms!important}}
    </style>
</head>
<body>
    <main class="wrap">
        <header class="topbar">
            <a class="brand" href="{{ route('tenant.landing') }}">
                <span class="brand-mark" aria-hidden="true">
                    @if ($design['logo_url'])
                        <img src="{{ $design['logo_url'] }}" alt="">
                    @else
                        {{ mb_substr($design['program_title'], 0, 1) }}
                    @endif
                </span>
                <span>{{ $design['program_title'] }}</span>
            </a>
            <div class="top-actions">
                @if ($design['show_auto_login_link'])
                    <a class="btn btn-card" href="{{ $autoLoginUrl }}">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                        الدخول لحسابي على الموقع
                    </a>
                @endif
                @if ($design['show_quick_book_link'])
                    <a class="btn btn-primary" href="{{ route('tenant.wallet.book', ['token' => $token]) }}">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                        احجز موعدك الآن
                    </a>
                @endif
                @if ($design['show_menu_link'])
                    <a class="btn" href="{{ route('tenant.menu') }}">الخدمات والباكدجات</a>
                @endif
                @if ($design['custom_link_url'])
                    <a class="btn" href="{{ $design['custom_link_url'] }}" target="_blank" rel="noopener">{{ $design['custom_link_label'] }}</a>
                @endif
            </div>
        </header>

        @if (session('wallet_success'))
            <div class="alert alert-success" role="status">{{ session('wallet_success') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="layout">
            <div>
                <section class="pass-card" aria-label="بطاقة الولاء الرقمية">
                    <div class="pass-head">
                        <div class="pass-brand">
                            <span class="pass-logo" aria-hidden="true">
                                @if ($design['logo_url'])
                                    <img src="{{ $design['logo_url'] }}" alt="">
                                @else
                                    {{ mb_substr($design['program_title'], 0, 1) }}
                                @endif
                            </span>
                            <div>
                                <span class="pass-subtitle">{{ $design['card_subtitle'] }}</span>
                                <p class="pass-program">{{ $design['program_title'] }}</p>
                            </div>
                        </div>
                        @if ($design['show_tier'])
                            <span class="tier-pill">{{ $summary['tier'] }}</span>
                        @endif
                    </div>

                    <div class="member-bar">
                        <div>
                            <h1>{{ $summary['name'] }}</h1>
                            <span class="member-phone" dir="ltr">{{ $customer->phone }}</span>
                        </div>
                        <span style="font-size:.73rem;opacity:.76;font-family:monospace">#{{ str_pad((string) $customer->id, 5, '0', STR_PAD_LEFT) }}</span>
                    </div>

                    <div class="metrics">
                        @if ($design['show_balance'])
                            <div class="metric">
                                <small>{{ $summary['wallet_balance_label'] }}</small>
                                <strong>{{ $summary['wallet_balance_value'] }}</strong>
                            </div>
                        @endif
                        @if ($design['show_points'])
                            <div class="metric">
                                <small>نقاط الولاء</small>
                                <strong>{{ number_format((float) $summary['points'], 0) }} نقطة</strong>
                            </div>
                        @endif
                        @if ($design['show_visits'])
                            <div class="metric">
                                <small>الزيارات</small>
                                <strong>{{ $summary['salon_visits'] }} زيارة</strong>
                            </div>
                        @endif
                        @if ($design['show_upcoming'])
                            <div class="metric">
                                <small>المواعيد القادمة</small>
                                <strong>{{ $summary['upcoming_appointments'] }}</strong>
                            </div>
                        @endif
                    </div>

                    @if ($visitTarget > 0)
                        @php
                            $completed = $summary['salon_visits'] % $visitTarget;
                            $percent = min(100, (int) round($completed * 100 / $visitTarget));
                            $slotTotal = min(12, $visitTarget);
                            $filledSlots = (int) floor($completed * $slotTotal / $visitTarget);
                        @endphp
                        <div class="stamp-box">
                            <div class="stamp-head">
                                <span>تقدّم مكافأة الزيارات</span>
                                <strong>{{ $completed }} / {{ $visitTarget }}</strong>
                            </div>
                            <div class="stamp-grid" aria-hidden="true">
                                @for ($s = 0; $s < $slotTotal; $s++)
                                    <div @class(['stamp-slot', 'filled' => $s < $filledSlots])>
                                        @if ($design['stamp_style'] === 'crown')
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M3 18h18v2H3v-2zm0-2l2-9 4.5 4L12 5l2.5 6L19 7l2 9H3z"/></svg>
                                        @elseif ($design['stamp_style'] === 'diamond')
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M6 3h12l4 6-10 12L2 9l4-6z"/></svg>
                                        @elseif ($design['stamp_style'] === 'hexagon')
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l8.66 5v10L12 22l-8.66-5V7L12 2z"/></svg>
                                        @elseif ($design['stamp_style'] === 'rings')
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                                        @else
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l2.4 7.6L22 12l-7.6 2.4L12 22l-2.4-7.6L2 12l7.6-2.4z"/></svg>
                                        @endif
                                    </div>
                                @endfor
                            </div>
                            <div class="progress-bar"><div class="progress-fill" style="width: {{ $percent }}%"></div></div>
                        </div>
                    @endif

                    @if ($design['show_qr'] && ! empty($qrSvg))
                        <div class="qr-strip">
                            <div>
                                <small>امسح الرمز عند الكاشير</small>
                                <strong>بطاقة عضوية {{ $summary['name'] }}</strong>
                                <small dir="ltr">{{ $customer->phone }}</small>
                            </div>
                            <div class="qr-box" aria-label="رمز الاستجابة السريع للعضوية">
                                {!! $qrSvg !!}
                            </div>
                        </div>
                    @endif

                    @if ($walletProviders !== [])
                        <div class="wallet-cta-row">
                            @foreach ($walletProviders as $provider => $wallet)
                                @php
                                    $issued = $alertPreferences->has($provider);
                                    $ctaLabel = $issued ? 'فتح في '.$wallet['name'] : 'أضف إلى '.$wallet['name'];
                                @endphp
                                <a class="btn btn-glass" href="{{ $wallet['route'] }}">{{ $ctaLabel }}</a>
                                @if ($issued)
                                    @php $enabled = (bool) $alertPreferences->get($provider); @endphp
                                    <form method="POST" action="{{ route('tenant.wallet.alerts', ['token' => $token]) }}">
                                        @csrf
                                        <input type="hidden" name="provider" value="{{ $provider }}">
                                        <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
                                        <button type="submit" class="btn btn-glass">{{ $enabled ? 'إيقاف تنبيهات '.$wallet['name'] : 'تفعيل تنبيهات '.$wallet['name'] }}</button>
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
                        <p class="muted">لا توجد مواعيد قادمة حاليًا. اضغط على «احجز موعدك الآن» لاختيار الوقت المناسب.</p>
                    @else
                        <div class="res-list">
                            @foreach ($upcomingAppointments as $appointment)
                                <div class="res-item">
                                    <div>
                                        <strong>{{ $appointment->items->pluck('service_name')->implode('، ') ?: 'موعد خدمة' }}</strong>
                                        <small>{{ $appointment->branch?->name }} · {{ $appointment->staffMember?->name ?? 'يُحدّد عند الحضور' }} · {{ $appointment->start_at?->copy()->timezone($timeZone)->format('Y-m-d h:i A') }}</small>
                                    </div>
                                    <span class="duration-pill">{{ $appointment->duration_minutes }} د</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>
            </div>

            <div>
                <section class="panel" aria-labelledby="profile-heading">
                    <h2 id="profile-heading">تعديل بياناتي</h2>
                    <p class="muted">حدّث اسمك أو رمز الدخول السريع (PIN) أو أضف بريدًا إلكترونيًا اختياريًا. يتحدث كارت المحفظة تلقائيًا.</p>
                    <form method="POST" action="{{ route('tenant.wallet.profile', ['token' => $token]) }}" novalidate>
                        @csrf
                        <div class="field">
                            <label for="profile-name">اسم المستخدم</label>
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
                            <label for="profile-pin">رمز الدخول السريع PIN (اختياري — 4 إلى 6 أرقام)</label>
                            <input id="profile-pin" name="pin" type="password" inputmode="numeric" maxlength="6" dir="ltr" placeholder="••••">
                            @error('pin')
                                <p class="error-text">{{ $message }}</p>
                            @enderror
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
                        <p class="muted">كل {{ $pointsRate }} نقاط = 1 {{ $currency }} تضاف إلى رصيدك المتاح.</p>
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

                @if ($design['support_phone'] !== '' || $design['card_terms'] !== '')
                    <section class="panel" aria-label="معلومات الدعم والشروط">
                        <h2>معلومات البطاقة والدعم</h2>
                        <div class="terms-box">
                            @if ($design['support_phone'] !== '')
                                <span>خدمة العملاء: <strong dir="ltr">{{ $design['support_phone'] }}</strong></span>
                            @endif
                            @if ($design['card_terms'] !== '')
                                <span>{{ $design['card_terms'] }}</span>
                            @endif
                        </div>
                    </section>
                @endif

                @if (($agentSettings['enabled'] ?? false) === true)
                    @php
                        $aiAllowed = ($customer->allow_ai_agent_booking ?? true) !== false;
                        $agentTokensList = $agentTokens ?? collect();
                        $links = $agentLinks ?? \App\Services\Tenant\AgentBooking\AgentConnectLinks::forCustomer($customer, $token);
                        $claudeHref = $links['wallet_connect_routes']['claude'] ?? $links['claude_url'];
                        $chatgptHref = $links['wallet_connect_routes']['chatgpt'] ?? $links['chatgpt_url'];
                        $geminiHref = $links['wallet_connect_routes']['gemini'] ?? $links['gemini_url'];
                        $aiStudioHref = $links['wallet_connect_routes']['ai_studio'] ?? $links['ai_studio_url'];
                    @endphp
                    <section class="panel" aria-labelledby="ai-agent-heading">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:8px">
                            <h2 id="ai-agent-heading" style="margin:0">احجز بمساعدك الذكي (AI)</h2>
                            <span style="padding:4px 10px;border-radius:999px;font-size:.72rem;font-weight:800;background:{{ $aiAllowed ? 'rgba(16,185,129,.14)' : 'rgba(220,38,38,.12)' }};color:{{ $aiAllowed ? '#059669' : '#dc2626' }}">
                                {{ $aiAllowed ? 'مفعّل' : 'متوقف' }}
                            </span>
                        </div>
                        <p class="muted">اختر المساعد الذكي المفضل لديك لربطه بضغطة واحدة والبدء في حجز المواعيد بدون حفظ أكواد أو روابط.</p>

                        @if (session('new_ai_agent_token'))
                            <div class="alert alert-success" style="word-break:break-all;font-size:.78rem">
                                انسخ مفتاح الربط الآن (يظهر مرة واحدة فقط):<br>
                                <code dir="ltr" style="font-weight:800">{{ session('new_ai_agent_token') }}</code>
                            </div>
                        @endif

                        <div id="wallet-ai-toast" class="alert alert-success" style="display:none;font-size:.78rem" role="status" aria-live="polite"></div>

                        @if ($aiAllowed)
                            <div style="display:grid;gap:9px;margin-bottom:14px">
                                <a class="btn btn-primary" href="{{ $claudeHref }}" target="_blank" rel="noopener" style="justify-content:space-between">
                                    <span>ربط مباشر مع Claude</span>
                                    <small style="font-size:.7rem;opacity:.92">تلقائي بضغطة واحدة</small>
                                </a>
                                <a class="btn btn-card" href="{{ $chatgptHref }}" target="_blank" rel="noopener" style="justify-content:space-between">
                                    <span>احجز عبر ChatGPT</span>
                                    <small style="font-size:.7rem;opacity:.85">{{ $links['chatgpt_custom_url'] ? 'مساعد الصالون الرسمي' : 'شات جاهز فوراً' }}</small>
                                </a>
                                <a class="btn" href="{{ $geminiHref }}" target="_blank" rel="noopener" data-copy-prompt="{{ $links['safe_prompt'] }}" data-toast="✓ تم نسخ أمر الحجز تلقائياً — الصقه في Gemini واضغط إرسال" style="justify-content:space-between">
                                    <span>افتح Google Gemini</span>
                                    <small style="font-size:.7rem;color:var(--muted)">نسخ تلقائي للأمر</small>
                                </a>
                            </div>

                            <details @if (session('new_ai_agent_token') || $agentTokensList->isNotEmpty()) open @endif style="margin-bottom:14px;padding:12px;border-radius:14px;background:var(--surface-alt);border:1px solid var(--line)">
                                <summary style="cursor:pointer;font-weight:700;font-size:.82rem">خيارات متقدمة وإدارة الأجهزة المرتبطة</summary>
                                <div style="margin-top:12px;display:grid;gap:10px">
                                    <div style="display:flex;flex-wrap:wrap;gap:8px">
                                        <a class="btn" style="min-height:36px;padding:0 11px;font-size:.75rem" href="{{ $aiStudioHref }}" target="_blank" rel="noopener">Google AI Studio</a>
                                        <a class="btn" style="min-height:36px;padding:0 11px;font-size:.75rem" href="{{ $links['cursor_url'] }}">إضافة إلى Cursor</a>
                                        <a class="btn" style="min-height:36px;padding:0 11px;font-size:.75rem" href="{{ $links['vscode_url'] }}">إضافة إلى VS Code</a>
                                        <button type="button" class="btn" style="min-height:36px;padding:0 11px;font-size:.75rem" data-copy-text="{{ $links['mcp_url'] }}" data-toast="✓ تم نسخ رابط MCP">نسخ رابط MCP</button>
                                        <button type="button" class="btn" style="min-height:36px;padding:0 11px;font-size:.75rem" data-copy-text="{{ $links['safe_prompt'] }}" data-toast="✓ تم نسخ رسالة الحجز">نسخ رسالة الحجز</button>
                                    </div>

                                    <div style="font-size:.74rem;color:var(--muted)">
                                        رابط MCP: <code dir="ltr" style="word-break:break-all;font-weight:700;color:var(--ink)">{{ $links['mcp_url'] }}</code>
                                    </div>

                                    <form method="POST" action="{{ route('tenant.wallet.ai-agent.tokens.create', ['token' => $token]) }}" style="display:flex;gap:8px">
                                        @csrf
                                        <input name="name" type="text" placeholder="اسم المساعد (مثلاً: ChatGPT)" required style="min-height:40px">
                                        <button type="submit" class="btn btn-primary" style="white-space:nowrap;min-height:40px">إنشاء مفتاح</button>
                                    </form>

                                    @if ($agentTokensList->isNotEmpty())
                                        <div class="res-list">
                                            @foreach ($agentTokensList as $agentToken)
                                                <div class="res-item">
                                                    <div>
                                                        <strong>{{ $agentToken->name }}</strong>
                                                        <small>{{ $agentToken->auth_method }} · {{ $agentToken->last_used_at ? 'آخر استخدام: '.$agentToken->last_used_at->diffForHumans() : 'لم يُستخدم بعد' }}</small>
                                                    </div>
                                                    <form method="POST" action="{{ route('tenant.wallet.ai-agent.tokens.revoke', ['token' => $token, 'tokenId' => $agentToken->id]) }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn" style="min-height:36px;padding:0 10px;color:var(--danger)">إلغاء</button>
                                                    </form>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </details>
                        @endif

                        <form method="POST" action="{{ route('tenant.wallet.ai-agent.toggle', ['token' => $token]) }}">
                            @csrf
                            <input type="hidden" name="enabled" value="{{ $aiAllowed ? 0 : 1 }}">
                            <button type="submit" class="btn" style="width:100%">
                                {{ $aiAllowed ? 'إيقاف السماح للمساعد الذكي بالحجز' : 'تفعيل السماح للمساعد الذكي بالحجز' }}
                            </button>
                        </form>
                    </section>
                @endif
            </div>
        </div>
    </main>

    <script>
        (function () {
            const toast = document.getElementById('wallet-ai-toast');
            function notify(message) {
                if (!toast) return;
                toast.textContent = message;
                toast.style.display = 'block';
            }
            function copyText(text) {
                if (!text) return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).catch(function () {});
                }
            }
            document.querySelectorAll('[data-copy-prompt], [data-copy-text]').forEach(function (el) {
                el.addEventListener('click', function () {
                    const text = el.getAttribute('data-copy-prompt') || el.getAttribute('data-copy-text');
                    copyText(text);
                    notify(el.getAttribute('data-toast') || 'تم النسخ');
                });
            });
        })();
    </script>
</body>
</html>
