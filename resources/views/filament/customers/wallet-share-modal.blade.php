<div class="space-y-4 text-center" dir="rtl" x-data="{ copied: false }">
    <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
        <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $customer->name }}</p>
        <p class="text-xs text-gray-500 dark:text-gray-400" dir="ltr">{{ $customer->phone ?: 'بدون رقم هاتف' }}</p>
    </div>

    <div class="mx-auto inline-flex rounded-2xl border border-gray-200 bg-white p-3 shadow-sm">
        {!! $qrSvg !!}
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        تمسح العميلة الرمز بالكاميرا أو تفتح الرابط لإضافة بطاقة الولاء إلى Apple / Google Wallet وحجز المواعيد السريع وتعديل بياناتها.
    </p>

    <div class="flex items-center gap-2">
        <input
            type="text"
            readonly
            value="{{ $hubUrl }}"
            dir="ltr"
            class="w-full rounded-lg border border-gray-300 bg-gray-50 px-3 py-2 text-xs text-gray-700 dark:border-white/15 dark:bg-white/5 dark:text-gray-200"
        >
        <x-filament::button
            type="button"
            color="gray"
            x-on:click="navigator.clipboard?.writeText(@js($hubUrl)); copied = true; setTimeout(() => copied = false, 2000)"
        >
            <span x-show="!copied">نسخ</span>
            <span x-show="copied" x-cloak>تم النسخ</span>
        </x-filament::button>
    </div>

    <div class="flex flex-wrap justify-center gap-2 pt-2">
        <x-filament::button tag="a" :href="$hubUrl" target="_blank" icon="heroicon-o-arrow-top-right-on-square">
            فتح صفحة البطاقة
        </x-filament::button>
        @if ($whatsappUrl)
            <x-filament::button tag="a" :href="$whatsappUrl" target="_blank" color="success" icon="heroicon-o-chat-bubble-left-right">
                إرسال عبر واتساب
            </x-filament::button>
        @endif
    </div>
</div>
