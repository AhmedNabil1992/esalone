<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Offer;
use App\Models\Tenant\SalonService;
use App\Scopes\BranchScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;

final class SalonPromotionPricing
{
    /**
     * @param  iterable<int, SalonService|array{id: int, name?: string, price: float|int|string}>  $services
     * @return array{
     *     subtotal: float,
     *     discount_amount: float,
     *     net_amount: float,
     *     reason: ?string,
     *     applications: list<array{offer_id: int, offer_name: string, offer_type: string, discount_amount: float, terms: array<string, mixed>}>
     * }
     */
    public function quote(int $branchId, iterable $services, CarbonInterface $localNow, ?int $customerLevelId = null): array
    {
        $lines = [];
        $index = 0;

        foreach ($services as $service) {
            if ($service instanceof SalonService) {
                $lines[] = [
                    'index' => $index++,
                    'service_id' => (int) $service->id,
                    'name' => (string) $service->name,
                    'price' => round(max(0, (float) $service->price), 2),
                ];
            } elseif (is_array($service)) {
                $lines[] = [
                    'index' => $index++,
                    'service_id' => (int) $service['id'],
                    'name' => (string) ($service['name'] ?? 'خدمة'),
                    'price' => round(max(0, (float) $service['price']), 2),
                ];
            }
        }

        $subtotal = round((float) array_sum(array_column($lines, 'price')), 2);

        if ($lines === [] || ! $this->offersTableExists()) {
            return [
                'subtotal' => $subtotal,
                'discount_amount' => 0.0,
                'net_amount' => $subtotal,
                'reason' => null,
                'applications' => [],
            ];
        }

        $offers = Offer::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get()
            ->filter(fn (Offer $offer): bool => $offer->isActiveAt($localNow, $customerLevelId));

        $consumed = [];
        $applications = [];
        $totalDiscount = 0.0;

        foreach ($offers as $offer) {
            $unconsumed = array_values(array_filter(
                $lines,
                static fn (array $line): bool => ! in_array($line['index'], $consumed, true),
            ));

            if ($unconsumed === []) {
                break;
            }

            $offerType = (string) ($offer->offer_type ?? 'service_discount');
            $application = match ($offerType) {
                'bundle_price' => $this->applyBundle($offer, $unconsumed),
                'service_combo' => $this->applyCombo($offer, $unconsumed),
                default => $this->applyServiceDiscount($offer, $unconsumed),
            };

            if ($application === null || $application['discount_amount'] <= 0) {
                continue;
            }

            foreach ($application['consumed_indices'] as $usedIndex) {
                $consumed[] = $usedIndex;
            }

            $totalDiscount = round($totalDiscount + $application['discount_amount'], 2);
            $applications[] = [
                'offer_id' => (int) $offer->id,
                'offer_name' => (string) $offer->name,
                'offer_type' => $offerType,
                'discount_amount' => $application['discount_amount'],
                'terms' => $application['terms'],
            ];
        }

        $totalDiscount = round(min($subtotal, $totalDiscount), 2);
        $netAmount = round(max(0, $subtotal - $totalDiscount), 2);
        $reason = $applications !== []
            ? 'عرض: '.implode(' + ', array_column($applications, 'offer_name'))
            : null;

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $totalDiscount,
            'net_amount' => $netAmount,
            'reason' => $reason,
            'applications' => $applications,
        ];
    }

    /**
     * @param  list<array{index: int, service_id: int, name: string, price: float}>  $unconsumed
     * @return array{discount_amount: float, consumed_indices: list<int>, terms: array<string, mixed>}|null
     */
    private function applyBundle(Offer $offer, array $unconsumed): ?array
    {
        $requiredIds = array_values(array_unique(array_filter(array_map('intval', $offer->salon_service_ids ?? []))));
        if (count($requiredIds) < 2) {
            return null;
        }

        $matchedLines = [];
        $usedPoolIndices = [];

        foreach ($requiredIds as $requiredId) {
            $found = null;
            foreach ($unconsumed as $line) {
                if ($line['service_id'] === $requiredId && ! in_array($line['index'], $usedPoolIndices, true)) {
                    $found = $line;
                    break;
                }
            }

            if ($found === null) {
                return null;
            }

            $matchedLines[] = $found;
            $usedPoolIndices[] = $found['index'];
        }

        $bundleBase = round((float) array_sum(array_column($matchedLines, 'price')), 2);
        $discount = $this->calculateAggregateDiscount((string) $offer->discount_type, (float) $offer->price, $bundleBase);

        if ($discount <= 0) {
            return null;
        }

        return [
            'discount_amount' => $discount,
            'consumed_indices' => $usedPoolIndices,
            'terms' => [
                'offer_name' => $offer->name,
                'offer_type' => 'bundle_price',
                'service_ids' => $requiredIds,
                'bundle_base' => $bundleBase,
                'package_price' => round($bundleBase - $discount, 2),
            ],
        ];
    }

    /**
     * @param  list<array{index: int, service_id: int, name: string, price: float}>  $unconsumed
     * @return array{discount_amount: float, consumed_indices: list<int>, terms: array<string, mixed>}|null
     */
    private function applyCombo(Offer $offer, array $unconsumed): ?array
    {
        $configuredIds = array_values(array_unique(array_filter(array_map('intval', $offer->salon_service_ids ?? []))));
        $rewardId = $offer->reward_salon_service_id ? (int) $offer->reward_salon_service_id : null;
        $minCount = max(2, (int) ($offer->min_services_count ?? 2));

        $rewardLine = null;
        $usedIndices = [];

        if ($rewardId !== null) {
            foreach ($unconsumed as $line) {
                if ($line['service_id'] === $rewardId) {
                    $rewardLine = $line;
                    break;
                }
            }

            if ($rewardLine === null) {
                return null;
            }

            if ($configuredIds !== [] && ! in_array($rewardId, $configuredIds, true)) {
                $qualifying = array_values(array_filter(
                    $unconsumed,
                    static fn (array $line): bool => $line['index'] !== $rewardLine['index']
                        && in_array($line['service_id'], $configuredIds, true),
                ));
                $requiredQualifying = max(1, min($minCount, count($configuredIds)));
                if (count($qualifying) < $requiredQualifying) {
                    return null;
                }

                $usedIndices = [
                    ...array_column(array_slice($qualifying, 0, $requiredQualifying), 'index'),
                    $rewardLine['index'],
                ];
            } else {
                $pool = $configuredIds === []
                    ? $unconsumed
                    : array_values(array_filter(
                        $unconsumed,
                        static fn (array $line): bool => in_array($line['service_id'], $configuredIds, true),
                    ));
                if (count($pool) < $minCount) {
                    return null;
                }

                $others = array_values(array_filter(
                    $pool,
                    static fn (array $line): bool => $line['index'] !== $rewardLine['index'],
                ));
                $usedIndices = [
                    $rewardLine['index'],
                    ...array_column(array_slice($others, 0, $minCount - 1), 'index'),
                ];
            }
        } else {
            $pool = $configuredIds === []
                ? $unconsumed
                : array_values(array_filter(
                    $unconsumed,
                    static fn (array $line): bool => in_array($line['service_id'], $configuredIds, true),
                ));

            if (count($pool) < $minCount) {
                return null;
            }

            usort(
                $pool,
                static fn (array $a, array $b): int => [$a['price'], $a['index']] <=> [$b['price'], $b['index']],
            );

            $rewardLine = $pool[0];
            $usedIndices = array_column(array_slice($pool, 0, $minCount), 'index');
        }

        $discount = $this->calculateAggregateDiscount(
            (string) $offer->discount_type,
            (float) $offer->price,
            $rewardLine['price'],
        );

        if ($discount <= 0) {
            return null;
        }

        return [
            'discount_amount' => $discount,
            'consumed_indices' => array_values(array_unique($usedIndices)),
            'terms' => [
                'offer_name' => $offer->name,
                'offer_type' => 'service_combo',
                'reward_service_id' => $rewardLine['service_id'],
                'reward_service_name' => $rewardLine['name'],
                'discount_type' => $offer->discount_type,
                'value' => (float) $offer->price,
            ],
        ];
    }

    /**
     * @param  list<array{index: int, service_id: int, name: string, price: float}>  $unconsumed
     * @return array{discount_amount: float, consumed_indices: list<int>, terms: array<string, mixed>}|null
     */
    private function applyServiceDiscount(Offer $offer, array $unconsumed): ?array
    {
        $configuredIds = array_values(array_unique(array_filter(array_map('intval', $offer->salon_service_ids ?? []))));
        $totalDiscount = 0.0;
        $usedIndices = [];

        foreach ($unconsumed as $line) {
            if ($configuredIds !== [] && ! in_array($line['service_id'], $configuredIds, true)) {
                continue;
            }

            $lineDiscount = $this->calculateAggregateDiscount(
                (string) $offer->discount_type,
                (float) $offer->price,
                $line['price'],
            );

            if ($lineDiscount > 0) {
                $totalDiscount = round($totalDiscount + $lineDiscount, 2);
                $usedIndices[] = $line['index'];
            }
        }

        if ($totalDiscount <= 0) {
            return null;
        }

        return [
            'discount_amount' => $totalDiscount,
            'consumed_indices' => $usedIndices,
            'terms' => [
                'offer_name' => $offer->name,
                'offer_type' => 'service_discount',
                'discount_type' => $offer->discount_type,
                'value' => (float) $offer->price,
            ],
        ];
    }

    private function calculateAggregateDiscount(string $discountType, float $offerValue, float $basePrice): float
    {
        if ($basePrice <= 0) {
            return 0.0;
        }

        $discount = match ($discountType) {
            'percentage' => round($basePrice * min(100, max(0, $offerValue)) / 100, 2),
            'fixed_amount' => round(min($basePrice, max(0, $offerValue)), 2),
            default => round(max(0, $basePrice - max(0, $offerValue)), 2),
        };

        return round(min($basePrice, max(0, $discount)), 2);
    }

    private function offersTableExists(): bool
    {
        return tenancy()->initialized
            ? Schema::connection('tenant')->hasTable('offers')
            : Schema::hasTable('offers');
    }
}
