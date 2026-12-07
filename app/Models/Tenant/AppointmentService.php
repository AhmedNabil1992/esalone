<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentService extends Model
{
    protected $fillable = [
        'appointment_id',
        'salon_service_id',
        'staff_member_id',
        'salon_station_id',
        'salon_package_id',
        'service_name',
        'duration_minutes',
        'unit_price',
        'status',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'unit_price' => 'decimal:2',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<SalonService, $this> */
    public function salonService(): BelongsTo
    {
        return $this->belongsTo(SalonService::class);
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    /** @return BelongsTo<SalonStation, $this> */
    public function salonStation(): BelongsTo
    {
        return $this->belongsTo(SalonStation::class);
    }

    /** @return BelongsTo<SalonPackage, $this> */
    public function salonPackage(): BelongsTo
    {
        return $this->belongsTo(SalonPackage::class);
    }
}
