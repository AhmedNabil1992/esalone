<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تأكيد الحجز | {{ $shopName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alexandria:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--bg:{{ $design['page_bg'] }};--surface:{{ $design['surface'] }};--surface-alt:{{ $design['surface_alt'] }};--ink:{{ $design['ink'] }};--muted:{{ $design['muted'] }};--line:{{ $design['line'] }};--accent:{{ $design['page_accent'] }}}
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;background:var(--bg);color:var(--ink);font-family:"Alexandria",system-ui,sans-serif;display:grid;place-items:center;padding:20px}
        .card{width:min(500px,100%);background:var(--surface);border:1px solid var(--line);border-radius:24px;padding:28px;text-align:center}
        h1{margin:0 0 8px;font-size:1.35rem}
        p{color:var(--muted);font-size:.88rem}
        .details{text-align:right;padding:14px;border-radius:14px;background:var(--surface-alt);border:1px solid var(--line);margin:16px 0;display:grid;gap:6px;font-size:.85rem}
        .btn{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:0 20px;border-radius:12px;background:var(--accent);color:#fff;font-weight:700;text-decoration:none}
    </style>
</head>
<body>
    <main class="card">
        @if ($success)
            <h1>تم تأكيد حجزك بنجاح</h1>
            <p>أهلاً {{ $customer?->name }}، تم اعتماد الموعد المرسل عبر المساعد الذكي في {{ $shopName }}.</p>
            @if ($appointment)
                <div class="details">
                    <span><strong>الفرع:</strong> {{ $appointment['branch']['name'] }}</span>
                    <span><strong>الخدمات:</strong> {{ implode('، ', $appointment['services']) }}</span>
                    <span><strong>الموعد:</strong> <span dir="ltr">{{ \Carbon\CarbonImmutable::parse($appointment['start_at_local'])->format('Y-m-d h:i A') }}</span></span>
                    <span><strong>الإجمالي:</strong> {{ $appointment['total_price'] }} {{ $appointment['currency_symbol'] }}</span>
                </div>
            @endif
            @if ($customer && $customer->wallet_token)
                <a class="btn" href="{{ route('tenant.wallet.hub', ['token' => $customer->wallet_token], false) }}">الذهاب لبطاقة الولاء</a>
            @endif
        @else
            <h1>تعذر تأكيد الحجز</h1>
            <p>{{ $errorMessage ?: 'انتهت صلاحية هذا الرابط أو تم استخدامه مسبقاً.' }}</p>
            <a class="btn" href="{{ route('tenant.landing', absolute: false) }}">العودة للموقع</a>
        @endif
    </main>
</body>
</html>
