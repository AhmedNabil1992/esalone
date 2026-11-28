<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#faf0f5">
    <title>طلب موعد | {{ $shopName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alexandria:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--bg:#faf0f5;--surface:#fffcfd;--text:#382a33;--muted:#6f5d68;--line:#eadce4;--accent:#97547b;--danger:#a33a35;--ok:#065f46;--ok-bg:#ecfdf5}
        *{box-sizing:border-box}
        body{margin:0;background:var(--bg);color:var(--text);font-family:"Alexandria",Arial,sans-serif;line-height:1.7}
        a{color:inherit;text-decoration:none}
        .container{width:min(760px,calc(100% - 32px));margin:0 auto}
        header{padding:24px 0}
        .brand{font-size:1.15rem;font-weight:700}
        main{padding:12px 0 56px}
        .booking-card{padding:clamp(22px,5vw,40px);border:1px solid var(--line);border-radius:22px;background:var(--surface);box-shadow:0 22px 55px rgba(64,45,30,.08)}
        h1{margin:0 0 8px;font-size:clamp(1.7rem,5vw,2.35rem);line-height:1.3}
        .intro{margin:0 0 24px;color:var(--muted)}
        .notice{margin-bottom:22px;padding:13px 15px;border:1px solid #e8d9c6;border-radius:12px;background:#f8f0e6;color:#705236;font-size:.9rem}
        .booking-form{display:grid;gap:18px}
        .field{display:grid;gap:7px}
        .field label,.field legend{font-weight:700;font-size:.94rem}
        .field input,.field select,.field textarea{width:100%;min-height:48px;padding:10px 12px;border:1px solid #d9cec2;border-radius:10px;background:#fff;color:var(--text);font:inherit}
        .field textarea{min-height:96px;resize:vertical}
        .field input:focus,.field select:focus,.field textarea:focus{outline:3px solid rgba(154,108,69,.22);border-color:var(--accent)}
        fieldset{min-width:0;margin:0;padding:0;border:0}
        .promo-strip{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
        .promo-card{display:grid;gap:4px;text-align:right;padding:12px 14px;border:1px solid #dfbdd0;border-radius:12px;background:#fdf6fa;cursor:pointer;font:inherit;color:var(--text)}
        .promo-card:hover{border-color:var(--accent);background:#f9ebf3}
        .promo-card[hidden]{display:none}
        .promo-card strong{font-size:.86rem;color:var(--accent)}
        .promo-card small{font-size:.76rem;color:var(--muted)}
        .service-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
        .service-option{display:flex;align-items:flex-start;gap:10px;padding:12px;border:1px solid var(--line);border-radius:11px;background:#fff;cursor:pointer}
        .service-option[hidden]{display:none}
        .service-option input{width:18px;min-height:18px;margin:3px 0 0;accent-color:var(--accent)}
        .service-details{display:grid;gap:3px}
        .service-details small{color:var(--muted);font-size:.8rem}
        .summary-box{padding:14px 16px;border:1px solid var(--line);border-radius:14px;background:#faf4f8;display:grid;gap:6px;font-size:.86rem}
        .summary-row{display:flex;justify-content:space-between;align-items:center}
        .summary-discount{color:var(--ok);font-weight:700}
        .summary-total{padding-top:6px;border-top:1px solid var(--line);font-size:.98rem;font-weight:800}
        .field-error{color:var(--danger);font-size:.84rem}
        .empty-services{margin:0;color:var(--muted)}
        .button{display:inline-flex;min-height:48px;align-items:center;justify-content:center;padding:0 20px;border:0;border-radius:11px;background:var(--text);color:#fff;font:inherit;font-weight:700;cursor:pointer}
        .button:hover{background:#765035}
        .back-link{display:inline-block;margin-top:20px;color:var(--accent);font-weight:700}
        @media(max-width:540px){.service-options,.promo-strip{grid-template-columns:1fr}.booking-card{border-radius:16px}}
    </style>
</head>
<body>
    <header class="container">
        <a class="brand" href="{{ route('tenant.landing') }}">{{ $shopName }}</a>
    </header>
    <main class="container">
        <section class="booking-card" aria-labelledby="booking-title">
            <h1 id="booking-title">اطلب موعدك</h1>
            <p class="intro">اختر الفرع والخدمات والموظف والوقت الذي تفضله.</p>
            <p class="notice">هذا طلب موعد مبدئي وليس تأكيدًا نهائيًا. سيتواصل معك الصالون لتأكيد الوقت.</p>

            @if($branches->isEmpty())
                <p class="empty-services">لا توجد فروع متاحة للحجز حاليًا. يُرجى التواصل مع الصالون مباشرة.</p>
            @elseif($services->isEmpty() || $staffMembers->isEmpty())
                <p class="empty-services">لم تُضف خدمات أو موظفين متاحين للحجز بعد. يُرجى التواصل مع الصالون مباشرة.</p>
            @else
                @php
                    $offers = $offers ?? collect();
                    $selectedServiceIds = array_map(
                        'strval',
                        (array) old('service_ids', $preselectedServiceIds ?? ($selectedServiceId ? [$selectedServiceId] : [])),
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

                    @if($offers->isNotEmpty())
                        <div class="field" id="promo-strip-wrapper">
                            <label>الباكدجات والعروض المتاحة (اضغطي لاختيار خدماتها تلقائياً)</label>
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
                                                باكدج بسعر {{ number_format((float) $offer->price, 0) }} {{ $offer->discount_type === 'percentage' ? '% خصم' : 'ج.م' }}
                                            @elseif($offer->offer_type === 'service_combo')
                                                خصم عند اختيار {{ max(2, (int) ($offer->min_services_count ?? 2)) }} خدمات
                                            @else
                                                {{ number_format((float) $offer->price, 0) }} {{ $offer->discount_type === 'percentage' ? '% خصم' : ($offer->discount_type === 'fixed_amount' ? 'ج.م خصم' : 'ج.م') }}
                                            @endif
                                        </small>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <fieldset class="field">
                        <legend>الخدمات</legend>
                        <div class="service-options">
                            @foreach($services as $service)
                                <label class="service-option" data-branch="{{ $service->branch_id }}">
                                    <input type="checkbox" name="service_ids[]" value="{{ $service->id }}" data-price="{{ (float) $service->price }}" @checked(in_array((string) $service->id, $selectedServiceIds, true))>
                                    <span class="service-details">
                                        <strong>{{ $service->name }}</strong>
                                        <small>{{ $service->duration_minutes }} دقيقة · {{ number_format((float) $service->price, 2) }} ج.م</small>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('service_ids')<span class="field-error">{{ $message }}</span>@enderror
                        @error('service_ids.*')<span class="field-error">{{ $message }}</span>@enderror
                    </fieldset>

                    <div class="summary-box" id="booking-price-summary" aria-live="polite">
                        <div class="summary-row"><span>إجمالي الخدمات:</span><strong id="summary-subtotal">0.00 ج.م</strong></div>
                        <div class="summary-row summary-discount" id="summary-discount-row" hidden><span>خصم العرض / الباكدج المتوقع:</span><strong id="summary-discount">0.00 ج.م</strong></div>
                        <div class="summary-row summary-total"><span>الإجمالي التقديري:</span><strong id="summary-net">0.00 ج.م</strong></div>
                    </div>

                    <div class="field">
                        <label for="staff_member_id">الموظف المفضل</label>
                        <select id="staff_member_id" name="staff_member_id" required>
                            <option value="">اختر الموظف</option>
                            @foreach($staffMembers as $staffMember)
                                <option value="{{ $staffMember->id }}" data-branch="{{ $staffMember->branch_id }}" @selected((int) $staffMember->id === (int) old('staff_member_id'))>
                                    {{ $staffMember->name }}{{ $staffMember->job_title ? ' · '.$staffMember->job_title : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('staff_member_id')<span class="field-error">{{ $message }}</span>@enderror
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
                        <input id="contact_phone" name="contact_phone" type="tel" maxlength="30" autocomplete="tel" value="{{ old('contact_phone') }}" required>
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
        const salonOffers = @json($offersPayload ?? []);

        const calcOfferDiscount = (type, value, base) => {
            if (base <= 0) return 0;
            if (type === 'percentage') return Math.min(base, Math.round(base * Math.min(100, Math.max(0, value))) / 100);
            if (type === 'fixed_amount') return Math.min(base, Math.max(0, value));
            return Math.min(base, Math.max(0, base - Math.max(0, value)));
        };

        const updateSummary = () => {
            if (!bookingBranch) return;
            const branchId = Number(bookingBranch.value);
            const selected = [];
            document.querySelectorAll('.service-option input[type="checkbox"]:checked').forEach((input, idx) => {
                selected.push({ idx, id: Number(input.value), price: Number(input.dataset.price || 0) });
            });

            const subtotal = selected.reduce((sum, l) => sum + l.price, 0);
            const consumed = new Set();
            let discount = 0;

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
                        discount += d;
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
                        discount += d;
                        used.forEach((i) => consumed.add(i));
                    }
                } else if (offer.offer_type === 'service_discount') {
                    unconsumed.filter((l) => !ids.length || ids.includes(l.id)).forEach((l) => {
                        const d = calcOfferDiscount(offer.discount_type, offer.price, l.price);
                        if (d > 0) {
                            discount += d;
                            consumed.add(l.idx);
                        }
                    });
                }
            });

            discount = Math.min(subtotal, Math.round(discount * 100) / 100);
            const net = Math.max(0, subtotal - discount);
            document.getElementById('summary-subtotal').textContent = subtotal.toFixed(2) + ' ج.م';
            document.getElementById('summary-discount').textContent = '-' + discount.toFixed(2) + ' ج.م';
            document.getElementById('summary-discount-row').hidden = discount <= 0;
            document.getElementById('summary-net').textContent = net.toFixed(2) + ' ج.م';
        };

        if (bookingBranch && bookingStaff) {
            const updateBranchOptions = () => {
                const branchId = bookingBranch.value;

                document.querySelectorAll('.service-option').forEach((option) => {
                    const isAvailable = option.dataset.branch === branchId;
                    option.hidden = !isAvailable;

                    if (!isAvailable) {
                        option.querySelector('input').checked = false;
                    }
                });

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
            };

            document.querySelectorAll('.promo-card').forEach((card) => {
                card.addEventListener('click', () => {
                    const ids = JSON.parse(card.dataset.serviceIds || '[]').map(String);
                    document.querySelectorAll('.service-option:not([hidden]) input[type="checkbox"]').forEach((cb) => {
                        if (ids.includes(cb.value)) cb.checked = true;
                    });
                    updateSummary();
                });
            });

            document.querySelectorAll('.service-option input[type="checkbox"]').forEach((cb) => {
                cb.addEventListener('change', updateSummary);
            });

            bookingBranch.addEventListener('change', updateBranchOptions);
            updateBranchOptions();
        }
    </script>
</body>
</html>
