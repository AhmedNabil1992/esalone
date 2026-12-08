<?php

namespace App\Actions\Tenant;

use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Customer;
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
        $validated = Validator::make($data, [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'staff_member_id' => ['required', 'integer', Rule::exists('staff_members', 'id')],
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['required', 'integer', 'distinct', Rule::exists('salon_services', 'id')],
            'start_at' => ['required', 'date'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $timeZone = (string) SystemConfig::get('sys_system_time_zone', 'Africa/Cairo');
        $startAt = Carbon::parse($validated['start_at'], $timeZone);

        if ($startAt->isPast()) {
            throw ValidationException::withMessages([
                'start_at' => 'اختر تاريخًا ووقتًا في المستقبل.',
            ]);
        }

        $startAt = $startAt->utc();

        return DB::transaction(function () use ($validated, $startAt, $timeZone, $customerId): array {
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

            $staffMember = StaffMember::query()
                ->withoutGlobalScope(BranchScope::class)
                ->where('branch_id', $branch->getKey())
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail((int) $validated['staff_member_id']);

            $services = SalonService::query()
                ->withoutGlobalScope(BranchScope::class)
                ->where('branch_id', $branch->getKey())
                ->where('is_active', true)
                ->whereIn('id', $validated['service_ids'])
                ->get();

            if ($services->count() !== count($validated['service_ids'])) {
                throw ValidationException::withMessages([
                    'service_ids' => 'اختر خدمات متاحة تابعة للفرع المحدد.',
                ]);
            }

            $durationMinutes = (int) $services->sum('duration_minutes');
            $endAt = $startAt->copy()->addMinutes($durationMinutes);
            $localStart = $startAt->copy()->setTimezone($timeZone);
            $localEnd = $endAt->copy()->setTimezone($timeZone);

            $guard = app(BookingScheduleGuard::class);
            $guard->ensureBranchOpen($branch, $localStart, $localEnd);

            if (! $staffMember->isAvailableDuring($localStart, $localEnd)) {
                throw ValidationException::withMessages([
                    'start_at' => 'الموظف لا يعمل خلال الفترة المحددة في جدول دوامه.',
                ]);
            }

            if (Appointment::hasConflict(
                $branchId,
                (int) $staffMember->getKey(),
                $startAt->toDateTimeString(),
                $endAt->toDateTimeString(),
            )) {
                throw ValidationException::withMessages([
                    'start_at' => 'الفترة المطلوبة غير متاحة لهذا الموظف. اختر وقتًا آخر.',
                ]);
            }

            $guard->ensureCustomerAvailable(
                $branchId,
                $resolvedCustomerId,
                (string) $validated['contact_phone'],
                $startAt,
                $endAt,
            );

            $requiredStationType = $guard->resolveRequiredStationType($services);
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

            $promoQuote = app(SalonPromotionPricing::class)->quote(
                $branchId,
                $services,
                $localStart,
                $customerLevelId,
            );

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
                'total_price' => $promoQuote['net_amount'],
                'status' => 'requested',
                'notes' => $validated['notes'] ?? null,
            ];
            if ($hasAppointmentStationColumn && $assignedStation !== null) {
                $appointmentPayload['salon_station_id'] = $assignedStation->getKey();
            }

            $appointment = Appointment::query()->create($appointmentPayload);

            foreach ($services as $service) {
                $itemPayload = [
                    'salon_service_id' => $service->getKey(),
                    'service_name' => $service->name,
                    'duration_minutes' => $service->duration_minutes,
                    'unit_price' => $service->price,
                ];
                if ($hasItemStationColumn && $assignedStation !== null) {
                    $itemPayload['salon_station_id'] = $assignedStation->getKey();
                }
                $appointment->items()->create($itemPayload);
            }

            return [
                'appointment' => $appointment->load(['branch', 'staffMember', 'items']),
                'token' => $token,
            ];
        });
    }
}
