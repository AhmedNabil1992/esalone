<?php

namespace App\Actions\Tenant;

use App\Jobs\Tenant\RefreshCustomerWallet;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\MarketHistory;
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

    public function execute(Appointment $appointment): Invoice
    {
        $actor = Auth::user();

        if (! $actor instanceof User) {
            throw new AuthorizationException('سجّل الدخول قبل تحصيل قيمة الموعد.');
        }

        return DB::transaction(function () use ($appointment, $actor): Invoice {
            $lockedAppointment = Appointment::query()
                ->withoutGlobalScope(BranchScope::class)
                ->lockForUpdate()
                ->findOrFail($appointment->getKey());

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
            $catalogItemNames = [];
            $promoServices = [];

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
                ];
                $catalogItemNames[$catalogItemId] = $appointmentItem->service_name;
                $promoServices[] = [
                    'id' => (int) $service->getKey(),
                    'name' => (string) $appointmentItem->service_name,
                    'price' => $unitPrice,
                ];
            }

            $customerLevelId = null;
            if ($lockedAppointment->customer_id) {
                $customer = Customer::with('level')->find($lockedAppointment->customer_id);
                if ($customer && $customer->level && $customer->level->is_active) {
                    $customerLevelId = (int) $customer->level->id;
                }
            }

            $promoQuote = app(SalonPromotionPricing::class)->quote(
                (int) $lockedAppointment->branch_id,
                $promoServices,
                app(TenantClock::class)->nowLocal(),
                $customerLevelId,
            );

            $activeBranchId = session('active_branch_id');
            session(['active_branch_id' => (int) $lockedAppointment->branch_id]);

            try {
                $sale = $this->createDirectSaleAction->execute(
                    items: $items,
                    customerId: $lockedAppointment->customer_id ? (int) $lockedAppointment->customer_id : null,
                    actor: $actor,
                    promotionDiscountAmount: (float) $promoQuote['discount_amount'],
                    promotionDiscountReason: $promoQuote['reason'],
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

            foreach ($catalogItemNames as $catalogItemId => $serviceName) {
                MarketHistory::query()
                    ->where('invoice_no', $invoice->invoice_no)
                    ->where('catalog_item_id', $catalogItemId)
                    ->update(['subject_name' => $serviceName]);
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
