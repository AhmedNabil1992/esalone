<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Tenant\AppleWalletUpdateController;
use App\Http\Controllers\Tenant\WalletVisitArtworkController;
use App\Jobs\Tenant\ProvisionGoogleWalletClass;
use App\Jobs\Tenant\PublishWalletOffer;
use App\Jobs\Tenant\SendWalletOffer;
use App\Models\Tenant;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\Offer;
use App\Models\Tenant\SystemConfig;
use App\Services\Tenant\GoogleLoyaltyPass;
use App\Services\Tenant\GoogleWalletDesign;
use App\Services\Tenant\LoyaltySummary;
use App\Services\Tenant\LoyaltyVisits;
use App\Services\Tenant\SalonOfferConflictValidator;
use App\Support\QrSvg;
use App\Support\Tenant\TenantClock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class WalletLoyaltyTest extends TestCase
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

    private function bootIsolatedTenant(string $tenantId = 'esalone-wallet-test'): void
    {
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
            'domain' => 'salon.example.test',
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

    public function test_passwordless_wallet_join_profile_edit_points_quick_booking_and_confirmation_issuance(): void
    {
        $this->bootIsolatedTenant('esalone-join-test');
        $this->withoutMiddleware([
            InitializeTenancyByDomain::class,
            PreventAccessFromCentralDomains::class,
            PreventRequestForgery::class,
        ]);

        $branchId = (int) (DB::table('branches')->value('id') ?: DB::table('branches')->insertGetId([
            'code' => 'ZML',
            'name' => 'فرع الزمالك',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        DB::table('users')->insert([
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'secret',
        ]);
        $staffId = (int) DB::table('staff_members')->insertGetId([
            'branch_id' => $branchId,
            'name' => 'سارة علي',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $serviceId = (int) DB::table('salon_services')->insertGetId([
            'branch_id' => $branchId,
            'name' => 'قص وتصفيف',
            'duration_minutes' => 45,
            'price' => 300,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        SystemConfig::set('sys_shop_name', 'صالون روز');
        SystemConfig::set('sys_system_time_zone', 'Africa/Cairo');
        SystemConfig::set('sys_customer_points_redeem_ratio', '10');

        $this->get('/wallet/join')
            ->assertOk()
            ->assertSee('بطاقة ولائك الخاصة في ثوانٍ');

        $joinResponse = $this->post('/wallet/join', [
            'name' => 'منى حسن',
            'phone' => '012-3456-7890',
        ]);

        $customer = Customer::on('tenant')->firstOrFail();
        self::assertSame('منى حسن', $customer->name);
        self::assertSame('01234567890', $customer->phone);
        self::assertNull($customer->email);
        self::assertNull($customer->password);
        self::assertNotNull($customer->wallet_token);

        $joinResponse->assertRedirect(route('tenant.wallet.hub', ['token' => $customer->wallet_token]));

        // Privacy check: duplicate phone does not leak customer token
        $customer->update(['balance' => 120, 'points' => 60]);
        $duplicate = $this->post('/wallet/join', [
            'name' => 'متطفلة',
            'phone' => '01234567890',
        ]);
        $duplicate->assertRedirect();
        $duplicate->assertSessionHas('wallet_existing_phone');
        self::assertStringNotContainsString($customer->wallet_token, (string) $duplicate->headers->get('Location'));

        $this->get('/wallet/'.$customer->wallet_token)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('منى حسن')
            ->assertSee('120.00 ج.م')
            ->assertSee('احجز موعدك الآن');

        $this->post('/wallet/'.$customer->wallet_token.'/profile', [
            'name' => 'منى حسن كامل',
            'email' => 'mona@example.test',
        ])->assertRedirect(route('tenant.wallet.hub', ['token' => $customer->wallet_token]));

        $customer->refresh();
        self::assertSame('منى حسن كامل', $customer->name);
        self::assertSame('mona@example.test', $customer->email);

        $this->post('/wallet/'.$customer->wallet_token.'/convert-points', [
            'points' => 40,
        ])->assertRedirect(route('tenant.wallet.hub', ['token' => $customer->wallet_token]));

        $customer->refresh();
        self::assertSame(20.0, (float) $customer->points);
        self::assertSame(124.0, (float) $customer->balance);

        // Quick booking linked directly to customer_id
        $startAt = now('Africa/Cairo')->addDays(2)->setTime(15, 0)->format('Y-m-d\TH:i');
        $this->post('/wallet/'.$customer->wallet_token.'/book', [
            'branch_id' => $branchId,
            'staff_member_id' => $staffId,
            'service_ids' => [$serviceId],
            'start_at' => $startAt,
            'notes' => 'صبغة خفيفة',
        ])->assertRedirect(route('tenant.wallet.hub', ['token' => $customer->wallet_token]));

        $appointment = Appointment::query()->where('customer_id', $customer->id)->firstOrFail();
        self::assertSame($staffId, (int) $appointment->staff_member_id);
        self::assertSame('requested', $appointment->status);

        // 1-tap Wallet issuance from a public booking confirmation token
        $bookingToken = bin2hex(random_bytes(32));
        $guestAppointment = Appointment::query()->create([
            'branch_id' => $branchId,
            'staff_member_id' => $staffId,
            'contact_name' => 'نور الهدى',
            'contact_phone' => '01555667788',
            'public_booking_token_hash' => hash('sha256', $bookingToken),
            'start_at' => now()->addDays(3),
            'end_at' => now()->addDays(3)->addMinutes(45),
            'duration_minutes' => 45,
            'total_price' => 300,
            'status' => 'requested',
        ]);

        $issueResponse = $this->post('/bookings/confirmation/'.$bookingToken.'/wallet');
        $newCustomer = Customer::on('tenant')->where('phone', '01555667788')->firstOrFail();
        $issueResponse->assertRedirect(route('tenant.wallet.hub', ['token' => $newCustomer->wallet_token]));
        self::assertSame((int) $newCustomer->id, (int) $guestAppointment->fresh()->customer_id);

        $svg = QrSvg::make('https://salon.example.test/wallet/'.$customer->wallet_token);
        self::assertStringContainsString('<svg', $svg);
    }

    public function test_google_wallet_provisioning_deep_links_artwork_visits_and_offer_conflicts(): void
    {
        $this->bootIsolatedTenant('esalone-google-test');

        $router = app(Router::class);
        $register = $router->getRoutes()->match(Request::create(
            '/customer/wallet/apple/service/v1/devices/test-device/registrations/pass.test.loyalty/'.str_repeat('a', 64),
            'POST',
        ));
        self::assertSame(AppleWalletUpdateController::class.'@register', $register->getActionName());
        self::assertNotContains(PreventRequestForgery::class, $router->gatherRouteMiddleware($register));

        $configuration = tempnam(sys_get_temp_dir(), 'wallet-openssl-');
        $credentials = tempnam(sys_get_temp_dir(), 'wallet-credentials-');

        try {
            file_put_contents($configuration, "[req]\ndistinguished_name = dn\n[dn]\n");
            $options = ['config' => $configuration, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
            $key = openssl_pkey_new($options);
            self::assertNotFalse($key);
            self::assertTrue(openssl_pkey_export($key, $privateKey, null, $options));
            file_put_contents($credentials, json_encode(['client_email' => 'wallet@example.test', 'private_key' => $privateKey], JSON_THROW_ON_ERROR));
            config()->set('services.google_wallet', ['issuer_id' => '12345', 'class_suffix' => 'loyalty', 'credentials_path' => $credentials]);

            $branchId = (int) (DB::table('branches')->value('id') ?: DB::table('branches')->insertGetId([
                'code' => 'MAIN',
                'name' => 'الفرع الرئيسي',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
            $userId = (int) DB::table('users')->insertGetId([
                'name' => 'Admin',
                'email' => 'admin@example.test',
                'password' => 'secret',
            ]);
            $shiftId = (int) DB::table('shifts')->insertGetId([
                'branch_id' => $branchId,
                'shift_no' => 1,
                'status' => 'open',
                'is_active' => true,
            ]);

            $customer = Customer::on('tenant')->create([
                'name' => 'هبة طارق',
                'phone' => '01099887766',
                'balance' => 50,
                'points' => 10,
                'is_active' => true,
            ]);
            $token = $customer->ensureWalletToken();

            $classId = '12345.esalone_'.hash('sha256', 'esalone-google-test');
            $classEndpoint = 'https://walletobjects.googleapis.com/walletobjects/v1/loyaltyClass';
            Http::preventStrayRequests();
            Http::fake([
                'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token']),
                $classEndpoint.'/12345.loyalty' => Http::response([
                    'localizedIssuerName' => ['defaultValue' => ['language' => 'ar', 'value' => 'ESalone Issuer']],
                ]),
                $classEndpoint.'/'.$classId => Http::sequence()
                    ->push([], 404)
                    ->push(['reviewStatus' => 'approved']),
                $classEndpoint => Http::response(['reviewStatus' => 'approved']),
                'https://walletobjects.googleapis.com/walletobjects/v1/loyaltyObject/*/addMessage' => Http::response([], 200),
            ]);

            SystemConfig::set('sys_google_wallet_enabled', '1');
            SystemConfig::set('sys_shop_name', 'صالون ليلي');
            SystemConfig::set('sys_loyalty_visits_enabled', '1');
            SystemConfig::set('sys_loyalty_visit_daily_limit', '0');
            SystemConfig::set('sys_loyalty_visit_reward_threshold', '2');
            SystemConfig::set('sys_loyalty_visit_reward_points', '25');
            SystemConfig::set('sys_wallet_offer_alerts', '1');
            SystemConfig::set('sys_wallet_quiet_from', '0');
            SystemConfig::set('sys_wallet_quiet_to', '0');

            $wallet = app(GoogleLoyaltyPass::class);
            (new ProvisionGoogleWalletClass('esalone-google-test'))->handle($wallet);
            self::assertSame('approved', SystemConfig::get('sys_google_wallet_class_status'));

            Http::assertSent(fn ($request): bool => $request->method() === 'POST'
                && $request->url() === $classEndpoint
                && $request['id'] === $classId
                && $request['hexBackgroundColor'] === '#352142');

            $saveUrl = $wallet->saveUrl((int) $customer->id, 'https://salon.example.test');
            $jwt = substr($saveUrl, strlen('https://pay.google.com/gp/v/save/'));
            [$header, $body, $signature] = explode('.', $jwt);
            $decode = static fn (string $value): string => base64_decode(strtr($value, '-_', '+/'));
            self::assertSame(1, openssl_verify($header.'.'.$body, $decode($signature), openssl_pkey_get_details($key)['key'], OPENSSL_ALGO_SHA256));

            $object = json_decode($decode($body), true, 512, JSON_THROW_ON_ERROR)['payload']['loyaltyObjects'][0];
            $uris = collect($object['linksModuleData']['uris'])->pluck('uri', 'id')->all();
            self::assertSame('https://salon.example.test/wallet/'.$token.'/book', $uris['quick_booking']);
            self::assertSame('https://salon.example.test/wallet/'.$token, $uris['wallet_hub']);

            $appleColors = GoogleWalletDesign::appleColors('rose');
            self::assertSame('rgb(74, 35, 49)', $appleColors['backgroundColor']);
            self::assertSame('rgb(255, 255, 255)', $appleColors['foregroundColor']);
            self::assertSame('rgb(249, 168, 212)', $appleColors['labelColor']);

            // Record 2 visits to earn 25 bonus points
            $visits = app(LoyaltyVisits::class);
            for ($i = 1; $i <= 2; $i++) {
                $invoice = Invoice::query()->create([
                    'branch_id' => $branchId,
                    'invoice_no' => 'SL-'.$i,
                    'invoice_type' => 'direct_sale',
                    'customer_id' => $customer->id,
                    'shift_id' => $shiftId,
                    'created_by_user_id' => $userId,
                    'play_amount' => 0,
                    'order_amount' => 200,
                    'subtotal' => 200,
                    'discount_amount' => 0,
                    'service_amount' => 0,
                    'tax_amount' => 0,
                    'final_amount' => 200,
                    'paid_amount' => 200,
                    'remain_amount' => 0,
                    'status' => 'posted',
                    'issued_at' => now(),
                ]);

                DB::connection('tenant')->transaction(function () use ($visits, $invoice): void {
                    self::assertTrue($visits->record($invoice, 200.0));
                    self::assertFalse($visits->record($invoice, 200.0));
                });
            }

            $summary = app(LoyaltySummary::class)->forCustomer((int) $customer->id);
            self::assertSame(2, $summary['salon_visits']);
            self::assertSame('35.00', $summary['points']);

            if (function_exists('imagecreatetruecolor')) {
                $artwork = app(WalletVisitArtworkController::class)('plum', 'sparkle', 4, 2, app(GoogleWalletDesign::class));
                self::assertSame('image/png', $artwork->headers->get('Content-Type'));
                $this->expectException(HttpException::class);
                app(WalletVisitArtworkController::class)('plum', 'controllers', 4, 2, app(GoogleWalletDesign::class));
            }
        } finally {
            @unlink($configuration);
            @unlink($credentials);
        }
    }

    public function test_salon_offer_conflict_validator_and_wallet_offer_publish(): void
    {
        $this->bootIsolatedTenant('esalone-offers-test');

        $branchId = (int) (DB::table('branches')->value('id') ?: DB::table('branches')->insertGetId([
            'code' => 'MAIN',
            'name' => 'الفرع الرئيسي',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $validator = app(SalonOfferConflictValidator::class);
        $offer = $validator->save(new Offer([
            'branch_id' => $branchId,
            'name' => 'باقة العناية',
            'offer_type' => 'service_discount',
            'discount_type' => 'percentage',
            'price' => 20,
            'priority' => 5,
            'remark' => 'خصم ٢٠٪ على الباقة',
            'is_active' => true,
        ]));

        Queue::fake();
        SystemConfig::set('sys_wallet_offer_alerts', '1');
        $customer = Customer::on('tenant')->create(['name' => 'سلمى', 'phone' => '01000001111', 'is_active' => true]);
        DB::connection('tenant')->table('wallet_passes')->insert([
            'customer_id' => $customer->id,
            'provider' => 'google',
            'serial' => '12345.test',
            'offer_alerts' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        config()->set('services.google_wallet.issuer_id', '12345');

        (new PublishWalletOffer('esalone-offers-test', (int) $offer->id))->handle(app(TenantClock::class));
        Queue::assertPushed(SendWalletOffer::class);

        $this->expectException(ValidationException::class);
        $validator->save(new Offer([
            'branch_id' => $branchId,
            'name' => 'عرض منافس',
            'offer_type' => 'service_discount',
            'discount_type' => 'percentage',
            'price' => 25,
            'priority' => 5,
            'is_active' => true,
        ]));
    }
}
