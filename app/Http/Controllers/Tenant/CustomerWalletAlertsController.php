<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Models\Tenant\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CustomerWalletAlertsController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $customer = auth()->guard('customer')->user();
        abort_unless($customer instanceof Customer && $customer->is_active, 403);

        $request->validate([
            'enabled' => ['required', 'boolean'],
            'provider' => ['required', 'in:apple,google'],
            'return_to' => ['nullable', 'in:dashboard'],
        ]);

        DB::connection('tenant')->table('wallet_passes')
            ->where('customer_id', $customer->id)
            ->where('provider', $request->input('provider'))
            ->update([
                'offer_alerts' => $request->boolean('enabled'),
                'updated_at' => now(),
            ]);

        return redirect()->to(route(
            $request->input('return_to') === 'dashboard' ? 'filament.customer.pages.dashboard' : 'tenant.landing',
            absolute: false,
        ));
    }
}
