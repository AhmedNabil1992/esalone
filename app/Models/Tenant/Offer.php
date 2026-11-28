<?php

namespace App\Models\Tenant;

use App\Traits\BelongsToBranch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;

/** @property int|null $branch_id */
class Offer extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'branch_id',
        'name',
        'devices',
        'time_from',
        'time_to',
        'period',
        'play_type',
        'price',
        'remark',
        'is_active',
        'offer_type',
        'discount_type',
        'salon_service_ids',
        'min_services_count',
        'reward_salon_service_id',
        'starts_on',
        'ends_on',
        'weekdays',
        'priority',
        'customer_level_ids',
        'wallet_published_at',
    ];

    protected $casts = [
        'period' => 'integer',
        'price' => 'decimal:2',
        'is_active' => 'boolean',
        'salon_service_ids' => 'array',
        'min_services_count' => 'integer',
        'reward_salon_service_id' => 'integer',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'weekdays' => 'array',
        'priority' => 'integer',
        'customer_level_ids' => 'array',
        'wallet_published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $offer): void {
            $offer->offer_type ??= 'service_discount';
            $offer->discount_type ??= 'fixed_price';
            $offer->priority ??= 100;

            if ($offer->offer_type === 'service_combo') {
                $offer->min_services_count ??= 2;
            }

            if ($offer->offer_type !== 'service_combo') {
                $offer->min_services_count = $offer->min_services_count ?: null;
                $offer->reward_salon_service_id = null;
            }

            $rules = [
                'offer_type' => ['required', 'in:service_discount,service_combo,bundle_price'],
                'discount_type' => ['required', 'in:fixed_price,percentage,fixed_amount'],
                'price' => ['required', 'numeric', 'min:0', ...($offer->discount_type === 'percentage' ? ['max:100'] : [])],
                'priority' => ['required', 'integer', 'min:1'],
                'min_services_count' => [$offer->offer_type === 'service_combo' ? 'required' : 'nullable', 'integer', 'min:2'],
                'reward_salon_service_id' => ['nullable', 'integer'],
                'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
                'time_from' => ['nullable', 'date_format:H:i:s', 'required_with:time_to'],
                'time_to' => ['nullable', 'date_format:H:i:s', 'required_with:time_from'],
            ];

            if ($offer->offer_type === 'bundle_price') {
                $rules['salon_service_ids'] = ['required', 'array', 'min:2'];
            }

            Validator::make($offer->toArray(), $rules)->validate();
        });
    }

    /** @return BelongsTo<SalonService, $this> */
    public function rewardService(): BelongsTo
    {
        return $this->belongsTo(SalonService::class, 'reward_salon_service_id');
    }

    public function offerTypeLabel(): string
    {
        return match ($this->offer_type) {
            'bundle_price' => 'باكدج متكامل',
            'service_combo' => 'عرض متعدد الخدمات',
            default => 'عرض خدمات',
        };
    }

    public function walletNotificationIntent(): string
    {
        $terms = $this->only([
            'name', 'remark', 'branch_id', 'offer_type', 'discount_type', 'salon_service_ids',
            'min_services_count', 'reward_salon_service_id', 'price', 'starts_on', 'ends_on',
            'weekdays', 'time_from', 'time_to', 'customer_level_ids',
        ]);

        return 'offer:'.$this->getKey().':'.hash('sha256', json_encode($terms, JSON_THROW_ON_ERROR));
    }

    public function campaignHasExpiredAt(CarbonInterface $localTime): bool
    {
        if ($this->ends_on === null) {
            return false;
        }

        $endDate = $this->ends_on->toDateString();
        if ($endDate >= $localTime->toDateString()) {
            return false;
        }

        $endsAfterMidnight = filled($this->time_from) && filled($this->time_to) && $this->time_from > $this->time_to;

        return ! ($endsAfterMidnight && $endDate === $localTime->copy()->subDay()->toDateString()
            && $localTime->format('H:i:s') < $this->time_to);
    }

    /** @return list<int> */
    public function targetedCustomerLevels(): array
    {
        return array_values(array_map('intval', $this->customer_level_ids ?? []));
    }

    public function matchesCustomerLevel(?int $levelId): bool
    {
        $targets = $this->targetedCustomerLevels();

        return $targets === [] || in_array($levelId, $targets, true);
    }

    public function isActiveAt(CarbonInterface $localNow, ?int $customerLevelId = null): bool
    {
        if (! $this->is_active || ! $this->matchesCustomerLevel($customerLevelId)) {
            return false;
        }

        $today = $localNow->toDateString();
        if ($this->starts_on && $today < $this->starts_on->toDateString()) {
            return false;
        }
        if ($this->ends_on && $today > $this->ends_on->toDateString()) {
            return false;
        }

        $weekdays = array_values(array_map('intval', $this->weekdays ?? []));
        if ($weekdays !== [] && ! in_array($localNow->dayOfWeek, $weekdays, true)) {
            return false;
        }

        if (filled($this->time_from) && filled($this->time_to)) {
            $time = $localNow->format('H:i:s');

            return $this->time_from <= $this->time_to
                ? $time >= $this->time_from && $time < $this->time_to
                : $time >= $this->time_from || $time < $this->time_to;
        }

        return true;
    }

    public function appliesToSalonService(SalonService $service, CarbonInterface $localNow, ?int $customerLevelId = null): bool
    {
        if (($this->offer_type ?? 'service_discount') !== 'service_discount'
            || ! $this->isActiveAt($localNow, $customerLevelId)) {
            return false;
        }

        if ($this->branch_id && (int) $this->branch_id !== (int) $service->branch_id) {
            return false;
        }

        $serviceIds = array_values(array_map('intval', $this->salon_service_ids ?? []));

        return $serviceIds === [] || in_array((int) $service->id, $serviceIds, true);
    }
}
