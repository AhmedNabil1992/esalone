<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Scopes\BranchScope;
use App\Support\Tenant\WeeklySchedule;
use App\Traits\BelongsToBranch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalonStation extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id',
        'name',
        'code',
        'station_type',
        'gender_scope',
        'default_staff_member_id',
        'status',
        'sort_order',
        'notes',
        'weekly_schedule',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'weekly_schedule' => 'array',
    ];

    public function isAvailableDuring(CarbonInterface $startsAt, CarbonInterface $endsAt): bool
    {
        return WeeklySchedule::isAvailableDuring($this->weekly_schedule, $startsAt, $endsAt);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function defaultStaffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'default_staff_member_id');
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'salon_station_id');
    }

    /** @return HasOne<Appointment, $this> */
    public function activeAppointment(): HasOne
    {
        return $this->hasOne(Appointment::class, 'salon_station_id')
            ->where('status', 'in_progress')
            ->latestOfMany();
    }

    public static function hasConflict(
        int $branchId,
        int $stationId,
        string $startAt,
        string $endAt,
        ?int $excludeAppointmentId = null,
    ): bool {
        return Appointment::withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $branchId)
            ->where('salon_station_id', $stationId)
            ->whereIn('status', Appointment::RESERVED_STATUSES)
            ->when($excludeAppointmentId, fn ($query) => $query->where('id', '!=', $excludeAppointmentId))
            ->where('start_at', '<', $endAt)
            ->where('end_at', '>', $startAt)
            ->exists();
    }
}
