<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Models\Tenant\Customer;
use App\Services\Tenant\GoogleLoyaltyPass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class GoogleWalletPassController
{
    public function fromCustomer(Request $request, GoogleLoyaltyPass $wallet): RedirectResponse
    {
        $customer = Auth::guard('customer')->user();
        abort_unless($customer instanceof Customer && $customer->is_active && tenancy()->initialized, 403);

        return redirect()->away($wallet->saveUrl((int) $customer->id, $request->getSchemeAndHttpHost()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function fromToken(Request $request, string $token, GoogleLoyaltyPass $wallet): RedirectResponse
    {
        abort_unless(tenancy()->initialized && preg_match('/^[a-f0-9]{64}$/', $token) === 1, 404);

        $customer = Customer::on('tenant')->where('wallet_token', $token)->where('is_active', true)->first();
        abort_unless($customer instanceof Customer, 404);

        return redirect()->away($wallet->saveUrl((int) $customer->id, $request->getSchemeAndHttpHost()))
            ->header('Cache-Control', 'private, no-store');
    }
}
