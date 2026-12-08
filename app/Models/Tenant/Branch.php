<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Support\Tenant\WeeklySchedule;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'phone',
        'address',
        'weekly_schedule',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'weekly_schedule' => 'array',
    ];

    public function isAvailableDuring(CarbonInterface $startsAt, CarbonInterface $endsAt): bool
    {
        return WeeklySchedule::isAvailableDuring($this->weekly_schedule, $startsAt, $endsAt);
    }

    /** @return array{open: int, close: int}|null */
    public function dayWindowMinutes(int $dayOfWeek): ?array
    {
        return WeeklySchedule::dayWindowMinutes($this->weekly_schedule, $dayOfWeek);
    }

    protected static function booted(): void
    {
        static::creating(function (Branch $branch): void {
            if (blank($branch->code)) {
                $nextId = ((int) static::max('id')) + 1;
                $branch->code = 'BR-'.str_pad((string) $nextId, 3, '0', STR_PAD_LEFT);
            }
        });
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'branch_user');
    }

    /** @return HasMany<Warehouse, $this> */
    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class, 'branch_id');
    }
}
