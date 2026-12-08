<?php

declare(strict_types=1);

namespace App\Actions\Tenant;

use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\SalonService;
use App\Models\Tenant\SalonStation;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\User;
use App\Scopes\BranchScope;
use App\Services\Tenant\BookingScheduleGuard;
use App\Support\Tenant\TenantClock;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveAppointmentAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Appointment $appointment = null): Appointment
    {
        $validated = Validator::make($data, [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'staff_member_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')],
            'salon_station_id' => ['nullable', 'integer', Rule::exists('salon_stations', 'id')],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['required', 'integer', Rule::exists('salon_services', 'id')],
            'package_ids' => ['nullable', 'array'],
            'package_ids.*' => ['required', 'integer', Rule::exists('salon_packages', 'id')],
            'service_assignments' => ['nullable', 'array'],
            'start_at' => ['required', 'date'],
            'status' => ['required', Rule::in(['requested', 'scheduled', 'confirmed', 'in_progress', 'completed', 'cancelled', 'no_show'])],
            'visit_type' => ['nullable', Rule::in(['appointment', 'walk_in'])],
            'deposit_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ])->validate();

        $serviceIds = array_values(array_map('intval', $validated['service_ids'] ?? []));
        $packageIds = array_values(array_map('intval', $validated['package_ids'] ?? []));

        if ($serviceIds === [] && $packageIds === []) {
            throw ValidationException::withMessages([
                'service_ids' => 'اختر خدمة واحدة أو باكدج واحد على الأقل.',
            ]);
        }

        $visitType = (string) ($validated['visit_type'] ?? 'appointment');
        if ($visitType !== 'walk_in' && empty($validated['staff_member_id'])) {
            throw ValidationException::withMessages([
                'staff_member_id' => 'يرجى تحديد الموظف المسؤول عن الموعد.',
            ]);
        }

        $actor = Auth::user();

        if (! $actor instanceof User) {
            throw new AuthorizationException('سجّل الدخول قبل إنشاء موعد.');
        }

        $branchId = (int) $validated['branch_id'];

        if (! $actor->hasAnyRole(['owner', 'super_admin', 'Admin'])
            && ! in_array($branchId, $actor->assignedBranchIds(), true)) {
            throw new AuthorizationException('لا تملك صلاحية إدارة مواعيد هذا الفرع.');
        }

        return DB::transaction(function () use ($validated, $appointment, $actor, $branchId, $serviceIds, $packageIds, $visitType): Appointment {
            $branch = Branch::query()->where('is_active', true)->findOrFail($branchId);

            $staffMember = null;
            if (! empty($validated['staff_member_id'])) {
                $staffMember = StaffMember::query()
                    ->withoutGlobalScope(BranchScope::class)
                    ->where('branch_id', $branchId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->findOrFail((int) $validated['staff_member_id']);
            }

            $station = null;
            if (! empty($validated['salon_station_id'])) {
                $station = SalonStation::query()
                    ->withoutGlobalScope(BranchScope::class)
                    ->where('branch_id', $branchId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->findOrFail((int) $validated['salon_station_id']);

                if ($station->status === 'maintenance') {
                    throw ValidationException::withMessages([
                        'salon_station_id' => 'الكرسي أو الغرفة المحددة قيد الصيانة حالياً.',
                    ]);
                }
            }

            $uniqueServiceIds = array_values(array_unique($serviceIds));
            $servicesById = $uniqueServiceIds !== []
                ? SalonService::query()
                    ->withoutGlobalScope(BranchScope::class)
                    ->where('branch_id', $branchId)
                    ->where('is_active', true)
                    ->whereIn('id', $uniqueServiceIds)
                    ->get()
                    ->keyBy('id')
                : collect();

            if ($servicesById->count() !== count($uniqueServiceIds)) {
                throw ValidationException::withMessages([
                    'service_ids' => 'اختر خدمات نشطة تابعة للفرع المحدد.',
                ]);
            }

            $uniquePackageIds = array_values(array_unique($packageIds));
            $packagesById = $uniquePackageIds !== []
                ? SalonPackage::query()
                    ->withoutGlobalScope(BranchScope::class)
                    ->where('branch_id', $branchId)
                    ->where('is_active', true)
                    ->whereIn('id', $uniquePackageIds)
                    ->with('packageServices.salonService')
                    ->get()
                    ->keyBy('id')
                : collect();

            if ($packagesById->count() !== count($uniquePackageIds)) {
                throw ValidationException::withMessages([
                    'package_ids' => 'اختر باكدجات نشطة تابعة للفرع المحدد.',
                ]);
            }

            $lockedAppointment = $appointment
                ? Appointment::query()
                    ->withoutGlobalScope(BranchScope::class)
                    ->lockForUpdate()
                    ->whereKey((int) $appointment->getKey())
                    ->firstOrFail()
                : new Appointment;

            if (! $actor->hasAnyRole(['owner', 'super_admin', 'Admin'])
                && $lockedAppointment->exists
                && ! in_array((int) $lockedAppointment->branch_id, $actor->assignedBranchIds(), true)) {
                throw new AuthorizationException('لا تملك صلاحية إدارة موعد هذا الفرع.');
            }

            if ($lockedAppointment->invoice_id) {
                throw ValidationException::withMessages([
                    'appointment' => 'لا يمكن تعديل موعد بعد تحصيل قيمته.',
                ]);
            }

            $linePayloads = [];
            $durationMinutes = 0;
            $totalPrice = 0.0;
            $assignments = is_array($validated['service_assignments'] ?? null) ? $validated['service_assignments'] : [];

            foreach ($serviceIds as $serviceId) {
                /** @var SalonService $service */
                $service = $servicesById->get($serviceId);
                $lineAssignment = $assignments[$serviceId] ?? [];
                $lineStaffId = ! empty($lineAssignment['staff_member_id'])
                    ? (int) $lineAssignment['staff_member_id']
                    : $staffMember?->getKey();
                $lineStationId = ! empty($lineAssignment['salon_station_id'])
                    ? (int) $lineAssignment['salon_station_id']
                    : $station?->getKey();

                $durationMinutes += (int) $service->duration_minutes;
                $totalPrice += (float) $service->price;
                $linePayloads[] = [
                    'salon_service_id' => $service->getKey(),
                    'staff_member_id' => $lineStaffId,
                    'salon_station_id' => $lineStationId,
                    'salon_package_id' => null,
                    'service_name' => $service->name,
                    'duration_minutes' => (int) $service->duration_minutes,
                    'unit_price' => (float) $service->price,
                    'status' => $validated['status'] === 'in_progress' ? 'in_progress' : ($validated['status'] === 'completed' ? 'completed' : 'pending'),
                ];
            }

            foreach ($packageIds as $packageId) {
                /** @var SalonPackage $package */
                $package = $packagesById->get($packageId);
                $allocatedLines = $package->allocatedServicePrices();

                if ($allocatedLines === []) {
                    throw ValidationException::withMessages([
                        'package_ids' => "الباكدج «{$package->name}» لا يحتوي على خدمات.",
                    ]);
                }

                $packageDuration = 0;
                foreach ($allocatedLines as $allocated) {
                    $service = $allocated['service'];
                    $lineAssignment = $assignments['pkg_'.$packageId.'_'.$service->getKey()] ?? $assignments[$service->getKey()] ?? [];
                    $lineStaffId = ! empty($lineAssignment['staff_member_id'])
                        ? (int) $lineAssignment['staff_member_id']
                        : $staffMember?->getKey();
                    $lineStationId = ! empty($lineAssignment['salon_station_id'])
                        ? (int) $lineAssignment['salon_station_id']
                        : $station?->getKey();

                    $packageDuration += (int) $service->duration_minutes;
                    $totalPrice += $allocated['unit_price'];
                    $linePayloads[] = [
                        'salon_service_id' => $service->getKey(),
                        'staff_member_id' => $lineStaffId,
                        'salon_station_id' => $lineStationId,
                        'salon_package_id' => $package->getKey(),
                        'service_name' => $service->name.' ('.$package->name.')',
                        'duration_minutes' => (int) $service->duration_minutes,
                        'unit_price' => $allocated['unit_price'],
                        'status' => $validated['status'] === 'in_progress' ? 'in_progress' : ($validated['status'] === 'completed' ? 'completed' : 'pending'),
                    ];
                }

                $durationMinutes += max((int) $package->duration_minutes, $packageDuration);
            }

            $durationMinutes = max(1, $durationMinutes);
            $timeZone = app(TenantClock::class)->timezone();
            $startAt = Carbon::parse($validated['start_at'])->utc();
            $endAt = $startAt->copy()->addMinutes($durationMinutes);
            $scheduleStartAt = $startAt->copy()->setTimezone($timeZone);
            $scheduleEndAt = $endAt->copy()->setTimezone($timeZone);
            $excludeAppointmentId = $lockedAppointment->exists ? (int) $lockedAppointment->getKey() : null;
            $isReservedScheduled = $visitType !== 'walk_in' && in_array($validated['status'], Appointment::RESERVED_STATUSES, true);

            $guard = app(BookingScheduleGuard::class);
            if ($isReservedScheduled) {
                $guard->ensureBranchOpen($branch, $scheduleStartAt, $scheduleEndAt);
            }

            if ($staffMember && $isReservedScheduled
                && ! $staffMember->isAvailableDuring($scheduleStartAt, $scheduleEndAt)) {
                throw ValidationException::withMessages([
                    'start_at' => 'الموظف لا يعمل خلال الفترة المحددة في جدول دوامه.',
                ]);
            }

            if ($staffMember && $visitType !== 'walk_in' && Appointment::hasConflict(
                $branchId,
                $staffMember->getKey(),
                $startAt->toDateTimeString(),
                $endAt->toDateTimeString(),
                $excludeAppointmentId,
            )) {
                throw ValidationException::withMessages([
                    'start_at' => 'هذا الموظف لديه موعد آخر يتعارض مع الفترة الزمنية المحددة.',
                ]);
            }

            if ($isReservedScheduled && ! empty($validated['customer_id'])) {
                $guard->ensureCustomerAvailable(
                    $branchId,
                    (int) $validated['customer_id'],
                    null,
                    $startAt,
                    $endAt,
                    $excludeAppointmentId,
                );
            }

            if ($station && $isReservedScheduled) {
                $guard->ensureStationAvailable(
                    $station,
                    $branchId,
                    $scheduleStartAt,
                    $scheduleEndAt,
                    $startAt,
                    $endAt,
                    $excludeAppointmentId,
                );
            } elseif ($station && SalonStation::hasConflict(
                $branchId,
                $station->getKey(),
                $startAt->toDateTimeString(),
                $endAt->toDateTimeString(),
                $excludeAppointmentId,
            )) {
                throw ValidationException::withMessages([
                    'salon_station_id' => 'الكرسي أو الغرفة المحددة مشغولة أو محجوزة في هذا التوقيت.',
                ]);
            } elseif ($station === null && $isReservedScheduled) {
                /** @var list<SalonService> $requestedServices */
                $requestedServices = $servicesById->values()->all();
                foreach ($packagesById as $package) {
                    foreach ($package->allocatedServicePrices() as $allocated) {
                        $requestedServices[] = $allocated['service'];
                    }
                }

                $requiredStationType = $guard->resolveRequiredStationType($requestedServices);
                $stationAvailability = $guard->availableStationsForSlot(
                    $branchId,
                    $requiredStationType,
                    $scheduleStartAt,
                    $scheduleEndAt,
                    $startAt,
                    $endAt,
                    $staffMember?->getKey(),
                    $excludeAppointmentId,
                );

                if ($stationAvailability['enforced'] && $stationAvailability['stations'] === []) {
                    throw ValidationException::withMessages([
                        'salon_station_id' => 'جميع الكراسي أو الغرف المناسبة مشغولة أو خارج ساعات التشغيل في هذا التوقيت.',
                    ]);
                }

                $station = $stationAvailability['stations'][0] ?? null;
                if ($station !== null) {
                    foreach ($linePayloads as $index => $line) {
                        if (empty($line['salon_station_id'])) {
                            $linePayloads[$index]['salon_station_id'] = $station->getKey();
                        }
                    }
                }
            }

            $lockedAppointment->fill([
                'branch_id' => $branchId,
                'staff_member_id' => $staffMember?->getKey(),
                'salon_station_id' => $station?->getKey(),
                'customer_id' => $validated['customer_id'] ?? null,
                'created_by_user_id' => $lockedAppointment->exists
                    ? $lockedAppointment->created_by_user_id
                    : $actor->getKey(),
                'start_at' => $startAt,
                'end_at' => $endAt,
                'started_at' => $validated['status'] === 'in_progress'
                    ? ($lockedAppointment->started_at ?? now())
                    : $lockedAppointment->started_at,
                'completed_at' => $validated['status'] === 'completed'
                    ? ($lockedAppointment->completed_at ?? now())
                    : $lockedAppointment->completed_at,
                'duration_minutes' => $durationMinutes,
                'total_price' => round($totalPrice, 2),
                'deposit_amount' => round((float) ($validated['deposit_amount'] ?? 0), 2),
                'status' => $validated['status'],
                'visit_type' => $visitType,
                'notes' => $validated['notes'] ?? null,
            ]);
            $lockedAppointment->save();
            $lockedAppointment->items()->delete();

            foreach ($linePayloads as $payload) {
                $lockedAppointment->items()->create($payload);
            }

            if ($station) {
                if ($validated['status'] === 'in_progress') {
                    $station->update(['status' => 'occupied']);
                } elseif (in_array($validated['status'], ['completed', 'cancelled', 'no_show'], true) && $station->status === 'occupied') {
                    $hasOtherActive = Appointment::withoutGlobalScope(BranchScope::class)
                        ->where('salon_station_id', $station->getKey())
                        ->where('id', '!=', $lockedAppointment->getKey())
                        ->where('status', 'in_progress')
                        ->exists();

                    if (! $hasOtherActive) {
                        $station->update(['status' => 'available']);
                    }
                }
            }

            return $lockedAppointment->load(['customer', 'staffMember', 'salonStation', 'items']);
        });
    }
}
