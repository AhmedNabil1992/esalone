<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Customer\Pages\Auth\CustomLogin;
use App\Filament\Customer\Pages\Auth\CustomRegister;
use App\Models\Tenant;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SystemConfig;
use App\Services\Tenant\GoogleLoyaltyPass;
use App\Support\Tenant\WalletAutoLoginToken;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

final class CustomerPinAuthAndWalletAutoLoginTest extends TestCase
{
    private ?string $previousConnection = null;

    protected function tearDown(): void
    {
        Auth::guard('customer')->logout();
        if ($this->previousConnection !== null) {
            DB::setDefaultConnection($this->previousConnection);
            $this->previousConnection = null;
        }
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    private function bootIsolatedTenant(string $tenantId = 'esalone-pin-auth'): void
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
            'domain' => 'pin-salon.example.test',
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

    public function test_customer_can_register_with_username_phone_and_quick_pin_without_email_and_login_by_phone(): void
    {
        $this->bootIsolatedTenant('esalone-register-pin');
        $this->withoutMiddleware([
            InitializeTenancyByDomain::class,
            PreventAccessFromCentralDomains::class,
            PreventRequestForgery::class,
        ]);
        SystemConfig::set('sys_country', 'SA');
        SystemConfig::set('sys_country_code', '966');
        SystemConfig::set('sys_locale_currency', 'SAR');

        Filament::setCurrentPanel(Filament::getPanel('customer'));

        Livewire::test(CustomRegister::class)
            ->fillForm([
                'name' => 'كريم منصور',
                'phone' => '0551234567',
                'password' => '2580',
                'passwordConfirmation' => '2580',
            ])
            ->call('register')
            ->assertHasNoFormErrors();

        $customer = Customer::on('tenant')->firstOrFail();
        self::assertSame('كريم منصور', $customer->name);
        self::assertSame('0551234567', $customer->phone);
        self::assertNull($customer->email);
        self::assertNotNull($customer->wallet_token);
        self::assertTrue(Auth::guard('customer')->check());
        self::assertSame((int) $customer->id, (int) Auth::guard('customer')->id());

        Auth::guard('customer')->logout();
        self::assertFalse(Auth::guard('customer')->check());

        // Reject invalid PIN
        Livewire::test(CustomLogin::class)
            ->fillForm([
                'phone' => '+966 55 123 4567',
                'password' => '9999',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['phone']);

        self::assertFalse(Auth::guard('customer')->check());

        // Authenticate using international format +966 against local 0551234567
        Livewire::test(CustomLogin::class)
            ->fillForm([
                'phone' => '+966 55 123 4567',
                'password' => '2580',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        self::assertTrue(Auth::guard('customer')->check());
        self::assertSame((int) $customer->id, (int) Auth::guard('customer')->id());
    }

    public function test_encrypted_wallet_auto_login_authenticates_customer_and_enforces_tenant_and_token_isolation(): void
    {
        $this->bootIsolatedTenant('esalone-autologin-a');
        $this->withoutMiddleware([
            InitializeTenancyByDomain::class,
            PreventAccessFromCentralDomains::class,
            PreventRequestForgery::class,
        ]);

        $customer = Customer::on('tenant')->create([
            'name' => 'عمر عادل',
            'phone' => '01099881122',
            'email' => null,
            'password' => '1234',
            'is_active' => true,
        ]);

        $payload = WalletAutoLoginToken::make($customer);
        self::assertNotSame($customer->wallet_token, $payload);

        // Tampered payload returns 404
        $tampered = substr($payload, 0, -2).(str_ends_with($payload, 'AA') ? 'BB' : 'AA');
        $this->get('/wallet/access/'.$tampered)->assertNotFound();
        self::assertFalse(Auth::guard('customer')->check());

        // Valid encrypted link logs in customer directly to customer dashboard
        $response = $this->get('/wallet/access/'.$payload);
        $response->assertRedirect('/customer');
        self::assertTrue(Auth::guard('customer')->check());
        self::assertSame((int) $customer->id, (int) Auth::guard('customer')->id());

        Auth::guard('customer')->logout();

        // Rotating wallet_token invalidates previous encrypted link
        $customer->forceFill(['wallet_token' => bin2hex(random_bytes(32))])->save();
        $this->get('/wallet/access/'.$payload)->assertNotFound();

        // Inactive customer is rejected
        $freshPayload = WalletAutoLoginToken::make($customer);
        $customer->forceFill(['is_active' => false])->save();
        $this->get('/wallet/access/'.$freshPayload)->assertNotFound();

        // Cross-tenant isolation: token minted for tenant A fails on tenant B
        $customer->forceFill(['is_active' => true])->save();
        $tenantAPayload = WalletAutoLoginToken::make($customer);

        tenancy()->end();
        $this->bootIsolatedTenant('esalone-autologin-b');
        Customer::on('tenant')->create([
            'id' => $customer->id,
            'name' => 'Another Tenant Customer',
            'phone' => '01099881122',
            'is_active' => true,
            'wallet_token' => $customer->wallet_token,
        ]);

        self::assertNull(WalletAutoLoginToken::resolve($tenantAPayload));
    }

    public function test_google_wallet_pass_includes_encrypted_auto_login_link(): void
    {
        $this->bootIsolatedTenant('esalone-wallet-link');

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

            $customer = Customer::on('tenant')->create([
                'name' => 'طارق نبيل',
                'phone' => '01122334455',
                'is_active' => true,
            ]);

            $saveUrl = app(GoogleLoyaltyPass::class)->saveUrl((int) $customer->id, 'https://pin-salon.example.test');
            $jwt = substr($saveUrl, strlen('https://pay.google.com/gp/v/save/'));
            [, $body] = explode('.', $jwt);
            $decodedBody = base64_decode(strtr($body, '-_', '+/'));
            $object = json_decode((string) $decodedBody, true, 512, JSON_THROW_ON_ERROR)['payload']['loyaltyObjects'][0];
            $uris = collect($object['linksModuleData']['uris'])->pluck('uri', 'id')->all();

            self::assertArrayHasKey('auto_login', $uris);
            self::assertStringStartsWith('https://pin-salon.example.test/wallet/access/', $uris['auto_login']);

            $payload = substr($uris['auto_login'], strlen('https://pin-salon.example.test/wallet/access/'));
            $resolved = WalletAutoLoginToken::resolve($payload);
            self::assertInstanceOf(Customer::class, $resolved);
            self::assertSame((int) $customer->id, (int) $resolved->id);
        } finally {
            @unlink($configuration);
            @unlink($credentials);
        }
    }
}
