<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Offer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SalonOfferConflictValidator
{
    public function save(Offer $offer): Offer
    {
        return DB::connection('tenant')->transaction(function () use ($offer): Offer {
            if ($offer->is_active) {
                $conflicts = Offer::query()
                    ->where('is_active', true)
                    ->where('branch_id', $offer->branch_id)
                    ->where('priority', (int) ($offer->priority ?? 100))
                    ->when($offer->exists, fn ($query) => $query->where('id', '!=', $offer->getKey()))
                    ->lockForUpdate()
                    ->get();

                foreach ($conflicts as $other) {
                    if ($this->overlaps($offer, $other)) {
                        throw ValidationException::withMessages([
                            'priority' => "يوجد عرض نشط متداخل بنفس الأولوية ({$other->name}). غيّر الأولوية أو الخدمات.",
                        ]);
                    }
                }
            }

            $offer->save();

            return $offer;
        });
    }

    private function overlaps(Offer $a, Offer $b): bool
    {
        $servicesA = array_values(array_unique(array_filter([
            ...array_map('intval', $a->salon_service_ids ?? []),
            $a->reward_salon_service_id ? (int) $a->reward_salon_service_id : 0,
        ])));
        $servicesB = array_values(array_unique(array_filter([
            ...array_map('intval', $b->salon_service_ids ?? []),
            $b->reward_salon_service_id ? (int) $b->reward_salon_service_id : 0,
        ])));
        if ($servicesA !== [] && $servicesB !== [] && array_intersect($servicesA, $servicesB) === []) {
            return false;
        }

        $daysA = array_values(array_map('intval', $a->weekdays ?? []));
        $daysB = array_values(array_map('intval', $b->weekdays ?? []));
        if ($daysA !== [] && $daysB !== [] && array_intersect($daysA, $daysB) === []) {
            return false;
        }

        if ($a->starts_on && $b->ends_on && $a->starts_on->toDateString() > $b->ends_on->toDateString()) {
            return false;
        }
        if ($b->starts_on && $a->ends_on && $b->starts_on->toDateString() > $a->ends_on->toDateString()) {
            return false;
        }

        return true;
    }
}
