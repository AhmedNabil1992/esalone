<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\SalonService;
use App\Models\Tenant\SalonStation;
use App\Scopes\BranchScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class BookingScheduleGuard
{
    public function ensureBranchOpen(Branch $branch, CarbonInterface $localStart, CarbonInterface $localEnd): void
    {
        if (! $branch->isAvailableDuring($localStart, $localEnd)) {
            throw ValidationException::withMessages([
                'start_at' => 'الفرع مغلق خلال الفترة المحددة وفق مواعيد العمل الرسمية.',
            ]);
        }
    }

    public function ensureCustomerAvailable(
        int $branchId,
        ?int $customerId,
        ?string $contactPhone,
        CarbonInterface $utcStart,
        CarbonInterface $utcEnd,
        ?int $excludeAppointmentId = null,
    ): void {
        $phoneDigits = $contactPhone !== null ? (preg_replace('/\D+/', '', $contactPhone) ?? '') : '';
        if ($customerId === null && $phoneDigits === '') {
            return;
        }

        $overlapping = Appointment::withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $branchId)
            ->whereIn('status', Appointment::RESERVED_STATUSES)
            ->when($excludeAppointmentId !== null, fn ($q) => $q->where('id', '!=', $excludeAppointmentId))
            ->where('start_at', '<', $utcEnd->toDateTimeString())
            ->where('end_at', '>', $utcStart->toDateTimeString())
            ->get(['id', 'customer_id', 'contact_phone']);

        foreach ($overlapping as $existing) {
            if ($customerId !== null && $existing->customer_id !== null && (int) $existing->customer_id === $customerId) {
                throw ValidationException::withMessages([
                    'start_at' => 'لدى العميل موعد آخر محجوز في نفس التوقيت. اختر وقتاً آخر.',
                ]);
            }

            if ($phoneDigits !== '' && strlen($phoneDigits) >= 6 && is_string($existing->contact_phone)) {
                $existingDigits = preg_replace('/\D+/', '', $existing->contact_phone) ?? '';
                if ($existingDigits !== '' && ($existingDigits === $phoneDigits
                    || (strlen($phoneDigits) >= 8 && strlen($existingDigits) >= 8
                        && str_ends_with($existingDigits, substr($phoneDigits, -8))))) {
                    throw ValidationException::withMessages([
                        'start_at' => 'لدى العميل موعد آخر محجوز في نفس التوقيت. اختر وقتاً آخر.',
                    ]);
                }
            }
        }
    }

    /**
     * @param  iterable<int, SalonService>  $services
     */
    public function resolveRequiredStationType(iterable $services): ?string
    {
        foreach ($services as $service) {
            if (is_string($service->required_station_type) && $service->required_station_type !== '') {
                return $service->required_station_type;
            }
        }

        return null;
    }

    /**
     * @return array{enforced: bool, stations: list<SalonStation>}
     */
    public function availableStationsForSlot(
        int $branchId,
        ?string $requiredStationType,
        CarbonInterface $localStart,
        CarbonInterface $localEnd,
        CarbonInterface $utcStart,
        CarbonInterface $utcEnd,
        ?int $preferredStaffMemberId = null,
        ?int $excludeAppointmentId = null,
    ): array {
        $connection = tenancy()->initialized ? 'tenant' : config('database.default');
        if (! Schema::connection($connection)->hasTable('salon_stations')
            || ! Schema::connection($connection)->hasColumn('appointments', 'salon_station_id')) {
            return ['enforced' => false, 'stations' => []];
        }

        $activeStations = SalonStation::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($activeStations->isEmpty()) {
            return ['enforced' => false, 'stations' => []];
        }

        $candidates = $requiredStationType !== null
            ? $activeStations->where('station_type', $requiredStationType)->values()
            : $activeStations->values();

        if ($preferredStaffMemberId !== null) {
            $candidates = $candidates->sortBy([
                fn (SalonStation $s): int => (int) $s->default_staff_member_id === $preferredStaffMemberId ? 0 : 1,
                fn (SalonStation $s): int => (int) $s->sort_order,
                fn (SalonStation $s): int => (int) $s->getKey(),
            ])->values();
        }

        $matched = [];
        foreach ($candidates as $station) {
            if ($station->status === 'maintenance') {
                continue;
            }

            if (! $station->isAvailableDuring($localStart, $localEnd)) {
                continue;
            }

            if (SalonStation::hasConflict(
                $branchId,
                (int) $station->getKey(),
                $utcStart->toDateTimeString(),
                $utcEnd->toDateTimeString(),
                $excludeAppointmentId,
            )) {
                continue;
            }

            $matched[] = $station;
        }

        return [
            'enforced' => true,
            'stations' => $matched,
        ];
    }

    public function ensureStationAvailable(
        SalonStation $station,
        int $branchId,
        CarbonInterface $localStart,
        CarbonInterface $localEnd,
        CarbonInterface $utcStart,
        CarbonInterface $utcEnd,
        ?int $excludeAppointmentId = null,
    ): void {
        if ($station->status === 'maintenance') {
            throw ValidationException::withMessages([
                'salon_station_id' => 'الكرسي أو الغرفة المحددة قيد الصيانة حالياً.',
            ]);
        }

        if (! $station->isAvailableDuring($localStart, $localEnd)) {
            throw ValidationException::withMessages([
                'salon_station_id' => 'الكرسي أو الغرفة المحددة خارج ساعات التشغيل في هذا التوقيت.',
            ]);
        }

        if (SalonStation::hasConflict(
            $branchId,
            (int) $station->getKey(),
            $utcStart->toDateTimeString(),
            $utcEnd->toDateTimeString(),
            $excludeAppointmentId,
        )) {
            throw ValidationException::withMessages([
                'salon_station_id' => 'الكرسي أو الغرفة المحددة مشغولة أو محجوزة في هذا التوقيت.',
            ]);
        }
    }
}
