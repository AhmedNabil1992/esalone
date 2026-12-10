@php
    $design = $design ?? \App\Services\Tenant\GoogleWalletDesign::resolveConfig();
    $currency = $currencySymbol ?? \App\Support\Tenant\TenantLocale::currencySymbol();
    $salonPackages = $salonPackages ?? collect();
    $offers = $offers ?? collect();
    $availabilityUrl = $availabilityUrl ?? route('tenant.bookings.availability', absolute: false);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="{{ $design['page_bg'] }}">
    <title>طلب موعد | {{ $shopName }}</title>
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
            --ok: #059669;
        }
        *{box-sizing:border-box}
        body{margin:0;background:var(--bg);color:var(--ink);font-family:"Alexandria",system-ui,sans-serif;line-height:1.7}
        a{color:inherit;text-decoration:none}
        a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:3px solid var(--accent);outline-offset:2px}
        .container{width:min(780px,calc(100% - 28px));margin:0 auto}
        header{padding:22px 0;display:flex;justify-content:space-between;align-items:center;gap:12px}
        .brand{font-size:1.1rem;font-weight:800}
        main{padding:8px 0 56px}
        .booking-card{padding:clamp(22px,5vw,38px);border:1px solid var(--line);border-radius:24px;background:var(--surface);box-shadow:0 20px 50px rgba(0,0,0,.07)}
        h1{margin:0 0 8px;font-size:clamp(1.55rem,4vw,2.15rem);line-height:1.3}
        .intro{margin:0 0 20px;color:var(--muted);font-size:.92rem}
        .notice{margin-bottom:22px;padding:12px 15px;border:1px solid var(--line);border-radius:12px;background:var(--surface-alt);color:var(--muted);font-size:.85rem}
        .booking-form{display:grid;gap:18px}
        .field{display:grid;gap:7px}
        .field label,.field legend{font-weight:700;font-size:.9rem}
        .field input,.field select,.field textarea{width:100%;min-height:48px;padding:10px 12px;border:1px solid var(--line);border-radius:12px;background:var(--surface-alt);color:var(--ink);font:600 .9rem/1.4 "Alexandria",sans-serif}
        .field textarea{min-height:92px;resize:vertical}
        fieldset{min-width:0;margin:0;padding:0;border:0}
        .promo-strip,.service-options,.package-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
        .promo-card{display:grid;gap:4px;text-align:right;padding:12px 14px;border:1px solid var(--line);border-radius:13px;background:var(--surface-alt);cursor:pointer;font:inherit;color:var(--ink)}
        .promo-card:hover{border-color:var(--accent)}
        .promo-card[hidden],.service-option[hidden],.package-option[hidden]{display:none}
        .promo-card strong{font-size:.86rem;color:var(--accent)}
        .promo-card small{font-size:.76rem;color:var(--muted)}
        .service-option,.package-option{display:flex;align-items:flex-start;gap:10px;padding:12px;border:1px solid var(--line);border-radius:13px;background:var(--surface-alt);cursor:pointer;transition:border-color .15s ease}
        .service-option:hover,.package-option:hover{border-color:var(--accent)}
        .service-option input,.package-option input{width:18px;min-height:18px;margin:4px 0 0;accent-color:var(--accent);flex-shrink:0}
        .service-details{display:grid;gap:3px}
        .service-details small{color:var(--muted);font-size:.78rem}
        .savings-tag{display:inline-flex;align-self:flex-start;padding:2px 8px;border-radius:999px;background:rgba(16,185,129,.12);color:var(--ok);font-size:.7rem;font-weight:800}
        .summary-box{padding:14px 16px;border:1px solid var(--line);border-radius:14px;background:var(--surface-alt);display:grid;gap:6px;font-size:.86rem}
        .summary-row{display:flex;justify-content:space-between;align-items:center}
        .summary-discount{color:var(--ok);font-weight:700}
        .summary-total{padding-top:6px;border-top:1px solid var(--line);font-size:.98rem;font-weight:800}
        .slots-box{padding:14px;border:1px solid var(--line);border-radius:14px;background:var(--surface-alt);display:grid;gap:10px}
        .slots-grid{display:flex;flex-wrap:wrap;gap:8px}
        .slot-btn{min-height:40px;padding:0 13px;border-radius:10px;border:1px solid var(--line);background:var(--surface);color:var(--ink);font:700 .8rem/1 "Alexandria",sans-serif;cursor:pointer}
        .slot-btn.active{background:var(--accent);border-color:var(--accent);color:#fff}
        .slot-hint{font-size:.78rem;color:var(--muted);margin:0}
        .field-error{color:var(--danger);font-size:.82rem;font-weight:600}
        .empty-services{margin:0;color:var(--muted)}
        .button{display:inline-flex;min-height:50px;align-items:center;justify-content:center;padding:0 20px;border:0;border-radius:12px;background:var(--accent);color:#fff;font:700 .95rem/1 "Alexandria",sans-serif;cursor:pointer}
        .button:hover{opacity:.93}
        .back-link{display:inline-block;margin-top:20px;color:var(--accent);font-weight:700;font-size:.88rem}
        @media(max-width:560px){.service-options,.promo-strip,.package-options{grid-template-columns:1fr}.booking-card{border-radius:18px}}
    </style>
</head>
<body>
    <header class="container">
        <a class="brand" href="{{ route('tenant.landing') }}">{{ $shopName }}</a>
        @if (\App\Services\Tenant\AgentBooking\AgentBookingSettings::isEnabled())
            <a class="back-link" style="margin:0" href="{{ route('tenant.agent.connect-page', absolute: false) }}">حجز بالمساعد الذكي (AI)</a>
        @endif
    </header>
    <main class="container">
        <section class="booking-card" aria-labelledby="booking-title">
            <h1 id="booking-title">اطلب موعدك</h1>
            <p class="intro">اختر الفرع والخدمات أو الباكدجات والموعد المناسب من الأوقات المتاحة مباشرة.</p>
            <p class="notice">يعرض النظام الأوقات المتاحة فعلياً وفق ساعات عمل الفرع والموظفين وتوفر الكراسي والغرف.</p>

            @if($branches->isEmpty())
                <p class="empty-services">لا توجد فروع متاحة للحجز حاليًا. يُرجى التواصل مع الصالون مباشرة.</p>
            @elseif($services->isEmpty() && $salonPackages->isEmpty())
                <p class="empty-services">لم تُضف خدمات أو باكدجات متاحة للحجز بعد. يُرجى التواصل مع الصالون مباشرة.</p>
            @elseif($staffMembers->isEmpty())
                <p class="empty-services">لا يوجد موظفون متاحون للحجز حاليًا. يُرجى التواصل مع الصالون مباشرة.</p>
            @else
                @php
                    $selectedServiceIds = array_map(
                        'strval',
                        (array) old('service_ids', $preselectedServiceIds ?? (! empty($selectedServiceId) ? [$selectedServiceId] : [])),
                    );
                    $selectedPackageIds = array_map(
                        'strval',
                        (array) old('package_ids', $preselectedPackageIds ?? []),
                    );
                    $offersPayload = $offers->map(fn ($offer): array => [
                        'id' => (int) $offer->id,
                        'branch_id' => (int) $offer->branch_id,
                        'name' => (string) $offer->name,
                        'offer_type' => (string) ($offer->offer_type ?? 'service_discount'),
                        'discount_type' => (string) ($offer->discount_type ?? 'fixed_price'),
                        'price' => (float) $offer->price,
                        'salon_service_ids' => array_values(array_map('intval', $offer->salon_service_ids ?? [])),
                        'min_services_count' => max(2, (int) ($offer->min_services_count ?? 2)),
                        'reward_salon_service_id' => $offer->reward_salon_service_id ? (int) $offer->reward_salon_service_id : null,
                    ])->values()->all();
                    $defaultDate = old('start_at')
                        ? substr((string) old('start_at'), 0, 10)
                        : now($timeZone)->addDay()->toDateString();
                @endphp
                <form class="booking-form" method="POST" action="{{ route('tenant.bookings.store') }}">
                    @csrf
                    <div class="field">
                        <label for="branch_id">الفرع</label>
                        <select id="branch_id" name="branch_id" required>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((int) $branch->id === (int) old('branch_id', $selectedBranchId))>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                        @error('branch_id')<span class="field-error">{{ $message }}</span>@enderror
                    </div>

                    @if($salonPackages->isNotEmpty())
                        <fieldset class="field" id="packages-wrapper">
                            <legend>الباكدجات المتكاملة (تُحسب بسعر الباكدج مباشرة)</legend>
                            <div class="package-options">
                                @foreach($salonPackages as $package)
                                    @php
                                        $originalTotal = (float) $package->packageServices->sum(fn ($l): float => (float) $l->salonService->price * max(1, (int) $l->quantity));
                                        $pkgPrice = (float) $package->price;
                                        $savings = max(0.0, round($originalTotal - $pkgPrice, 2));
                                    @endphp
                                    <label class="package-option" data-branch="{{ $package->branch_id }}">
                                        <input
                                            type="checkbox"
                                            name="package_ids[]"
                                            value="{{ $package->id }}"
                                            data-price="{{ $pkgPrice }}"
                                            data-original="{{ $originalTotal }}"
                                            @checked(in_array((string) $package->id, $selectedPackageIds, true))
                                        >
                                        <span class="service-details">
                                            <strong>{{ $package->name }}</strong>
                                            <small>{{ (int) $package->duration_minutes }} دقيقة · {{ number_format($pkgPrice, 2) }} {{ $currency }}</small>
                                            @if($savings > 0.01)
                                                <span class="savings-tag">وفّر {{ number_format($savings, 0) }} {{ $currency }}</span>
                                            @endif
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('package_ids')<span class="field-error">{{ $message }}</span>@enderror
                            @error('package_ids.*')<span class="field-error">{{ $message }}</span>@enderror
                        </fieldset>
                    @endif

                    @if($offers->isNotEmpty())
                        <div class="field" id="promo-strip-wrapper">
                            <label>الباكدجات والعروض المتاحة (اضغط لاختيار خدماتها تلقائياً)</label>
                            <div class="promo-strip">
                                @foreach($offers as $offer)
                                    @php
                                        $pickIds = array_values(array_unique(array_filter([
                                            ...array_map('intval', $offer->salon_service_ids ?? []),
                                            $offer->reward_salon_service_id ? (int) $offer->reward_salon_service_id : 0,
                                        ])));
                                    @endphp
                                    <button
                                        type="button"
                                        class="promo-card"
                                        data-branch="{{ $offer->branch_id }}"
                                        data-service-ids='@json($pickIds)'
                                    >
                                        <strong>{{ $offer->name }} · {{ $offer->offerTypeLabel() }}</strong>
                                        <small>
                                            @if($offer->offer_type === 'bundle_price')
                                                بسعر {{ number_format((float) $offer->price, 0) }} {{ $offer->discount_type === 'percentage' ? '% خصم' : $currency }}
                                            @elseif($offer->offer_type === 'service_combo')
                                                خصم عند اختيار {{ max(2, (int) ($offer->min_services_count ?? 2)) }} خدمات
                                            @else
                                                {{ number_format((float) $offer->price, 0) }} {{ $offer->discount_type === 'percentage' ? '% خصم' : ($offer->discount_type === 'fixed_amount' ? $currency.' خصم' : $currency) }}
                                            @endif
                                        </small>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if($services->isNotEmpty())
                        <fieldset class="field">
                            <legend>الخدمات الفردية</legend>
                            <div class="service-options">
                                @foreach($services as $service)
                                    <label class="service-option" data-branch="{{ $service->branch_id }}">
                                        <input type="checkbox" name="service_ids[]" value="{{ $service->id }}" data-price="{{ (float) $service->price }}" @checked(in_array((string) $service->id, $selectedServiceIds, true))>
                                        <span class="service-details">
                                            <strong>{{ $service->name }}</strong>
                                            <small>{{ $service->duration_minutes }} دقيقة · {{ number_format((float) $service->price, 2) }} {{ $currency }}</small>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('service_ids')<span class="field-error">{{ $message }}</span>@enderror
                            @error('service_ids.*')<span class="field-error">{{ $message }}</span>@enderror
                        </fieldset>
                    @endif

                    <div class="summary-box" id="booking-price-summary" aria-live="polite">
                        <div class="summary-row"><span>إجمالي القائمة:</span><strong id="summary-subtotal">0.00 {{ $currency }}</strong></div>
                        <div class="summary-row summary-discount" id="summary-discount-row" hidden><span>وفّر من الباكدج / العرض:</span><strong id="summary-discount">0.00 {{ $currency }}</strong></div>
                        <div class="summary-row summary-total"><span>الإجمالي التقديري:</span><strong id="summary-net">0.00 {{ $currency }}</strong></div>
                    </div>

                    <div class="field">
                        <label for="staff_member_id">الموظف المفضل (اختياري)</label>
                        <select id="staff_member_id" name="staff_member_id">
                            <option value="">أي موظف متاح (تعيين تلقائي)</option>
                            @foreach($staffMembers as $staffMember)
                                <option value="{{ $staffMember->id }}" data-branch="{{ $staffMember->branch_id }}" @selected((int) $staffMember->id === (int) old('staff_member_id'))>
                                    {{ $staffMember->name }}{{ $staffMember->job_title ? ' · '.$staffMember->job_title : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('staff_member_id')<span class="field-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="field">
                        <label for="booking_date">اختر التاريخ لعرض الأوقات المتاحة ({{ $timeZone }})</label>
                        <div class="slots-box">
                            <input id="booking_date" type="date" min="{{ now($timeZone)->toDateString() }}" value="{{ $defaultDate }}">
                            <p class="slot-hint" id="live-slots-status">اختر خدمة أو باكدج لعرض المواعيد المتاحة تلقائياً.</p>
                            <div class="slots-grid" id="live-slots-grid" role="group" aria-label="الأوقات المتاحة"></div>
                        </div>
                    </div>

                    <div class="field">
                        <label for="start_at">الوقت المفضل ({{ $timeZone }})</label>
                        <input id="start_at" name="start_at" type="datetime-local" min="{{ now($timeZone)->format('Y-m-d\TH:i') }}" value="{{ old('start_at') }}" required>
                        @error('start_at')<span class="field-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="field">
                        <label for="contact_name">الاسم</label>
                        <input id="contact_name" name="contact_name" type="text" maxlength="120" autocomplete="name" value="{{ old('contact_name') }}" required>
                        @error('contact_name')<span class="field-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="field">
                        <label for="contact_phone">رقم الهاتف للتواصل</label>
                        <input id="contact_phone" name="contact_phone" type="tel" dir="ltr" maxlength="30" autocomplete="tel" value="{{ old('contact_phone') }}" required>
                        @error('contact_phone')<span class="field-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="field">
                        <label for="notes">ملاحظات إضافية (اختياري)</label>
                        <textarea id="notes" name="notes" maxlength="1000">{{ old('notes') }}</textarea>
                        @error('notes')<span class="field-error">{{ $message }}</span>@enderror
                    </div>

                    <button class="button" type="submit">إرسال طلب الموعد</button>
                </form>
            @endif

            <a class="back-link" href="{{ route('tenant.landing') }}">العودة إلى صفحة الصالون</a>
        </section>
    </main>
    <script>
        const bookingBranch = document.getElementById('branch_id');
        const bookingStaff = document.getElementById('staff_member_id');
        const bookingDate = document.getElementById('booking_date');
        const startAtInput = document.getElementById('start_at');
        const slotsGrid = document.getElementById('live-slots-grid');
        const slotsStatus = document.getElementById('live-slots-status');
        const availabilityUrl = @json($availabilityUrl);
        const salonOffers = @json($offersPayload ?? []);
        const currencySymbol = @json($currency);

        const calcOfferDiscount = (type, value, base) => {
            if (base <= 0) return 0;
            if (type === 'percentage') return Math.min(base, Math.round(base * Math.min(100, Math.max(0, value))) / 100);
            if (type === 'fixed_amount') return Math.min(base, Math.max(0, value));
            return Math.min(base, Math.max(0, base - Math.max(0, value)));
        };

        const getSelectedIds = (selector) => Array.from(document.querySelectorAll(selector))
            .map((cb) => Number(cb.value))
            .filter((id) => id > 0);

        const updateSummary = () => {
            if (!bookingBranch) return;
            const branchId = Number(bookingBranch.value);
            const selected = [];
            document.querySelectorAll('.service-option input[type="checkbox"]:checked').forEach((input, idx) => {
                selected.push({ idx, id: Number(input.value), price: Number(input.dataset.price || 0) });
            });

            const serviceSubtotal = selected.reduce((sum, l) => sum + l.price, 0);
            const consumed = new Set();
            let offerDiscount = 0;

            salonOffers.filter((o) => o.branch_id === branchId).forEach((offer) => {
                const unconsumed = selected.filter((l) => !consumed.has(l.idx));
                if (!unconsumed.length) return;
                const ids = offer.salon_service_ids || [];

                if (offer.offer_type === 'bundle_price' && ids.length >= 2) {
                    const matched = [];
                    for (const reqId of ids) {
                        const hit = unconsumed.find((l) => l.id === reqId && !matched.some((m) => m.idx === l.idx));
                        if (!hit) return;
                        matched.push(hit);
                    }
                    const base = matched.reduce((s, l) => s + l.price, 0);
                    const d = calcOfferDiscount(offer.discount_type, offer.price, base);
                    if (d > 0) {
                        offerDiscount += d;
                        matched.forEach((l) => consumed.add(l.idx));
                    }
                } else if (offer.offer_type === 'service_combo') {
                    const minCount = Math.max(2, offer.min_services_count || 2);
                    const rewardId = offer.reward_salon_service_id;
                    let rewardLine = null;
                    let used = [];
                    if (rewardId) {
                        rewardLine = unconsumed.find((l) => l.id === rewardId);
                        if (!rewardLine) return;
                        if (ids.length && !ids.includes(rewardId)) {
                            const qual = unconsumed.filter((l) => l.idx !== rewardLine.idx && ids.includes(l.id));
                            const reqQ = Math.max(1, Math.min(minCount, ids.length));
                            if (qual.length < reqQ) return;
                            used = [...qual.slice(0, reqQ).map((l) => l.idx), rewardLine.idx];
                        } else {
                            const pool = ids.length ? unconsumed.filter((l) => ids.includes(l.id)) : unconsumed;
                            if (pool.length < minCount) return;
                            used = [rewardLine.idx, ...pool.filter((l) => l.idx !== rewardLine.idx).slice(0, minCount - 1).map((l) => l.idx)];
                        }
                    } else {
                        const pool = (ids.length ? unconsumed.filter((l) => ids.includes(l.id)) : [...unconsumed]).sort((a, b) => a.price - b.price);
                        if (pool.length < minCount) return;
                        rewardLine = pool[0];
                        used = pool.slice(0, minCount).map((l) => l.idx);
                    }
                    const d = calcOfferDiscount(offer.discount_type, offer.price, rewardLine.price);
                    if (d > 0) {
                        offerDiscount += d;
                        used.forEach((i) => consumed.add(i));
                    }
                } else if (offer.offer_type === 'service_discount') {
                    unconsumed.filter((l) => !ids.length || ids.includes(l.id)).forEach((l) => {
                        const d = calcOfferDiscount(offer.discount_type, offer.price, l.price);
                        if (d > 0) {
                            offerDiscount += d;
                            consumed.add(l.idx);
                        }
                    });
                }
            });

            let pkgPriceSum = 0;
            let pkgOriginalSum = 0;
            document.querySelectorAll('.package-option input[type="checkbox"]:checked').forEach((input) => {
                const p = Number(input.dataset.price || 0);
                const orig = Math.max(p, Number(input.dataset.original || p));
                pkgPriceSum += p;
                pkgOriginalSum += orig;
            });

            offerDiscount = Math.min(serviceSubtotal, Math.round(offerDiscount * 100) / 100);
            const totalList = pkgOriginalSum + serviceSubtotal;
            const totalSavings = Math.max(0, (pkgOriginalSum - pkgPriceSum) + offerDiscount);
            const net = Math.max(0, pkgPriceSum + (serviceSubtotal - offerDiscount));

            document.getElementById('summary-subtotal').textContent = totalList.toFixed(2) + ' ' + currencySymbol;
            document.getElementById('summary-discount').textContent = '-' + totalSavings.toFixed(2) + ' ' + currencySymbol;
            document.getElementById('summary-discount-row').hidden = totalSavings <= 0.01;
            document.getElementById('summary-net').textContent = net.toFixed(2) + ' ' + currencySymbol;
        };

        let slotController = null;
        const refreshLiveSlots = async () => {
            if (!bookingBranch || !bookingDate || !slotsGrid || !slotsStatus) return;
            const branchId = Number(bookingBranch.value);
            const date = bookingDate.value;
            const serviceIds = getSelectedIds('.service-option:not([hidden]) input[type="checkbox"]:checked');
            const packageIds = getSelectedIds('.package-option:not([hidden]) input[type="checkbox"]:checked');

            slotsGrid.innerHTML = '';
            if (!branchId || !date || (serviceIds.length === 0 && packageIds.length === 0)) {
                slotsStatus.textContent = 'اختر خدمة أو باكدج لعرض المواعيد المتاحة تلقائياً.';
                return;
            }

            if (slotController) slotController.abort();
            slotController = new AbortController();
            slotsStatus.textContent = 'جاري فحص المواعيد وتوفر الكراسي والغرف...';

            const params = new URLSearchParams();
            params.set('branch_id', String(branchId));
            params.set('date', date);
            if (bookingStaff && bookingStaff.value) {
                params.set('staff_member_id', bookingStaff.value);
            }
            serviceIds.forEach((id) => params.append('service_ids[]', String(id)));
            packageIds.forEach((id) => params.append('package_ids[]', String(id)));

            try {
                const resp = await fetch(availabilityUrl + '?' + params.toString(), {
                    signal: slotController.signal,
                    headers: { 'Accept': 'application/json' },
                });
                if (!resp.ok) {
                    slotsStatus.textContent = 'تعذر تحميل الأوقات المتاحة حالياً — يمكنك اختيار الوقت يدوياً.';
                    return;
                }
                const data = await resp.json();
                const slots = Array.isArray(data.slots) ? data.slots : [];
                if (slots.length === 0) {
                    slotsStatus.textContent = 'لا توجد أوقات متاحة في هذا التاريخ. جرّب تاريخاً آخر أو خيار "أي موظف متاح".';
                    return;
                }
                slotsStatus.textContent = 'اختر من الأوقات المتاحة الآن (' + slots.length + '):';
                slots.forEach((slot) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'slot-btn';
                    const hhmm = String(slot.start_at || '').slice(11, 16);
                    const dtValue = String(slot.start_at || '').replace(' ', 'T');
                    btn.textContent = hhmm;
                    if (startAtInput && startAtInput.value === dtValue) {
                        btn.classList.add('active');
                    }
                    btn.addEventListener('click', () => {
                        if (startAtInput) {
                            startAtInput.value = dtValue;
                        }
                        slotsGrid.querySelectorAll('.slot-btn').forEach((b) => b.classList.remove('active'));
                        btn.classList.add('active');
                    });
                    slotsGrid.appendChild(btn);
                });
            } catch (err) {
                if (err && err.name !== 'AbortError') {
                    slotsStatus.textContent = 'تعذر تحميل الأوقات المتاحة حالياً — يمكنك اختيار الوقت يدوياً.';
                }
            }
        };

        if (bookingBranch && bookingStaff) {
            const updateBranchOptions = () => {
                const branchId = bookingBranch.value;

                document.querySelectorAll('.service-option').forEach((option) => {
                    const isAvailable = option.dataset.branch === branchId;
                    option.hidden = !isAvailable;
                    if (!isAvailable) option.querySelector('input').checked = false;
                });

                let visiblePackages = 0;
                document.querySelectorAll('.package-option').forEach((option) => {
                    const isAvailable = option.dataset.branch === branchId;
                    option.hidden = !isAvailable;
                    if (!isAvailable) option.querySelector('input').checked = false;
                    else visiblePackages++;
                });
                const pkgWrapper = document.getElementById('packages-wrapper');
                if (pkgWrapper) pkgWrapper.hidden = visiblePackages === 0;

                let visiblePromos = 0;
                document.querySelectorAll('.promo-card').forEach((card) => {
                    const match = card.dataset.branch === branchId;
                    card.hidden = !match;
                    if (match) visiblePromos++;
                });
                const promoWrapper = document.getElementById('promo-strip-wrapper');
                if (promoWrapper) promoWrapper.hidden = visiblePromos === 0;

                bookingStaff.querySelectorAll('option[data-branch]').forEach((option) => {
                    option.hidden = option.dataset.branch !== branchId;
                    if (option.hidden && option.selected) {
                        bookingStaff.value = '';
                    }
                });
                updateSummary();
                refreshLiveSlots();
            };

            document.querySelectorAll('.promo-card').forEach((card) => {
                card.addEventListener('click', () => {
                    const ids = JSON.parse(card.dataset.serviceIds || '[]').map(String);
                    document.querySelectorAll('.service-option:not([hidden]) input[type="checkbox"]').forEach((cb) => {
                        if (ids.includes(cb.value)) cb.checked = true;
                    });
                    updateSummary();
                    refreshLiveSlots();
                });
            });

            document.querySelectorAll('.service-option input[type="checkbox"], .package-option input[type="checkbox"]').forEach((cb) => {
                cb.addEventListener('change', () => {
                    updateSummary();
                    refreshLiveSlots();
                });
            });

            bookingStaff.addEventListener('change', refreshLiveSlots);
            if (bookingDate) bookingDate.addEventListener('change', refreshLiveSlots);
            bookingBranch.addEventListener('change', updateBranchOptions);
            updateBranchOptions();
        }
    </script>
</body>
</html>
