<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalonPackageService extends Model
{
    protected $fillable = [
        'salon_package_id',
        'salon_service_id',
        'quantity',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<SalonPackage, $this> */
    public function salonPackage(): BelongsTo
    {
        return $this->belongsTo(SalonPackage::class);
    }

    /** @return BelongsTo<SalonService, $this> */
    public function salonService(): BelongsTo
    {
        return $this->belongsTo(SalonService::class);
    }
}
