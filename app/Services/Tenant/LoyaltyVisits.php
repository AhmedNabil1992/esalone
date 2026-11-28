<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Invoice;
use App\Models\Tenant\SystemConfig;
use App\Support\Tenant\TenantClock;
use Illuminate\Support\Facades\DB;

final class LoyaltyVisits
{
    public function record(Invoice $invoice, float $eligibleAmount): bool
    {
        if (! tenancy()->initialized || ! $invoice->customer_id || $eligibleAmount <= 0
            || $eligibleAmount < (float) SystemConfig::get('sys_loyalty_visit_minimum', 0)) {
            return false;
        }

        $database = DB::connection('tenant');
        $customer = $database->table('customers')->where('id', $invoice->customer_id)->lockForUpdate()->first();
        $date = now(app(TenantClock::class)->timezone())->toDateString();
        $visits = $database->table('loyalty_visits');
        if (in_array(SystemConfig::get('sys_loyalty_visit_daily_limit', '1'), ['1', 1, true], true)
            && (clone $visits)->where('customer_id', $invoice->customer_id)->where('visited_on', $date)->exists()) {
            return false;
        }

        $recorded = $visits->insertOrIgnore([
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'visited_on' => $date,
            'eligible_amount' => $eligibleAmount,
        ]) === 1;

        $threshold = (int) SystemConfig::get('sys_loyalty_visit_reward_threshold', 0);
        $bonusPoints = (int) SystemConfig::get('sys_loyalty_visit_reward_points', 0);
        $allowDebtors = in_array(SystemConfig::get('sys_loyalty_allow_debtors', '1'), ['1', 1, true], true);

        if ($recorded && $threshold > 0 && $bonusPoints > 0 && $customer
            && ($allowDebtors || (float) $customer->balance >= 0)
            && $visits->where('customer_id', $invoice->customer_id)->count() % $threshold === 0) {
            $inserted = $database->table('invoice_promotion_applications')->insertOrIgnore([
                'invoice_id' => $invoice->id,
                'offer_id' => 0,
                'sequence' => 0,
                'discount_amount' => 0,
                'bonus_points' => $bonusPoints,
                'terms' => json_encode(['kind' => 'visit_milestone', 'threshold' => $threshold], JSON_THROW_ON_ERROR),
            ]);
            if ($inserted === 1) {
                $database->table('customers')->where('id', $invoice->customer_id)
                    ->update(['points' => round((float) $customer->points + $bonusPoints, 2)]);
            }
        }

        return $recorded;
    }
}
