<?php

namespace App\Actions\Tenant;

use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\SalonService;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\SystemConfig;
use App\Scopes\BranchScope;
use App\Services\Tenant\BookingScheduleGuard;
use App\Services\Tenant\SalonPromotionPricing;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CreatePublicAppointmentRequestAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{appointment: Appointment, token: string}
     */
    public function execute(array $data, ?int $customerId = null): array
    {
        $hasPackages = SalonPackage::tableExists();

        $rules = [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'staff_member_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['required', 'integer', 'distinct', Rule::exists('salon_services', 'id')],
            'package_ids' => ['nullable', 'array'],
            'package_ids.*' => $hasPackages
                ? ['required', 'integer', 'distinct', Rule::exists('salon_packages', 'id')]
                : ['required', 'integer', 'distinct'],
            'start_at' => ['required', 'date'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];

        $validated = Validator::make($data, $rules)->validate();

        $serviceIds = array_values(array_map('intval', (array) ($validated['service_ids'] ?? [])));
        $packageIds = array_values(array_map('intval', (array) ($validated['package_ids'] ?? [])));

        if ($serviceIds === [] && $packageIds === []) {
            throw ValidationException::withMessages([
                'service_ids' => 'اختر خدمة واحدة أو باكدج واحد على الأقل.',
            ]);
        }

        if ($packageIds !== [] && ! $hasPackages) {
            throw ValidationException::withMessages([
                'package_ids' => 'الباكدجات غير مفعلة في قاعدة البيانات.',
            ]);
        }

        $timeZone = (string) SystemConfig::get('sys_system_time_zone', 'Africa/Cairo');
        $startAt = Carbon::parse($validated['start_at'], $timeZone);

        if ($startAt->isPast()) {
            throw ValidationException::withMessages([
                'start_at' => 'اختر تاريخًا ووقتًا في المستقبل.',
            ]);
        }

        $startAt = $startAt->utc();
        $requestedStaffId = ! empty($validated['staff_member_id']) ? (int) $validated['staff_member_id'] : null;

        return DB::transaction(function () use ($validated, $startAt, $timeZone, $customerId, $serviceIds, $packageIds, $requestedStaffId): array {
            $resolvedCustomerId = null;
            $customerLevelId = null;
            if ($customerId !== null) {
                $customer = Customer::query()->with('level')->whereKey($customerId)->where('is_active', true)->firstOrFail();
                $resolvedCustomerId = (int) $customer->getKey();
                if ($customer->level && $customer->level->is_active) {
                    $customerLevelId = (int) $customer->level->id;
                }
            }

            $branchId = (int) $validated['branch_id'];
            $branch = Branch::query()
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail($branchId);

            $uniqueServiceIds = array_values(array_unique($serviceIds));
            $services = $uniqueServiceIds !== []
                ? SalonService::query()
                    ->withoutGlobalScope(BranchScope::class)
                    ->where('branch_id', $branch->getKey())
                    ->where('is_active', true)
                    ->whereIn('id', $uniqueServiceIds)
                    ->get()
                : collect();

            if ($services->count() !== count($uniqueServiceIds)) {
                throw ValidationException::withMessages([
                    'service_ids' => 'اختر خدمات متاحة تابعة للفرع المحدد.',
                ]);
            }

            $uniquePackageIds = array_values(array_unique($packageIds));
            $packages = $uniquePackageIds !== []
                ? SalonPackage::query()
                    ->withoutGlobalScope(BranchScope::class)
                    ->where('branch_id', $branch->getKey())
                    ->where('is_active', true)
                    ->whereIn('id', $uniquePackageIds)
                    ->with('packageServices.salonService')
                    ->get()
                : collect();

            if ($packages->count() !== count($uniquePackageIds)) {
                throw ValidationException::withMessages([
                    'package_ids' => 'اختر باكدجات متاحة تابعة للفرع المحدد.',
                ]);
            }

            $servicesById = $services->keyBy('id');
            $packagesById = $packages->keyBy('id');

            $durationMinutes = 0;
            $packagesSubtotal = 0.0;
            $linePayloads = [];
            /** @var list<SalonService> $allRequestedServices */
            $allRequestedServices = [];

            foreach ($serviceIds as $serviceId) {
                /** @var SalonService $service */
                $service = $servicesById->get($serviceId);
                $allRequestedServices[] = $service;
                $durationMinutes += (int) $service->duration_minutes;
                $linePayloads[] = [
                    'salon_service_id' => $service->getKey(),
                    'salon_package_id' => null,
                    'service_name' => $service->name,
                    'duration_minutes' => (int) $service->duration_minutes,
                    'unit_price' => (float) $service->price,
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
                    $pkgService = $allocated['service'];
                    $allRequestedServices[] = $pkgService;
                    $packageDuration += (int) $pkgService->duration_minutes;
                    $packagesSubtotal += $allocated['unit_price'];
                    $linePayloads[] = [
                        'salon_service_id' => $pkgService->getKey(),
                        'salon_package_id' => $package->getKey(),
                        'service_name' => $pkgService->name.' ('.$package->name.')',
                        'duration_minutes' => (int) $pkgService->duration_minutes,
                        'unit_price' => $allocated['unit_price'],
                    ];
                }

                $durationMinutes += max((int) $package->duration_minutes, $packageDuration);
            }

            $durationMinutes = max(1, $durationMinutes);
            $endAt = $startAt->copy()->addMinutes($durationMinutes);
            $localStart = $startAt->copy()->setTimezone($timeZone);
            $localEnd = $endAt->copy()->setTimezone($timeZone);

            $guard = app(BookingScheduleGuard::class);
            $guard->ensureBranchOpen($branch, $localStart, $localEnd);

            $staffMember = $this->resolveStaffForSlot(
                $branchId,
                $requestedStaffId,
                $localStart,
                $localEnd,
                $startAt,
                $endAt,
            );

            $guard->ensureCustomerAvailable(
                $branchId,
                $resolvedCustomerId,
                (string) $validated['contact_phone'],
                $startAt,
                $endAt,
            );

            $requiredStationType = $guard->resolveRequiredStationType($allRequestedServices);
            $stationAvailability = $guard->availableStationsForSlot(
                $branchId,
                $requiredStationType,
                $localStart,
                $localEnd,
                $startAt,
                $endAt,
                (int) $staffMember->getKey(),
            );

            if ($stationAvailability['enforced'] && $stationAvailability['stations'] === []) {
                throw ValidationException::withMessages([
                    'start_at' => 'جميع الكراسي أو الغرف المناسبة لهذه الخدمة مشغولة أو خارج ساعات التشغيل في هذا التوقيت. اختر وقتًا آخر.',
                ]);
            }

            $assignedStation = $stationAvailability['stations'][0] ?? null;
            $connection = tenancy()->initialized ? 'tenant' : config('database.default');
            $hasAppointmentStationColumn = Schema::connection($connection)->hasColumn('appointments', 'salon_station_id');
            $hasItemStationColumn = Schema::connection($connection)->hasColumn('appointment_services', 'salon_station_id');
            $hasItemPackageColumn = Schema::connection($connection)->hasColumn('appointment_services', 'salon_package_id');
            $hasItemStaffColumn = Schema::connection($connection)->hasColumn('appointment_services', 'staff_member_id');

            $promoQuote = $services->isNotEmpty()
                ? app(SalonPromotionPricing::class)->quote(
                    $branchId,
                    $services,
                    $localStart,
                    $customerLevelId,
                )
                : ['net_amount' => 0.0];

            $totalPrice = round($packagesSubtotal + (float) $promoQuote['net_amount'], 2);

            $token = bin2hex(random_bytes(32));
            $appointmentPayload = [
                'branch_id' => $branchId,
                'staff_member_id' => $staffMember->getKey(),
                'customer_id' => $resolvedCustomerId,
                'contact_name' => $validated['contact_name'],
                'contact_phone' => $validated['contact_phone'],
                'public_booking_token_hash' => hash('sha256', $token),
                'start_at' => $startAt,
                'end_at' => $endAt,
                'duration_minutes' => $durationMinutes,
                'total_price' => $totalPrice,
                'status' => 'requested',
                'notes' => $validated['notes'] ?? null,
            ];
            if ($hasAppointmentStationColumn && $assignedStation !== null) {
                $appointmentPayload['salon_station_id'] = $assignedStation->getKey();
            }

            $appointment = Appointment::query()->create($appointmentPayload);

            foreach ($linePayloads as $payload) {
                $itemPayload = [
                    'salon_service_id' => $payload['salon_service_id'],
                    'service_name' => $payload['service_name'],
                    'duration_minutes' => $payload['duration_minutes'],
                    'unit_price' => $payload['unit_price'],
                ];
                if ($hasItemStaffColumn) {
                    $itemPayload['staff_member_id'] = $staffMember->getKey();
                }
                if ($hasItemPackageColumn && $payload['salon_package_id'] !== null) {
                    $itemPayload['salon_package_id'] = $payload['salon_package_id'];
                }
                if ($hasItemStationColumn && $assignedStation !== null) {
                    $itemPayload['salon_station_id'] = $assignedStation->getKey();
                }
                $appointment->items()->create($itemPayload);
            }

            $relations = ['branch', 'staffMember', 'items'];
            if (Schema::connection($connection)->hasTable('salon_stations')) {
                $relations[] = 'salonStation';
            }

            return [
                'appointment' => $appointment->load($relations),
                'token' => $token,
            ];
        });
    }

    private function resolveStaffForSlot(
        int $branchId,
        ?int $requestedStaffId,
        Carbon $localStart,
        Carbon $localEnd,
        Carbon $utcStart,
        Carbon $utcEnd,
    ): StaffMember {
        if ($requestedStaffId !== null) {
            $staffMember = StaffMember::query()
                ->withoutGlobalScope(BranchScope::class)
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail($requestedStaffId);

            if (! $staffMember->isAvailableDuring($localStart, $localEnd)) {
                throw ValidationException::withMessages([
                    'start_at' => 'الموظف لا يعمل خلال الفترة المحددة في جدول دوامه.',
                ]);
            }

            if (Appointment::hasConflict(
                $branchId,
                (int) $staffMember->getKey(),
                $utcStart->toDateTimeString(),
                $utcEnd->toDateTimeString(),
            )) {
                throw ValidationException::withMessages([
                    'start_at' => 'الفترة المطلوبة غير متاحة لهذا الموظف. اختر وقتًا آخر.',
                ]);
            }

            return $staffMember;
        }

        $candidates = StaffMember::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->lockForUpdate()
            ->orderBy('id')
            ->get();

        foreach ($candidates as $candidate) {
            if (! $candidate->isAvailableDuring($localStart, $localEnd)) {
                continue;
            }

            if (Appointment::hasConflict(
                $branchId,
                (int) $candidate->getKey(),
                $utcStart->toDateTimeString(),
                $utcEnd->toDateTimeString(),
            )) {
                continue;
            }

            return $candidate;
        }

        throw ValidationException::withMessages([
            'start_at' => 'لا يوجد موظف متاح في هذا التوقيت. اختر وقتًا آخر.',
        ]);
    }
}
