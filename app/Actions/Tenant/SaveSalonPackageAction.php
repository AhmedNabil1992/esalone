<?php

declare(strict_types=1);

namespace App\Actions\Tenant;

use App\Models\Tenant\Branch;
use App\Models\Tenant\CatalogItem;
use App\Models\Tenant\ProductComponent;
use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\SalonPackageService;
use App\Models\Tenant\SalonService;
use App\Scopes\BranchScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveSalonPackageAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?SalonPackage $salonPackage = null): SalonPackage
    {
        $validated = Validator::make($data, [
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:40'],
            'gender_scope' => ['nullable', 'in:unisex,men,women'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'sessions_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'validity_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'is_active' => ['required', 'boolean'],
            'package_services' => ['required', 'array', 'min:1', 'max:30'],
            'package_services.*.salon_service_id' => ['required', 'integer', Rule::exists('salon_services', 'id')],
            'package_services.*.quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
            'component_usages' => ['sometimes', 'array', 'max:30'],
            'component_usages.*.component_id' => ['required', 'integer', 'distinct', Rule::exists('catalog_items', 'id')],
            'component_usages.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:999999.999'],
            'component_usages.*.notes' => ['nullable', 'string', 'max:100'],
        ])->validate();

        $branchId = $validated['branch_id']
            ?? ($salonPackage instanceof SalonPackage ? $salonPackage->branch_id : null)
            ?? (is_numeric(session('active_branch_id')) && (int) session('active_branch_id') > 0 ? (int) session('active_branch_id') : null)
            ?? Branch::query()->where('is_active', true)->orderBy('id')->value('id');

        if (! $branchId) {
            throw ValidationException::withMessages([
                'branch_id' => 'حدد فرعاً للباكدج.',
            ]);
        }

        $shouldSyncComponents = array_key_exists('component_usages', $data);
        /** @var list<array{component_id: int|string, quantity: float|int|string, notes?: string|null}> $componentUsages */
        $componentUsages = $validated['component_usages'] ?? [];
        /** @var list<array{salon_service_id: int|string, quantity?: int|string}> $packageServices */
        $packageServices = $validated['package_services'];

        return DB::transaction(function () use ($validated, $salonPackage, $branchId, $shouldSyncComponents, $componentUsages, $packageServices): SalonPackage {
            $serviceIds = array_values(array_unique(array_map(
                static fn (array $row): int => (int) $row['salon_service_id'],
                $packageServices,
            )));
            $services = SalonService::query()
                ->withoutGlobalScope(BranchScope::class)
                ->where('branch_id', (int) $branchId)
                ->whereIn('id', $serviceIds)
                ->get()
                ->keyBy('id');

            if ($services->count() !== count($serviceIds)) {
                throw ValidationException::withMessages([
                    'package_services' => 'اختر خدمات تابعة لنفس الفرع المحدد للباكدج.',
                ]);
            }

            $componentIds = array_values(array_unique(array_map(
                static fn (array $row): int => (int) $row['component_id'],
                $componentUsages,
            )));
            $components = CatalogItem::query()
                ->whereIn('id', $componentIds)
                ->where('is_component', true)
                ->where('is_active', true)
                ->get()
                ->keyBy('id');

            if ($components->count() !== count($componentIds)) {
                throw ValidationException::withMessages([
                    'component_usages' => 'اختر خامات نشطة ومحددة للاستخدام كمكونات.',
                ]);
            }

            $computedDuration = 0;
            foreach ($packageServices as $row) {
                $service = $services->get((int) $row['salon_service_id']);
                if ($service) {
                    $computedDuration += ((int) $service->duration_minutes) * max(1, (int) ($row['quantity'] ?? 1));
                }
            }

            $durationMinutes = isset($validated['duration_minutes']) && (int) $validated['duration_minutes'] > 0
                ? (int) $validated['duration_minutes']
                : max(1, $computedDuration);

            $package = $salonPackage ?? new SalonPackage;
            $package->fill([
                'branch_id' => (int) $branchId,
                'name' => trim((string) $validated['name']),
                'category' => $validated['category'] ?? 'groom_bride',
                'gender_scope' => $validated['gender_scope'] ?? 'unisex',
                'description' => $validated['description'] ?? null,
                'price' => $validated['price'],
                'duration_minutes' => $durationMinutes,
                'sessions_count' => (int) ($validated['sessions_count'] ?? 1),
                'validity_days' => $validated['validity_days'] ?? null,
                'is_active' => (bool) $validated['is_active'],
            ]);
            $package->save();

            $catalogItem = $package->catalogItem ?? new CatalogItem;
            $hasComponents = $shouldSyncComponents
                ? $components->isNotEmpty()
                : $catalogItem->components()->exists();
            $catalogItem->fill([
                'name' => Str::limit($package->name, 20, ''),
                'description' => Str::limit((string) $package->description, 50, ''),
                'purchase_price' => 0,
                'sale_price' => $package->price,
                'is_product' => $hasComponents,
                'is_component' => false,
                'is_active' => $package->is_active,
            ]);
            $catalogItem->save();

            $package->catalogItem()->associate($catalogItem);
            $package->saveQuietly();

            $package->packageServices()->delete();
            foreach ($packageServices as $index => $row) {
                SalonPackageService::query()->create([
                    'salon_package_id' => $package->getKey(),
                    'salon_service_id' => (int) $row['salon_service_id'],
                    'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
                    'sort_order' => $index,
                ]);
            }

            if ($shouldSyncComponents) {
                $catalogItem->components()->delete();

                foreach ($componentUsages as $index => $componentUsage) {
                    ProductComponent::query()->create([
                        'product_id' => $catalogItem->getKey(),
                        'component_id' => (int) $componentUsage['component_id'],
                        'quantity' => $componentUsage['quantity'],
                        'notes' => $componentUsage['notes'] ?? null,
                        'sort_order' => $index,
                    ]);
                }
            }

            return $package->refresh()->load(['packageServices.salonService', 'catalogItem.components']);
        });
    }
}
