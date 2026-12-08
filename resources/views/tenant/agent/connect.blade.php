@php
    $claudeHref = $links['wallet_connect_routes']['claude'] ?? $links['claude_url'];
    $chatgptHref = $links['wallet_connect_routes']['chatgpt'] ?? $links['chatgpt_url'];
    $geminiHref = $links['wallet_connect_routes']['gemini'] ?? $links['gemini_url'];
    $aiStudioHref = $links['wallet_connect_routes']['ai_studio'] ?? $links['ai_studio_url'];
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>احجز بمساعدك الذكي | {{ $links['shop_name'] }}</title>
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
            --success: #059669;
        }
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;background:var(--bg);color:var(--ink);font-family:"Alexandria",system-ui,sans-serif;line-height:1.65;-webkit-font-smoothing:antialiased}
        a{color:inherit;text-decoration:none}
        .wrap{width:min(920px,calc(100% - 28px));margin:0 auto;padding:24px 0 60px}
        .topbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:14px 18px;border-radius:18px;background:var(--surface);border:1px solid var(--line);margin-bottom:24px}
        .brand{font-weight:800;font-size:1.04rem;display:inline-flex;align-items:center;gap:10px}
        .brand-mark{width:38px;height:38px;border-radius:11px;display:grid;place-items:center;background:var(--card-bg);color:var(--card-accent);font-weight:800;overflow:hidden}
        .brand-mark img{width:100%;height:100%;object-fit:cover}
        .hero{border-radius:24px;padding:28px;background:var(--surface);border:1px solid var(--line);margin-bottom:20px}
        .hero h1{margin:0 0 8px;font-size:clamp(1.35rem,3vw,1.9rem);line-height:1.3}
        .hero p{margin:0;color:var(--muted);font-size:.9rem}
        .cards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:20px 0}
        .ai-card{display:flex;flex-direction:column;gap:12px;padding:20px;border-radius:20px;background:var(--surface);border:1px solid var(--line)}
        .badge{display:inline-flex;align-self:flex-start;padding:4px 10px;border-radius:999px;font-size:.7rem;font-weight:800;background:rgba(16,185,129,.12);color:var(--success)}
        .badge-info{background:rgba(59,130,246,.12);color:#2563eb}
        .ai-card h2{margin:0;font-size:1.08rem}
        .ai-card p{margin:0;color:var(--muted);font-size:.8rem;flex:1}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:46px;padding:0 16px;border-radius:12px;border:1px solid var(--line);background:var(--surface-alt);color:var(--ink);font:700 .84rem/1 "Alexandria",sans-serif;cursor:pointer}
        .btn-primary{background:var(--accent);border-color:var(--accent);color:#fff}
        .steps{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-bottom:20px}
        .step{padding:16px;border-radius:16px;background:var(--surface);border:1px solid var(--line);font-size:.82rem}
        .step strong{display:block;margin-bottom:4px;font-size:.88rem}
        .panel{padding:20px;border-radius:20px;background:var(--surface);border:1px solid var(--line);margin-bottom:18px}
        .dev-grid{display:flex;flex-wrap:wrap;gap:10px;margin-top:14px}
        .toast{display:none;padding:12px 16px;border-radius:14px;background:rgba(16,185,129,.14);border:1px solid rgba(16,185,129,.35);color:var(--success);font-size:.82rem;font-weight:700;margin-bottom:16px}
        .toast.show{display:block}
        .qr-row{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
        .qr-box{width:108px;height:108px;padding:6px;border-radius:14px;background:#fff;border:1px solid var(--line);display:grid;place-items:center}
        .qr-box svg{width:100%;height:100%}
        @media(max-width:780px){.cards,.steps{grid-template-columns:1fr}}
    </style>
</head>
<body>
    <main class="wrap">
        <header class="topbar">
            <a class="brand" href="{{ route('tenant.landing') }}">
                <span class="brand-mark">
                    @if ($design['logo_url'])
                        <img src="{{ $design['logo_url'] }}" alt="">
                    @else
                        {{ mb_substr($links['shop_name'], 0, 1) }}
                    @endif
                </span>
                <span>{{ $links['shop_name'] }}</span>
            </a>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                @if ($walletToken)
                    <a class="btn btn-primary" href="{{ route('tenant.wallet.hub', ['token' => $walletToken], false) }}">بطاقتي الذكية</a>
                @else
                    <a class="btn btn-primary" href="{{ route('tenant.wallet.join', absolute: false) }}">احصل على بطاقة الولاء</a>
                @endif
                <a class="btn" href="{{ route('tenant.bookings.create', absolute: false) }}">حجز مباشر من الموقع</a>
            </div>
        </header>

        <section class="hero">
            <h1>احجز موعدك بمساعدك الذكي المفضل في ثوانٍ</h1>
            <p>اختر التطبيق الذي تستخدمه يومياً، ولن تحتاج لحفظ أي روابط أو إعدادات معقدة — التأكيد يتم عبر الواتساب أو بضغطة موافقة واحدة.</p>
        </section>

        <div id="ai-connect-toast" class="toast" role="status" aria-live="polite"></div>

        <section class="cards" aria-label="اختيار المساعد الذكي">
            <article class="ai-card">
                <span class="badge">ربط تلقائي بضغطة واحدة — بدون نسخ</span>
                <h2>Claude</h2>
                <p>يفتح شاشة إضافة الصالون مباشرة في Claude ثم تمنح الموافقة بلمسة واحدة ليحجز لك أي وقت لاحقاً.</p>
                <a class="btn btn-primary" href="{{ $claudeHref }}" target="_blank" rel="noopener">ربط Claude الآن</a>
            </article>

            <article class="ai-card">
                <span class="badge badge-info">{{ $links['chatgpt_custom_url'] ? 'مساعد الصالون الرسمي' : 'فتح شات جاهز فوراً' }}</span>
                <h2>ChatGPT</h2>
                <p>يفتح محادثة ChatGPT جاهزة بالرسالة المطلوبة مباشرة لتختار الخدمة والموعد فوراً.</p>
                <a class="btn btn-primary" href="{{ $chatgptHref }}" target="_blank" rel="noopener">احجز عبر ChatGPT</a>
            </article>

            <article class="ai-card">
                <span class="badge badge-info">{{ $links['gemini_custom_url'] ? 'Gemini Gem المخصص' : 'نسخ ذكي + فتح مباشر' }}</span>
                <h2>Google Gemini</h2>
                <p>ينسخ رسالة الحجز تلقائياً ويفتح تطبيق Gemini مباشرة — كل ما عليك هو لصق الرسالة وإرسالها.</p>
                <a class="btn btn-primary" href="{{ $geminiHref }}" target="_blank" rel="noopener" data-copy-prompt="{{ $links['safe_prompt'] }}" data-toast="✓ تم نسخ أمر الحجز تلقائياً — الصقه في Gemini واضغط إرسال">افتح Google Gemini</a>
            </article>
        </section>

        <section class="steps" aria-label="خطوات الحجز">
            <div class="step"><strong>1. اختر مساعدك</strong>اضغط على Claude أو ChatGPT أو Gemini من الأعلى.</div>
            <div class="step"><strong>2. اطلب موعدك بكلام عادي</strong>مثلاً: "احجز لي باكدج العريس بكرة الساعة 5 مع فيصل".</div>
            <div class="step"><strong>3. أكّد بأمان</strong>عبر ضغطة في الواتساب (OTP) أو موافقة OAuth دون كشف الـ PIN.</div>
        </section>

        <section class="panel">
            <details>
                <summary style="cursor:pointer;font-weight:800;font-size:.9rem">مساعدات أخرى وأدوات المطورين (AI Studio / Cursor / VS Code / MCP)</summary>
                <div class="dev-grid">
                    <a class="btn" href="{{ $aiStudioHref }}" target="_blank" rel="noopener">فتح في Google AI Studio</a>
                    <a class="btn" href="{{ $links['cursor_url'] }}">إضافة إلى Cursor</a>
                    <a class="btn" href="{{ $links['vscode_url'] }}">إضافة إلى VS Code</a>
                    <button type="button" class="btn" data-copy-text="{{ $links['mcp_url'] }}" data-toast="✓ تم نسخ رابط خادم MCP">نسخ رابط MCP</button>
                    <button type="button" class="btn" data-copy-text="{{ $links['safe_prompt'] }}" data-toast="✓ تم نسخ رسالة الحجز">نسخ رسالة الحجز</button>
                </div>
                <p style="margin:12px 0 0;color:var(--muted);font-size:.76rem">
                    MCP Endpoint: <code dir="ltr">{{ $links['mcp_url'] }}</code> · OpenAPI: <code dir="ltr">{{ $links['openapi_url'] }}</code>
                </p>
            </details>
        </section>

        <section class="panel qr-row">
            <div>
                <h2 style="margin:0 0 4px;font-size:1rem">امسح الرمز للفتح من الجوال</h2>
                <p style="margin:0;color:var(--muted);font-size:.82rem">مناسب للملصقات في الاستقبال لربط مساعد العملاء الذكي فوراً.</p>
            </div>
            <div class="qr-box" aria-label="رمز QR لصفحة الحجز بالمساعد الذكي">
                {!! $qrSvg !!}
            </div>
        </section>
    </main>

    <script>
        (function () {
            const toast = document.getElementById('ai-connect-toast');
            function notify(message) {
                if (!toast) return;
                toast.textContent = message;
                toast.classList.add('show');
            }
            function copyText(text) {
                if (!text) return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).catch(function () {});
                }
            }
            document.querySelectorAll('[data-copy-prompt]').forEach(function (el) {
                el.addEventListener('click', function () {
                    copyText(el.getAttribute('data-copy-prompt'));
                    notify(el.getAttribute('data-toast') || 'تم النسخ');
                });
            });
            document.querySelectorAll('[data-copy-text]').forEach(function (el) {
                el.addEventListener('click', function () {
                    copyText(el.getAttribute('data-copy-text'));
                    notify(el.getAttribute('data-toast') || 'تم النسخ');
                });
            });
        })();
    </script>
</body>
</html>
