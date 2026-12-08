<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Tenant\RedeemCustomerPointsAction;
use App\Http\Controllers\Controller;
use App\Jobs\Tenant\RefreshCustomerWallet;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerAgentToken;
use App\Models\Tenant\SystemConfig;
use App\Scopes\BranchScope;
use App\Services\Tenant\AgentBooking\AgentBookingAuthService;
use App\Services\Tenant\AgentBooking\AgentBookingSettings;
use App\Services\Tenant\AgentBooking\AgentConnectLinks;
use App\Services\Tenant\GoogleLoyaltyPass;
use App\Services\Tenant\GoogleWalletDesign;
use App\Services\Tenant\LoyaltySummary;
use App\Support\QrSvg;
use App\Support\Tenant\TenantClock;
use App\Support\Tenant\TenantLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class WalletHubController extends Controller
{
    public function show(string $token, LoyaltySummary $loyalty, TenantClock $clock): Response
    {
        $customer = $this->resolveCustomer($token);
        $summary = $loyalty->forCustomer((int) $customer->id);
        $design = GoogleWalletDesign::resolveConfig();
        $shopName = $design['program_title'];
        $theme = $design['theme'];
        $cardColor = $design['card_bg'];
        $visitTarget = $design['visit_target'];
        $pointsRate = max(1.0, (float) SystemConfig::get('sys_customer_points_redeem_ratio', 10));
        $timeZone = $clock->timezone();
        $currencySymbol = TenantLocale::currencySymbol();
        $autoLoginUrl = $customer->walletAutoLoginUrl();
        $qrSvg = $design['show_qr']
            ? QrSvg::make('loyalty:web:'.$customer->id.':'.substr($token, 0, 16), 132)
            : null;

        $agentTokens = CustomerAgentToken::query()
            ->where('customer_id', $customer->id)
            ->whereNull('revoked_at')
            ->where(function ($q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('id')
            ->limit(10)
            ->get();
        $agentSettings = [
            'enabled' => AgentBookingSettings::isEnabled(),
            'methods' => AgentBookingSettings::supportedAuthMethods(),
            'mcp_url' => url('/mcp/booking'),
            'openapi_url' => url('/api/agent/v1/openapi.json'),
        ];
        $agentLinks = AgentConnectLinks::forCustomer($customer, $token);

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
                'design',
                'qrSvg',
                'agentTokens',
                'agentSettings',
                'agentLinks',
                'shopName',
                'cardColor',
                'visitTarget',
                'pointsRate',
                'timeZone',
                'currencySymbol',
                'autoLoginUrl',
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
            'pin' => ['nullable', 'regex:/^\d{4,6}$/'],
        ], [
            'name.required' => 'يرجى إدخال الاسم.',
            'email.email' => 'يرجى إدخال بريد إلكتروني صحيح.',
            'email.unique' => 'هذا البريد الإلكتروني مستخدم لحساب آخر.',
            'pin.regex' => 'رمز الدخول السريع (PIN) يجب أن يتكون من 4 إلى 6 أرقام.',
        ]);

        $email = isset($validated['email']) && trim((string) $validated['email']) !== ''
            ? trim((string) $validated['email'])
            : null;

        $updates = [
            'name' => trim($validated['name']),
            'email' => $email,
        ];

        if (filled($validated['pin'] ?? null)) {
            $updates['password'] = (string) $validated['pin'];
        }

        $customer->update($updates);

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

        $currencySymbol = TenantLocale::currencySymbol();

        return redirect()
            ->route('tenant.wallet.hub', ['token' => $token])
            ->with('wallet_success', "تم تحويل النقاط إلى رصيد بقيمة {$credit->amount} {$currencySymbol}!");
    }

    public function toggleAiAgent(Request $request, string $token): RedirectResponse
    {
        $customer = $this->resolveCustomer($token);
        $enabled = $request->boolean('enabled');

        $customer->forceFill(['allow_ai_agent_booking' => $enabled])->save();

        if (! $enabled) {
            CustomerAgentToken::query()
                ->where('customer_id', $customer->getKey())
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        }

        return redirect()
            ->route('tenant.wallet.hub', ['token' => $token])
            ->with('wallet_success', $enabled
                ? 'تم تفعيل السماح للمساعد الذكي بالحجز بالنيابة عنك.'
                : 'تم إيقاف الحجز عبر المساعد الذكي وإلغاء جميع الجلسات النشطة.');
    }

    public function connectAiAgent(Request $request, string $token, string $platform): RedirectResponse
    {
        $customer = $this->resolveCustomer($token);
        abort_unless(AgentBookingSettings::isEnabled(), 404);

        if (($customer->allow_ai_agent_booking ?? true) === false) {
            $customer->forceFill(['allow_ai_agent_booking' => true])->save();
        }

        Auth::guard('customer')->login($customer, true);
        $request->session()->regenerate();

        $target = AgentConnectLinks::resolveExternalRedirect($platform, $customer);
        abort_if($target === null, 404);

        return redirect()->away($target);
    }

    public function createAiAgentToken(Request $request, string $token, AgentBookingAuthService $authService): RedirectResponse
    {
        $customer = $this->resolveCustomer($token);
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
        ]);

        if (($customer->allow_ai_agent_booking ?? true) === false) {
            $customer->forceFill(['allow_ai_agent_booking' => true])->save();
        }

        $issued = $authService->createPersonalToken($customer, (string) $validated['name']);

        return redirect()
            ->route('tenant.wallet.hub', ['token' => $token])
            ->with('wallet_success', 'تم إنشاء مفتاح المساعد الذكي بنجاح.')
            ->with('new_ai_agent_token', $issued['plain_token']);
    }

    public function revokeAiAgentToken(string $token, int $tokenId): RedirectResponse
    {
        $customer = $this->resolveCustomer($token);

        CustomerAgentToken::query()
            ->where('customer_id', $customer->getKey())
            ->whereKey($tokenId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        return redirect()
            ->route('tenant.wallet.hub', ['token' => $token])
            ->with('wallet_success', 'تم إلغاء صلاحية المساعد الذكي المحدد.');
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
