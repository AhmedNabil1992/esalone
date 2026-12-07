<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class SalonPackage extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id',
        'catalog_item_id',
        'name',
        'category',
        'gender_scope',
        'description',
        'price',
        'duration_minutes',
        'sessions_count',
        'validity_days',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'duration_minutes' => 'integer',
            'sessions_count' => 'integer',
            'validity_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<CatalogItem, $this> */
    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    /** @return HasMany<SalonPackageService, $this> */
    public function packageServices(): HasMany
    {
        return $this->hasMany(SalonPackageService::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return BelongsToMany<SalonService, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(SalonService::class, 'salon_package_services')
            ->withPivot(['quantity', 'sort_order'])
            ->orderByPivot('sort_order');
    }

    public function originalServicesTotal(): float
    {
        $total = 0.0;
        $lines = $this->packageServices()->with('salonService')->get();

        foreach ($lines as $line) {
            if (! $line->salonService) {
                continue;
            }
            $total += (float) $line->salonService->price * max(1, (int) $line->quantity);
        }

        return round($total, 2);
    }

    public function estimatedMaterialsCost(?int $branchId = null): float
    {
        $targetBranchId = $branchId ?? ($this->branch_id ? (int) $this->branch_id : null);
        $total = 0.0;

        foreach ($this->packageServices()->with('salonService.catalogItem.components.component')->get() as $line) {
            if (! $line->salonService) {
                continue;
            }
            $total += $line->salonService->estimatedMaterialsCost($targetBranchId) * max(1, (int) $line->quantity);
        }

        if ($this->catalogItem) {
            $total += SalonService::calculateCatalogComponentsCost($this->catalogItem, $targetBranchId);
        }

        return round($total, 2);
    }

    /**
     * @return list<array{service: SalonService, unit_price: float}>
     */
    public function allocatedServicePrices(): array
    {
        $expanded = [];
        $lines = $this->packageServices()->with('salonService')->get();

        foreach ($lines as $line) {
            if (! $line->salonService) {
                continue;
            }
            $qty = max(1, (int) $line->quantity);
            for ($i = 0; $i < $qty; $i++) {
                $expanded[] = $line->salonService;
            }
        }

        if ($expanded === []) {
            return [];
        }

        $packagePrice = round(max(0.0, (float) $this->price), 2);
        $baseTotal = round(array_sum(array_map(fn (SalonService $service): float => max(0.0, (float) $service->price), $expanded)), 2);
        $count = count($expanded);
        $allocatedTotal = 0.0;
        $result = [];

        foreach ($expanded as $index => $service) {
            if ($index === $count - 1) {
                $unitPrice = round(max(0.0, $packagePrice - $allocatedTotal), 2);
            } elseif ($baseTotal > 0) {
                $unitPrice = round(($packagePrice * max(0.0, (float) $service->price)) / $baseTotal, 2);
            } else {
                $unitPrice = round($packagePrice / $count, 2);
            }

            $allocatedTotal = round($allocatedTotal + $unitPrice, 2);
            $result[] = [
                'service' => $service,
                'unit_price' => $unitPrice,
            ];
        }

        return $result;
    }

    public static function tableExists(): bool
    {
        $connection = tenancy()->initialized ? 'tenant' : config('database.default');

        return Schema::connection($connection)->hasTable('salon_packages');
    }
}
