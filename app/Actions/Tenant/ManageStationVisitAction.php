<?php

declare(strict_types=1);

namespace App\Actions\Tenant;

use App\Models\Tenant\Appointment;
use App\Models\Tenant\AppointmentRetailItem;
use App\Models\Tenant\AppointmentService;
use App\Models\Tenant\CatalogItem;
use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\SalonService;
use App\Models\Tenant\SalonStation;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\User;
use App\Scopes\BranchScope;
use App\Support\Tenant\TenantClock;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageStationVisitAction
{
    public function __construct(
        private readonly SaveAppointmentAction $saveAppointmentAction,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function startWalkIn(SalonStation $station, array $data, User $actor): Appointment
    {
        $this->authorizeBranch($actor, (int) $station->branch_id);

        if (! $station->is_active || $station->status === 'maintenance') {
            throw ValidationException::withMessages([
                'salon_station_id' => 'هذه المحطة غير متاحة حالياً.',
            ]);
        }

        $hasActive = Appointment::withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $station->branch_id)
            ->where('salon_station_id', $station->getKey())
            ->where('status', 'in_progress')
            ->exists();

        if ($station->status === 'occupied' || $hasActive) {
            throw ValidationException::withMessages([
                'salon_station_id' => 'هذه المحطة مشغولة حالياً بزيارة أخرى.',
            ]);
        }

        $localNow = app(TenantClock::class)->nowLocal();

        return $this->saveAppointmentAction->execute([
            'branch_id' => (int) $station->branch_id,
            'salon_station_id' => $station->getKey(),
            'staff_member_id' => $data['staff_member_id'] ?? $station->default_staff_member_id,
            'customer_id' => $data['customer_id'] ?? null,
            'service_ids' => $data['service_ids'] ?? [],
            'package_ids' => $data['package_ids'] ?? [],
            'service_assignments' => $data['service_assignments'] ?? [],
            'start_at' => $localNow->format('Y-m-d H:i:s'),
            'status' => 'in_progress',
            'visit_type' => 'walk_in',
            'deposit_amount' => $data['deposit_amount'] ?? 0,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function seatAppointment(Appointment $appointment, SalonStation $station, ?int $staffMemberId, User $actor): Appointment
    {
        return DB::transaction(function () use ($appointment, $station, $staffMemberId, $actor): Appointment {
            $lockedAppointment = Appointment::query()
                ->withoutGlobalScope(BranchScope::class)
                ->lockForUpdate()
                ->whereKey($appointment->getKey())
                ->firstOrFail();

            $this->authorizeBranch($actor, (int) $lockedAppointment->branch_id);

            $lockedStation = SalonStation::query()
                ->withoutGlobalScope(BranchScope::class)
                ->lockForUpdate()
                ->whereKey($station->getKey())
                ->firstOrFail();

            if ((int) $lockedStation->branch_id !== (int) $lockedAppointment->branch_id) {
                throw ValidationException::withMessages([
                    'salon_station_id' => 'يجب اختيار كرسي أو غرفة من نفس فرع الموعد.',
                ]);
            }

            if (! $lockedStation->is_active || $lockedStation->status !== 'available') {
                throw ValidationException::withMessages([
                    'salon_station_id' => 'الكرسي أو الغرفة المحددة غير متاحة حالياً.',
                ]);
            }

            $resolvedStaffId = $staffMemberId ?? $lockedAppointment->staff_member_id ?? $lockedStation->default_staff_member_id;
            if ($resolvedStaffId !== null) {
                $this->validateStaffInBranch($resolvedStaffId, (int) $lockedAppointment->branch_id);
            }

            $lockedAppointment->forceFill([
                'salon_station_id' => $lockedStation->getKey(),
                'staff_member_id' => $resolvedStaffId,
                'status' => 'in_progress',
                'started_at' => $lockedAppointment->started_at ?? now(),
            ])->save();

            $lockedAppointment->items()
                ->whereNull('staff_member_id')
                ->update([
                    'staff_member_id' => $resolvedStaffId,
                    'salon_station_id' => $lockedStation->getKey(),
                    'status' => 'in_progress',
                    'started_at' => now(),
                ]);

            $lockedAppointment->items()
                ->whereNull('salon_station_id')
                ->update(['salon_station_id' => $lockedStation->getKey()]);

            $lockedStation->update(['status' => 'occupied']);

            return $lockedAppointment->refresh()->load(['customer', 'staffMember', 'salonStation', 'items.staffMember', 'retailItems']);
        });
    }

    public function assignStaff(Appointment $appointment, ?int $staffMemberId, ?int $appointmentServiceId, User $actor): Appointment
    {
        return DB::transaction(function () use ($appointment, $staffMemberId, $appointmentServiceId, $actor): Appointment {
            $lockedAppointment = Appointment::query()
                ->withoutGlobalScope(BranchScope::class)
                ->lockForUpdate()
                ->whereKey($appointment->getKey())
                ->firstOrFail();

            $this->authorizeBranch($actor, (int) $lockedAppointment->branch_id);

            if ($lockedAppointment->invoice_id !== null) {
                throw ValidationException::withMessages([
                    'appointment' => 'لا يمكن تعديل الموظف بعد تحصيل الفاتورة.',
                ]);
            }

            if ($staffMemberId !== null) {
                $this->validateStaffInBranch($staffMemberId, (int) $lockedAppointment->branch_id);
            }

            if ($appointmentServiceId !== null) {
                /** @var AppointmentService $line */
                $line = $lockedAppointment->items()->whereKey($appointmentServiceId)->firstOrFail();
                $line->forceFill(['staff_member_id' => $staffMemberId])->save();

                if ($lockedAppointment->staff_member_id === null && $staffMemberId !== null) {
                    $lockedAppointment->forceFill(['staff_member_id' => $staffMemberId])->save();
                }
            } else {
                $lockedAppointment->forceFill(['staff_member_id' => $staffMemberId])->save();
                $lockedAppointment->items()->update(['staff_member_id' => $staffMemberId]);
            }

            return $lockedAppointment->refresh()->load(['customer', 'staffMember', 'salonStation', 'items.staffMember', 'retailItems']);
        });
    }

    public function transferStation(Appointment $appointment, SalonStation $targetStation, ?int $appointmentServiceId, User $actor): Appointment
    {
        return DB::transaction(function () use ($appointment, $targetStation, $appointmentServiceId, $actor): Appointment {
            $lockedAppointment = Appointment::query()
                ->withoutGlobalScope(BranchScope::class)
                ->lockForUpdate()
                ->whereKey($appointment->getKey())
                ->firstOrFail();

            $this->authorizeBranch($actor, (int) $lockedAppointment->branch_id);

            $lockedTarget = SalonStation::query()
                ->withoutGlobalScope(BranchScope::class)
                ->lockForUpdate()
                ->whereKey($targetStation->getKey())
                ->firstOrFail();

            if ((int) $lockedTarget->branch_id !== (int) $lockedAppointment->branch_id || ! $lockedTarget->is_active || $lockedTarget->status === 'maintenance') {
                throw ValidationException::withMessages([
                    'salon_station_id' => 'المحطة المستهدفة غير متاحة في هذا الفرع.',
                ]);
            }

            if ($lockedTarget->status === 'occupied') {
                throw ValidationException::withMessages([
                    'salon_station_id' => 'المحطة المستهدفة مشغولة حالياً.',
                ]);
            }

            $oldStationId = $lockedAppointment->salon_station_id ? (int) $lockedAppointment->salon_station_id : null;

            if ($appointmentServiceId !== null) {
                /** @var AppointmentService $line */
                $line = $lockedAppointment->items()->whereKey($appointmentServiceId)->firstOrFail();
                $oldLineStationId = $line->salon_station_id ? (int) $line->salon_station_id : $oldStationId;
                $line->forceFill(['salon_station_id' => $lockedTarget->getKey()])->save();
                $lockedAppointment->forceFill(['salon_station_id' => $lockedTarget->getKey()])->save();
                $oldStationId = $oldLineStationId;
            } else {
                $lockedAppointment->forceFill(['salon_station_id' => $lockedTarget->getKey()])->save();
                $lockedAppointment->items()->update(['salon_station_id' => $lockedTarget->getKey()]);
            }

            $lockedTarget->update(['status' => 'occupied']);

            if ($oldStationId !== null && $oldStationId !== (int) $lockedTarget->getKey()) {
                $this->releaseStationIfIdle($oldStationId, (int) $lockedAppointment->getKey());
            }

            return $lockedAppointment->refresh()->load(['customer', 'staffMember', 'salonStation', 'items.staffMember', 'retailItems']);
        });
    }

    /**
     * @param  list<int>  $serviceIds
     * @param  list<int>  $packageIds
     * @param  list<array{catalog_item_id: int, quantity: int, unit_price?: float}>  $retailItems
     */
    public function addItemsToVisit(
        Appointment $appointment,
        array $serviceIds,
        array $packageIds,
        array $retailItems,
        User $actor,
        ?int $staffMemberId = null,
    ): Appointment {
        return DB::transaction(function () use ($appointment, $serviceIds, $packageIds, $retailItems, $actor, $staffMemberId): Appointment {
            $lockedAppointment = Appointment::query()
                ->withoutGlobalScope(BranchScope::class)
                ->lockForUpdate()
                ->whereKey($appointment->getKey())
                ->firstOrFail();

            $this->authorizeBranch($actor, (int) $lockedAppointment->branch_id);

            if ($lockedAppointment->invoice_id !== null) {
                throw ValidationException::withMessages([
                    'appointment' => 'لا يمكن إضافة بنود بعد إصدار الفاتورة.',
                ]);
            }

            $branchId = (int) $lockedAppointment->branch_id;
            $effectiveStaffId = $staffMemberId ?? $lockedAppointment->staff_member_id;
            if ($effectiveStaffId !== null) {
                $this->validateStaffInBranch($effectiveStaffId, $branchId);
            }

            foreach ($serviceIds as $serviceId) {
                $service = SalonService::query()
                    ->withoutGlobalScope(BranchScope::class)
                    ->where('branch_id', $branchId)
                    ->where('is_active', true)
                    ->findOrFail((int) $serviceId);

                $lockedAppointment->items()->create([
                    'salon_service_id' => $service->getKey(),
                    'staff_member_id' => $effectiveStaffId,
                    'salon_station_id' => $lockedAppointment->salon_station_id,
                    'salon_package_id' => null,
                    'service_name' => $service->name,
                    'duration_minutes' => (int) $service->duration_minutes,
                    'unit_price' => (float) $service->price,
                    'status' => $lockedAppointment->status === 'in_progress' ? 'in_progress' : 'pending',
                ]);
            }

            foreach ($packageIds as $packageId) {
                $package = SalonPackage::query()
                    ->withoutGlobalScope(BranchScope::class)
                    ->where('branch_id', $branchId)
                    ->where('is_active', true)
                    ->findOrFail((int) $packageId);

                foreach ($package->allocatedServicePrices() as $allocated) {
                    $service = $allocated['service'];
                    $lockedAppointment->items()->create([
                        'salon_service_id' => $service->getKey(),
                        'staff_member_id' => $effectiveStaffId,
                        'salon_station_id' => $lockedAppointment->salon_station_id,
                        'salon_package_id' => $package->getKey(),
                        'service_name' => $service->name.' ('.$package->name.')',
                        'duration_minutes' => (int) $service->duration_minutes,
                        'unit_price' => $allocated['unit_price'],
                        'status' => $lockedAppointment->status === 'in_progress' ? 'in_progress' : 'pending',
                    ]);
                }
            }

            foreach ($retailItems as $retailRow) {
                $qty = max(1, $retailRow['quantity']);
                $catalogItem = CatalogItem::query()
                    ->where('is_active', true)
                    ->findOrFail((int) $retailRow['catalog_item_id']);

                $unitPrice = isset($retailRow['unit_price'])
                    ? round(max(0.0, (float) $retailRow['unit_price']), 2)
                    : $catalogItem->getEffectiveSalePrice($branchId, 'direct_sale');

                AppointmentRetailItem::query()->create([
                    'appointment_id' => $lockedAppointment->getKey(),
                    'catalog_item_id' => $catalogItem->getKey(),
                    'item_name' => $catalogItem->name,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                ]);
            }

            $servicesDuration = (int) $lockedAppointment->items()->sum('duration_minutes');
            $servicesTotal = (float) $lockedAppointment->items()->sum('unit_price');
            $retailTotal = (float) $lockedAppointment->retailItems()
                ->selectRaw('COALESCE(SUM(quantity * unit_price), 0) as total')
                ->value('total');

            $lockedAppointment->forceFill([
                'duration_minutes' => max(1, $servicesDuration),
                'total_price' => round($servicesTotal + $retailTotal, 2),
                'end_at' => Carbon::parse($lockedAppointment->start_at)->addMinutes(max(1, $servicesDuration)),
            ])->save();

            return $lockedAppointment->refresh()->load(['customer', 'staffMember', 'salonStation', 'items.staffMember', 'retailItems']);
        });
    }

    public function completeVisit(Appointment $appointment, User $actor): Appointment
    {
        return DB::transaction(function () use ($appointment, $actor): Appointment {
            $lockedAppointment = Appointment::query()
                ->withoutGlobalScope(BranchScope::class)
                ->lockForUpdate()
                ->whereKey($appointment->getKey())
                ->firstOrFail();

            $this->authorizeBranch($actor, (int) $lockedAppointment->branch_id);

            $now = now();
            $lockedAppointment->forceFill([
                'status' => 'completed',
                'completed_at' => $lockedAppointment->completed_at ?? $now,
            ])->save();

            $lockedAppointment->items()
                ->whereIn('status', ['pending', 'in_progress'])
                ->update([
                    'status' => 'completed',
                    'completed_at' => $now,
                ]);

            $stationIds = collect([
                $lockedAppointment->salon_station_id,
                ...$lockedAppointment->items()->pluck('salon_station_id')->all(),
            ])->filter()->map(fn ($id): int => (int) $id)->unique()->values();

            foreach ($stationIds as $stationId) {
                $this->releaseStationIfIdle($stationId, (int) $lockedAppointment->getKey());
            }

            return $lockedAppointment->refresh()->load(['customer', 'staffMember', 'salonStation', 'items.staffMember', 'retailItems']);
        });
    }

    private function releaseStationIfIdle(int $stationId, int $excludeAppointmentId): void
    {
        $hasOtherActive = Appointment::withoutGlobalScope(BranchScope::class)
            ->where('salon_station_id', $stationId)
            ->where('id', '!=', $excludeAppointmentId)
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

    private function validateStaffInBranch(int $staffMemberId, int $branchId): void
    {
        $exists = StaffMember::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->whereKey($staffMemberId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'staff_member_id' => 'الموظف المختار غير متاح في هذا الفرع.',
            ]);
        }
    }

    private function authorizeBranch(User $actor, int $branchId): void
    {
        if (! $actor->hasAnyRole(['owner', 'super_admin', 'Admin'])
            && ! in_array($branchId, $actor->assignedBranchIds(), true)) {
            throw new AuthorizationException('لا تملك صلاحية إدارة تشغيل هذا الفرع.');
        }
    }
}
