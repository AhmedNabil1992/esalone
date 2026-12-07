<?php

declare(strict_types=1);

namespace App\Actions\Tenant;

use App\Jobs\Tenant\RefreshCustomerWallet;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\SalonStation;
use App\Models\Tenant\Shift;
use App\Models\Tenant\SystemConfig;
use App\Models\Tenant\User;
use App\Scopes\BranchScope;
use App\Services\Tenant\LoyaltyVisits;
use App\Services\Tenant\SalonPromotionPricing;
use App\Support\Tenant\TenantClock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use LogicException;

class CheckoutAppointmentAction
{
    public function __construct(
        private readonly CreateDirectSaleAction $createDirectSaleAction,
        private readonly RecordAppointmentCommissionAction $recordAppointmentCommissionAction,
    ) {}

    public function execute(
        Appointment $appointment,
        ?int $cashBoxId = null,
        float $discountAmount = 0,
        ?float $paidAmount = null,
    ): Invoice {
        $actor = Auth::user();

        if (! $actor instanceof User) {
            throw new AuthorizationException('سجّل الدخول قبل تحصيل قيمة الموعد.');
        }

        return DB::transaction(function () use ($appointment, $actor, $cashBoxId, $discountAmount, $paidAmount): Invoice {
            $lockedAppointment = Appointment::query()
                ->withoutGlobalScope(BranchScope::class)
                ->lockForUpdate()
                ->whereKey($appointment->getKey())
                ->firstOrFail();

            if (! $actor->hasAnyRole(['owner', 'super_admin', 'Admin'])
                && ! in_array((int) $lockedAppointment->branch_id, $actor->assignedBranchIds(), true)) {
                throw new AuthorizationException('لا تملك صلاحية تحصيل موعد هذا الفرع.');
            }

            if ($lockedAppointment->invoice_id) {
                return $lockedAppointment->invoice()->firstOrFail();
            }

            if ($lockedAppointment->status !== 'completed') {
                throw ValidationException::withMessages([
                    'appointment' => 'أكمل الخدمة قبل تحصيل قيمتها.',
                ]);
            }

            if (! Shift::currentOpenShift((int) $lockedAppointment->branch_id)) {
                throw ValidationException::withMessages([
                    'appointment' => 'افتح وردية في فرع الموعد قبل التحصيل.',
                ]);
            }

            $appointmentItems = $lockedAppointment->items()->with('salonService.catalogItem')->get();

            if ($appointmentItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'appointment' => 'لا توجد خدمات مسجلة على هذا الموعد.',
                ]);
            }

            $items = [];
            $promoServices = [];
            $packageIds = [];

            foreach ($appointmentItems as $appointmentItem) {
                $service = $appointmentItem->salonService;

                if (! $service || ! $service->catalogItem) {
                    throw ValidationException::withMessages([
                        'appointment' => 'تعذر تجهيز أحد خدمات الموعد للبيع. راجع إعدادات قائمة الخدمات.',
                    ]);
                }

                $unitPrice = (float) $appointmentItem->unit_price;
                $catalogItemId = (int) $service->catalogItem->getKey();

                $items[] = [
                    'catalog_item_id' => $catalogItemId,
                    'quantity' => 1,
                    'unit_price' => $unitPrice,
                    'total_amount' => $unitPrice,
                    'subject_name' => (string) $appointmentItem->service_name,
                ];

                if ($appointmentItem->salon_package_id !== null) {
                    $packageIds[] = (int) $appointmentItem->salon_package_id;
                } else {
                    $promoServices[] = [
                        'id' => (int) $service->getKey(),
                        'name' => (string) $appointmentItem->service_name,
                        'price' => $unitPrice,
                    ];
                }
            }

            $distinctPackageIds = array_values(array_unique($packageIds));
            if ($distinctPackageIds !== [] && SalonPackage::tableExists()) {
                $packages = SalonPackage::query()
                    ->withoutGlobalScope(BranchScope::class)
                    ->whereIn('id', $distinctPackageIds)
                    ->with('catalogItem.components')
                    ->get();

                foreach ($packages as $package) {
                    if ($package->catalogItem && $package->catalogItem->components->isNotEmpty()) {
                        $items[] = [
                            'catalog_item_id' => (int) $package->catalogItem->getKey(),
                            'quantity' => 1,
                            'unit_price' => 0.0,
                            'total_amount' => 0.0,
                            'subject_name' => 'خامات باكدج: '.$package->name,
                        ];
                    }
                }
            }

            $connection = tenancy()->initialized ? 'tenant' : config('database.default');
            if (Schema::connection($connection)->hasTable('appointment_retail_items')) {
                $retailItems = $lockedAppointment->retailItems()->get();
                foreach ($retailItems as $retailItem) {
                    $qty = max(1, (int) $retailItem->quantity);
                    $unitPrice = (float) $retailItem->unit_price;
                    $items[] = [
                        'catalog_item_id' => (int) $retailItem->catalog_item_id,
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                        'total_amount' => round($unitPrice * $qty, 2),
                        'subject_name' => (string) $retailItem->item_name,
                    ];
                }
            }

            $customerLevelId = null;
            if ($lockedAppointment->customer_id) {
                $customer = Customer::with('level')->find($lockedAppointment->customer_id);
                if ($customer && $customer->level && $customer->level->is_active) {
                    $customerLevelId = (int) $customer->level->id;
                }
            }

            $promoQuote = $promoServices !== []
                ? app(SalonPromotionPricing::class)->quote(
                    (int) $lockedAppointment->branch_id,
                    $promoServices,
                    app(TenantClock::class)->nowLocal(),
                    $customerLevelId,
                )
                : [
                    'subtotal' => 0.0,
                    'discount_amount' => 0.0,
                    'net_amount' => 0.0,
                    'reason' => null,
                    'applications' => [],
                ];

            $activeBranchId = session('active_branch_id');
            session(['active_branch_id' => (int) $lockedAppointment->branch_id]);

            try {
                $sale = $this->createDirectSaleAction->execute(
                    items: $items,
                    customerId: $lockedAppointment->customer_id ? (int) $lockedAppointment->customer_id : null,
                    cashBoxId: $cashBoxId,
                    discountAmount: $discountAmount,
                    actor: $actor,
                    paidAmount: $paidAmount,
                    promotionDiscountAmount: (float) $promoQuote['discount_amount'],
                    promotionDiscountReason: $promoQuote['reason'],
                    depositAmount: (float) ($lockedAppointment->deposit_amount ?? 0),
                );
            } finally {
                if ($activeBranchId === null) {
                    session()->forget('active_branch_id');
                } else {
                    session(['active_branch_id' => $activeBranchId]);
                }
            }

            $invoice = $sale['invoice'] ?? null;

            if (! $invoice instanceof Invoice) {
                throw new LogicException('Appointment checkout did not return an invoice.');
            }

            $lockedAppointment->forceFill(['invoice_id' => $invoice->getKey()])->save();

            $applicationsTableExists = tenancy()->initialized
                ? Schema::connection('tenant')->hasTable('invoice_promotion_applications')
                : Schema::hasTable('invoice_promotion_applications');

            if ($applicationsTableExists) {
                foreach ($promoQuote['applications'] as $sequence => $application) {
                    DB::connection('tenant')->table('invoice_promotion_applications')->insert([
                        'invoice_id' => $invoice->getKey(),
                        'offer_id' => $application['offer_id'],
                        'sequence' => $sequence,
                        'discount_amount' => $application['discount_amount'],
                        'bonus_points' => 0,
                        'terms' => json_encode($application['terms'], JSON_THROW_ON_ERROR),
                    ]);
                }
            }

            $this->recordAppointmentCommissionAction->execute($lockedAppointment, $invoice);

            if (Schema::connection($connection)->hasTable('salon_stations')) {
                $stationIds = collect([
                    $lockedAppointment->salon_station_id,
                    ...$appointmentItems->pluck('salon_station_id')->all(),
                ])->filter()->map(fn ($id): int => (int) $id)->unique()->values();

                foreach ($stationIds as $stationId) {
                    $hasOtherActive = Appointment::withoutGlobalScope(BranchScope::class)
                        ->where('salon_station_id', $stationId)
                        ->where('id', '!=', $lockedAppointment->getKey())
                        ->where('status', 'in_progress')
                        ->exists();

                    if (! $hasOtherActive) {
                        SalonStation::query()
                            ->withoutGlobalScope(BranchScope::class)
                            ->whereKey($stationId)
                            ->where('status', 'occupied')
                            ->update(['status' => 'available']);
                    }
                }
            }

            if ($lockedAppointment->customer_id) {
                if (in_array(SystemConfig::get('sys_loyalty_visits_enabled', '0'), ['1', 1, true], true)) {
                    app(LoyaltyVisits::class)->record($invoice, (float) $invoice->final_amount);
                }

                RefreshCustomerWallet::schedule((int) $lockedAppointment->customer_id);
            }

            return $invoice;
        });
    }
}
