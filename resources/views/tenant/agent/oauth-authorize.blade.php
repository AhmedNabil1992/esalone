<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ربط المساعد الذكي | {{ $design['program_title'] }}</title>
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
        body{margin:0;min-height:100vh;background:var(--bg);color:var(--ink);font-family:"Alexandria",system-ui,sans-serif;display:grid;place-items:center;padding:20px}
        .card{width:min(480px,100%);background:var(--surface);border:1px solid var(--line);border-radius:24px;padding:28px;box-shadow:0 24px 60px rgba(0,0,0,.12)}
        h1{margin:0 0 8px;font-size:1.35rem}
        .muted{color:var(--muted);font-size:.86rem;margin:0 0 18px}
        .scope-list{list-style:none;padding:12px 14px;margin:0 0 18px;border-radius:14px;background:var(--surface-alt);border:1px solid var(--line);display:grid;gap:8px;font-size:.83rem}
        .field{margin-bottom:14px}
        label{display:block;font-size:.82rem;font-weight:700;margin-bottom:6px}
        input{width:100%;min-height:46px;padding:10px 13px;border:1px solid var(--line);border-radius:12px;font:600 .9rem/1.4 "Alexandria",sans-serif;color:var(--ink);background:var(--surface-alt)}
        .error{color:var(--danger);font-size:.8rem;font-weight:700;margin:0 0 12px}
        .verified-pill{padding:12px 14px;border-radius:14px;background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.35);color:#059669;font-size:.84rem;font-weight:700;margin-bottom:16px}
        .actions{display:grid;gap:10px}
        .btn{width:100%;min-height:48px;border:0;border-radius:12px;background:var(--accent);color:#fff;font:700 .92rem/1 "Alexandria",sans-serif;cursor:pointer}
        .btn-secondary{width:100%;min-height:44px;border:1px solid var(--line);border-radius:12px;background:var(--surface-alt);color:var(--ink);font:700 .86rem/1 "Alexandria",sans-serif;cursor:pointer}
    </style>
</head>
<body>
    <main class="card">
        <p class="muted" style="margin-bottom:6px">{{ $design['program_title'] }}</p>
        <h1>تفويض المساعد الذكي ({{ $client->client_name }})</h1>
        <p class="muted">يطلب هذا المساعد الذكي صلاحية حجز وإدارة المواعيد بالنيابة عنك فقط — ولا يمكنه سحب رصيدك أو تعديل بياناتك الشخصية.</p>

        <ul class="scope-list">
            <li>• استعراض المواعيد ونقاط الولاء الخاصة بك</li>
            <li>• حجز المواعيد والباكدجات المتاحة</li>
            <li>• إلغاء المواعيد القادمة عند طلبك</li>
        </ul>

        @if ($errors->any())
            <p class="error" role="alert">{{ $errors->first() }}</p>
        @endif

        <form method="POST" action="{{ route('tenant.oauth.authorize.approve', absolute: false) }}">
            @csrf
            @foreach ($params as $key => $val)
                <input type="hidden" name="{{ $key }}" value="{{ $val }}">
            @endforeach

            @if ($customer)
                <div class="verified-pill">
                    تم التحقق تلقائياً من محفظتك — ضغطة واحدة للموافقة<br>
                    <small style="font-weight:600;opacity:.9">{{ $customer->name }} · <span dir="ltr">{{ $customer->phone }}</span></small>
                </div>
            @else
                <div class="field">
                    <label for="oauth-phone">رقم الهاتف المسجل</label>
                    <input id="oauth-phone" name="phone" type="tel" dir="ltr" value="{{ old('phone') }}" required autocomplete="tel">
                </div>
                <div class="field">
                    <label for="oauth-pin">رمز الدخول السريع (PIN)</label>
                    <input id="oauth-pin" name="pin" type="password" inputmode="numeric" maxlength="6" dir="ltr" required autocomplete="current-password">
                </div>
            @endif

            <div class="actions">
                <button class="btn" type="submit" name="decision" value="approve">السماح للمساعد الذكي بالحجز</button>
                <button class="btn-secondary" type="submit" name="decision" value="deny" formnovalidate>إلغاء / رفض</button>
            </div>
        </form>
    </main>
</body>
</html>
