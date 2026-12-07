<?php

declare(strict_types=1);

namespace App\Actions\Tenant;

use App\Models\Tenant\Appointment;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\StaffCommission;
use App\Models\Tenant\StaffMember;
use App\Scopes\BranchScope;

class RecordAppointmentCommissionAction
{
    public function execute(Appointment $appointment, Invoice $invoice): ?StaffCommission
    {
        if ((int) $invoice->branch_id !== (int) $appointment->branch_id
            || (float) $invoice->remain_amount > 0
            || (float) $invoice->paid_amount < (float) $invoice->final_amount) {
            return null;
        }

        $items = $appointment->items()->get();
        $grossServicesTotal = round((float) $items->sum('unit_price'), 2);
        $invoiceSubtotal = (float) $invoice->subtotal;
        $netInvoiceRevenue = round(max(0.0, $invoiceSubtotal - (float) $invoice->discount_amount), 2);

        if ($netInvoiceRevenue <= 0) {
            return null;
        }

        // If invoice includes retail items alongside services, calculate commission only on net services share.
        $netServiceBase = $grossServicesTotal > 0 && $invoiceSubtotal > $grossServicesTotal
            ? round($netInvoiceRevenue * ($grossServicesTotal / $invoiceSubtotal), 2)
            : $netInvoiceRevenue;

        $groupedByStaff = [];
        foreach ($items as $item) {
            $staffId = $item->staff_member_id ?? $appointment->staff_member_id;
            if ($staffId === null) {
                continue;
            }
            $staffId = (int) $staffId;
            $groupedByStaff[$staffId] = round(($groupedByStaff[$staffId] ?? 0.0) + (float) $item->unit_price, 2);
        }

        if ($groupedByStaff === [] && $appointment->staff_member_id !== null) {
            $groupedByStaff[(int) $appointment->staff_member_id] = $grossServicesTotal;
        }

        if ($groupedByStaff === []) {
            return null;
        }

        $staffMembers = StaffMember::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $appointment->branch_id)
            ->whereIn('id', array_keys($groupedByStaff))
            ->get()
            ->keyBy('id');

        $staffCount = count($groupedByStaff);
        $allocatedBase = 0.0;
        $index = 0;
        $firstCommission = null;

        foreach ($groupedByStaff as $staffId => $staffGross) {
            $index++;
            $staffMember = $staffMembers->get($staffId);
            if (! $staffMember) {
                continue;
            }

            if ($staffCount === 1) {
                $commissionBase = $netServiceBase;
            } elseif ($index === $staffCount) {
                $commissionBase = round(max(0.0, $netServiceBase - $allocatedBase), 2);
            } elseif ($grossServicesTotal > 0) {
                $commissionBase = round($netServiceBase * ($staffGross / $grossServicesTotal), 2);
            } else {
                $commissionBase = round($netServiceBase / $staffCount, 2);
            }

            $allocatedBase = round($allocatedBase + $commissionBase, 2);
            $rate = (float) $staffMember->commission_rate;

            if ($rate <= 0 || $commissionBase <= 0) {
                continue;
            }

            $commission = StaffCommission::query()
                ->withoutGlobalScope(BranchScope::class)
                ->firstOrCreate(
                    [
                        'appointment_id' => $appointment->getKey(),
                        'staff_member_id' => $staffMember->getKey(),
                    ],
                    [
                        'branch_id' => $appointment->branch_id,
                        'invoice_id' => $invoice->getKey(),
                        'commission_rate' => $rate,
                        'commission_base' => $commissionBase,
                        'amount' => round($commissionBase * $rate / 100, 2),
                    ],
                );

            $firstCommission ??= $commission;
        }

        return $firstCommission;
    }
}
