<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Tenant\RedeemCustomerPointsAction;
use App\Http\Controllers\Controller;
use App\Jobs\Tenant\RefreshCustomerWallet;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SystemConfig;
use App\Scopes\BranchScope;
use App\Services\Tenant\GoogleLoyaltyPass;
use App\Services\Tenant\GoogleWalletDesign;
use App\Services\Tenant\LoyaltySummary;
use App\Support\Tenant\TenantClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class WalletHubController extends Controller
{
    public function show(string $token, LoyaltySummary $loyalty, TenantClock $clock): Response
    {
        $customer = $this->resolveCustomer($token);
        $summary = $loyalty->forCustomer((int) $customer->id);
        $shopName = trim((string) SystemConfig::get('sys_shop_name', 'ESalone')) ?: 'ESalone';
        $theme = GoogleWalletDesign::theme();
        $cardColor = GoogleWalletDesign::background($theme);
        $visitTarget = GoogleWalletDesign::visitTarget();
        $pointsRate = max(1.0, (float) SystemConfig::get('sys_customer_points_redeem_ratio', 10));
        $timeZone = $clock->timezone();

        $appleEnabled = filled(config('services.apple_wallet.pass_type_id'));
        $googleEnabled = GoogleLoyaltyPass::canIssue((int) $customer->id);
        $walletProviders = [];
        if ($appleEnabled) {
            $walletProviders['apple'] = ['name' => 'Apple Wallet', 'route' => route('tenant.wallet.apple', ['token' => $token], false)];
        }
        if ($googleEnabled) {
            $walletProviders['google'] = ['name' => 'Google Wallet', 'route' => route('tenant.wallet.google', ['token' => $token], false)];
        }
        if (str_contains(request()->userAgent() ?? '', 'Android') && isset($walletProviders['google'], $walletProviders['apple'])) {
            $walletProviders = ['google' => $walletProviders['google'], 'apple' => $walletProviders['apple']];
        }

        $alertPreferences = DB::connection('tenant')->table('wallet_passes')
            ->where('customer_id', $customer->id)
            ->pluck('offer_alerts', 'provider');

        $upcomingAppointments = Appointment::withoutGlobalScope(BranchScope::class)
            ->where('customer_id', $customer->id)
            ->whereIn('status', Appointment::RESERVED_STATUSES)
            ->where('end_at', '>=', now()->subHour())
            ->with(['branch', 'staffMember', 'items'])
            ->orderBy('start_at')
            ->limit(5)
            ->get();

        return response()
            ->view('tenant.wallet.hub', compact(
                'token',
                'customer',
                'summary',
                'shopName',
                'cardColor',
                'visitTarget',
                'pointsRate',
                'timeZone',
                'walletProviders',
                'alertPreferences',
                'upcomingAppointments',
            ))
            ->header('Cache-Control', 'private, no-store');
    }

    public function updateProfile(Request $request, string $token): RedirectResponse
    {
        $customer = $this->resolveCustomer($token);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'email' => [
                'nullable',
                'email',
                'max:100',
                Rule::unique('tenant.customers', 'email')->ignore($customer->id),
            ],
        ], [
            'name.required' => 'يرجى إدخال الاسم.',
            'email.email' => 'يرجى إدخال بريد إلكتروني صحيح.',
            'email.unique' => 'هذا البريد الإلكتروني مستخدم لحساب آخر.',
        ]);

        $email = isset($validated['email']) && trim((string) $validated['email']) !== ''
            ? trim((string) $validated['email'])
            : null;

        $customer->update([
            'name' => trim($validated['name']),
            'email' => $email,
        ]);

        RefreshCustomerWallet::schedule((int) $customer->id);

        return redirect()
            ->route('tenant.wallet.hub', ['token' => $token])
            ->with('wallet_success', 'تم تحديث بياناتك بنجاح.');
    }

    public function updateAlerts(Request $request, string $token): RedirectResponse
    {
        $customer = $this->resolveCustomer($token);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'provider' => ['required', 'in:apple,google'],
        ]);

        DB::connection('tenant')->table('wallet_passes')
            ->where('customer_id', $customer->id)
            ->where('provider', $validated['provider'])
            ->update(['offer_alerts' => (bool) $validated['enabled'], 'updated_at' => now()]);

        return redirect()
            ->route('tenant.wallet.hub', ['token' => $token])
            ->with('wallet_success', $validated['enabled'] ? 'تم تفعيل تنبيهات العروض.' : 'تم إيقاف تنبيهات العروض.');
    }

    public function convertPoints(Request $request, string $token): RedirectResponse
    {
        $customer = $this->resolveCustomer($token);

        $request->validate([
            'points' => ['required', 'numeric', 'min:1'],
        ], [
            'points.required' => 'يرجى تحديد عدد النقاط.',
            'points.min' => 'الحد الأدنى نقطة واحدة.',
        ]);

        try {
            $credit = app(RedeemCustomerPointsAction::class)->execute((int) $customer->id, (float) $request->input('points'));
        } catch (ValidationException $exception) {
            return redirect()
                ->route('tenant.wallet.hub', ['token' => $token])
                ->withErrors($exception->errors());
        }

        return redirect()
            ->route('tenant.wallet.hub', ['token' => $token])
            ->with('wallet_success', "تم تحويل النقاط إلى رصيد بقيمة {$credit->amount} ج.م!");
    }

    private function resolveCustomer(string $token): Customer
    {
        abort_unless(tenancy()->initialized && preg_match('/^[a-f0-9]{64}$/', $token) === 1, 404);

        $customer = Customer::on('tenant')
            ->where('wallet_token', $token)
            ->where('is_active', true)
            ->first();

        abort_unless($customer instanceof Customer, 404);

        return $customer;
    }
}
