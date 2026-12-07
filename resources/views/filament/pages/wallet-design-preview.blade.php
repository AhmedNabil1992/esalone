@php
    $design = \App\Services\Tenant\GoogleWalletDesign::resolveConfig($getLivewire()->data ?? []);
    $currency = \App\Support\Tenant\TenantLocale::currencySymbol();
    $surfaceStyle = match ($design['card_surface']) {
        'metallic' => "background: linear-gradient(135deg, {$design['card_bg']} 0%, {$design['card_bg_2']} 46%, {$design['card_bg']} 100%); box-shadow: inset 0 1px 0 rgba(255,255,255,.28), 0 22px 45px rgba(0,0,0,.28);",
        'glass' => "background: linear-gradient(155deg, {$design['card_bg']}EE, {$design['card_bg_2']}DD); border: 1px solid rgba(255,255,255,.26); backdrop-filter: blur(18px); box-shadow: 0 22px 45px rgba(0,0,0,.25);",
        'minimal' => "background: {$design['card_bg']}; border: 1px solid rgba(255,255,255,.14); box-shadow: 0 16px 35px rgba(0,0,0,.2);",
        default => "background: radial-gradient(circle at 12% 14%, {$design['card_accent']}38, transparent 42%), radial-gradient(circle at 88% 88%, {$design['card_accent']}24, transparent 45%), linear-gradient(145deg, {$design['card_bg']}, {$design['card_bg_2']}); box-shadow: 0 24px 50px rgba(0,0,0,.28);",
    };
@endphp

<div class="grid gap-4 lg:grid-cols-2" dir="rtl">
    {{-- 1. Digital Wallet Pass Preview --}}
    <div class="rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
        <div class="mb-3 flex items-center justify-between text-xs font-semibold text-gray-600 dark:text-gray-300">
            <span>معاينة بطاقة Apple / Google Wallet</span>
            <span class="rounded-full bg-white px-2.5 py-0.5 text-[11px] shadow-xs dark:bg-white/10">{{ \App\Services\Tenant\GoogleWalletDesign::cardSurfaceStyles()[$design['card_surface']] ?? 'Mesh' }}</span>
        </div>

        <div class="mx-auto max-w-sm overflow-hidden rounded-[22px] p-5" style="{{ $surfaceStyle }} color: {{ $design['card_ink'] }};">
            <div class="mb-4 flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                    @if ($design['logo_url'])
                        <img src="{{ $design['logo_url'] }}" alt="{{ $design['program_title'] }}" class="h-10 w-10 rounded-xl object-cover ring-1 ring-white/25">
                    @else
                        <div class="grid h-10 w-10 place-items-center rounded-xl font-bold" style="background: {{ $design['card_accent'] }}; color: {{ $design['card_bg'] }};">
                            {{ mb_substr($design['program_title'], 0, 1) }}
                        </div>
                    @endif
                    <div>
                        <p class="text-[11px] opacity-80">{{ $design['card_subtitle'] }}</p>
                        <p class="text-base font-bold leading-tight">{{ $design['program_title'] }}</p>
                    </div>
                </div>
                @if ($design['show_tier'])
                    <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" style="background: rgba(255,255,255,.14); color: {{ $design['card_accent'] }};">
                        {{ $design['default_tier_label'] }}
                    </span>
                @endif
            </div>

            <div class="mb-4 grid grid-cols-2 gap-2">
                @if ($design['show_balance'])
                    <div class="rounded-xl p-2.5" style="background: rgba(255,255,255,.09); border: 1px solid rgba(255,255,255,.12);">
                        <p class="text-[10px] opacity-75">الرصيد المتاح</p>
                        <p class="text-sm font-extrabold">250.00 {{ $currency }}</p>
                    </div>
                @endif
                @if ($design['show_points'])
                    <div class="rounded-xl p-2.5" style="background: rgba(255,255,255,.09); border: 1px solid rgba(255,255,255,.12);">
                        <p class="text-[10px] opacity-75">نقاط الولاء</p>
                        <p class="text-sm font-extrabold">480 نقطة</p>
                    </div>
                @endif
                @if ($design['show_visits'])
                    <div class="rounded-xl p-2.5" style="background: rgba(255,255,255,.09); border: 1px solid rgba(255,255,255,.12);">
                        <p class="text-[10px] opacity-75">الزيارات</p>
                        <p class="text-sm font-extrabold">2 زيارة</p>
                    </div>
                @endif
                @if ($design['show_upcoming'])
                    <div class="rounded-xl p-2.5" style="background: rgba(255,255,255,.09); border: 1px solid rgba(255,255,255,.12);">
                        <p class="text-[10px] opacity-75">المواعيد القادمة</p>
                        <p class="text-sm font-extrabold">1 موعد</p>
                    </div>
                @endif
            </div>

            @if (function_exists('imagecreatetruecolor'))
                <div class="overflow-hidden rounded-xl border border-white/10">
                    <img class="w-full" width="1032" height="812"
                        src="{{ route('tenant.customer.wallet.artwork', [...$design['artwork_params'], 'slots' => 4, 'filled' => 2], absolute: false) }}"
                        alt="معاينة أختام الزيارات">
                </div>
            @endif

            @if ($design['show_qr'])
                <div class="mt-4 flex items-center justify-between rounded-xl bg-white px-3 py-2 text-gray-900">
                    <div class="text-right">
                        <p class="text-[10px] font-semibold text-gray-500">كود العضوية السريع</p>
                        <p class="font-mono text-xs font-bold">#VIP-2026-01</p>
                    </div>
                    <div class="grid h-10 w-10 place-items-center rounded-lg bg-gray-900 text-[10px] font-bold text-white">QR</div>
                </div>
            @endif
        </div>
    </div>

    {{-- 2. Customer Web Wallet Hub Preview --}}
    <div class="rounded-2xl border p-4" style="background: {{ $design['page_bg'] }}; color: {{ $design['ink'] }}; border-color: {{ $design['line'] }};">
        <div class="mb-3 flex items-center justify-between text-xs font-semibold" style="color: {{ $design['muted'] }};">
            <span>معاينة صفحة الولاء على الويب</span>
            <span class="rounded-full px-2.5 py-0.5 text-[11px]" style="background: {{ $design['surface'] }}; border: 1px solid {{ $design['line'] }};">
                {{ \App\Services\Tenant\GoogleWalletDesign::pageModes()[$design['page_mode']] ?? '' }}
            </span>
        </div>

        <div class="rounded-2xl p-4" style="background: {{ $design['surface'] }}; border: 1px solid {{ $design['line'] }};">
            <p class="text-[11px] font-bold" style="color: {{ $design['page_accent'] }};">صفحة التسجيل الفوري</p>
            <h4 class="mt-1 text-base font-extrabold">{{ $design['welcome_heading'] }}</h4>
            <p class="mt-1 text-xs leading-relaxed" style="color: {{ $design['muted'] }};">{{ $design['welcome_subtitle'] }}</p>

            <div class="mt-4 flex flex-wrap gap-2">
                @if ($design['show_auto_login_link'])
                    <span class="inline-flex items-center rounded-xl px-3 py-1.5 text-xs font-bold" style="background: {{ $design['card_bg'] }}; color: {{ $design['card_ink'] }};">
                        الدخول المباشر لحسابي
                    </span>
                @endif
                @if ($design['show_quick_book_link'])
                    <span class="inline-flex items-center rounded-xl px-3 py-1.5 text-xs font-bold text-white" style="background: {{ $design['page_accent'] }};">
                        احجز موعدك الآن
                    </span>
                @endif
                @if ($design['show_menu_link'])
                    <span class="inline-flex items-center rounded-xl px-3 py-1.5 text-xs font-semibold" style="background: {{ $design['surface_alt'] }}; border: 1px solid {{ $design['line'] }};">
                        الخدمات والباكدجات
                    </span>
                @endif
                @if ($design['custom_link_url'])
                    <span class="inline-flex items-center rounded-xl px-3 py-1.5 text-xs font-semibold" style="background: {{ $design['surface_alt'] }}; border: 1px solid {{ $design['line'] }};">
                        {{ $design['custom_link_label'] }}
                    </span>
                @endif
            </div>
        </div>
    </div>
</div>
