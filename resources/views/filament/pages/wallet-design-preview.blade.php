@php
    $settings = $getLivewire()->data;
    $theme = $settings['sys_google_wallet_theme'] ?? 'plum';
    $theme = is_string($theme) && isset(\App\Services\Tenant\GoogleWalletDesign::themes()[$theme]) ? $theme : 'plum';
    $style = ($settings['sys_google_wallet_stamp_style'] ?? '') === 'rings' ? 'rings' : 'sparkle';
    $name = trim((string) ($settings['sys_shop_name'] ?? '')) ?: 'بطاقة الولاء';
@endphp

<figure class="grid gap-2" dir="rtl">
    <figcaption class="text-sm font-medium">معاينة تصميم بطاقة الولاء</figcaption>
    <div class="w-full max-w-sm overflow-hidden rounded-2xl text-white" style="background-color: {{ \App\Services\Tenant\GoogleWalletDesign::background($theme) }}">
        <div class="flex items-center justify-between gap-4 px-5 pt-5">
            <div>
                <p class="text-xs opacity-80">برنامج الولاء</p>
                <p class="text-xl font-semibold">{{ $name }}</p>
            </div>
            <div class="shrink-0 rounded-xl bg-white/10 px-3 py-2 text-center">
                <p class="text-xs">زيارات للمكافأة</p>
                <bdi class="font-semibold">2 / 4</bdi>
            </div>
        </div>
        @if (function_exists('imagecreatetruecolor'))
            <img class="w-full" width="1032" height="812"
                src="{{ route('tenant.customer.wallet.artwork', ['theme' => $theme, 'style' => $style, 'slots' => 4, 'filled' => 2], absolute: false) }}"
                alt="مثال لأربع زيارات، منها زيارتان مكتملتان">
        @endif
    </div>
    <p class="text-sm text-gray-500 dark:text-gray-400">الأختام في المثال بتظهر للعميلات لما تكون مكافأة الزيارات مفعّلة.</p>
</figure>
