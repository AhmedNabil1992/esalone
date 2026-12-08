<?php

namespace App\Models\Tenant;

use App\Support\Tenant\WeeklySchedule;
use App\Traits\BelongsToBranch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffMember extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id',
        'name',
        'job_title',
        'phone',
        'email',
        'is_active',
        'weekly_schedule',
        'commission_rate',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'weekly_schedule' => 'array',
        'commission_rate' => 'decimal:2',
    ];

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return HasMany<StaffCommission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(StaffCommission::class);
    }

    public function isAvailableDuring(CarbonInterface $startsAt, CarbonInterface $endsAt): bool
    {
        return WeeklySchedule::isAvailableDuring($this->weekly_schedule, $startsAt, $endsAt);
    }
}
