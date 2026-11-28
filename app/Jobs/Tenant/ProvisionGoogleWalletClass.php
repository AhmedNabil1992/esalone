<?php

declare(strict_types=1);

namespace App\Jobs\Tenant;

use App\Models\Tenant;
use App\Models\Tenant\SystemConfig;
use App\Services\Tenant\GoogleLoyaltyPass;
use App\Services\Tenant\GoogleWalletDesign;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ProvisionGoogleWalletClass implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 30;

    public function __construct(public string $tenantId) {}

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->tenantId))->releaseAfter(30)->expireAfter(90)];
    }

    public function handle(GoogleLoyaltyPass $wallet): void
    {
        Tenant::query()->find($this->tenantId)?->run(function () use ($wallet): void {
            if ((string) SystemConfig::get('sys_google_wallet_enabled') !== '1') {
                return;
            }

            $name = trim((string) SystemConfig::get('sys_shop_name', '')) ?: 'بطاقة الولاء';
            $locations = GoogleLoyaltyPass::nearbyLocations();
            $design = GoogleWalletDesign::fingerprint();
            $branding = GoogleLoyaltyPass::classBranding();
            $wallet->provisionClass($name, $locations, $branding);
            SystemConfig::set('sys_google_wallet_branding_synced', hash('sha256', json_encode($branding, JSON_THROW_ON_ERROR)));
            SystemConfig::set('sys_google_wallet_class_locations', json_encode($locations, JSON_THROW_ON_ERROR));
            SystemConfig::set('sys_google_wallet_class_status', 'approved');

            if (SystemConfig::get('sys_google_wallet_class_name') === null || SystemConfig::get('sys_google_wallet_design_synced') !== $design) {
                $passes = DB::connection('tenant')->table('wallet_passes')->where('provider', 'google');
                foreach ($passes->lazyById(100) as $pass) {
                    RefreshCustomerWallet::dispatch($this->tenantId, (int) $pass->customer_id);
                }
            }

            SystemConfig::set('sys_google_wallet_class_name', $name);
            SystemConfig::set('sys_google_wallet_design_synced', $design);
        });
    }

    public function failed(Throwable $exception): void
    {
        Tenant::query()->find($this->tenantId)?->run(function () use ($exception): void {
            if ((string) SystemConfig::get('sys_google_wallet_enabled') === '1'
                && SystemConfig::get('sys_google_wallet_class_status') !== 'approved') {
                $error = match (true) {
                    $exception instanceof RequestException => 'http_'.$exception->response->status(),
                    $exception instanceof ConnectionException => 'connection',
                    $exception instanceof HttpExceptionInterface && $exception->getStatusCode() === 503 => 'credentials',
                    default => 'class_configuration',
                };
                SystemConfig::set('sys_google_wallet_class_error', $error);
                SystemConfig::set('sys_google_wallet_class_status', 'failed');
            }
        });
    }
}
