<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Customer;
use App\Support\Tenant\WalletAutoLoginToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class WalletAutoLoginController extends Controller
{
    public function __invoke(Request $request, string $payload): RedirectResponse
    {
        $customer = WalletAutoLoginToken::resolve($payload);

        abort_unless($customer instanceof Customer && $customer->is_active, 404);

        Auth::guard('customer')->login($customer, true);
        $request->session()->regenerate();

        $destination = $request->query('target') === 'home'
            ? route('tenant.landing', absolute: false)
            : route('filament.customer.pages.dashboard', absolute: false);

        return redirect()
            ->to($destination)
            ->header('Cache-Control', 'private, no-store');
    }
}
