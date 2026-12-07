<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Appointment;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SystemConfig;
use App\Scopes\BranchScope;
use App\Support\Tenant\TenantLocale;
use Illuminate\Support\Facades\DB;

final class LoyaltySummary
{
    /** @return array{name: string, balance: string, debt: string, points: string, salon_visits: int, upcoming_appointments: int, tier: string, customer_level_id: int|null, wallet_balance_label: string, wallet_balance_value: string} */
    public function forCustomer(int $customerId): array
    {
        abort_unless(tenancy()->initialized, 404);

        $customer = Customer::on('tenant')->where('is_active', true)->findOrFail($customerId);
        $connection = DB::connection('tenant');
        $visitsEnabled = in_array(SystemConfig::get('sys_loyalty_visits_enabled', '0'), ['1', 1, true], true);
        $visits = $visitsEnabled
            ? $connection->table('loyalty_visits')->where('customer_id', $customerId)->count()
            : 0;
        $upcomingAppointments = Appointment::withoutGlobalScope(BranchScope::class)
            ->where('customer_id', $customerId)
            ->whereIn('status', Appointment::RESERVED_STATUSES)
            ->where('end_at', '>=', now()->subHour())
            ->count();
        $balance = number_format(max(0, (float) $customer->balance), 2, '.', '');
        $debt = number_format(max(0, -(float) $customer->balance), 2, '.', '');
        $hasDebt = (float) $debt > 0;
        $showDebt = in_array(SystemConfig::get('sys_wallet_show_debt', '0'), ['1', 1, true], true);

        $currencySymbol = TenantLocale::currencySymbol();

        return [
            'name' => (string) $customer->name,
            'balance' => $balance,
            'debt' => $debt,
            'wallet_balance_label' => $hasDebt ? 'مبلغ مستحق' : 'الرصيد المتاح',
            'wallet_balance_value' => $hasDebt
                ? ($showDebt ? $debt.' '.$currencySymbol : 'التفاصيل في حسابك')
                : $balance.' '.$currencySymbol,
            'tier' => (string) ($customer->level?->is_active ? $customer->level->name : GoogleWalletDesign::defaultTierLabel()),
            'customer_level_id' => $customer->level?->is_active ? $customer->customer_level_id : null,
            'points' => number_format((float) $customer->points, 2, '.', ''),
            'salon_visits' => $visits,
            'upcoming_appointments' => $upcomingAppointments,
        ];
    }
}
