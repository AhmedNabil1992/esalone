<?php

declare(strict_types=1);

namespace App\Jobs\Tenant;

use App\Models\Tenant;
use App\Models\Tenant\Customer;
use App\Services\Tenant\AppleLoyaltyPush;
use App\Services\Tenant\GoogleLoyaltyPass;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RefreshCustomerWallet implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $tenantId, public int $customerId, public string $provider = 'google') {}

    public function handle(GoogleLoyaltyPass $google, AppleLoyaltyPush $apple): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        $tenant?->run(function () use ($google, $apple): void {
            if (Customer::on('tenant')->whereKey($this->customerId)->where('is_active', true)->exists()
                && DB::connection('tenant')->table('wallet_passes')->where('customer_id', $this->customerId)->where('provider', $this->provider)->exists()) {
                if ($this->provider === 'apple') {
                    $apple->refresh($this->customerId);
                } else {
                    $google->refresh($this->customerId);
                }
            }
        });
    }

    public static function schedule(int $customerId): void
    {
        $tenantId = tenant()?->getTenantKey();
        if ($tenantId === null) {
            return;
        }

        $providers = array_filter([
            'apple' => filled(config('services.apple_wallet.pass_type_id')),
            'google' => filled(config('services.google_wallet.issuer_id')),
        ]);
        if ($providers === []) {
            return;
        }

        $database = DB::connection('tenant');
        $database->afterCommit(static function () use ($tenantId, $customerId, $providers, $database): void {
            try {
                $issuedProviders = $database->table('wallet_passes')->where('customer_id', $customerId)
                    ->whereIn('provider', array_keys($providers))->pluck('provider');
            } catch (Throwable $exception) {
                report($exception);

                return;
            }

            foreach ($issuedProviders as $provider) {
                try {
                    self::dispatch((string) $tenantId, $customerId, $provider);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        });
    }
}
