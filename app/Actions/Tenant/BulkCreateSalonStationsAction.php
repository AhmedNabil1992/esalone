<?php

declare(strict_types=1);

namespace App\Actions\Tenant;

use App\Models\Tenant\SalonStation;
use App\Scopes\BranchScope;
use App\Support\Tenant\SalonCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BulkCreateSalonStationsAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return Collection<int, SalonStation>
     */
    public function execute(array $data): Collection
    {
        $validated = Validator::make($data, [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'station_type' => ['required', 'string', Rule::in(array_keys(SalonCatalog::stationTypes()))],
            'name_prefix' => ['required', 'string', 'max:60'],
            'count' => ['required', 'integer', 'min:1', 'max:50'],
            'gender_scope' => ['nullable', 'in:unisex,men,women'],
            'start_number' => ['nullable', 'integer', 'min:1', 'max:999'],
        ])->validate();

        $branchId = (int) $validated['branch_id'];
        $stationType = (string) $validated['station_type'];
        $prefix = trim((string) $validated['name_prefix']);
        $count = (int) $validated['count'];
        $genderScope = (string) ($validated['gender_scope'] ?? 'unisex');

        $existingCount = SalonStation::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $branchId)
            ->where('station_type', $stationType)
            ->count();

        $startNumber = (int) ($validated['start_number'] ?? ($existingCount + 1));
        $maxSort = (int) SalonStation::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $branchId)
            ->max('sort_order');

        $codePrefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $stationType) ?: 'STN', 0, 3));

        return DB::transaction(function () use ($branchId, $stationType, $prefix, $count, $genderScope, $startNumber, $maxSort, $codePrefix): Collection {
            $created = collect();

            for ($i = 0; $i < $count; $i++) {
                $number = $startNumber + $i;
                $station = SalonStation::query()->create([
                    'branch_id' => $branchId,
                    'name' => "{$prefix} {$number}",
                    'code' => sprintf('%s-%02d', $codePrefix, $number),
                    'station_type' => $stationType,
                    'gender_scope' => $genderScope,
                    'status' => 'available',
                    'sort_order' => $maxSort + $i + 1,
                    'is_active' => true,
                ]);

                $created->push($station);
            }

            return $created;
        });
    }
}
