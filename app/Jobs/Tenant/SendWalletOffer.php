<?php

declare(strict_types=1);

namespace App\Jobs\Tenant;

use App\Models\Tenant;
use App\Models\Tenant\Offer;
use App\Models\Tenant\SystemConfig;
use App\Services\Tenant\AppleLoyaltyPush;
use App\Services\Tenant\GoogleLoyaltyPass;
use App\Support\Tenant\TenantClock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SendWalletOffer implements ShouldQueue
{
    use Queueable;

    public int $tries = 20;

    public function __construct(public string $tenantId, public int $notificationId) {}

    public function handle(GoogleLoyaltyPass $google, AppleLoyaltyPush $apple, TenantClock $clock): void
    {
        Tenant::query()->find($this->tenantId)?->run(function () use ($google, $apple, $clock): void {
            $db = DB::connection('tenant');
            $notification = $db->table('wallet_notifications')->where('id', $this->notificationId);
            $delivery = $db->transaction(function () use ($db, $notification, $clock): array {
                $row = (clone $notification)->lockForUpdate()->first();
                if (! $row || $row->status !== 'pending') {
                    return [];
                }

                $pass = $db->table('wallet_passes')->where('id', $row->wallet_pass_id)->lockForUpdate()->first();
                if (! $pass || ! in_array($pass->provider, ['apple', 'google'], true) || ! $pass->offer_alerts
                    || ($pass->provider === 'google' && (string) SystemConfig::get('sys_google_wallet_enabled', '1') !== '1')
                    || ! $db->table('customers')->where('id', $pass->customer_id)->where('is_active', true)->exists()
                    || ! in_array(SystemConfig::get('sys_wallet_offer_alerts', '0'), ['1', 1, true], true)) {
                    $notification->update(['status' => 'skipped', 'updated_at' => now()]);

                    return [];
                }

                $offerId = preg_match('/^offer:([0-9]+):[a-f0-9]{64}$/D', $row->intent, $intent)
                    ? (int) $intent[1]
                    : 0;
                $offer = Offer::on('tenant')->where('is_active', true)->find($offerId);
                $levelId = $offer && $offer->targetedCustomerLevels() !== []
                    ? $db->table('customers')->join('customer_levels', 'customer_levels.id', '=', 'customers.customer_level_id')
                        ->where('customers.id', $pass->customer_id)->where('customer_levels.is_active', true)->value('customer_levels.id')
                    : null;
                if (! $offer || $row->intent !== $offer->walletNotificationIntent()
                    || ! $offer->matchesCustomerLevel($levelId === null ? null : (int) $levelId)
                    || $offer->campaignHasExpiredAt($clock->nowLocal())) {
                    $notification->update(['status' => 'skipped', 'updated_at' => now()]);

                    return [];
                }

                $hour = (int) $clock->nowLocal()->format('G');
                $from = (int) SystemConfig::get('sys_wallet_quiet_from', 22);
                $to = (int) SystemConfig::get('sys_wallet_quiet_to', 10);
                if ($from !== $to && ($from < $to ? $hour >= $from && $hour < $to : $hour >= $from || $hour < $to)) {
                    return ['delay' => 3600];
                }

                if ($db->table('wallet_notifications')->where('wallet_pass_id', $pass->id)
                    ->where('attempted_at', '>=', now()->subDay())->exists()) {
                    $notification->update(['status' => 'rate_limited', 'updated_at' => now()]);

                    return [];
                }

                $notification->update(['status' => 'sending', 'attempted_at' => now(), 'updated_at' => now()]);

                return ['provider' => $pass->provider, 'customer_id' => $pass->customer_id, 'serial' => $pass->serial, 'title' => $row->title, 'body' => $row->body];
            });

            if (isset($delivery['delay'])) {
                $this->release($delivery['delay']);
            } elseif ($delivery !== []) {
                try {
                    if ($delivery['provider'] === 'apple') {
                        if ($apple->refresh((int) $delivery['customer_id']) === 0) {
                            $notification->update(['status' => 'skipped', 'updated_at' => now()]);

                            return;
                        }

                        $status = 200;
                    } else {
                        $status = $google->addOfferMessage($delivery['serial'], 'offer-'.$this->notificationId, $delivery['title'], $delivery['body']);
                    }
                    $notification->update(['status' => $status >= 200 && $status < 300 ? 'sent' : 'failed', 'provider_status' => $status, 'updated_at' => now()]);
                } catch (Throwable $exception) {
                    $notification->update(['status' => 'unconfirmed', 'updated_at' => now()]);
                    report($exception);
                }
            }
        });
    }
}
