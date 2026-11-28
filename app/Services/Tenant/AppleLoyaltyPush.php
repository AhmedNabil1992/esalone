<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class AppleLoyaltyPush
{
    public function refresh(int $customerId): int
    {
        $settings = config('services.apple_wallet');
        $connection = DB::connection('tenant');
        $tag = (int) now()->format('Uu');
        $connection->table('wallet_passes')->where('provider', 'apple')->where('customer_id', $customerId)
            ->where('update_tag', '<', $tag)->update(['update_tag' => $tag, 'updated_at' => now()]);
        $registrations = $connection->table('wallet_device_registrations')
            ->join('wallet_passes', 'wallet_passes.id', '=', 'wallet_device_registrations.wallet_pass_id')
            ->where('wallet_passes.provider', 'apple')->where('wallet_passes.customer_id', $customerId)
            ->select('wallet_device_registrations.id', 'wallet_device_registrations.push_token');

        $accepted = 0;
        foreach ($registrations->cursor() as $registration) {
            $token = Crypt::decryptString($registration->push_token);
            $response = Http::timeout(10)->withOptions([
                'version' => 2.0,
                'cert' => $settings['certificate'],
                'ssl_key' => [$settings['key'], $settings['key_password']],
            ])->withHeaders([
                'apns-topic' => $settings['pass_type_id'],
                'apns-push-type' => 'background',
                'apns-priority' => '5',
            ])->withBody('{}', 'application/json')
                ->post('https://api.push.apple.com/3/device/'.rawurlencode($token));

            if ($response->status() === 410) {
                $connection->table('wallet_device_registrations')->where('id', $registration->id)
                    ->where('push_token', $registration->push_token)->delete();

                continue;
            }

            if (! $response->successful()) {
                throw new \RuntimeException('Apple Wallet refresh rejected with HTTP '.$response->status());
            }

            $accepted++;
        }

        return $accepted;
    }
}
