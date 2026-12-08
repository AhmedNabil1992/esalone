<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Tenant\SaveSalonPackageAction;
use App\Actions\Tenant\SaveSalonServiceAction;
use App\Mcp\Servers\SalonBookingMcpServer;
use App\Mcp\Tools\AuthenticateWithPinTool;
use App\Mcp\Tools\BookAppointmentTool;
use App\Mcp\Tools\CancelAppointmentTool;
use App\Mcp\Tools\CheckAvailabilityTool;
use App\Mcp\Tools\GetSalonInfoTool;
use App\Mcp\Tools\ListMyAppointmentsTool;
use App\Mcp\Tools\ListServicesAndPackagesTool;
use App\Models\Tenant;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerAgentOtp;
use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\SalonService;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\SystemConfig;
use App\Services\Tenant\AgentBooking\AgentBookingAuthService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

final class AiAgentBookingTest extends TestCase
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

    private function bootIsolatedTenant(string $tenantId = 'esalone-ai-agent'): void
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
            'domain' => 'ai-salon.example.test',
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

    /** @return array{branch: Branch, staff: StaffMember, haircut: SalonService, groomPackage: SalonPackage, customer: Customer} */
    private function seedSalonFixture(): array
    {
        $this->withoutMiddleware([
            InitializeTenancyByDomain::class,
            PreventAccessFromCentralDomains::class,
            PreventRequestForgery::class,
        ]);

        SystemConfig::set('sys_shop_name', 'صالون النخبة');
        SystemConfig::set('sys_country', 'SA');
        SystemConfig::set('sys_country_code', '966');
        SystemConfig::set('sys_locale_currency', 'SAR');
        SystemConfig::set('sys_system_time_zone', 'Asia/Riyadh');

        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $staff = StaffMember::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'فيصل الحلاق',
            'job_title' => 'حلاق محترف',
            'is_active' => true,
        ]);

        $haircut = app(SaveSalonServiceAction::class)->execute([
            'name' => 'قص شعر وتحديد ذقن',
            'category' => 'barber',
            'duration_minutes' => 45,
            'price' => 150,
            'is_active' => true,
        ]);

        $groomPackage = app(SaveSalonPackageAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'باكدج العريس',
            'category' => 'groom_bride',
            'price' => 120,
            'is_active' => true,
            'package_services' => [
                ['salon_service_id' => $haircut->getKey(), 'quantity' => 1],
            ],
        ]);

        $customer = Customer::on('tenant')->create([
            'name' => 'تركي السبيعي',
            'phone' => '0554433221',
            'password' => '2580',
            'balance' => 100,
            'points' => 50,
            'is_active' => true,
            'allow_ai_agent_booking' => true,
        ]);

        return [
            'branch' => $branch,
            'staff' => $staff,
            'haircut' => $haircut,
            'groomPackage' => $groomPackage,
            'customer' => $customer,
        ];
    }

    public function test_public_discovery_openapi_llms_txt_and_availability(): void
    {
        $this->bootIsolatedTenant('esalone-ai-discovery');
        $fixture = $this->seedSalonFixture();

        $this->get('/llms.txt')
            ->assertOk()
            ->assertSee('/mcp/booking')
            ->assertSee('/api/agent/v1/openapi.json')
            ->assertSee('Asia/Riyadh')
            ->assertSee('SAR');

        $this->getJson('/api/agent/v1/openapi.json')
            ->assertOk()
            ->assertJsonPath('openapi', '3.1.0')
            ->assertJsonStructure(['paths' => ['/api/agent/v1/appointments', '/api/agent/v1/auth/pin', '/api/agent/v1/auth/otp/request']]);

        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJsonPath('code_challenge_methods_supported.0', 'S256');

        $this->getJson('/api/agent/v1/salon')
            ->assertOk()
            ->assertJsonPath('currency', 'SAR')
            ->assertJsonPath('timezone', 'Asia/Riyadh')
            ->assertJsonPath('supported_auth_methods', ['pin', 'otp', 'oauth']);

        $this->getJson('/api/agent/v1/catalog')
            ->assertOk()
            ->assertJsonPath('packages.0.name', 'باكدج العريس')
            ->assertJsonPath('services.0.name', 'قص شعر وتحديد ذقن');

        $tomorrow = now('Asia/Riyadh')->addDay()->toDateString();
        $this->getJson('/api/agent/v1/availability?branch_id='.$fixture['branch']->getKey().'&date='.$tomorrow.'&package_ids[]='.$fixture['groomPackage']->getKey())
            ->assertOk()
            ->assertJsonPath('timezone', 'Asia/Riyadh')
            ->assertJsonStructure(['slots' => [['start_at', 'start_at_iso', 'end_at_iso', 'available_staff']]]);
    }

    public function test_method_1_phone_and_pin_auth_lockout_idempotent_booking_cancel_and_customer_toggle(): void
    {
        $this->bootIsolatedTenant('esalone-ai-pin');
        $fixture = $this->seedSalonFixture();

        // 5 failed attempts trigger lockout
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/agent/v1/auth/pin', [
                'phone' => '0554433221',
                'pin' => '9999',
            ])->assertUnprocessable();
        }

        // Even right PIN is locked out temporarily
        $this->postJson('/api/agent/v1/auth/pin', [
            'phone' => '0554433221',
            'pin' => '2580',
        ])->assertUnprocessable();

        // Clear lockout for a different formatted test or reset via fresh customer
        $customer2 = Customer::on('tenant')->create([
            'name' => 'فهد الحربي',
            'phone' => '0559988776',
            'password' => '4321',
            'is_active' => true,
            'allow_ai_agent_booking' => true,
        ]);

        // Authenticate via international phone format +966
        $authResponse = $this->postJson('/api/agent/v1/auth/pin', [
            'phone' => '+966 55 998 8776',
            'pin' => '4321',
            'client_name' => 'ChatGPT',
        ])->assertOk();

        $token = (string) $authResponse->json('access_token');
        self::assertStringStartsWith('esln_pin_', $token);

        $tomorrowAtTen = now('Asia/Riyadh')->addDay()->setTime(10, 0)->format('Y-m-d H:i');

        // Book Groom Package with Idempotency-Key
        $book1 = $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('Idempotency-Key', 'req-12345')
            ->postJson('/api/agent/v1/appointments', [
                'branch_id' => $fixture['branch']->getKey(),
                'package_ids' => [$fixture['groomPackage']->getKey()],
                'start_at' => $tomorrowAtTen,
                'notes' => 'حجز باكدج العريس',
            ])
            ->assertCreated();

        $appointmentId = (int) $book1->json('appointment_id');
        self::assertSame(120, (int) $book1->json('total_price'));
        self::assertSame('SAR', $book1->json('currency'));

        // Replaying with same Idempotency-Key returns same appointment without creating duplicate
        $book2 = $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('Idempotency-Key', 'req-12345')
            ->postJson('/api/agent/v1/appointments', [
                'branch_id' => $fixture['branch']->getKey(),
                'package_ids' => [$fixture['groomPackage']->getKey()],
                'start_at' => $tomorrowAtTen,
            ])
            ->assertCreated();

        self::assertSame($appointmentId, (int) $book2->json('appointment_id'));
        self::assertSame(1, Appointment::query()->count());

        // List & cancel own appointment
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/agent/v1/appointments')
            ->assertOk()
            ->assertJsonCount(1, 'appointments');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/api/agent/v1/appointments/'.$appointmentId)
            ->assertOk()
            ->assertJsonPath('status', 'cancelled');

        // Customer disables AI booking from Wallet Hub -> token immediately fails
        $walletToken = $customer2->ensureWalletToken();
        $this->post('/wallet/'.$walletToken.'/ai-agent/toggle', ['enabled' => 0])->assertRedirect();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/agent/v1/appointments')
            ->assertUnauthorized();
    }

    public function test_method_2_phone_only_whatsapp_otp_and_one_tap_confirmation(): void
    {
        $this->bootIsolatedTenant('esalone-ai-otp');
        $fixture = $this->seedSalonFixture();

        $tomorrowSlot = now('Asia/Riyadh')->addDay()->setTime(14, 0)->format('Y-m-d H:i');

        // Request OTP with pending booking (no PIN shared!)
        $this->postJson('/api/agent/v1/auth/otp/request', [
            'phone' => '0554433221',
            'branch_id' => $fixture['branch']->getKey(),
            'service_ids' => [$fixture['haircut']->getKey()],
            'start_at' => $tomorrowSlot,
        ])->assertOk()->assertJsonPath('status', 'otp_sent');

        // Simulate known OTP code & confirm token on the stored OTP row
        $otp = CustomerAgentOtp::query()->firstOrFail();
        $otp->forceFill([
            'code_hash' => hash('sha256', '654321'),
            'confirm_token_hash' => hash('sha256', str_repeat('a', 64)),
        ])->save();

        // Wrong code fails & increments attempts
        $this->postJson('/api/agent/v1/auth/otp/verify', [
            'phone' => '0554433221',
            'code' => '000000',
        ])->assertUnprocessable();
        self::assertSame(1, $otp->fresh()->attempts);

        // Right code verifies & finalizes pending appointment immediately
        $verifyResponse = $this->postJson('/api/agent/v1/auth/otp/verify', [
            'phone' => '0554433221',
            'code' => '654321',
        ])->assertOk();

        self::assertStringStartsWith('esln_otp_', (string) $verifyResponse->json('access_token'));
        self::assertNotNull($verifyResponse->json('appointment.appointment_id'));
        self::assertSame(1, Appointment::query()->count());

        // Test one-tap confirmation link
        $tomorrowSlot2 = now('Asia/Riyadh')->addDays(2)->setTime(16, 0)->format('Y-m-d H:i');
        app(AgentBookingAuthService::class)->requestOtp('0554433221', [
            'branch_id' => $fixture['branch']->getKey(),
            'service_ids' => [$fixture['haircut']->getKey()],
            'start_at' => $tomorrowSlot2,
        ]);
        $otp2 = CustomerAgentOtp::query()->orderByDesc('id')->firstOrFail();
        $tapToken = bin2hex(random_bytes(32));
        $otp2->forceFill(['confirm_token_hash' => hash('sha256', $tapToken)])->save();

        $this->get('/agent/confirm/'.$tapToken)
            ->assertOk()
            ->assertSee('تم تأكيد حجزك بنجاح');

        self::assertSame(2, Appointment::query()->count());

        // Reusing one-tap link is rejected
        $this->get('/agent/confirm/'.$tapToken)->assertUnprocessable();
    }

    public function test_method_3_oauth_pkce_dynamic_registration_refresh_and_revoke(): void
    {
        $this->bootIsolatedTenant('esalone-ai-oauth');
        $fixture = $this->seedSalonFixture();

        // 1. Dynamic client registration
        $reg = $this->postJson('/oauth/register', [
            'client_name' => 'Claude Desktop',
            'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
        ])->assertCreated();

        $clientId = (string) $reg->json('client_id');

        // 2. PKCE challenge
        $verifier = 'verifier_abcdefghijklmnopqrstuvwxyz_123456';
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        // 3. Customer approves on salon OAuth consent page using Phone + PIN (never given to AI!)
        $approve = $this->post('/oauth/authorize', [
            'client_id' => $clientId,
            'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'state' => 'xyz-state',
            'phone' => '0554433221',
            'pin' => '2580',
        ])->assertRedirect();

        $location = (string) $approve->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        self::assertSame('xyz-state', $query['state']);
        $authCode = (string) $query['code'];

        // 4. Wrong PKCE verifier fails
        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'code' => $authCode,
            'client_id' => $clientId,
            'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
            'code_verifier' => 'wrong_verifier_value_0000000000',
        ])->assertStatus(400);

        // 5. Correct PKCE verifier succeeds
        $tokenResp = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'code' => $authCode,
            'client_id' => $clientId,
            'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
            'code_verifier' => $verifier,
        ])->assertOk();

        $accessToken = (string) $tokenResp->json('access_token');
        $refreshToken = (string) $tokenResp->json('refresh_token');
        self::assertStringStartsWith('esln_oa_', $accessToken);
        self::assertStringStartsWith('esln_rf_', $refreshToken);

        // 6. Access token reads loyalty and refreshes cleanly
        $this->withHeader('Authorization', 'Bearer '.$accessToken)
            ->getJson('/api/agent/v1/loyalty')
            ->assertOk()
            ->assertJsonPath('name', 'تركي السبيعي');

        $refreshed = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $clientId,
        ])->assertOk();

        $newAccessToken = (string) $refreshed->json('access_token');
        self::assertNotSame($accessToken, $newAccessToken);

        // Old rotated token no longer works, new token works
        $this->withHeader('Authorization', 'Bearer '.$accessToken)
            ->getJson('/api/agent/v1/appointments')
            ->assertUnauthorized();

        $this->withHeader('Authorization', 'Bearer '.$newAccessToken)
            ->getJson('/api/agent/v1/appointments')
            ->assertOk();
    }

    public function test_mcp_server_tools_execute_end_to_end(): void
    {
        $this->bootIsolatedTenant('esalone-ai-mcp');
        $fixture = $this->seedSalonFixture();

        SalonBookingMcpServer::tool(GetSalonInfoTool::class, [])
            ->assertOk()
            ->assertSee('صالون النخبة');

        SalonBookingMcpServer::tool(ListServicesAndPackagesTool::class, [
            'branch_id' => $fixture['branch']->getKey(),
        ])->assertOk()->assertSee('باكدج العريس');

        $tomorrow = now('Asia/Riyadh')->addDay()->toDateString();
        SalonBookingMcpServer::tool(CheckAvailabilityTool::class, [
            'branch_id' => $fixture['branch']->getKey(),
            'date' => $tomorrow,
            'package_ids' => [$fixture['groomPackage']->getKey()],
        ])->assertOk()->assertSee('فيصل الحلاق');

        $accessToken = '';
        SalonBookingMcpServer::tool(AuthenticateWithPinTool::class, [
            'phone' => '0554433221',
            'pin' => '2580',
            'client_name' => 'Gemini Agent',
        ])->assertOk()->assertStructuredContent(function ($json) use (&$accessToken): void {
            $data = $json->toArray();
            $accessToken = (string) $data['access_token'];
            $json->where('customer.name', 'تركي السبيعي')->etc();
        });

        self::assertNotSame('', $accessToken);

        $appointmentId = 0;
        SalonBookingMcpServer::tool(BookAppointmentTool::class, [
            'access_token' => $accessToken,
            'branch_id' => $fixture['branch']->getKey(),
            'package_ids' => [$fixture['groomPackage']->getKey()],
            'start_at' => $tomorrow.' 11:00',
            'idempotency_key' => 'mcp-idem-1',
        ])->assertOk()->assertStructuredContent(function ($json) use (&$appointmentId): void {
            $data = $json->toArray();
            $appointmentId = (int) $data['appointment_id'];
            self::assertSame(120, (int) $data['total_price']);
            $json->etc();
        });

        SalonBookingMcpServer::tool(ListMyAppointmentsTool::class, [
            'access_token' => $accessToken,
        ])->assertOk()->assertSee('باكدج العريس');

        SalonBookingMcpServer::tool(CancelAppointmentTool::class, [
            'access_token' => $accessToken,
            'appointment_id' => $appointmentId,
        ])->assertOk()->assertSee('cancelled');
    }

    public function test_wallet_hub_renders_one_tap_ai_connect_links_without_exposing_pin(): void
    {
        $this->bootIsolatedTenant('esalone-ai-hub-links');
        $fixture = $this->seedSalonFixture();
        $token = $fixture['customer']->ensureWalletToken();

        $response = $this->get('/wallet/'.$token)
            ->assertOk()
            ->assertSee('ربط مباشر مع Claude')
            ->assertSee('احجز عبر ChatGPT')
            ->assertSee('افتح Google Gemini')
            ->assertSee('/wallet/'.$token.'/ai-agent/connect/claude')
            ->assertSee('/wallet/'.$token.'/ai-agent/connect/chatgpt')
            ->assertSee('/wallet/'.$token.'/ai-agent/connect/gemini')
            ->assertSee('cursor://anysphere.cursor-deeplink/mcp/install')
            ->assertSee('vscode:mcp/install?')
            ->assertDontSee('2580');

        $response->assertSee('/llms.txt');
    }

    public function test_wallet_one_tap_connect_to_claude_authenticates_session_for_oauth_and_supports_deny(): void
    {
        $this->bootIsolatedTenant('esalone-ai-claude-connect');
        $fixture = $this->seedSalonFixture();
        $customer = $fixture['customer'];
        $customer->forceFill(['allow_ai_agent_booking' => false])->save();
        $token = $customer->ensureWalletToken();

        $connectResp = $this->get('/wallet/'.$token.'/ai-agent/connect/claude');
        $connectResp->assertRedirect();

        $location = (string) $connectResp->headers->get('Location');
        self::assertStringStartsWith('https://claude.ai/customize/connectors?', $location);
        self::assertStringContainsString('connectorUrl='.rawurlencode(url('/mcp/booking')), $location);
        self::assertStringNotContainsString('2580', $location);

        self::assertTrue((bool) $customer->fresh()?->allow_ai_agent_booking);
        $this->assertAuthenticatedAs($customer, 'customer');

        $registerResp = $this->postJson('/oauth/register', [
            'client_name' => 'Claude',
            'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
        ])->assertCreated();

        $clientId = (string) $registerResp->json('client_id');
        $verifier = 'claude-pkce-verifier-0123456789abcdef';
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $this->get('/oauth/authorize?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
            'response_type' => 'code',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'state' => 'xyz-99',
        ]))
            ->assertOk()
            ->assertSee('تم التحقق تلقائياً من محفظتك')
            ->assertDontSee('name="pin"', false);

        $denyResp = $this->withoutMiddleware(PreventRequestForgery::class)
            ->post('/oauth/authorize', [
                'client_id' => $clientId,
                'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
                'state' => 'xyz-99',
                'decision' => 'deny',
            ]);

        $denyResp->assertRedirect('https://claude.ai/api/mcp/auth_callback?error=access_denied&state=xyz-99');
    }

    public function test_wallet_one_tap_connect_to_chatgpt_supports_default_prompt_and_custom_gpt_url(): void
    {
        $this->bootIsolatedTenant('esalone-ai-chatgpt-connect');
        $fixture = $this->seedSalonFixture();
        $token = $fixture['customer']->ensureWalletToken();

        $defaultResp = $this->get('/wallet/'.$token.'/ai-agent/connect/chatgpt');
        $defaultResp->assertRedirect();

        $defaultLocation = (string) $defaultResp->headers->get('Location');
        self::assertStringStartsWith('https://chatgpt.com/?prompt=', $defaultLocation);
        self::assertStringContainsString(rawurlencode(url('/llms.txt')), $defaultLocation);
        self::assertStringNotContainsString('2580', $defaultLocation);

        SystemConfig::updateOrCreate(
            ['key' => 'sys_ai_agent_chatgpt_url'],
            ['value' => 'https://chatgpt.com/g/g-salon-official-123']
        );

        $customResp = $this->get('/wallet/'.$token.'/ai-agent/connect/chatgpt');
        $customResp->assertRedirect('https://chatgpt.com/g/g-salon-official-123');
    }

    public function test_public_ai_booking_connect_page_renders_and_respects_feature_toggle(): void
    {
        $this->bootIsolatedTenant('esalone-ai-public-page');
        $this->seedSalonFixture();

        $this->get('/ai-booking')
            ->assertOk()
            ->assertSee('Claude')
            ->assertSee('ChatGPT')
            ->assertSee('Google Gemini')
            ->assertSee('cursor://anysphere.cursor-deeplink/mcp/install')
            ->assertDontSee('2580');

        SystemConfig::updateOrCreate(
            ['key' => 'sys_ai_agent_booking_enabled'],
            ['value' => '0']
        );

        $this->get('/ai-booking')->assertNotFound();
    }
}
