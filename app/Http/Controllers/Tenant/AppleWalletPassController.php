<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Models\Tenant\Customer;
use App\Models\Tenant\Offer;
use App\Models\Tenant\SystemConfig;
use App\Scopes\BranchScope;
use App\Services\Tenant\GoogleLoyaltyPass;
use App\Services\Tenant\GoogleWalletDesign;
use App\Services\Tenant\LoyaltySummary;
use App\Support\Tenant\TenantClock;
use App\Support\Tenant\WalletAutoLoginToken;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

final class AppleWalletPassController
{
    public function fromCustomer(LoyaltySummary $loyalty): Response
    {
        $customer = Auth::guard('customer')->user();
        abort_unless($customer instanceof Customer && $customer->is_active && tenancy()->initialized, 403);

        return $this->issueForCustomer($customer, $loyalty);
    }

    public function fromToken(string $token, LoyaltySummary $loyalty): Response
    {
        abort_unless(tenancy()->initialized && preg_match('/^[a-f0-9]{64}$/', $token) === 1, 404);
        $customer = Customer::on('tenant')->where('wallet_token', $token)->where('is_active', true)->first();
        abort_unless($customer instanceof Customer, 404);

        return $this->issueForCustomer($customer, $loyalty);
    }

    private function issueForCustomer(Customer $customer, LoyaltySummary $loyalty): Response
    {
        $serial = hash_hmac('sha256', 'apple-wallet:'.tenant()->getTenantKey().':'.$customer->id, (string) config('app.key'));
        $response = $this->download((int) $customer->id, $serial, $loyalty);
        DB::connection('tenant')->table('wallet_passes')->upsert([
            'customer_id' => $customer->id,
            'provider' => 'apple',
            'serial' => $serial,
            'update_tag' => (int) now()->format('Uu'),
            'created_at' => now(),
            'updated_at' => now(),
        ], ['customer_id', 'provider'], ['serial', 'updated_at']);

        return $response;
    }

    public static function authenticationToken(string $serial): string
    {
        return hash_hmac('sha256', 'apple-wallet-auth:'.tenant()->getTenantKey().':'.$serial, (string) config('app.key'));
    }

    public function download(int $customerId, string $serial, LoyaltySummary $loyalty): Response
    {
        $settings = config('services.apple_wallet');
        abort_unless(filled($settings['pass_type_id']) && filled($settings['team_id']), 503);
        foreach (['certificate', 'key', 'chain', 'icon'] as $file) {
            abort_unless(is_string($settings[$file]) && is_readable($settings[$file]), 503);
        }

        $summary = $loyalty->forCustomer($customerId);
        $customer = Customer::on('tenant')->where('is_active', true)->findOrFail($customerId);
        $walletToken = $customer->ensureWalletToken();
        $organization = GoogleWalletDesign::programTitle() ?: (string) (SystemConfig::get('sys_shop_name') ?: tenant()->name ?: config('app.name'));
        $origin = GoogleLoyaltyPass::tenantArtworkOrigin() ?? request()->getSchemeAndHttpHost();

        $primaryFields = [];
        if (GoogleWalletDesign::showBalance()) {
            $primaryFields[] = ['key' => 'balance', 'label' => $summary['wallet_balance_label'], 'value' => $summary['wallet_balance_value']];
        } elseif (GoogleWalletDesign::showPoints()) {
            $primaryFields[] = ['key' => 'points', 'label' => 'نقاط الولاء', 'value' => $summary['points']];
        } else {
            $primaryFields[] = ['key' => 'member', 'label' => 'العضو', 'value' => $summary['name']];
        }

        $secondaryFields = [];
        if (GoogleWalletDesign::showPoints() && GoogleWalletDesign::showBalance()) {
            $secondaryFields[] = ['key' => 'points', 'label' => 'نقاط الولاء', 'value' => $summary['points']];
        }
        if (GoogleWalletDesign::showVisits()) {
            $secondaryFields[] = ['key' => 'salon_visits', 'label' => 'الزيارات', 'value' => $summary['salon_visits']];
        }
        if (GoogleWalletDesign::showUpcoming()) {
            $secondaryFields[] = ['key' => 'upcoming_appointments', 'label' => 'المواعيد القادمة', 'value' => $summary['upcoming_appointments']];
        }

        $auxiliaryFields = [];
        if (GoogleWalletDesign::showTier()) {
            $auxiliaryFields[] = ['key' => 'tier', 'label' => 'الفئة', 'value' => $summary['tier']];
        }

        $pass = [
            'formatVersion' => 1,
            'passTypeIdentifier' => $settings['pass_type_id'],
            'teamIdentifier' => $settings['team_id'],
            'serialNumber' => $serial,
            'authenticationToken' => self::authenticationToken($serial),
            'webServiceURL' => route('tenant.customer.wallet.apple').'/service',
            'organizationName' => $organization,
            'logoText' => $organization,
            'description' => GoogleWalletDesign::cardSubtitle(),
            ...GoogleWalletDesign::appleColors(),
            'barcodes' => [[
                'format' => 'PKBarcodeFormatQR',
                'message' => 'loyalty:apple:'.$serial,
                'messageEncoding' => 'iso-8859-1',
            ]],
            'storeCard' => [
                'primaryFields' => $primaryFields,
                'auxiliaryFields' => $auxiliaryFields,
                'secondaryFields' => $secondaryFields,
            ],
        ];

        $message = DB::connection('tenant')->table('wallet_notifications')
            ->join('wallet_passes', 'wallet_passes.id', '=', 'wallet_notifications.wallet_pass_id')
            ->where('wallet_passes.provider', 'apple')->where('wallet_passes.serial', $serial)
            ->where('wallet_passes.customer_id', $customerId)
            ->where('wallet_passes.offer_alerts', true)
            ->whereIn('wallet_notifications.status', ['sending', 'sent'])
            ->orderByDesc('wallet_notifications.id')
            ->first(['wallet_notifications.intent', 'wallet_notifications.title', 'wallet_notifications.body']);
        if ($message) {
            $offerId = explode(':', $message->intent, 3)[1] ?? null;
            $offer = Offer::on('tenant')->withoutGlobalScope(BranchScope::class)->where('is_active', true)->find($offerId);
            if (! $offer || $message->intent !== $offer->walletNotificationIntent()
                || ! $offer->matchesCustomerLevel($summary['customer_level_id'])
                || $offer->campaignHasExpiredAt(app(TenantClock::class)->nowLocal())
                || ! in_array(SystemConfig::get('sys_wallet_offer_alerts', '0'), ['1', 1, true], true)) {
                $message = null;
            }
        }
        $backFields = [];
        if (GoogleWalletDesign::showAutoLoginLink()) {
            $backFields[] = [
                'key' => 'auto_login',
                'label' => 'الدخول المباشر لحسابي على الموقع',
                'value' => $origin.route('tenant.wallet.auto-login', ['payload' => WalletAutoLoginToken::make($customer)], absolute: false),
            ];
        }
        if (GoogleWalletDesign::showQuickBookLink()) {
            $backFields[] = [
                'key' => 'quick_booking',
                'label' => 'احجز موعدك الآن',
                'value' => $origin.route('tenant.wallet.book', ['token' => $walletToken], absolute: false),
            ];
        }
        $backFields[] = [
            'key' => 'wallet_hub',
            'label' => 'إدارة بطاقتي وبياناتي',
            'value' => $origin.route('tenant.wallet.hub', ['token' => $walletToken], absolute: false),
        ];
        if (GoogleWalletDesign::customLinkUrl() !== null) {
            $backFields[] = [
                'key' => 'custom_link',
                'label' => GoogleWalletDesign::customLinkLabel(),
                'value' => GoogleWalletDesign::customLinkUrl(),
            ];
        }
        if (GoogleWalletDesign::supportPhone() !== '') {
            $backFields[] = [
                'key' => 'support_phone',
                'label' => 'للتواصل والدعم',
                'value' => GoogleWalletDesign::supportPhone(),
            ];
        }
        if (GoogleWalletDesign::cardTerms() !== '') {
            $backFields[] = [
                'key' => 'card_terms',
                'label' => 'الشروط والملاحظات',
                'value' => GoogleWalletDesign::cardTerms(),
            ];
        }
        $backFields[] = [
            'key' => 'latest_offer',
            'label' => 'أحدث عرض',
            'value' => $message ? $message->title.' — '.$message->body : 'لا يوجد عرض جديد',
            ...($message ? ['changeMessage' => '%@'] : []),
        ];
        $pass['storeCard']['backFields'] = $backFields;

        $directory = storage_path('app/wallet-'.Str::uuid());
        File::makeDirectory($directory, 0700, true);
        try {
            $files = [
                'pass.json' => json_encode($pass, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'icon.png' => File::get($settings['icon']),
            ];
            $files['manifest.json'] = json_encode(array_map('sha1', $files), JSON_THROW_ON_ERROR);
            File::put($directory.'/manifest.json', $files['manifest.json']);
            $signed = openssl_cms_sign(
                $directory.'/manifest.json',
                $directory.'/signature',
                File::get($settings['certificate']),
                [File::get($settings['key']), (string) $settings['key_password']],
                [],
                OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY,
                OPENSSL_ENCODING_DER,
                $settings['chain'],
            );
            if (! $signed) {
                throw new RuntimeException('Apple Wallet pass signing failed.');
            }

            $files['signature'] = File::get($directory.'/signature');
            $zip = new ZipArchive;
            if ($zip->open($directory.'/loyalty.pkpass', ZipArchive::CREATE) !== true) {
                throw new RuntimeException('Apple Wallet pass archive could not be opened.');
            }
            foreach ($files as $name => $contents) {
                $zip->addFromString($name, $contents);
            }
            if (! $zip->close()) {
                throw new RuntimeException('Apple Wallet pass archive could not be saved.');
            }

            return response(File::get($directory.'/loyalty.pkpass'), 200, [
                'Content-Type' => 'application/vnd.apple.pkpass',
                'Cache-Control' => 'private, no-store',
            ]);
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
