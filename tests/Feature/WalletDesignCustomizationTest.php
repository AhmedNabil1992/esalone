<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Tenant\SaveSalonPackageAction;
use App\Actions\Tenant\SaveSalonServiceAction;
use App\Http\Controllers\Tenant\AppleWalletPassController;
use App\Http\Controllers\Tenant\WalletVisitArtworkController;
use App\Models\Tenant;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SystemConfig;
use App\Services\Tenant\GoogleLoyaltyPass;
use App\Services\Tenant\GoogleWalletDesign;
use App\Services\Tenant\LoyaltySummary;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class WalletDesignCustomizationTest extends TestCase
{
    private ?string $previousConnection = null;

    protected function tearDown(): void
    {
        if ($this->previousConnection !== null) {
            DB::setDefaultConnection($this->previousConnection);
            $this->previousConnection = null;
        }
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    private function bootIsolatedTenant(string $tenantId = 'esalone-wallet-design'): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        DB::purge('tenant');

        config()->set('tenancy.bootstrappers', []);
        config()->set('tenancy.database.central_connection', 'sqlite');
        config()->set('database.connections.tenant', config('database.connections.sqlite'));
        config()->set('database.connections.tenant.database', ':memory:');
        config()->set('queue.default', 'sync');

        Schema::connection('sqlite')->dropIfExists('domains');
        Schema::connection('sqlite')->dropIfExists('tenants');
        Schema::connection('sqlite')->create('tenants', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->json('data')->nullable();
        });
        DB::connection('sqlite')->table('tenants')->insert(['id' => $tenantId]);

        Schema::connection('sqlite')->create('domains', function (Blueprint $table): void {
            $table->id();
            $table->string('domain');
            $table->string('tenant_id');
        });
        DB::connection('sqlite')->table('domains')->insert([
            'domain' => 'design-salon.example.test',
            'tenant_id' => $tenantId,
        ]);

        tenancy()->initialize(new Tenant([
            'id' => $tenantId,
            'is_active' => true,
            'provisioning_status' => 'active',
        ]));
        $this->previousConnection = DB::getDefaultConnection();
        DB::setDefaultConnection('tenant');

        self::assertSame(0, Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => database_path('migrations/tenant'),
            '--realpath' => true,
            '--force' => true,
            '--no-interaction' => true,
        ]), Artisan::output());
    }

    public function test_custom_colors_themes_surfaces_stamps_and_artwork_generation(): void
    {
        $this->bootIsolatedTenant('esalone-design-presets');

        // Default presets & backward compatibility
        self::assertCount(8, GoogleWalletDesign::themes());
        self::assertCount(5, GoogleWalletDesign::stampStyles());
        self::assertCount(4, GoogleWalletDesign::cardSurfaceStyles());
        self::assertSame('rgb(74, 35, 49)', GoogleWalletDesign::appleColors('rose')['backgroundColor']);

        $initialFingerprint = GoogleWalletDesign::fingerprint();

        SystemConfig::set('sys_google_wallet_theme', 'obsidian_gold');
        SystemConfig::set('sys_wallet_card_surface', 'metallic');
        SystemConfig::set('sys_wallet_page_mode', 'dark');
        SystemConfig::set('sys_google_wallet_stamp_style', 'crown');
        SystemConfig::set('sys_wallet_custom_bg', '#121826');
        SystemConfig::set('sys_wallet_custom_accent', '#EAB308');
        SystemConfig::set('sys_wallet_custom_text', '#F9FAFB');
        SystemConfig::set('sys_wallet_program_title', 'نخبة الحلاقة');
        SystemConfig::set('sys_wallet_card_subtitle', 'بطاقة كبار الشخصيات');
        SystemConfig::set('sys_wallet_default_tier_label', 'VIP الذهبي');

        self::assertNotSame($initialFingerprint, GoogleWalletDesign::fingerprint());
        self::assertSame('#121826', GoogleWalletDesign::background());
        self::assertSame('#EAB308', GoogleWalletDesign::accent());
        self::assertSame('rgb(18, 24, 38)', GoogleWalletDesign::appleColors()['backgroundColor']);
        self::assertSame('rgb(234, 179, 8)', GoogleWalletDesign::appleColors()['labelColor']);
        self::assertSame('نخبة الحلاقة', GoogleWalletDesign::programTitle());
        self::assertSame('VIP الذهبي', GoogleWalletDesign::defaultTierLabel());

        if (function_exists('imagecreatetruecolor')) {
            foreach (array_keys(GoogleWalletDesign::stampStyles()) as $style) {
                $response = app(WalletVisitArtworkController::class)('obsidian_gold', $style, 5, 3, app(GoogleWalletDesign::class));
                self::assertSame('image/png', $response->headers->get('Content-Type'));
                self::assertStringStartsWith("\x89PNG", (string) $response->getContent());
            }

            $this->expectException(HttpException::class);
            app(WalletVisitArtworkController::class)('obsidian_gold', 'invalid_style', 5, 3, app(GoogleWalletDesign::class));
        }
    }

    public function test_wallet_web_pages_and_passes_reflect_settings_visibility_and_packages(): void
    {
        $this->bootIsolatedTenant('esalone-design-web');
        $this->withoutMiddleware([
            InitializeTenancyByDomain::class,
            PreventAccessFromCentralDomains::class,
            PreventRequestForgery::class,
        ]);

        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        DB::table('staff_members')->insert([
            'branch_id' => $branch->getKey(),
            'name' => 'رامي الحلاق',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $haircut = app(SaveSalonServiceAction::class)->execute([
            'name' => 'حلاقة ملكي',
            'category' => 'barber',
            'duration_minutes' => 45,
            'price' => 250,
            'is_active' => true,
        ]);
        $groomPkg = app(SaveSalonPackageAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'باكدج العريس الملكي',
            'category' => 'groom_bride',
            'price' => 200,
            'is_active' => true,
            'package_services' => [
                ['salon_service_id' => $haircut->getKey(), 'quantity' => 1],
            ],
        ]);

        SystemConfig::set('sys_locale_currency', 'SAR');
        SystemConfig::set('sys_google_wallet_theme', 'obsidian_gold');
        SystemConfig::set('sys_wallet_card_surface', 'glass');
        SystemConfig::set('sys_wallet_page_mode', 'dark');
        SystemConfig::set('sys_google_wallet_stamp_style', 'crown');
        SystemConfig::set('sys_wallet_program_title', 'الديوان للرجل');
        SystemConfig::set('sys_wallet_card_subtitle', 'عضوية النادي الذهبي');
        SystemConfig::set('sys_wallet_default_tier_label', 'عضو ذهبي');
        SystemConfig::set('sys_wallet_join_heading', 'انضم لنادي الديوان في ثوانٍ');
        SystemConfig::set('sys_wallet_show_balance', '1');
        SystemConfig::set('sys_wallet_show_points', '0');
        SystemConfig::set('sys_wallet_show_qr', '1');
        SystemConfig::set('sys_wallet_custom_link_label', 'موقعنا على إنستجرام');
        SystemConfig::set('sys_wallet_custom_link_url', 'https://instagram.com/aldiwan');
        SystemConfig::set('sys_wallet_support_phone', '920001234');
        SystemConfig::set('sys_wallet_card_terms', 'البطاقة صالحة في جميع الفروع.');

        $customer = Customer::on('tenant')->create([
            'name' => 'سلطان القحطاني',
            'phone' => '0551122334',
            'balance' => 180,
            'points' => 90,
            'is_active' => true,
        ]);
        $token = $customer->ensureWalletToken();

        $summary = app(LoyaltySummary::class)->forCustomer((int) $customer->id);
        self::assertSame('عضو ذهبي', $summary['tier']);
        self::assertSame('180.00 ر.س', $summary['wallet_balance_value']);

        // 1. Join page shows custom heading and subtitle
        $this->get('/wallet/join')
            ->assertOk()
            ->assertSee('انضم لنادي الديوان في ثوانٍ')
            ->assertSee('الديوان للرجل')
            ->assertSee('عضوية النادي الذهبي');

        // 2. Hub page shows dark mode CSS, custom links, QR, support phone, terms, hides points when disabled
        $this->get('/wallet/'.$token)
            ->assertOk()
            ->assertSee('#0B0D12')
            ->assertSee('الديوان للرجل')
            ->assertSee('180.00 ر.س')
            ->assertSee('موقعنا على إنستجرام')
            ->assertSee('920001234')
            ->assertSee('البطاقة صالحة في جميع الفروع.')
            ->assertSee('<svg', false)
            ->assertDontSee('90 نقطة');

        // 3. Quick booking page displays SalonPackage and dynamic currency SAR
        $this->get('/wallet/'.$token.'/book?package_id='.$groomPkg->getKey())
            ->assertOk()
            ->assertSee('باكدج العريس الملكي')
            ->assertSee('ر.س');

        // 4. Google Wallet pass respects field toggles & custom link
        $credentials = tempnam(sys_get_temp_dir(), 'gw-cred');
        $configuration = tempnam(sys_get_temp_dir(), 'gw-ssl');
        self::assertIsString($credentials);
        self::assertIsString($configuration);
        try {
            file_put_contents($configuration, "[req]\ndistinguished_name=dn\n[dn]\n[v3_req]\n");
            $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $configuration];
            $key = openssl_pkey_new($options);
            self::assertNotFalse($key);
            self::assertTrue(openssl_pkey_export($key, $privateKey, null, $options));
            file_put_contents($credentials, json_encode(['client_email' => 'wallet@example.test', 'private_key' => $privateKey], JSON_THROW_ON_ERROR));
            config()->set('services.google_wallet', ['issuer_id' => '12345', 'class_suffix' => 'loyalty', 'credentials_path' => $credentials]);
            SystemConfig::set('sys_google_wallet_enabled', '1');
            SystemConfig::set('sys_google_wallet_class_status', 'approved');

            $saveUrl = app(GoogleLoyaltyPass::class)->saveUrl((int) $customer->id, 'https://design-salon.example.test');
            $jwt = substr($saveUrl, strlen('https://pay.google.com/gp/v/save/'));
            [, $body] = explode('.', $jwt);
            $object = json_decode((string) base64_decode(strtr($body, '-_', '+/')), true, 512, JSON_THROW_ON_ERROR)['payload']['loyaltyObjects'][0];

            self::assertArrayNotHasKey('loyaltyPoints', $object);
            $uris = collect($object['linksModuleData']['uris'])->pluck('uri', 'id')->all();
            self::assertSame('https://instagram.com/aldiwan', $uris['custom_link']);
        } finally {
            @unlink($configuration);
            @unlink($credentials);
        }

        self::assertTrue(class_exists(AppleWalletPassController::class));
    }
}
