@php
    $design = $design ?? \App\Services\Tenant\GoogleWalletDesign::resolveConfig();
    $currency = $currencySymbol ?? \App\Support\Tenant\TenantLocale::currencySymbol();
    $stationName = $appointment->relationLoaded('salonStation') ? $appointment->salonStation?->name : null;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="{{ $design['page_bg'] }}">
    <title>تفاصيل طلب الموعد | {{ $shopName }}</title>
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
            --danger: #dc2626;
        }
        *{box-sizing:border-box}
        body{margin:0;background:var(--bg);color:var(--ink);font-family:"Alexandria",system-ui,sans-serif;line-height:1.7}
        a{color:inherit;text-decoration:none}
        .container{width:min(680px,calc(100% - 28px));margin:0 auto}
        header{padding:24px 0}
        .brand{font-size:1.15rem;font-weight:800}
        main{padding:12px 0 56px}
        .confirmation-card{padding:clamp(22px,5vw,40px);border:1px solid var(--line);border-radius:24px;background:var(--surface);box-shadow:0 22px 55px rgba(0,0,0,.08)}
        .status{display:inline-flex;padding:6px 14px;border-radius:999px;background:var(--surface-alt);border:1px solid var(--line);color:var(--accent);font-weight:700;font-size:.82rem}
        h1{margin:16px 0 8px;font-size:clamp(1.6rem,4vw,2.2rem);line-height:1.3}
        .intro{margin:0 0 24px;color:var(--muted);font-size:.9rem}
        dl{display:grid;gap:0;margin:0}
        .detail{display:flex;justify-content:space-between;gap:16px;padding:12px 0;border-bottom:1px solid var(--line)}
        dt{color:var(--muted)}
        dd{margin:0;text-align:left;font-weight:700}
        .service-list{margin:20px 0 0;padding:0 20px}
        .service-list li{margin:5px 0}
        .actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:25px}
        .button{display:inline-flex;min-height:46px;align-items:center;justify-content:center;padding:0 18px;border:0;border-radius:12px;background:var(--ink);color:var(--surface);font:inherit;font-weight:700;cursor:pointer}
        .button-primary{background:var(--accent);color:#fff}
        .button-danger{background:var(--danger);color:#fff}
        .notice{margin-top:18px;padding:12px 14px;border-radius:12px;background:var(--surface-alt);border:1px solid var(--line);color:var(--ink);font-size:.86rem;font-weight:600}
        .back-link{display:inline-block;margin-top:20px;color:var(--accent);font-weight:700}
        .field-error{color:var(--danger);font-size:.84rem}
        @media(max-width:480px){.detail{align-items:flex-start;flex-direction:column;gap:2px}.detail dd{text-align:right}.actions>*{width:100%}}
    </style>
</head>
<body>
    <header class="container"><a class="brand" href="{{ route('tenant.landing') }}">{{ $appointment->branch->name }}</a></header>
    <main class="container">
        <section class="confirmation-card" aria-labelledby="confirmation-title">
            <span class="status">{{ match($appointment->status) {'requested' => 'بانتظار تأكيد الصالون', 'confirmed' => 'تم تأكيد الموعد', 'cancelled' => 'تم إلغاء الموعد', default => 'حالة الموعد: '.$appointment->status} }}</span>
            <h1 id="confirmation-title">{{ $appointment->status === 'cancelled' ? 'طلب الموعد ملغي' : 'تفاصيل طلب موعدك' }}</h1>
            <p class="intro">{{ $appointment->status === 'requested' ? 'احتفظ بهذا الرابط لمتابعة طلبك أو إلغائه. سيتواصل معك الصالون لتأكيد الوقت.' : 'يمكنك الرجوع إلى هذه الصفحة للاطلاع على حالة طلبك.' }}</p>

            <dl>
                <div class="detail"><dt>رقم الطلب</dt><dd>#{{ $appointment->getKey() }}</dd></div>
                <div class="detail"><dt>الفرع</dt><dd>{{ $appointment->branch->name }}</dd></div>
                <div class="detail"><dt>الموظف</dt><dd>{{ $appointment->staffMember?->name ?? 'يُحدّد عند الحضور' }}</dd></div>
                @if($stationName)
                    <div class="detail"><dt>الكرسي / الغرفة</dt><dd>{{ $stationName }}</dd></div>
                @endif
                <div class="detail"><dt>الوقت المطلوب ({{ $timeZone }})</dt><dd>{{ $appointment->start_at->copy()->timezone($timeZone)->format('Y-m-d h:i A') }}</dd></div>
                <div class="detail"><dt>المدة المتوقعة</dt><dd>{{ $appointment->duration_minutes }} دقيقة</dd></div>
                @php
                    $originalSubtotal = round((float) $appointment->items->sum('unit_price'), 2);
                    $netTotal = round((float) $appointment->total_price, 2);
                    $offerSavings = round(max(0, $originalSubtotal - $netTotal), 2);
                @endphp
                @if($offerSavings > 0.01)
                    <div class="detail"><dt>إجمالي الخدمات قبل العرض</dt><dd>{{ number_format($originalSubtotal, 2) }} {{ $currency }}</dd></div>
                    <div class="detail"><dt>خصم العرض / الباكدج</dt><dd>-{{ number_format($offerSavings, 2) }} {{ $currency }}</dd></div>
                @endif
                <div class="detail"><dt>الإجمالي التقديري</dt><dd>{{ number_format($netTotal, 2) }} {{ $currency }}</dd></div>
            </dl>

            <ul class="service-list">
                @foreach($appointment->items as $item)
                    <li>{{ $item->service_name }} — {{ number_format((float) $item->unit_price, 2) }} {{ $currency }}</li>
                @endforeach
            </ul>

            @if(session('wallet_existing_phone'))
                <div class="notice" role="status">{{ session('wallet_existing_phone') }}</div>
            @endif

            @if($appointment->status !== 'cancelled')
                <form class="actions" method="POST" action="{{ route('tenant.bookings.wallet', ['token' => $token]) }}">
                    @csrf
                    <button class="button button-primary" type="submit">أضف بطاقة الولاء إلى Wallet</button>
                </form>
            @endif

            @if(in_array($appointment->status, ['requested', 'confirmed'], true) && $appointment->invoice_id === null && $appointment->start_at->isFuture())
                <form class="actions" method="POST" action="{{ route('tenant.bookings.cancel', ['token' => $token]) }}" onsubmit="return confirm('هل تريد إلغاء طلب الموعد؟');">
                    @csrf
                    <button class="button button-danger" type="submit">إلغاء طلب الموعد</button>
                    @error('appointment')<span class="field-error">{{ $message }}</span>@enderror
                </form>
            @endif

            <a class="back-link" href="{{ route('tenant.landing') }}">العودة إلى صفحة الصالون</a>
        </section>
    </main>
</body>
</html>
