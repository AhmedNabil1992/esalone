<?php

declare(strict_types=1);

namespace App\Filament\Customer\Widgets;

use App\Models\Tenant\Invoice;
use App\Scopes\BranchScope;
use App\Services\Tenant\LoyaltySummary;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class CustomerBalance extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $user = Auth::guard('customer')->user();
        $customerId = $user?->id;
        $loyalty = $customerId && tenancy()->initialized
            ? app(LoyaltySummary::class)->forCustomer((int) $customerId)
            : null;
        $hasDebt = (float) ($loyalty['debt'] ?? 0) > 0;

        $invoicesCount = $customerId
            ? Invoice::withoutGlobalScope(BranchScope::class)->where('customer_id', $customerId)->count()
            : 0;

        return [
            Stat::make($hasDebt ? 'مبلغ مستحق' : 'رصيد متاح', ($hasDebt ? $loyalty['debt'] : ($loyalty['balance'] ?? '0.00')).' ج.م')
                ->color($hasDebt ? 'danger' : 'success')
                ->icon('heroicon-o-currency-dollar'),
            Stat::make('نقاط الولاء', number_format((float) ($user->points ?? 0), 0).' نقطة')
                ->description('المتاحة للتحويل')
                ->color('warning')
                ->icon('heroicon-o-star'),
            Stat::make('زيارات الصالون', (string) ($loyalty['salon_visits'] ?? 0)),
            Stat::make('المواعيد القادمة', (string) ($loyalty['upcoming_appointments'] ?? 0))
                ->description('مواعيد الصالون المسجلة')
                ->color('primary')
                ->icon('heroicon-o-calendar-days'),
            Stat::make('عدد الفواتير', (string) $invoicesCount)
                ->description('إجمالي عملياتك المسجلة')
                ->color('info')
                ->icon('heroicon-o-receipt-percent'),
        ];
    }
}
