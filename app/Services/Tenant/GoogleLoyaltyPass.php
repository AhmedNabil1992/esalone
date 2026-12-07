<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Customer;
use App\Models\Tenant\SystemConfig;
use App\Support\Tenant\WalletAutoLoginToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

final class GoogleLoyaltyPass
{
    public function __construct(private LoyaltySummary $loyalty) {}

    public function saveUrl(int $customerId, string $origin): string
    {
        abort_unless(self::canIssue($customerId), 503);
        $credentials = $this->credentials();
        $object = $this->object($customerId, $origin);
        DB::connection('tenant')->table('wallet_passes')->upsert([
            'customer_id' => $customerId,
            'provider' => 'google',
            'serial' => $object['id'],
            'created_at' => now(),
            'updated_at' => now(),
        ], ['customer_id', 'provider'], ['serial', 'updated_at']);

        return 'https://pay.google.com/gp/v/save/'.$this->sign([
            'iss' => $credentials['client_email'],
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => now()->timestamp,
            'origins' => [$origin],
            'payload' => ['loyaltyObjects' => [$object]],
        ], $credentials['private_key']);
    }

    public function refresh(int $customerId): void
    {
        $object = $this->object($customerId);
        $id = $object['id'];
        unset($object['id'], $object['state']);
        $object += ['heroImage' => null, 'secondaryLoyaltyPoints' => null];
        if (! self::hasTenantClass()) {
            unset($object['classId']);
        }
        $response = Http::withToken($this->accessToken())->timeout(10)
            ->patch('https://walletobjects.googleapis.com/walletobjects/v1/loyaltyObject/'.rawurlencode($id), $object);

        if ($response->status() !== 404) {
            $response->throw();
        }
    }

    public static function canIssue(int $customerId): bool
    {
        if (! tenancy()->initialized || blank(config('services.google_wallet.issuer_id'))) {
            return false;
        }

        $enabled = SystemConfig::get('sys_google_wallet_enabled');

        if ($enabled === null) {
            return DB::connection('tenant')->table('wallet_passes')
                ->where('provider', 'google')->where('customer_id', $customerId)->exists();
        }

        return (string) $enabled === '1' && self::hasTenantClass();
    }

    private static function hasTenantClass(): bool
    {
        return SystemConfig::get('sys_google_wallet_class_status') === 'approved';
    }

    private function tenantClassId(): string
    {
        return config('services.google_wallet.issuer_id').'.esalone_'.hash('sha256', (string) tenant()->getTenantKey());
    }

    /** @return array<string, mixed> */
    public static function classBranding(): array
    {
        $origin = self::tenantArtworkOrigin();
        $logoPath = GoogleWalletDesign::logoPath() ?? '';
        $heroPath = GoogleWalletDesign::heroImagePath() ?? '';

        $programLogoUri = match (true) {
            $origin !== null && self::isPublicAssetPath($logoPath) => $origin.route('stancl.tenancy.asset', ['path' => $logoPath], absolute: false),
            $origin !== null => $origin.'/images/favicon.svg',
            default => null,
        };

        return [
            'programLogo' => $programLogoUri !== null ? ['sourceUri' => ['uri' => $programLogoUri]] : null,
            'heroImage' => $origin !== null && self::isPublicAssetPath($heroPath)
                ? ['sourceUri' => ['uri' => $origin.route('stancl.tenancy.asset', ['path' => $heroPath], absolute: false)]]
                : null,
            'homepageUri' => $origin !== null ? ['uri' => $origin, 'description' => GoogleWalletDesign::programTitle()] : null,
        ];
    }

    private static function isPublicAssetPath(string $path): bool
    {
        return str_starts_with($path, 'wallet-branding/')
            || str_starts_with($path, 'landing-branding/')
            || str_starts_with($path, 'system-config/');
    }

    /** @return list<array{latitude: float, longitude: float}> */
    public static function nearbyLocations(): array
    {
        if ((string) SystemConfig::get('sys_google_wallet_nearby_enabled') !== '1') {
            return [];
        }

        return self::normalizeLocations(json_decode((string) SystemConfig::get('sys_google_wallet_locations', '[]'), true));
    }

    /** @return list<array{latitude: float, longitude: float}> */
    private static function normalizeLocations(mixed $locations): array
    {
        $result = [];
        foreach (is_array($locations) ? $locations : [] as $location) {
            $latitude = $location['latitude'] ?? null;
            $longitude = $location['longitude'] ?? null;
            if (! is_numeric($latitude) || ! is_numeric($longitude) || abs((float) $latitude) > 90 || abs((float) $longitude) > 180) {
                continue;
            }

            $result[] = ['latitude' => round((float) $latitude, 6), 'longitude' => round((float) $longitude, 6)];
        }

        return array_slice($result, 0, 10);
    }

    /**
     * @param  list<array{latitude: float, longitude: float}>  $locations
     * @param  array<string, mixed>|null  $branding
     */
    public function provisionClass(string $shopName, array $locations = [], ?array $branding = null): void
    {
        abort_unless(tenancy()->initialized, 404);
        $issuer = (string) config('services.google_wallet.issuer_id');
        $templateId = $issuer.'.'.config('services.google_wallet.class_suffix');
        $classId = $this->tenantClassId();
        $url = 'https://walletobjects.googleapis.com/walletobjects/v1/loyaltyClass';
        $request = Http::withToken($this->accessToken())->timeout(10);
        $existing = $request->get($url.'/'.rawurlencode($classId));
        $branding ??= self::classBranding();
        $fields = [
            'programName' => Str::limit(trim($shopName), 50, ''),
            'reviewStatus' => 'UNDER_REVIEW',
            'multipleDevicesAndHoldersAllowedStatus' => 'ONE_USER_ALL_DEVICES',
            'merchantLocations' => $locations,
            'hexBackgroundColor' => GoogleWalletDesign::background(),
        ] + $branding;

        if ($existing->status() === 404) {
            $template = $request->get($url.'/'.rawurlencode($templateId))->throw();
            $issuerName = $template->json('issuerName') ?: $template->json('localizedIssuerName.defaultValue.value');
            if (! is_string($issuerName) || trim($issuerName) === '') {
                throw new RuntimeException('Google Wallet base class is missing the issuer name.');
            }

            $response = $request->post($url, array_filter($fields, static fn (mixed $value): bool => $value !== null) + [
                'id' => $classId,
                'issuerName' => $issuerName,
            ]);
            if ($response->status() === 409) {
                $response = $request->patch($url.'/'.rawurlencode($classId), $fields);
            }
        } else {
            $existing->throw();
            $response = $existing->json('programName') === $fields['programName']
                && strtolower((string) $existing->json('reviewStatus')) === 'approved'
                && strcasecmp((string) $existing->json('hexBackgroundColor'), $fields['hexBackgroundColor']) === 0
                && self::normalizeLocations($existing->json('merchantLocations')) === $locations
                && $existing->json('programLogo.sourceUri.uri') === data_get($branding, 'programLogo.sourceUri.uri')
                && $existing->json('heroImage.sourceUri.uri') === data_get($branding, 'heroImage.sourceUri.uri')
                && $existing->json('homepageUri.uri') === data_get($branding, 'homepageUri.uri')
                && $existing->json('homepageUri.description') === data_get($branding, 'homepageUri.description')
                ? $existing
                : $request->patch($url.'/'.rawurlencode($classId), $fields);
        }

        $response->throw();
        if (strtolower((string) $response->json('reviewStatus')) !== 'approved') {
            throw new RuntimeException('Google Wallet loyalty class is awaiting approval.');
        }
    }

    public function addOfferMessage(string $serial, string $messageId, string $title, string $body): int
    {
        return Http::withToken($this->accessToken())->timeout(10)
            ->post('https://walletobjects.googleapis.com/walletobjects/v1/loyaltyObject/'.rawurlencode($serial).'/addMessage', [
                'message' => [
                    'id' => $messageId,
                    'header' => $title,
                    'body' => $body,
                    'messageType' => 'TEXT_AND_NOTIFY',
                ],
            ])->status();
    }

    private function accessToken(): string
    {
        $credentials = $this->credentials();
        $tokenEndpoint = 'https://oauth2.googleapis.com/token';
        $assertion = $this->sign([
            'iss' => $credentials['client_email'],
            'aud' => $tokenEndpoint,
            'scope' => 'https://www.googleapis.com/auth/wallet_object.issuer',
            'iat' => now()->timestamp,
            'exp' => now()->addMinutes(10)->timestamp,
        ], $credentials['private_key']);
        $token = Http::asForm()->timeout(10)->post($tokenEndpoint, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion,
        ])->throw()->json('access_token');

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Google Wallet access token was missing.');
        }

        return $token;
    }

    /** @return array<string, mixed> */
    private function object(int $customerId, ?string $origin = null): array
    {
        $issuer = (string) config('services.google_wallet.issuer_id');
        $class = (string) config('services.google_wallet.class_suffix');
        $summary = $this->loyalty->forCustomer($customerId);
        $customer = Customer::on('tenant')->where('is_active', true)->findOrFail($customerId);
        $walletToken = $customer->ensureWalletToken();
        $identity = hash_hmac('sha256', 'google-wallet:'.tenant()->getTenantKey().':'.$customerId, (string) config('app.key'));
        $resolvedOrigin = $origin ?? self::tenantArtworkOrigin();

        $textModules = [];
        if (GoogleWalletDesign::showBalance()) {
            $textModules[] = ['id' => 'balance', 'header' => $summary['wallet_balance_label'], 'body' => $summary['wallet_balance_value']];
        }
        if (GoogleWalletDesign::showTier()) {
            $textModules[] = ['id' => 'tier', 'header' => 'الفئة', 'body' => $summary['tier']];
        }
        if (GoogleWalletDesign::showVisits()) {
            $textModules[] = ['id' => 'salon_visits', 'header' => 'الزيارات', 'body' => (string) $summary['salon_visits']];
        }
        if (GoogleWalletDesign::showUpcoming()) {
            $textModules[] = ['id' => 'upcoming_appointments', 'header' => 'المواعيد القادمة', 'body' => (string) $summary['upcoming_appointments']];
        }

        $object = [
            'id' => $issuer.'.'.$identity,
            'classId' => self::hasTenantClass() ? $this->tenantClassId() : $issuer.'.'.$class,
            'state' => 'ACTIVE',
            'barcode' => ['type' => 'QR_CODE', 'value' => 'loyalty:google:'.$identity],
            'accountName' => $summary['name'],
            'textModulesData' => $textModules,
        ];

        if (GoogleWalletDesign::showPoints()) {
            $object['loyaltyPoints'] = ['label' => 'نقاط الولاء', 'balance' => ['string' => $summary['points']]];
        }

        if ($resolvedOrigin !== null) {
            $uris = [];
            if (GoogleWalletDesign::showAutoLoginLink()) {
                $uris[] = [
                    'id' => 'auto_login',
                    'uri' => $resolvedOrigin.route('tenant.wallet.auto-login', ['payload' => WalletAutoLoginToken::make($customer)], absolute: false),
                    'description' => 'الدخول المباشر لحسابي على الموقع',
                ];
            }
            if (GoogleWalletDesign::showQuickBookLink()) {
                $uris[] = [
                    'id' => 'quick_booking',
                    'uri' => $resolvedOrigin.route('tenant.wallet.book', ['token' => $walletToken], absolute: false),
                    'description' => 'احجز موعدك الآن',
                ];
            }
            $uris[] = [
                'id' => 'wallet_hub',
                'uri' => $resolvedOrigin.route('tenant.wallet.hub', ['token' => $walletToken], absolute: false),
                'description' => 'بطاقتي وتعديل بياناتي',
            ];
            if (GoogleWalletDesign::showMenuLink()) {
                $uris[] = [
                    'id' => 'menu',
                    'uri' => $resolvedOrigin.route('tenant.menu', absolute: false),
                    'description' => 'المنتجات والخدمات',
                ];
            }
            $customLinkUrl = GoogleWalletDesign::customLinkUrl();
            if ($customLinkUrl !== null) {
                $uris[] = [
                    'id' => 'custom_link',
                    'uri' => $customLinkUrl,
                    'description' => GoogleWalletDesign::customLinkLabel(),
                ];
            }

            $object['linksModuleData'] = ['uris' => $uris];
        }

        $target = GoogleWalletDesign::visitTarget();
        if ($target < 1) {
            return $object;
        }

        $completed = $summary['salon_visits'] % $target;
        $progress = $completed.' / '.$target;
        $object['secondaryLoyaltyPoints'] = ['label' => 'زيارات للمكافأة', 'balance' => ['string' => $progress]];
        $object['textModulesData'][] = ['id' => 'visit_progress', 'header' => 'الزيارات المتبقية للمكافأة', 'body' => (string) ($target - $completed)];
        if (function_exists('imagecreatetruecolor')) {
            if ($resolvedOrigin !== null && str_starts_with($resolvedOrigin, 'https://')) {
                $artworkParams = GoogleWalletDesign::resolveConfig()['artwork_params'];
                $object['heroImage'] = [
                    'sourceUri' => ['uri' => $resolvedOrigin.route('tenant.customer.wallet.artwork', [
                        ...$artworkParams,
                        ...GoogleWalletDesign::stamps($target, $completed),
                    ], absolute: false)],
                    'contentDescription' => ['defaultValue' => ['language' => 'ar', 'value' => 'الزيارات للمكافأة: '.$progress]],
                ];
            }
        }

        return $object;
    }

    public static function tenantArtworkOrigin(): ?string
    {
        $domain = tenant()?->domains()->orderBy('id')->value('domain');

        return filled($domain) ? 'https://'.$domain : null;
    }

    /** @return array{client_email: string, private_key: string} */
    private function credentials(): array
    {
        $issuer = (string) config('services.google_wallet.issuer_id');
        $class = (string) config('services.google_wallet.class_suffix');
        $path = (string) config('services.google_wallet.credentials_path');
        if (! ctype_digit($issuer) || ! preg_match('/^[a-zA-Z0-9_-]+$/D', $class)
            || $path === '' || ! is_file($path) || ! is_readable($path)) {
            abort(503, 'Google Wallet issuer, template, or service account file is unavailable.');
        }

        $credentials = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (! is_string($credentials['client_email'] ?? null) || ! is_string($credentials['private_key'] ?? null)) {
            throw new RuntimeException('Google Wallet signing credentials are invalid.');
        }

        return ['client_email' => $credentials['client_email'], 'private_key' => $credentials['private_key']];
    }

    /** @param array<string, mixed> $claims */
    private function sign(array $claims, string $key): string
    {
        $payload = $this->encode('{"alg":"RS256","typ":"JWT"}').'.'.$this->encode(json_encode($claims, JSON_THROW_ON_ERROR));
        if (! openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Google Wallet signing failed.');
        }

        return $payload.'.'.$this->encode($signature);
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
