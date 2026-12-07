<?php

namespace App\Models\Tenant;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class SalonService extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id',
        'catalog_item_id',
        'name',
        'category',
        'required_station_type',
        'gender_scope',
        'description',
        'duration_minutes',
        'price',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<CatalogItem, $this> */
    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    /** @return HasMany<AppointmentService, $this> */
    public function appointmentServices(): HasMany
    {
        return $this->hasMany(AppointmentService::class);
    }

    public function estimatedMaterialsCost(?int $branchId = null): float
    {
        if (! $this->catalogItem) {
            return 0.0;
        }

        return self::calculateCatalogComponentsCost(
            $this->catalogItem,
            $branchId ?? ($this->branch_id ? (int) $this->branch_id : null),
        );
    }

    public static function calculateCatalogComponentsCost(CatalogItem $catalogItem, ?int $branchId = null): float
    {
        $components = $catalogItem->components()->with('component')->get();
        if ($components->isEmpty()) {
            return 0.0;
        }

        $warehouseId = null;
        $connection = tenancy()->initialized ? 'tenant' : config('database.default');
        $hasWarehouses = Schema::connection($connection)->hasTable('warehouses')
            && Schema::connection($connection)->hasTable('warehouse_stocks');

        if ($hasWarehouses) {
            $warehouseId = Warehouse::query()
                ->where('is_active', true)
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->value('id') ?? Warehouse::query()->where('is_active', true)->value('id');
        }

        $total = 0.0;
        foreach ($components as $componentRelation) {
            $componentItem = $componentRelation->component;
            if (! $componentItem) {
                continue;
            }

            $unitCost = (float) $componentItem->purchase_price;
            if ($warehouseId) {
                $stock = WarehouseStock::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('catalog_item_id', $componentRelation->component_id)
                    ->first();

                if ($stock && (float) $stock->quantity > 0) {
                    $unitCost = round((float) $stock->amount / (float) $stock->quantity, 4);
                }
            }

            $total += (float) $componentRelation->quantity * $unitCost;
        }

        return round($total, 2);
    }
}
