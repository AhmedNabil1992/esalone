<?php

declare(strict_types=1);

namespace App\Services\Tenant\AgentBooking;

use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerAgentOtp;
use App\Models\Tenant\CustomerAgentToken;
use App\Models\Tenant\OAuthAgentClient;
use App\Models\Tenant\OAuthAgentCode;
use App\Models\Tenant\SystemConfig;
use App\Support\Tenant\TenantLocale;
use App\Support\Tenant\WhatsAppPhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use WallaceMartinss\FilamentEvolution\Services\EvolutionClient;
use WallaceMartinss\FilamentEvolution\Services\WhatsappService;

final class AgentBookingAuthService
{
    /** @var list<string> */
    public const array DEFAULT_SCOPES = ['booking:read', 'booking:create', 'booking:cancel'];

    public function __construct(
        private readonly AgentBookingService $bookingService,
    ) {}

    /** @return array<string, mixed> */
    public function authenticateWithPin(string $phone, string $pin, string $clientName = 'AI Agent'): array
    {
        if (! AgentBookingSettings::isEnabled() || ! AgentBookingSettings::allowPinMethod()) {
            throw ValidationException::withMessages([
                'auth' => 'المصادقة برقم الهاتف ورمز PIN للمساعد الذكي غير مفعّلة في إعدادات المركز.',
            ]);
        }

        $rateKey = $this->pinRateLimitKey($phone);
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $seconds = RateLimiter::availableIn($rateKey);

            throw ValidationException::withMessages([
                'pin' => "تم تجاوز الحد الأقصى لمحاولات رمز PIN. حاول مرة أخرى بعد {$seconds} ثانية.",
            ]);
        }

        $customer = Customer::findByNormalizedPhone($phone);
        if (! $customer instanceof Customer
            || ! $customer->is_active
            || ($customer->allow_ai_agent_booking ?? true) === false
            || ! filled($customer->password)
            || ! Hash::check(trim($pin), (string) $customer->password)) {
            RateLimiter::hit($rateKey, 900);

            throw ValidationException::withMessages([
                'pin' => 'بيانات الدخول غير صحيحة أو أن خدمة المساعد الذكي متوقفة لهذا الحساب.',
            ]);
        }

        RateLimiter::clear($rateKey);

        $ttlMinutes = AgentBookingSettings::pinSessionTtlMinutes();
        $issued = $this->issueToken(
            customer: $customer,
            name: Str::limit(trim($clientName) ?: 'AI Agent (PIN)', 80, ''),
            authMethod: 'pin_session',
            scopes: self::DEFAULT_SCOPES,
            expiresAt: now()->addMinutes($ttlMinutes),
        );

        return [
            'access_token' => $issued['plain_token'],
            'token_type' => 'Bearer',
            'expires_in' => $ttlMinutes * 60,
            'scopes' => self::DEFAULT_SCOPES,
            'customer' => [
                'id' => (int) $customer->getKey(),
                'name' => $customer->name,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $pendingBooking
     * @return array<string, mixed>
     */
    public function requestOtp(string $phone, ?array $pendingBooking = null): array
    {
        if (! AgentBookingSettings::isEnabled() || ! AgentBookingSettings::allowOtpMethod()) {
            throw ValidationException::withMessages([
                'auth' => 'تأكيد الواتساب (OTP) للمساعد الذكي غير مفعّل في إعدادات المركز.',
            ]);
        }

        $customer = Customer::findByNormalizedPhone($phone);
        if (! $customer instanceof Customer
            || ! $customer->is_active
            || ($customer->allow_ai_agent_booking ?? true) === false) {
            throw ValidationException::withMessages([
                'phone' => 'لم يتم العثور على عميل نشط بهذا الرقم أو أن الحجز عبر المساعد متوقف.',
            ]);
        }

        $rateKey = 'agent-otp-req:'.(string) (tenant()?->getTenantKey() ?? 'central').':'.$customer->getKey();
        if (RateLimiter::tooManyAttempts($rateKey, 3)) {
            $seconds = RateLimiter::availableIn($rateKey);

            throw ValidationException::withMessages([
                'phone' => "تم إرسال عدة رموز تحقق مؤخراً. انتظر {$seconds} ثانية.",
            ]);
        }
        RateLimiter::hit($rateKey, 600);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $confirmToken = bin2hex(random_bytes(32));
        $ttlMinutes = AgentBookingSettings::otpTtlMinutes();

        $otp = CustomerAgentOtp::query()->create([
            'customer_id' => $customer->getKey(),
            'code_hash' => hash('sha256', $code),
            'confirm_token_hash' => hash('sha256', $confirmToken),
            'purpose' => $pendingBooking ? 'booking_confirm' : 'booking_auth',
            'payload' => $pendingBooking,
            'attempts' => 0,
            'expires_at' => now()->addMinutes($ttlMinutes),
        ]);

        $confirmUrl = url(route('tenant.agent.confirm', ['token' => $confirmToken], absolute: false));
        $dispatched = $this->sendOtpWhatsApp($customer, $code, $confirmUrl, $pendingBooking !== null);

        return [
            'status' => 'otp_sent',
            'otp_id' => (int) $otp->getKey(),
            'expires_in' => $ttlMinutes * 60,
            'whatsapp_dispatched' => $dispatched,
            'message' => $dispatched
                ? 'تم إرسال كود التأكيد ورابط الموافقة الفوري إلى واتساب العميل.'
                : 'تم تجهيز كود التأكيد (تعذر الإرسال التلقائي عبر الواتساب لعدم توفر اتصال نشط).',
        ];
    }

    /** @return array<string, mixed> */
    public function verifyOtp(string $phone, string $code, string $clientName = 'AI Agent (OTP)'): array
    {
        if (! AgentBookingSettings::isEnabled() || ! AgentBookingSettings::allowOtpMethod()) {
            throw ValidationException::withMessages([
                'auth' => 'تأكيد الواتساب (OTP) للمساعد الذكي غير مفعّل.',
            ]);
        }

        $customer = Customer::findByNormalizedPhone($phone);
        if (! $customer instanceof Customer || ! $customer->is_active || ($customer->allow_ai_agent_booking ?? true) === false) {
            throw ValidationException::withMessages(['phone' => 'العميل غير متاح.']);
        }

        /** @var CustomerAgentOtp|null $otp */
        $otp = CustomerAgentOtp::query()
            ->where('customer_id', $customer->getKey())
            ->whereNull('consumed_at')
            ->orderByDesc('id')
            ->first();

        if (! $otp || ! $otp->isUsable()) {
            throw ValidationException::withMessages(['code' => 'كود التحقق منتهي الصلاحية أو غير صالح. اطلب كوداً جديداً.']);
        }

        if (! hash_equals($otp->code_hash, hash('sha256', trim($code)))) {
            $otp->increment('attempts');

            throw ValidationException::withMessages(['code' => 'كود التحقق غير صحيح.']);
        }

        $otp->forceFill(['consumed_at' => now()])->save();

        $ttlMinutes = AgentBookingSettings::pinSessionTtlMinutes();
        $issued = $this->issueToken(
            customer: $customer,
            name: Str::limit(trim($clientName) ?: 'AI Agent (OTP)', 80, ''),
            authMethod: 'otp_session',
            scopes: self::DEFAULT_SCOPES,
            expiresAt: now()->addMinutes($ttlMinutes),
        );

        $response = [
            'access_token' => $issued['plain_token'],
            'token_type' => 'Bearer',
            'expires_in' => $ttlMinutes * 60,
            'scopes' => self::DEFAULT_SCOPES,
            'customer' => [
                'id' => (int) $customer->getKey(),
                'name' => $customer->name,
            ],
        ];

        if (is_array($otp->payload) && $otp->payload !== []) {
            $response['appointment'] = $this->bookingService->bookAppointment(
                $customer,
                $otp->payload,
                'otp-'.$otp->getKey(),
            );
        }

        return $response;
    }

    /** @return array<string, mixed> */
    public function confirmPendingBookingByToken(string $confirmToken): array
    {
        return DB::transaction(function () use ($confirmToken): array {
            /** @var CustomerAgentOtp|null $otp */
            $otp = CustomerAgentOtp::query()
                ->lockForUpdate()
                ->where('confirm_token_hash', hash('sha256', $confirmToken))
                ->first();

            if (! $otp || ! $otp->isUsable()) {
                throw ValidationException::withMessages(['token' => 'رابط التأكيد منتهي الصلاحية أو تم استخدامه مسبقاً.']);
            }

            $customer = $otp->customer()->first();
            if (! $customer instanceof Customer || ! $customer->is_active || ($customer->allow_ai_agent_booking ?? true) === false) {
                throw ValidationException::withMessages(['customer' => 'حساب العميل غير متاح.']);
            }

            $otp->forceFill(['consumed_at' => now()])->save();

            if (! is_array($otp->payload) || $otp->payload === []) {
                return [
                    'confirmed' => true,
                    'customer' => $customer,
                    'appointment' => null,
                ];
            }

            $appointment = $this->bookingService->bookAppointment(
                $customer,
                $otp->payload,
                'otp-tap-'.$otp->getKey(),
            );

            return [
                'confirmed' => true,
                'customer' => $customer,
                'appointment' => $appointment,
            ];
        });
    }

    /**
     * @param  list<string>  $redirectUris
     */
    public function registerOAuthClient(string $clientName, array $redirectUris): OAuthAgentClient
    {
        if (! AgentBookingSettings::isEnabled() || ! AgentBookingSettings::allowOAuthMethod()) {
            throw ValidationException::withMessages(['oauth' => 'ربط OAuth للمساعد الذكي غير مفعّل.']);
        }

        $validatedUris = [];
        foreach ($redirectUris as $uri) {
            $trimmed = trim($uri);
            if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
                continue;
            }
            $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
            $host = strtolower((string) parse_url($trimmed, PHP_URL_HOST));

            if ($scheme === 'https' || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1'], true))) {
                $validatedUris[] = $trimmed;
            }
        }

        if ($validatedUris === []) {
            throw ValidationException::withMessages(['redirect_uris' => 'يجب توفير رابط إعادة توجيه HTTPS صالح.']);
        }

        return OAuthAgentClient::query()->create([
            'client_id' => 'esln_client_'.bin2hex(random_bytes(12)),
            'client_name' => Str::limit(trim($clientName) ?: 'AI Agent Client', 120, ''),
            'redirect_uris' => array_values(array_unique($validatedUris)),
        ]);
    }

    /**
     * @param  list<string>  $scopes
     */
    public function issueAuthorizationCode(
        Customer $customer,
        string $clientId,
        string $redirectUri,
        string $codeChallenge,
        string $method = 'S256',
        array $scopes = self::DEFAULT_SCOPES,
    ): string {
        if (! AgentBookingSettings::isEnabled() || ! AgentBookingSettings::allowOAuthMethod()) {
            throw ValidationException::withMessages(['oauth' => 'ربط OAuth غير مفعّل.']);
        }

        $client = OAuthAgentClient::query()->where('client_id', $clientId)->first();
        if (! $client || ! $client->allowsRedirectUri($redirectUri)) {
            throw ValidationException::withMessages(['client_id' => 'التطبيق أو رابط العودة غير مسجل.']);
        }

        if ($method !== 'S256' || trim($codeChallenge) === '') {
            throw ValidationException::withMessages(['code_challenge' => 'يجب استخدام PKCE S256 صالح.']);
        }

        $plainCode = bin2hex(random_bytes(24));

        OAuthAgentCode::query()->create([
            'customer_id' => $customer->getKey(),
            'client_id' => $clientId,
            'code_hash' => hash('sha256', $plainCode),
            'redirect_uri' => $redirectUri,
            'code_challenge' => trim($codeChallenge),
            'code_challenge_method' => 'S256',
            'scopes' => $scopes !== [] ? $scopes : self::DEFAULT_SCOPES,
            'expires_at' => now()->addMinutes(5),
        ]);

        return $plainCode;
    }

    /** @return array<string, mixed> */
    public function exchangeAuthorizationCode(string $code, string $clientId, string $redirectUri, string $codeVerifier): array
    {
        return DB::transaction(function () use ($code, $clientId, $redirectUri, $codeVerifier): array {
            /** @var OAuthAgentCode|null $authCode */
            $authCode = OAuthAgentCode::query()
                ->lockForUpdate()
                ->where('code_hash', hash('sha256', $code))
                ->first();

            if (! $authCode || ! $authCode->isUsable()) {
                throw ValidationException::withMessages(['code' => 'رمز التفويض منتهي الصلاحية أو غير صالح.']);
            }

            if ($authCode->client_id !== $clientId || $authCode->redirect_uri !== $redirectUri) {
                throw ValidationException::withMessages(['client_id' => 'عدم تطابق بيانات التطبيق.']);
            }

            $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
            if (! hash_equals($authCode->code_challenge, $expectedChallenge)) {
                throw ValidationException::withMessages(['code_verifier' => 'فشل التحقق من مفتاح PKCE.']);
            }

            $customer = $authCode->customer()->first();
            if (! $customer instanceof Customer || ! $customer->is_active || ($customer->allow_ai_agent_booking ?? true) === false) {
                throw ValidationException::withMessages(['customer' => 'حساب العميل غير متاح.']);
            }

            $authCode->forceFill(['consumed_at' => now()])->save();

            $clientName = OAuthAgentClient::query()->where('client_id', $clientId)->value('client_name') ?? 'AI OAuth Agent';
            $scopes = array_values(array_filter($authCode->scopes, 'is_string'));
            if ($scopes === []) {
                $scopes = self::DEFAULT_SCOPES;
            }

            $issued = $this->issueToken(
                customer: $customer,
                name: Str::limit((string) $clientName, 80, ''),
                authMethod: 'oauth',
                scopes: $scopes,
                expiresAt: now()->addDays(30),
                clientId: $clientId,
                withRefreshToken: true,
            );

            return [
                'access_token' => $issued['plain_token'],
                'refresh_token' => $issued['plain_refresh_token'],
                'token_type' => 'Bearer',
                'expires_in' => 30 * 86400,
                'scope' => implode(' ', $scopes),
            ];
        });
    }

    /** @return array<string, mixed> */
    public function refreshAccessToken(string $refreshToken, ?string $clientId = null): array
    {
        return DB::transaction(function () use ($refreshToken, $clientId): array {
            /** @var CustomerAgentToken|null $existing */
            $existing = CustomerAgentToken::query()
                ->lockForUpdate()
                ->where('refresh_token_hash', hash('sha256', $refreshToken))
                ->whereNull('revoked_at')
                ->first();

            if (! $existing) {
                throw ValidationException::withMessages(['refresh_token' => 'رمز التحديث غير صالح أو ملغي.']);
            }

            if ($clientId !== null && $existing->client_id !== null && $existing->client_id !== $clientId) {
                throw ValidationException::withMessages(['client_id' => 'عدم تطابق معرف التطبيق.']);
            }

            $customer = $existing->customer()->first();
            if (! $customer instanceof Customer || ! $customer->is_active || ($customer->allow_ai_agent_booking ?? true) === false) {
                throw ValidationException::withMessages(['customer' => 'حساب العميل غير متاح.']);
            }

            $existing->forceFill(['revoked_at' => now()])->save();
            $scopes = array_values(array_filter($existing->scopes, 'is_string'));
            if ($scopes === []) {
                $scopes = self::DEFAULT_SCOPES;
            }

            $issued = $this->issueToken(
                customer: $customer,
                name: $existing->name,
                authMethod: $existing->auth_method,
                scopes: $scopes,
                expiresAt: now()->addDays(30),
                clientId: $existing->client_id,
                withRefreshToken: true,
            );

            return [
                'access_token' => $issued['plain_token'],
                'refresh_token' => $issued['plain_refresh_token'],
                'token_type' => 'Bearer',
                'expires_in' => 30 * 86400,
                'scope' => implode(' ', $scopes),
            ];
        });
    }

    /**
     * @param  list<string>  $scopes
     * @return array{token: CustomerAgentToken, plain_token: string, plain_refresh_token: ?string}
     */
    public function createPersonalToken(
        Customer $customer,
        string $name = 'Personal AI Agent',
        array $scopes = self::DEFAULT_SCOPES,
    ): array {
        return $this->issueToken(
            customer: $customer,
            name: Str::limit(trim($name) ?: 'Personal AI Agent', 80, ''),
            authMethod: 'personal',
            scopes: $scopes,
            expiresAt: now()->addDays(180),
        );
    }

    /**
     * @return array{token: CustomerAgentToken, customer: Customer}|null
     */
    public function resolveBearerToken(?string $rawBearer): ?array
    {
        if (! is_string($rawBearer)) {
            return null;
        }

        $plain = trim(preg_replace('/^Bearer\s+/i', '', $rawBearer) ?? '');
        if ($plain === '') {
            return null;
        }

        /** @var CustomerAgentToken|null $token */
        $token = CustomerAgentToken::query()
            ->where('token_hash', hash('sha256', $plain))
            ->first();

        if (! $token || ! $token->isActive()) {
            return null;
        }

        $customer = $token->customer()->first();
        if (! $customer instanceof Customer || ! $customer->is_active || ($customer->allow_ai_agent_booking ?? true) === false) {
            return null;
        }

        $token->forceFill(['last_used_at' => now()])->saveQuietly();

        return [
            'token' => $token,
            'customer' => $customer,
        ];
    }

    public function resolveCustomerForAction(
        ?string $bearerToken,
        string $requiredScope = 'booking:read',
        ?string $phone = null,
        ?string $pin = null,
    ): Customer {
        if (! AgentBookingSettings::isEnabled()) {
            throw ValidationException::withMessages(['agent' => 'الحجز عبر المساعد الذكي متوقف حالياً.']);
        }

        $resolved = $this->resolveBearerToken($bearerToken);
        if ($resolved !== null) {
            if (! $resolved['token']->hasScope($requiredScope)) {
                throw ValidationException::withMessages(['scope' => 'هذا الرمز لا يملك الصلاحية المطلوبة لهذه العملية.']);
            }

            return $resolved['customer'];
        }

        if ($phone !== null && $phone !== '' && $pin !== null && $pin !== '') {
            $session = $this->authenticateWithPin($phone, $pin, 'AI Agent Inline');
            $fromSession = $this->resolveBearerToken($session['access_token']);
            if ($fromSession !== null && $fromSession['token']->hasScope($requiredScope)) {
                return $fromSession['customer'];
            }
        }

        throw ValidationException::withMessages([
            'auth' => 'يلزم تسجيل الدخول عبر رقم الهاتف ورمز PIN، أو كود الواتساب (OTP)، أو ربط OAuth أولاً.',
        ]);
    }

    /**
     * @param  list<string>  $scopes
     * @return array{token: CustomerAgentToken, plain_token: string, plain_refresh_token: ?string}
     */
    private function issueToken(
        Customer $customer,
        string $name,
        string $authMethod,
        array $scopes,
        \DateTimeInterface $expiresAt,
        ?string $clientId = null,
        bool $withRefreshToken = false,
    ): array {
        $prefix = match ($authMethod) {
            'pin_session' => 'esln_pin_',
            'otp_session' => 'esln_otp_',
            'oauth' => 'esln_oa_',
            default => 'esln_ag_',
        };

        $plainToken = $prefix.bin2hex(random_bytes(24));
        $plainRefresh = $withRefreshToken ? 'esln_rf_'.bin2hex(random_bytes(24)) : null;

        $token = CustomerAgentToken::query()->create([
            'customer_id' => $customer->getKey(),
            'name' => $name,
            'auth_method' => $authMethod,
            'token_hash' => hash('sha256', $plainToken),
            'refresh_token_hash' => $plainRefresh !== null ? hash('sha256', $plainRefresh) : null,
            'scopes' => $scopes,
            'client_id' => $clientId,
            'expires_at' => $expiresAt,
        ]);

        return [
            'token' => $token,
            'plain_token' => $plainToken,
            'plain_refresh_token' => $plainRefresh,
        ];
    }

    private function pinRateLimitKey(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $tenantKey = (string) (tenant()?->getTenantKey() ?? 'central');

        return 'agent-pin-attempt:'.$tenantKey.':'.sha1($digits);
    }

    private function sendOtpWhatsApp(Customer $customer, string $code, string $confirmUrl, bool $hasBooking): bool
    {
        try {
            if (! (bool) SystemConfig::get('sys_whatsapp_enabled', '0') || blank($customer->phone)) {
                return false;
            }

            $phone = WhatsAppPhoneNumber::resolve($customer->phone, TenantLocale::dialCode());
            if ($phone === null) {
                return false;
            }

            $instance = app(WhatsappService::class)->getConnectedInstances()->first();
            if (! $instance) {
                return false;
            }

            $instanceName = $instance->getAttribute('name');
            if (! is_string($instanceName) || $instanceName === '') {
                return false;
            }

            $shopName = trim((string) SystemConfig::get('sys_shop_name', 'ESalone')) ?: 'ESalone';
            $actionText = $hasBooking ? 'تأكيد طلب الحجز عبر المساعد الذكي' : 'تفويض المساعد الذكي للحجز';

            $message = "🔐 *{$actionText}* في *{$shopName}*\n\n"
                ."• *كود التأكيد:* `{$code}` (صالح لمدة 10 دقائق)\n"
                .($hasBooking ? "• أو اضغط للتأكيد الفوري بلمسة واحدة:\n{$confirmUrl}\n\n" : "\n")
                .'إذا لم تطلب هذا الإجراء يمكنك تجاهل الرسالة بأمان.';

            app(EvolutionClient::class)->sendText($instanceName, $phone, $message);

            return true;
        } catch (Throwable $exception) {
            Log::warning('AI Agent WhatsApp OTP failed: '.$exception->getMessage());

            return false;
        }
    }
}
