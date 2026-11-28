@php
    $overview = [
        ['label' => 'الفواتير المستفيدة', 'value' => number_format($results['invoice_count']), 'icon' => 'heroicon-o-receipt-percent'],
        ['label' => 'إجمالي خصم العرض', 'value' => number_format($results['discount_total'], 2), 'unit' => 'ج.م', 'icon' => 'heroicon-o-banknotes'],
        ['label' => 'عميلات عدن في يوم لاحق', 'value' => number_format($results['returning_customers']), 'icon' => 'heroicon-o-arrow-path'],
        ['label' => 'نقاط المكافآت الممنوحة', 'value' => number_format($results['bonus_points']), 'unit' => 'نقطة', 'icon' => 'heroicon-o-sparkles'],
    ];
    $alerts = $results['alerts'];
    $delivery = [
        ['label' => 'قَبِلها المزود', 'value' => $alerts['sent'] ?? 0, 'color' => 'success'],
        ['label' => 'قيد الإرسال', 'value' => ($alerts['pending'] ?? 0) + ($alerts['sending'] ?? 0), 'color' => 'info'],
        ['label' => 'تجاوزت الحد اليومي', 'value' => $alerts['rate_limited'] ?? 0, 'color' => 'warning'],
        ['label' => 'رفضها المزود', 'value' => $alerts['failed'] ?? 0, 'color' => 'danger'],
        ['label' => 'تعذّر تأكيد الإرسال', 'value' => $alerts['unconfirmed'] ?? 0, 'color' => 'warning'],
        ['label' => 'تم تخطّيها', 'value' => $alerts['skipped'] ?? 0, 'color' => 'gray'],
    ];
@endphp

<div class="space-y-6" dir="rtl">
    <dl class="grid overflow-hidden rounded-xl bg-gray-50 ring-1 ring-gray-950/5 sm:grid-cols-2 lg:grid-cols-4 sm:divide-x dark:bg-white/5 dark:ring-white/10" aria-label="أثر العرض">
        @foreach ($overview as $metric)
            <div class="flex min-w-0 flex-col gap-4 border-b border-gray-200/80 px-5 py-5 last:border-b-0 sm:border-b-0 dark:border-white/10">
                <dt class="flex items-center gap-3 text-sm font-medium text-gray-700 dark:text-gray-200">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-100 text-primary-700 dark:bg-primary-500/15 dark:text-primary-300">
                        <x-filament::icon :icon="$metric['icon']" class="size-5" />
                    </span>
                    {{ $metric['label'] }}
                </dt>
                <dd class="text-3xl font-bold tracking-tight text-gray-950 tabular-nums dark:text-white">
                    <bdi>{{ $metric['value'] }}</bdi>
                    @isset($metric['unit'])
                        <span class="text-sm font-medium text-gray-600 dark:text-gray-300">{{ $metric['unit'] }}</span>
                    @endisset
                </dd>
            </div>
        @endforeach
    </dl>

    <section class="flex flex-col overflow-hidden rounded-xl ring-1 ring-gray-950/10 dark:ring-white/10" aria-labelledby="offer-wallet-heading">
        <header class="flex items-center gap-3 border-b border-gray-200 px-5 py-4 dark:border-white/10">
            <x-filament::icon icon="heroicon-o-bell" class="size-5 shrink-0 text-primary-600 dark:text-primary-400" />
            <h3 id="offer-wallet-heading" class="font-semibold text-gray-950 dark:text-white">إشعارات Wallet</h3>
        </header>
        @if ($alerts === [])
            <div class="flex flex-1 flex-col items-center justify-center gap-3 px-5 py-8 text-center">
                <span class="flex size-10 items-center justify-center rounded-full bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                    <x-filament::icon icon="heroicon-o-paper-airplane" class="size-5" />
                </span>
                <p class="text-sm font-medium text-gray-700 dark:text-gray-200">لم تُجدول إشعارات لهذا العرض بعد.</p>
            </div>
        @else
            <dl class="divide-y divide-gray-100 px-5 dark:divide-white/10">
                @foreach ($delivery as $status)
                    <div class="flex items-center justify-between gap-3 py-2.5">
                        <dt class="min-w-0"><x-filament::badge :color="$status['color']">{{ $status['label'] }}</x-filament::badge></dt>
                        <dd class="shrink-0 text-sm font-semibold text-gray-950 tabular-nums dark:text-white"><bdi>{{ number_format($status['value']) }}</bdi></dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </section>
</div>
