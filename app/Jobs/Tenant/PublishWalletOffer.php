<?php

declare(strict_types=1);

namespace App\Jobs\Tenant;

use App\Models\Tenant;
use App\Models\Tenant\Offer;
use App\Models\Tenant\SystemConfig;
use App\Support\Tenant\TenantClock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PublishWalletOffer implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $tenantId, public int $offerId) {}

    public function handle(TenantClock $clock): void
    {
        Tenant::query()->find($this->tenantId)?->run(function () use ($clock): void {
            $offer = Offer::on('tenant')->where('is_active', true)->find($this->offerId);
            if (! $offer || ! in_array(SystemConfig::get('sys_wallet_offer_alerts', '0'), ['1', 1, true], true)) {
                return;
            }

            if ($offer->campaignHasExpiredAt($clock->nowLocal())) {
                return;
            }

            $db = DB::connection('tenant');
            $title = Str::limit((string) $offer->name, 80, '');
            $body = Str::limit(trim((string) $offer->remark) ?: 'عرض جديد في الصالون. راجع التفاصيل واحجز موعدك.', 255, '');
            $intent = $offer->walletNotificationIntent();
            $providers = array_keys(array_filter([
                'apple' => filled(config('services.apple_wallet.pass_type_id')),
                'google' => filled(config('services.google_wallet.issuer_id'))
                    && (string) SystemConfig::get('sys_google_wallet_enabled', '1') === '1',
            ]));
            $passes = $db->table('wallet_passes')->where('offer_alerts', true)->whereIn('provider', $providers)
                ->where(function ($eligible): void {
                    $eligible->where('provider', 'google')
                        ->orWhere(function ($apple): void {
                            $apple->where('provider', 'apple')->whereExists(function ($registration): void {
                                $registration->selectRaw('1')->from('wallet_device_registrations')
                                    ->whereColumn('wallet_device_registrations.wallet_pass_id', 'wallet_passes.id');
                            });
                        });
                });
            $levels = $offer->targetedCustomerLevels();
            if ($levels !== []) {
                $passes->whereExists(fn ($customer) => $customer->selectRaw('1')->from('customers')
                    ->join('customer_levels', 'customer_levels.id', '=', 'customers.customer_level_id')
                    ->whereColumn('customers.id', 'wallet_passes.customer_id')
                    ->where('customer_levels.is_active', true)
                    ->whereIn('customers.customer_level_id', $levels));
            }

            foreach ($passes->lazyById(100) as $pass) {
                $notifications = $db->table('wallet_notifications');
                $notifications->insertOrIgnore([
                    'wallet_pass_id' => $pass->id,
                    'intent' => $intent,
                    'title' => $title,
                    'body' => $body,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $id = $notifications->where('wallet_pass_id', $pass->id)->where('intent', $intent)
                    ->where('status', 'pending')->value('id');
                if ($id !== null) {
                    SendWalletOffer::dispatch($this->tenantId, (int) $id);
                }
            }
        });
    }
}
