<?php

declare(strict_types=1);

namespace App\Actions\Tenant;

use App\Jobs\Tenant\RefreshCustomerWallet;
use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerCredit;
use App\Models\Tenant\SystemConfig;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RedeemCustomerPointsAction
{
    public function execute(int $customerId, float $pointsToRedeem, bool $fromAdministration = false): CustomerCredit
    {
        abort_unless(tenancy()->initialized, 403);

        $credit = DB::connection('tenant')->transaction(function () use ($customerId, $pointsToRedeem, $fromAdministration): CustomerCredit {
            $customer = Customer::on('tenant')->whereKey($customerId)->lockForUpdate()->firstOrFail();
            abort_unless($customer->is_active, 403);

            $allowDebtors = in_array(SystemConfig::get('sys_loyalty_allow_debtors', '1'), ['1', 1, true], true);
            if (! $fromAdministration && ! $allowDebtors && (float) $customer->balance < 0) {
                throw ValidationException::withMessages(['points' => 'لا يمكن استبدال النقاط مع وجود مديونية على الحساب.']);
            }

            if (! is_finite($pointsToRedeem) || $pointsToRedeem < 1 || $pointsToRedeem > (float) $customer->points) {
                throw ValidationException::withMessages(['points' => 'النقاط المطلوبة أكبر من الرصيد المتاح أو غير صالحة.']);
            }

            $rate = (float) SystemConfig::on('tenant')->where('key', 'sys_customer_points_redeem_ratio')->value('value');
            if (! is_finite($rate) || $rate <= 0) {
                $rate = 10;
            }
            $convertiblePoints = floor($pointsToRedeem / $rate) * $rate;
            if ($convertiblePoints <= 0) {
                throw ValidationException::withMessages(['points' => "أقل عدد نقاط يمكن استبداله هو {$rate}."]);
            }

            $moneyToAdd = round($convertiblePoints / $rate, 2);
            $balanceBefore = (float) $customer->balance;
            $balanceAfter = round($balanceBefore + $moneyToAdd, 2);
            $customer->update([
                'points' => round((float) $customer->points - $convertiblePoints, 2),
                'balance' => $balanceAfter,
            ]);

            $activeBranch = $fromAdministration ? session('active_branch_id') : null;

            return CustomerCredit::on('tenant')->create([
                ...((is_numeric($activeBranch) && (int) $activeBranch > 0) ? ['branch_id' => (int) $activeBranch] : []),
                'customer_id' => $customer->id,
                'user_id' => auth()->guard('web')->id() ?? User::on('tenant')->orderBy('id')->value('id'),
                'type' => 'redeem',
                'amount' => $moneyToAdd,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'description' => 'تحويل نقاط العميل إلى رصيد ('.$convertiblePoints.' نقطة) '.($fromAdministration ? 'بواسطة الإدارة' : 'عبر البوابة الإلكترونية'),
            ]);
        }, 3);

        RefreshCustomerWallet::schedule($customerId);

        return $credit;
    }
}
