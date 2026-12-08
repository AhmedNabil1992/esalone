<?php

declare(strict_types=1);

namespace App\Services\Tenant\AgentBooking;

use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\SalonService;
use App\Models\Tenant\SalonStation;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\SystemConfig;
use App\Scopes\BranchScope;
use App\Services\Tenant\BookingScheduleGuard;
use App\Services\Tenant\LoyaltySummary;
use App\Services\Tenant\SalonPromotionPricing;
use App\Support\Tenant\SalonCatalog;
use App\Support\Tenant\TenantClock;
use App\Support\Tenant\TenantLocale;
use App\Support\Tenant\WhatsAppPhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;
use WallaceMartinss\FilamentEvolution\Services\EvolutionClient;
use WallaceMartinss\FilamentEvolution\Services\WhatsappService;

final class AgentBookingService
{
    public function __construct(
        private readonly TenantClock $clock,
        private readonly LoyaltySummary $loyaltySummary,
        private readonly BookingScheduleGuard $scheduleGuard,
    ) {}

    /** @return array<string, mixed> */
    public function getSalonInfo(): array
    {
        $shopName = trim((string) SystemConfig::get('sys_shop_name', 'ESalone')) ?: 'ESalone';
        $branches = Branch::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (Branch $branch): array => [
                'id' => (int) $branch->getKey(),
                'name' => $branch->name,
                'code' => $branch->code,
            ])
            ->values()
            ->all();

        return [
            'shop_name' => $shopName,
            'country' => TenantLocale::countryCode(),
            'currency' => TenantLocale::currencyCode(),
            'currency_symbol' => TenantLocale::currencySymbol(),
            'timezone' => $this->clock->timezone(),
            'salon_audience' => TenantLocale::salonAudience(),
            'ai_booking_enabled' => AgentBookingSettings::isEnabled(),
            'supported_auth_methods' => AgentBookingSettings::supportedAuthMethods(),
            'default_booking_status' => AgentBookingSettings::defaultBookingStatus(),
            'max_active_bookings_per_customer' => AgentBookingSettings::maxActiveBookingsPerCustomer(),
            'branches' => $branches,
        ];
    }

    /** @return array<string, mixed> */
    public function listCatalog(?int $branchId = null, ?string $category = null): array
    {
        $branches = Branch::query()
            ->where('is_active', true)
            ->when($branchId !== null, fn ($q) => $q->whereKey($branchId))
            ->orderBy('name')
            ->get(['id', 'name']);

        $branchIds = $branches->modelKeys();

        $services = $branchIds !== []
            ? SalonService::query()
                ->withoutGlobalScope(BranchScope::class)
                ->whereIn('branch_id', $branchIds)
                ->where('is_active', true)
                ->when($category !== null && $category !== '', fn ($q) => $q->where('category', $category))
                ->orderBy('name')
                ->get()
                ->map(fn (SalonService $service): array => [
                    'id' => (int) $service->getKey(),
                    'branch_id' => (int) $service->branch_id,
                    'name' => $service->name,
                    'category' => $service->category,
                    'category_label' => SalonCatalog::categoryLabel($service->category),
                    'gender_scope' => $service->gender_scope ?? 'unisex',
                    'description' => $service->description,
                    'duration_minutes' => (int) $service->duration_minutes,
                    'price' => (float) $service->price,
                ])
                ->values()
                ->all()
            : [];

        $packages = [];
        if ($branchIds !== [] && SalonPackage::tableExists()) {
            $packages = SalonPackage::query()
                ->withoutGlobalScope(BranchScope::class)
                ->whereIn('branch_id', $branchIds)
                ->where('is_active', true)
                ->when($category !== null && $category !== '', fn ($q) => $q->where('category', $category))
                ->with('packageServices.salonService')
                ->orderBy('name')
                ->get()
                ->map(function (SalonPackage $package): array {
                    $original = $package->originalServicesTotal();
                    $pkgPrice = (float) $package->price;

                    return [
                        'id' => (int) $package->getKey(),
                        'branch_id' => (int) $package->branch_id,
                        'name' => $package->name,
                        'category' => $package->category,
                        'gender_scope' => $package->gender_scope ?? 'unisex',
                        'description' => $package->description,
                        'duration_minutes' => (int) $package->duration_minutes,
                        'price' => $pkgPrice,
                        'original_services_total' => $original,
                        'savings' => round(max(0.0, $original - $pkgPrice), 2),
                        'services' => $package->packageServices->map(fn ($line): array => [
                            'service_id' => (int) $line->salon_service_id,
                            'name' => $line->salonService->name,
                            'quantity' => (int) $line->quantity,
                        ])->values()->all(),
                    ];
                })
                ->values()
                ->all();
        }

        $staff = $branchIds !== []
            ? StaffMember::query()
                ->withoutGlobalScope(BranchScope::class)
                ->whereIn('branch_id', $branchIds)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'branch_id', 'name', 'job_title'])
                ->map(fn (StaffMember $member): array => [
                    'id' => (int) $member->getKey(),
                    'branch_id' => (int) $member->branch_id,
                    'name' => $member->name,
                    'job_title' => $member->job_title,
                ])
                ->values()
                ->all()
            : [];

        return [
            'currency' => TenantLocale::currencyCode(),
            'currency_symbol' => TenantLocale::currencySymbol(),
            'timezone' => $this->clock->timezone(),
            'branches' => $branches->map(fn (Branch $b): array => ['id' => (int) $b->getKey(), 'name' => $b->name])->values()->all(),
            'services' => $services,
            'packages' => $packages,
            'staff_members' => $staff,
        ];
    }

    /**
     * @param  list<int>  $serviceIds
     * @param  list<int>  $packageIds
     * @return array<string, mixed>
     */
    public function checkAvailability(
        int $branchId,
        string $date,
        array $serviceIds = [],
        array $packageIds = [],
        ?int $staffMemberId = null,
    ): array {
        $branch = Branch::query()->where('is_active', true)->find($branchId);
        if (! $branch) {
            throw ValidationException::withMessages(['branch_id' => 'الفرع المحدد غير متاح.']);
        }

        $tz = $this->clock->timezone();
        $localDay = CarbonImmutable::parse($date, $tz)->startOfDay();
        $nowLocal = $this->clock->nowLocal();

        $durationMinutes = $this->resolveRequestedDuration($branchId, $serviceIds, $packageIds);
        $requiredStationType = $this->resolveRequestedStationType($branchId, $serviceIds, $packageIds);

        $staffQuery = StaffMember::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->when($staffMemberId !== null, fn ($q) => $q->whereKey($staffMemberId))
            ->orderBy('name');

        $staffMembers = $staffQuery->get();
        if ($staffMembers->isEmpty()) {
            throw ValidationException::withMessages(['staff_member_id' => 'لا يوجد موظف متاح في هذا الفرع.']);
        }

        $dayWindow = $branch->dayWindowMinutes($localDay->dayOfWeek);
        if ($dayWindow === null) {
            return [
                'branch_id' => $branchId,
                'branch_name' => $branch->name,
                'date' => $localDay->toDateString(),
                'timezone' => $tz,
                'duration_minutes' => $durationMinutes,
                'slots' => [],
            ];
        }

        $connection = tenancy()->initialized ? 'tenant' : config('database.default');
        $hasStationTable = Schema::connection($connection)->hasTable('salon_stations')
            && Schema::connection($connection)->hasColumn('appointments', 'salon_station_id');
        $activeStations = $hasStationTable
            ? SalonStation::query()
                ->withoutGlobalScope(BranchScope::class)
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
            : collect();
        $stationsEnforced = $activeStations->isNotEmpty();

        $dayStartUtc = $localDay->utc();
        $dayEndUtc = $localDay->endOfDay()->utc();

        $appointmentSelect = $hasStationTable
            ? ['staff_member_id', 'salon_station_id', 'start_at', 'end_at']
            : ['staff_member_id', 'start_at', 'end_at'];
        $existingAppointments = Appointment::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $branchId)
            ->whereIn('status', Appointment::RESERVED_STATUSES)
            ->where('start_at', '<', $dayEndUtc)
            ->where('end_at', '>', $dayStartUtc)
            ->get($appointmentSelect);

        $slots = [];
        for ($minuteOffset = $dayWindow['open']; $minuteOffset <= $dayWindow['close']; $minuteOffset += 30) {
            $slotLocalStart = $localDay->addMinutes($minuteOffset);
            $slotLocalEnd = $slotLocalStart->addMinutes($durationMinutes);

            if ($slotLocalStart->lessThanOrEqualTo($nowLocal)) {
                continue;
            }

            if (! $slotLocalStart->isSameDay($slotLocalEnd)) {
                continue;
            }

            if (! $branch->isAvailableDuring($slotLocalStart, $slotLocalEnd)) {
                continue;
            }

            $slotUtcStart = $slotLocalStart->utc();
            $slotUtcEnd = $slotLocalEnd->utc();

            $availableStations = [];
            if ($stationsEnforced) {
                $candidateStations = $requiredStationType !== null
                    ? $activeStations->where('station_type', $requiredStationType)
                    : $activeStations;

                foreach ($candidateStations as $station) {
                    if ($station->status === 'maintenance') {
                        continue;
                    }

                    if (! $station->isAvailableDuring($slotLocalStart, $slotLocalEnd)) {
                        continue;
                    }

                    $stationBusy = $existingAppointments->contains(function (Appointment $appt) use ($station, $slotUtcStart, $slotUtcEnd): bool {
                        if ((int) ($appt->salon_station_id ?? 0) !== (int) $station->getKey()) {
                            return false;
                        }

                        return $appt->start_at < $slotUtcEnd && $appt->end_at > $slotUtcStart;
                    });

                    if (! $stationBusy) {
                        $availableStations[] = [
                            'id' => (int) $station->getKey(),
                            'name' => $station->name,
                            'station_type' => $station->station_type,
                        ];
                    }
                }

                if ($availableStations === []) {
                    continue;
                }
            }

            $availableStaff = [];
            foreach ($staffMembers as $member) {
                if (! $member->isAvailableDuring($slotLocalStart, $slotLocalEnd)) {
                    continue;
                }

                $hasOverlap = $existingAppointments->contains(function (Appointment $appt) use ($member, $slotUtcStart, $slotUtcEnd): bool {
                    if ((int) $appt->staff_member_id !== (int) $member->getKey()) {
                        return false;
                    }

                    return $appt->start_at < $slotUtcEnd && $appt->end_at > $slotUtcStart;
                });

                if (! $hasOverlap) {
                    $availableStaff[] = [
                        'id' => (int) $member->getKey(),
                        'name' => $member->name,
                    ];
                }
            }

            if ($availableStaff !== []) {
                $slotEntry = [
                    'start_at' => $slotLocalStart->format('Y-m-d H:i'),
                    'start_at_iso' => $slotLocalStart->toIso8601String(),
                    'end_at_iso' => $slotLocalEnd->toIso8601String(),
                    'available_staff' => $availableStaff,
                ];

                if ($stationsEnforced) {
                    $slotEntry['available_stations_count'] = count($availableStations);
                    $slotEntry['available_stations'] = $availableStations;
                }

                $slots[] = $slotEntry;
            }
        }

        return [
            'branch_id' => $branchId,
            'branch_name' => $branch->name,
            'date' => $localDay->toDateString(),
            'timezone' => $tz,
            'duration_minutes' => $durationMinutes,
            'slots' => $slots,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function bookAppointment(Customer $customer, array $data, ?string $idempotencyKey = null): array
    {
        if (! AgentBookingSettings::isEnabled()) {
            throw ValidationException::withMessages(['agent' => 'الحجز عبر المساعد الذكي متوقف حالياً في إعدادات المركز.']);
        }

        if (! $customer->is_active || ($customer->allow_ai_agent_booking ?? true) === false) {
            throw ValidationException::withMessages(['customer' => 'تم إيقاف الحجز عبر المساعد الذكي لهذا الحساب.']);
        }

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $cached = DB::connection('tenant')->table('agent_booking_idempotencies')
                ->where('idempotency_key', $idempotencyKey)
                ->where('customer_id', $customer->getKey())
                ->where('expires_at', '>', now())
                ->first();

            if ($cached) {
                $decoded = json_decode((string) $cached->response_body, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        $branchId = (int) ($data['branch_id'] ?? 0);
        if ($branchId <= 0) {
            $branchId = (int) (Branch::query()->where('is_active', true)->orderBy('id')->value('id') ?? 0);
        }

        $serviceIds = array_values(array_map('intval', (array) ($data['service_ids'] ?? [])));
        $packageIds = array_values(array_map('intval', (array) ($data['package_ids'] ?? [])));
        if ($serviceIds === [] && $packageIds === []) {
            throw ValidationException::withMessages(['service_ids' => 'اختر خدمة واحدة أو باكدج واحد على الأقل.']);
        }

        $startAtRaw = trim((string) ($data['start_at'] ?? ''));
        if ($startAtRaw === '') {
            throw ValidationException::withMessages(['start_at' => 'حدد تاريخ ووقت الحجز.']);
        }

        $tz = $this->clock->timezone();
        $localStart = CarbonImmutable::parse($startAtRaw, $tz)->setTimezone($tz);
        if ($localStart->isPast()) {
            throw ValidationException::withMessages(['start_at' => 'اختر تاريخًا ووقتًا في المستقبل.']);
        }

        $maxActive = AgentBookingSettings::maxActiveBookingsPerCustomer();
        $activeCount = Appointment::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('customer_id', $customer->getKey())
            ->whereIn('status', Appointment::RESERVED_STATUSES)
            ->where('end_at', '>=', now())
            ->count();

        if ($activeCount >= $maxActive) {
            throw ValidationException::withMessages([
                'appointment' => "وصلت للحد الأقصى للمواعيد النشطة ({$maxActive}). يمكنك إلغاء موعد قائم قبل حجز موعد جديد.",
            ]);
        }

        $requestedStaffId = isset($data['staff_member_id']) && is_numeric($data['staff_member_id'])
            ? (int) $data['staff_member_id']
            : null;
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;

        $result = DB::transaction(function () use ($customer, $branchId, $serviceIds, $packageIds, $localStart, $tz, $requestedStaffId, $notes): array {
            $branch = Branch::query()->where('is_active', true)->lockForUpdate()->find($branchId);
            if (! $branch) {
                throw ValidationException::withMessages(['branch_id' => 'الفرع المحدد غير متاح.']);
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
                throw ValidationException::withMessages(['service_ids' => 'بعض الخدمات المختارة غير متاحة في هذا الفرع.']);
            }

            $uniquePackageIds = array_values(array_unique($packageIds));
            $packagesById = $uniquePackageIds !== [] && SalonPackage::tableExists()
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
                throw ValidationException::withMessages(['package_ids' => 'بعض الباكدجات المختارة غير متاحة في هذا الفرع.']);
            }

            $linePayloads = [];
            $durationMinutes = 0;
            $standalonePromoInputs = [];
            $packagesSubtotal = 0.0;
            $primaryStationType = null;

            foreach ($serviceIds as $serviceId) {
                /** @var SalonService $service */
                $service = $servicesById->get($serviceId);
                $primaryStationType ??= $service->required_station_type;
                $durationMinutes += (int) $service->duration_minutes;
                $standalonePromoInputs[] = $service;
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
                    throw ValidationException::withMessages(['package_ids' => "الباكدج «{$package->name}» لا يحتوي على خدمات."]);
                }

                $packageDuration = 0;
                foreach ($allocatedLines as $allocated) {
                    $service = $allocated['service'];
                    $primaryStationType ??= $service->required_station_type;
                    $packageDuration += (int) $service->duration_minutes;
                    $packagesSubtotal += $allocated['unit_price'];
                    $linePayloads[] = [
                        'salon_service_id' => $service->getKey(),
                        'salon_package_id' => $package->getKey(),
                        'service_name' => $service->name.' ('.$package->name.')',
                        'duration_minutes' => (int) $service->duration_minutes,
                        'unit_price' => $allocated['unit_price'],
                    ];
                }
                $durationMinutes += max((int) $package->duration_minutes, $packageDuration);
            }

            $durationMinutes = max(1, $durationMinutes);
            $localEnd = $localStart->addMinutes($durationMinutes);
            $utcStart = $localStart->utc();
            $utcEnd = $localEnd->utc();

            $this->scheduleGuard->ensureBranchOpen($branch, $localStart, $localEnd);
            $this->scheduleGuard->ensureCustomerAvailable(
                $branchId,
                (int) $customer->getKey(),
                $customer->phone,
                $utcStart,
                $utcEnd,
            );

            $staffMember = $this->resolveStaffForSlot(
                $branchId,
                $requestedStaffId,
                $localStart,
                $localEnd,
                $utcStart,
                $utcEnd,
            );

            $stationAvailability = $this->scheduleGuard->availableStationsForSlot(
                $branchId,
                $primaryStationType,
                $localStart,
                $localEnd,
                $utcStart,
                $utcEnd,
                (int) $staffMember->getKey(),
            );

            if ($stationAvailability['enforced'] && $stationAvailability['stations'] === []) {
                throw ValidationException::withMessages([
                    'start_at' => 'جميع الكراسي أو الغرف المناسبة لهذه الخدمة مشغولة أو خارج ساعات التشغيل في هذا التوقيت. اختر وقتًا آخر.',
                ]);
            }

            $stationId = $stationAvailability['stations'] !== []
                ? (int) $stationAvailability['stations'][0]->getKey()
                : null;

            $promoQuote = $standalonePromoInputs !== []
                ? app(SalonPromotionPricing::class)->quote(
                    $branchId,
                    $standalonePromoInputs,
                    $localStart,
                    $customer->customer_level_id ? (int) $customer->customer_level_id : null,
                )
                : ['net_amount' => 0.0];

            $totalPrice = round($packagesSubtotal + (float) $promoQuote['net_amount'], 2);
            $bookingStatus = AgentBookingSettings::defaultBookingStatus();
            $publicToken = bin2hex(random_bytes(32));

            $appointment = Appointment::query()->create([
                'branch_id' => $branchId,
                'staff_member_id' => $staffMember->getKey(),
                'salon_station_id' => $stationId,
                'customer_id' => $customer->getKey(),
                'contact_name' => $customer->name,
                'contact_phone' => $customer->phone ?: '0000000000',
                'public_booking_token_hash' => hash('sha256', $publicToken),
                'start_at' => $utcStart,
                'end_at' => $utcEnd,
                'duration_minutes' => $durationMinutes,
                'total_price' => $totalPrice,
                'status' => $bookingStatus,
                'visit_type' => 'appointment',
                'notes' => $notes ? "[حجز AI Agent] {$notes}" : '[حجز AI Agent]',
            ]);

            foreach ($linePayloads as $payload) {
                $appointment->items()->create([
                    'salon_service_id' => $payload['salon_service_id'],
                    'staff_member_id' => $staffMember->getKey(),
                    'salon_station_id' => $stationId,
                    'salon_package_id' => $payload['salon_package_id'],
                    'service_name' => $payload['service_name'],
                    'duration_minutes' => $payload['duration_minutes'],
                    'unit_price' => $payload['unit_price'],
                    'status' => 'pending',
                ]);
            }

            $confirmationUrl = route('tenant.bookings.confirmation', ['token' => $publicToken], absolute: false);

            return [
                'appointment_id' => (int) $appointment->getKey(),
                'status' => $appointment->status,
                'branch' => ['id' => (int) $branch->getKey(), 'name' => $branch->name],
                'staff_member' => ['id' => (int) $staffMember->getKey(), 'name' => $staffMember->name],
                'salon_station_id' => $stationId,
                'start_at_local' => $localStart->toIso8601String(),
                'end_at_local' => $localEnd->toIso8601String(),
                'timezone' => $tz,
                'duration_minutes' => $durationMinutes,
                'total_price' => $totalPrice,
                'currency' => TenantLocale::currencyCode(),
                'currency_symbol' => TenantLocale::currencySymbol(),
                'services' => array_column($linePayloads, 'service_name'),
                'confirmation_url' => $confirmationUrl,
            ];
        });

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            DB::connection('tenant')->table('agent_booking_idempotencies')->insertOrIgnore([
                'idempotency_key' => $idempotencyKey,
                'customer_id' => $customer->getKey(),
                'endpoint' => 'appointments.store',
                'status_code' => 201,
                'response_body' => json_encode($result, JSON_THROW_ON_ERROR),
                'expires_at' => now()->addHours(24),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (AgentBookingSettings::notifyCustomerOnWhatsApp()) {
            $this->dispatchWhatsAppConfirmation($customer, $result);
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    public function listCustomerAppointments(Customer $customer): array
    {
        $tz = $this->clock->timezone();

        return array_values(Appointment::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('customer_id', $customer->getKey())
            ->with(['branch', 'staffMember', 'salonStation', 'items'])
            ->orderByDesc('start_at')
            ->limit(20)
            ->get()
            ->map(fn (Appointment $appt): array => [
                'appointment_id' => (int) $appt->getKey(),
                'status' => $appt->status,
                'branch' => $appt->branch?->name,
                'staff_member' => $appt->staffMember?->name,
                'station' => $appt->salonStation?->name,
                'start_at_local' => CarbonImmutable::parse($appt->start_at)->setTimezone($tz)->toIso8601String(),
                'end_at_local' => CarbonImmutable::parse($appt->end_at)->setTimezone($tz)->toIso8601String(),
                'timezone' => $tz,
                'duration_minutes' => (int) $appt->duration_minutes,
                'total_price' => (float) $appt->total_price,
                'currency' => TenantLocale::currencyCode(),
                'services' => $appt->items->pluck('service_name')->values()->all(),
            ])
            ->all());
    }

    /** @return array<string, mixed> */
    public function cancelAppointment(Customer $customer, int $appointmentId): array
    {
        return DB::transaction(function () use ($customer, $appointmentId): array {
            $appointment = Appointment::query()
                ->withoutGlobalScope(BranchScope::class)
                ->lockForUpdate()
                ->where('customer_id', $customer->getKey())
                ->whereKey($appointmentId)
                ->first();

            if (! $appointment) {
                throw ValidationException::withMessages(['appointment_id' => 'الموعد غير موجود أو لا ينتمي لهذا الحساب.']);
            }

            if (! in_array($appointment->status, ['requested', 'scheduled', 'confirmed'], true)
                || $appointment->invoice_id !== null
                || ! CarbonImmutable::parse($appointment->start_at)->isFuture()) {
                throw ValidationException::withMessages(['appointment_id' => 'لا يمكن إلغاء هذا الموعد في حالته الحالية.']);
            }

            $appointment->update(['status' => 'cancelled']);

            return [
                'appointment_id' => (int) $appointment->getKey(),
                'status' => 'cancelled',
            ];
        });
    }

    /** @return array<string, mixed> */
    public function getLoyaltySummary(Customer $customer): array
    {
        return $this->loyaltySummary->forCustomer((int) $customer->getKey());
    }

    /**
     * @param  list<int>  $serviceIds
     * @param  list<int>  $packageIds
     */
    private function resolveRequestedDuration(int $branchId, array $serviceIds, array $packageIds): int
    {
        $minutes = 0;

        if ($serviceIds !== []) {
            $minutes += (int) SalonService::query()
                ->withoutGlobalScope(BranchScope::class)
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->whereIn('id', $serviceIds)
                ->sum('duration_minutes');
        }

        if ($packageIds !== [] && SalonPackage::tableExists()) {
            $minutes += (int) SalonPackage::query()
                ->withoutGlobalScope(BranchScope::class)
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->whereIn('id', $packageIds)
                ->sum('duration_minutes');
        }

        return max(15, $minutes ?: 30);
    }

    /**
     * @param  list<int>  $serviceIds
     * @param  list<int>  $packageIds
     */
    private function resolveRequestedStationType(int $branchId, array $serviceIds, array $packageIds): ?string
    {
        if ($serviceIds !== []) {
            $stationType = SalonService::query()
                ->withoutGlobalScope(BranchScope::class)
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->whereIn('id', $serviceIds)
                ->whereNotNull('required_station_type')
                ->where('required_station_type', '!=', '')
                ->value('required_station_type');

            if (is_string($stationType) && $stationType !== '') {
                return $stationType;
            }
        }

        if ($packageIds !== [] && SalonPackage::tableExists()) {
            $packages = SalonPackage::query()
                ->withoutGlobalScope(BranchScope::class)
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->whereIn('id', $packageIds)
                ->with('packageServices.salonService')
                ->get();

            foreach ($packages as $package) {
                foreach ($package->packageServices as $line) {
                    $type = $line->salonService->required_station_type;
                    if (is_string($type) && $type !== '') {
                        return $type;
                    }
                }
            }
        }

        return null;
    }

    private function resolveStaffForSlot(
        int $branchId,
        ?int $requestedStaffId,
        CarbonImmutable $localStart,
        CarbonImmutable $localEnd,
        CarbonImmutable $utcStart,
        CarbonImmutable $utcEnd,
    ): StaffMember {
        $candidates = StaffMember::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->when($requestedStaffId !== null, fn ($q) => $q->whereKey($requestedStaffId))
            ->lockForUpdate()
            ->orderBy('id')
            ->get();

        if ($requestedStaffId !== null && $candidates->isEmpty()) {
            throw ValidationException::withMessages(['staff_member_id' => 'الموظف المحدد غير متاح في هذا الفرع.']);
        }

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
            'start_at' => $requestedStaffId !== null
                ? 'الموظف المحدد غير متاح في هذا الموعد. اختر وقتًا آخر.'
                : 'لا يوجد موظف متاح في هذا التوقيت. اختر وقتًا آخر.',
        ]);
    }

    /** @param array<string, mixed> $booking */
    private function dispatchWhatsAppConfirmation(Customer $customer, array $booking): void
    {
        try {
            if (! (bool) SystemConfig::get('sys_whatsapp_enabled', '0') || blank($customer->phone)) {
                return;
            }

            $phone = WhatsAppPhoneNumber::resolve($customer->phone, TenantLocale::dialCode());
            if ($phone === null) {
                return;
            }

            $instance = app(WhatsappService::class)->getConnectedInstances()->first();
            if (! $instance) {
                return;
            }

            $instanceName = $instance->getAttribute('name');
            if (! is_string($instanceName) || $instanceName === '') {
                return;
            }

            $shopName = trim((string) SystemConfig::get('sys_shop_name', 'ESalone')) ?: 'ESalone';
            $localFormatted = CarbonImmutable::parse((string) $booking['start_at_local'])->format('Y-m-d h:i A');
            $servicesList = implode('، ', (array) $booking['services']);
            $origin = request()->getSchemeAndHttpHost();
            $cancelHint = $origin !== '' ? $origin.$booking['confirmation_url'] : $booking['confirmation_url'];

            $msg = "تم تسجيل حجزك عبر المساعد الذكي في *{$shopName}* ✅\n"
                ."• *الخدمات:* {$servicesList}\n"
                ."• *الموعد:* {$localFormatted}\n"
                ."• *الموظف:* {$booking['staff_member']['name']}\n"
                ."• *الإجمالي:* {$booking['total_price']} {$booking['currency_symbol']}\n\n"
                ."لإدارة أو إلغاء الموعد:\n{$cancelHint}";

            app(EvolutionClient::class)->sendText($instanceName, $phone, $msg);
        } catch (Throwable $exception) {
            Log::warning('AI Agent WhatsApp booking confirmation skipped: '.$exception->getMessage());
        }
    }
}
