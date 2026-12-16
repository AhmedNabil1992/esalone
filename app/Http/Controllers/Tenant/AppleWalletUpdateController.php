<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Services\Tenant\LoyaltySummary;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use stdClass;

final class AppleWalletUpdateController
{
    public function register(Request $request, string $device, string $type, string $serial): Response
    {
        $pass = $this->authorizedPass($request, $type, $serial);
        $data = $request->validate(['pushToken' => ['required', 'string', 'max:256', 'regex:/^[a-fA-F0-9]+$/D']]);
        $registered = $this->registrations()->insertOrIgnore([
            'wallet_pass_id' => $pass->id,
            'device_id' => $device,
            'push_token' => Crypt::encryptString($data['pushToken']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if (! $registered) {
            $this->registrations()->where('wallet_pass_id', $pass->id)->where('device_id', $device)
                ->update(['push_token' => Crypt::encryptString($data['pushToken']), 'updated_at' => now()]);
        }

        return response('', $registered ? 201 : 200);
    }

    public function unregister(Request $request, string $device, string $type, string $serial): Response
    {
        $pass = $this->authorizedPass($request, $type, $serial);
        $this->registrations()->where('wallet_pass_id', $pass->id)->where('device_id', $device)->delete();

        return response('');
    }

    public function changes(Request $request, string $device, string $type): JsonResponse|Response
    {
        $this->checkType($type);
        $since = $request->query('passesUpdatedSince');
        abort_if($since !== null && (! is_string($since) || ! preg_match('/^[0-9]{1,18}$/D', $since)), 400);
        $passes = $this->registrations()->join('wallet_passes', 'wallet_passes.id', '=', 'wallet_device_registrations.wallet_pass_id')
            ->where('wallet_device_registrations.device_id', $device)
            ->where('wallet_passes.provider', 'apple')
            ->when($since !== null, fn (Builder $query) => $query->where('wallet_passes.update_tag', '>', (int) $since))
            ->get(['wallet_passes.serial', 'wallet_passes.update_tag']);

        return $passes->isEmpty()
            ? response()->noContent()
            : response()->json(['serialNumbers' => $passes->pluck('serial'), 'lastUpdated' => (string) $passes->max('update_tag')]);
    }

    public function download(Request $request, string $type, string $serial, AppleWalletPassController $issuer, LoyaltySummary $loyalty): Response
    {
        $pass = $this->authorizedPass($request, $type, $serial);

        return $issuer->download((int) $pass->customer_id, $serial, $loyalty);
    }

    public function log(): Response
    {
        return response()->noContent();
    }

    private function authorizedPass(Request $request, string $type, string $serial): stdClass
    {
        $this->checkType($type);
        abort_unless(hash_equals('ApplePass '.AppleWalletPassController::authenticationToken($serial), (string) $request->header('Authorization')), 401);
        $pass = DB::connection('tenant')->table('wallet_passes')->where('provider', 'apple')->where('serial', $serial)->first();
        abort_if($pass === null, 404);

        return $pass;
    }

    private function checkType(string $type): void
    {
        abort_unless(tenancy()->initialized && $type === config('services.apple_wallet.pass_type_id'), 404);
    }

    private function registrations(): Builder
    {
        return DB::connection('tenant')->table('wallet_device_registrations');
    }
}
