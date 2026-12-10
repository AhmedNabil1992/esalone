@php
    $design = $design ?? \App\Services\Tenant\GoogleWalletDesign::resolveConfig();
    $currency = $currencySymbol ?? \App\Support\Tenant\TenantLocale::currencySymbol();
    $salonPackages = $salonPackages ?? collect();
    $offers = $offers ?? collect();
    $availabilityUrl = $availabilityUrl ?? route('tenant.bookings.availability', absolute: false);
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>حجز موعد سريع | {{ $shopName }}</title>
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
            --danger: #dc2626;
            --ok: #059669;
        }
        *{box-sizing:border-box}
        body{margin:0;background:var(--bg);color:var(--ink);font-family:"Alexandria",system-ui,sans-serif;line-height:1.7}
        a{color:inherit;text-decoration:none}
        a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:3px solid var(--accent);outline-offset:3px}
        .wrap{width:min(760px,calc(100% - 28px));margin:0 auto;padding:22px 0 56px}
        .topbar{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:20px}
        .back{display:inline-flex;align-items:center;min-height:44px;font-weight:700;color:var(--accent)}
        .card{background:var(--surface);border:1px solid var(--line);border-radius:24px;padding:clamp(20px,5vw,32px);box-shadow:0 20px 50px rgba(0,0,0,.08)}
        .customer-chip{display:inline-flex;align-items:center;gap:8px;padding:6px 14px;border-radius:999px;background:var(--surface-alt);border:1px solid var(--line);color:var(--accent);font-size:.8rem;font-weight:700;margin-bottom:12px}
        h1{margin:0 0 6px;font-size:1.48rem}
        .lead{margin:0 0 22px;color:var(--muted);font-size:.88rem}
        .field{margin-bottom:16px}
        label,legend{display:block;font-size:.84rem;font-weight:700;margin-bottom:6px}
        fieldset{border:0;margin:0;padding:0;min-width:0}
        input,select,textarea{width:100%;min-height:48px;padding:10px 13px;border:1px solid var(--line);border-radius:12px;font:600 .9rem/1.4 "Alexandria",sans-serif;color:var(--ink);background:var(--surface-alt)}
        textarea{min-height:92px;resize:vertical}
        .promo-strip,.service-options,.package-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
        .promo-card{display:grid;gap:3px;text-align:right;padding:12px 14px;border:1px solid var(--line);border-radius:13px;background:var(--surface-alt);cursor:pointer;font:inherit;color:var(--ink)}
        .promo-card:hover{border-color:var(--accent)}
        .promo-card[hidden],.service-option[hidden],.package-option[hidden]{display:none}
        .promo-card strong{font-size:.84rem;color:var(--accent)}
        .promo-card small{font-size:.75rem;color:var(--muted)}
        .service-option,.package-option{display:flex;align-items:flex-start;gap:10px;padding:12px;border:1px solid var(--line);border-radius:13px;background:var(--surface-alt);cursor:pointer}
        .service-option:hover,.package-option:hover{border-color:var(--accent)}
        .service-option input,.package-option input{width:18px;min-height:18px;margin:4px 0 0;accent-color:var(--accent);flex-shrink:0}
        .service-details{display:grid;gap:2px}
        .service-details small{color:var(--muted);font-size:.76rem}
        .savings-tag{display:inline-flex;align-self:flex-start;padding:2px 8px;border-radius:999px;background:rgba(16,185,129,.12);color:var(--ok);font-size:.69rem;font-weight:800}
        .summary-box{margin-bottom:16px;padding:14px 16px;border:1px solid var(--line);border-radius:14px;background:var(--surface-alt);display:grid;gap:6px;font-size:.85rem}
        .summary-row{display:flex;justify-content:space-between;align-items:center}
        .summary-discount{color:var(--ok);font-weight:700}
        .summary-total{padding-top:6px;border-top:1px solid var(--line);font-size:.96rem;font-weight:800}
        .slots-box{padding:14px;border:1px solid var(--line);border-radius:14px;background:var(--surface-alt);display:grid;gap:10px}
        .slots-grid{display:flex;flex-wrap:wrap;gap:8px}
        .slot-btn{min-height:40px;padding:0 13px;border-radius:10px;border:1px solid var(--line);background:var(--surface);color:var(--ink);font:700 .8rem/1 "Alexandria",sans-serif;cursor:pointer}
        .slot-btn.active{background:var(--accent);border-color:var(--accent);color:#fff}
        .slot-hint{font-size:.78rem;color:var(--muted);margin:0}
        .error-text{margin:5px 0 0;color:var(--danger);font-size:.8rem;font-weight:600}
        .btn{width:100%;min-height:50px;border:0;border-radius:13px;background:var(--accent);color:#fff;font:700 .94rem/1 "Alexandria",sans-serif;cursor:pointer}
        .btn:hover{opacity:.92}
        @media(max-width:560px){.service-options,.promo-strip,.package-options{grid-template-columns:1fr}}
    </style>
</head>
<body>
    <main class="wrap">
        <div class="topbar">
            <strong>{{ $design['program_title'] }}</strong>
            <a class="back" href="{{ route('tenant.wallet.hub', ['token' => $token]) }}">العودة لبطاقة الولاء</a>
        </div>

        <section class="card" aria-labelledby="quick-book-title">
            <span class="customer-chip">الحجز باسم: {{ $customer->name }} ({{ $customer->phone }})</span>
            <h1 id="quick-book-title">احجز موعدك السريع</h1>
            <p class="lead">سيتم ربط الموعد مباشرة ببطاقة الولاء الخاصة بك مع عرض الأوقات المتاحة فعلياً ({{ $timeZone }}).</p>

            @if ($branches->isEmpty() || ($services->isEmpty() && $salonPackages->isEmpty()) || $staffMembers->isEmpty())
                <p class="lead">الحجز الإلكتروني غير متاح حاليًا لعدم توفر فروع أو خدمات مفعّلة.</p>
            @else
                @php
                    $selectedServiceIds = array_map('strval', (array) old('service_ids', $preselectedServiceIds ?? []));
                    $selectedPackageIds = array_map('strval', (array) old('package_ids', $preselectedPackageIds ?? []));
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
                <form method="POST" action="{{ route('tenant.wallet.book.store', ['token' => $token]) }}" novalidate>
                    @csrf

                    <div class="field">
                        <label for="branch_id">الفرع</label>
                        <select id="branch_id" name="branch_id" required>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((int) $branch->id === (int) old('branch_id', $selectedBranchId))>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                        @error('branch_id')<p class="error-text" role="alert">{{ $message }}</p>@enderror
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
                            @error('package_ids')<p class="error-text" role="alert">{{ $message }}</p>@enderror
                            @error('package_ids.*')<p class="error-text" role="alert">{{ $message }}</p>@enderror
                        </fieldset>
                    @endif

                    @if($offers->isNotEmpty())
                        <div class="field" id="promo-strip-wrapper">
                            <label>العروض الترويجية (اضغط لاختيار خدماتها تلقائياً)</label>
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
                                                باكدج بسعر {{ number_format((float) $offer->price, 0) }} {{ $offer->discount_type === 'percentage' ? '% خصم' : $currency }}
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
                            <legend>الخدمات المطلوبة</legend>
                            <div class="service-options">
                                @foreach ($services as $service)
                                    <label class="service-option" data-branch="{{ $service->branch_id }}">
                                        <input type="checkbox" name="service_ids[]" value="{{ $service->id }}" data-price="{{ (float) $service->price }}" @checked(in_array((string) $service->id, $selectedServiceIds, true))>
                                        <span class="service-details">
                                            <strong>{{ $service->name }}</strong>
                                            <small>{{ $service->duration_minutes }} دقيقة · {{ number_format((float) $service->price, 2) }} {{ $currency }}</small>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('service_ids')<p class="error-text" role="alert">{{ $message }}</p>@enderror
                            @error('service_ids.*')<p class="error-text" role="alert">{{ $message }}</p>@enderror
                        </fieldset>
                    @endif

                    <div class="summary-box" id="booking-price-summary" aria-live="polite">
                        <div class="summary-row"><span>إجمالي القائمة:</span><strong id="summary-subtotal">0.00 {{ $currency }}</strong></div>
                        <div class="summary-row summary-discount" id="summary-discount-row" hidden><span>وفّر من الباكدج / العرض:</span><strong id="summary-discount">0.00 {{ $currency }}</strong></div>
                        <div class="summary-row summary-total"><span>الإجمالي التقديري:</span><strong id="summary-net">0.00 {{ $currency }}</strong></div>
                    </div>

                    <div class="field">
                        <label for="staff_member_id">الموظف / الأخصائي المفضل (اختياري)</label>
                        <select id="staff_member_id" name="staff_member_id">
                            <option value="">أي موظف متاح (تعيين تلقائي)</option>
                            @foreach ($staffMembers as $staffMember)
                                <option value="{{ $staffMember->id }}" data-branch="{{ $staffMember->branch_id }}" @selected((int) $staffMember->id === (int) old('staff_member_id'))>
                                    {{ $staffMember->name }}{{ $staffMember->job_title ? ' · '.$staffMember->job_title : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('staff_member_id')<p class="error-text" role="alert">{{ $message }}</p>@enderror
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
                        <label for="start_at">الوقت المختار ({{ $timeZone }})</label>
                        <input id="start_at" name="start_at" type="datetime-local" min="{{ now($timeZone)->format('Y-m-d\TH:i') }}" value="{{ old('start_at') }}" required>
                        @error('start_at')<p class="error-text" role="alert">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label for="notes">ملاحظات إضافية (اختياري)</label>
                        <textarea id="notes" name="notes" maxlength="1000">{{ old('notes') }}</textarea>
                        @error('notes')<p class="error-text" role="alert">{{ $message }}</p>@enderror
                    </div>

                    <button class="btn" type="submit">تأكيد طلب الموعد</button>
                </form>
            @endif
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
                        if (startAtInput) startAtInput.value = dtValue;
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
