<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Tenant\CheckoutAppointmentAction;
use App\Actions\Tenant\CreateDirectSaleAction;
use App\Actions\Tenant\CreatePublicAppointmentRequestAction;
use App\Actions\Tenant\SaveSalonServiceAction;
use App\Http\Controllers\Tenant\LandingPageController;
use App\Models\Tenant;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\CashBox;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Offer;
use App\Models\Tenant\SalonService;
use App\Models\Tenant\Shift;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\SystemConfig;
use App\Models\Tenant\User;
use App\Scopes\BranchScope;
use App\Services\Tenant\OfferResults;
use App\Support\Tenant\TenantClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

final class SalonPromotionsTest extends TestCase
{
    private ?string $previousConnection = null;

    private Branch $branch;

    private User $user;

    private StaffMember $staffMember;

    private SalonService $haircut;

    private SalonService $blowdry;

    private SalonService $manicure;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootIsolatedTenant('esalone-promo-test');

        $this->branch = Branch::query()->firstOrCreate(
            ['code' => 'MAIN'],
            ['name' => 'الفرع الرئيسي', 'is_active' => true],
        );

        $this->user = User::query()->create([
            'name' => 'مديرة الصالون',
            'email' => 'promo-owner@example.test',
            'password' => 'password',
            'is_admin' => true,
        ]);
        $this->user->branches()->attach($this->branch);
        $this->actingAs($this->user);
        session(['active_branch_id' => $this->branch->getKey()]);

        $this->staffMember = StaffMember::query()->create([
            'branch_id' => $this->branch->getKey(),
            'name' => 'سلمى',
            'job_title' => 'خبيرة تجميل',
            'commission_rate' => 20,
            'is_active' => true,
        ]);

        CashBox::query()->create([
            'branch_id' => $this->branch->getKey(),
            'name' => 'الخزنة الرئيسية',
            'current_balance' => 0,
            'is_active' => true,
        ]);

        Shift::query()->create([
            'branch_id' => $this->branch->getKey(),
            'user_id' => $this->user->getKey(),
            'shift_no' => 1,
            'status' => 'open',
            'opening_cash' => 0,
            'opened_at' => now()->subHour(),
            'is_active' => true,
        ]);

        SystemConfig::set('sys_system_time_zone', 'UTC');
        SystemConfig::set('sys_shop_name', 'صالون روز');

        $saveService = app(SaveSalonServiceAction::class);
        $this->haircut = $saveService->execute([
            'branch_id' => $this->branch->getKey(),
            'name' => 'قص وتصفيف',
            'duration_minutes' => 45,
            'price' => 300,
            'is_active' => true,
        ]);
        $this->blowdry = $saveService->execute([
            'branch_id' => $this->branch->getKey(),
            'name' => 'سشوار وكيرلي',
            'duration_minutes' => 45,
            'price' => 200,
            'is_active' => true,
        ]);
        $this->manicure = $saveService->execute([
            'branch_id' => $this->branch->getKey(),
            'name' => 'مانيكير',
            'duration_minutes' => 30,
            'price' => 100,
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->previousConnection !== null) {
            DB::setDefaultConnection($this->previousConnection);
            $this->previousConnection = null;
        }
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        BranchScope::resetCache();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        parent::tearDown();
    }

    private function bootIsolatedTenant(string $tenantId): void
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

        $this->app->bind(TenantClock::class, fn () => new TenantClock('UTC'));
    }

    public function test_bundle_package_discount_applies_at_booking_and_checkout_and_records_offer_results(): void
    {
        $bundle = Offer::query()->create([
            'branch_id' => $this->branch->getKey(),
            'name' => 'باكدج العناية الكاملة',
            'offer_type' => 'bundle_price',
            'discount_type' => 'fixed_price',
            'price' => 450, // Original sum: 300 + 200 + 100 = 600 -> saves 150
            'salon_service_ids' => [$this->haircut->id, $this->blowdry->id, $this->manicure->id],
            'priority' => 10,
            'is_active' => true,
        ]);

        $customer = Customer::query()->create([
            'name' => 'نور',
            'phone' => '01099887766',
            'is_active' => true,
            'wallet_token' => bin2hex(random_bytes(32)),
        ]);

        $booking = app(CreatePublicAppointmentRequestAction::class)->execute([
            'branch_id' => $this->branch->getKey(),
            'staff_member_id' => $this->staffMember->getKey(),
            'service_ids' => [$this->haircut->id, $this->blowdry->id, $this->manicure->id],
            'start_at' => CarbonImmutable::now('UTC')->addDay()->setTime(14, 0)->format('Y-m-d H:i:s'),
            'contact_name' => $customer->name,
            'contact_phone' => $customer->phone,
        ], (int) $customer->id);

        /** @var Appointment $appointment */
        $appointment = $booking['appointment'];
        self::assertSame(450.0, (float) $appointment->total_price);

        $appointment->forceFill(['status' => 'completed'])->save();
        $invoice = app(CheckoutAppointmentAction::class)->execute($appointment);

        self::assertSame(600.0, (float) $invoice->subtotal);
        self::assertSame(150.0, (float) $invoice->discount_amount);
        self::assertSame(450.0, (float) $invoice->final_amount);

        $results = app(OfferResults::class)->forOffer($bundle);
        self::assertSame(1, $results['invoice_count']);
        self::assertSame(150.0, $results['discount_total']);
    }

    public function test_combo_offer_discounts_target_or_cheapest_service_when_minimum_services_booked(): void
    {
        $comboExplicit = Offer::query()->create([
            'branch_id' => $this->branch->getKey(),
            'name' => 'خصم 50% على المانيكير مع خدمة أخرى',
            'offer_type' => 'service_combo',
            'discount_type' => 'percentage',
            'price' => 50,
            'salon_service_ids' => [$this->haircut->id],
            'min_services_count' => 2,
            'reward_salon_service_id' => $this->manicure->id,
            'priority' => 20,
            'is_active' => true,
        ]);

        // Selecting haircut + manicure triggers explicit reward service (50% off 100 = 50)
        $appointment = Appointment::query()->create([
            'branch_id' => $this->branch->getKey(),
            'staff_member_id' => $this->staffMember->getKey(),
            'contact_name' => 'مريم',
            'contact_phone' => '01122334455',
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addHour(),
            'duration_minutes' => 75,
            'total_price' => 350,
            'status' => 'completed',
        ]);
        $appointment->items()->create([
            'salon_service_id' => $this->haircut->id,
            'service_name' => $this->haircut->name,
            'duration_minutes' => 45,
            'unit_price' => 300,
        ]);
        $appointment->items()->create([
            'salon_service_id' => $this->manicure->id,
            'service_name' => $this->manicure->name,
            'duration_minutes' => 30,
            'unit_price' => 100,
        ]);

        $invoice = app(CheckoutAppointmentAction::class)->execute($appointment);
        self::assertSame(400.0, (float) $invoice->subtotal);
        self::assertSame(50.0, (float) $invoice->discount_amount);
        self::assertSame(350.0, (float) $invoice->final_amount);

        // Now test combo without explicit reward service -> discounts cheapest selected (blowdry = 200 @ 50% = 100)
        $comboExplicit->delete();
        Offer::query()->create([
            'branch_id' => $this->branch->getKey(),
            'name' => 'احجزي خدمتين وخصم 50% على الأقل سعراً',
            'offer_type' => 'service_combo',
            'discount_type' => 'percentage',
            'price' => 50,
            'salon_service_ids' => [],
            'min_services_count' => 2,
            'reward_salon_service_id' => null,
            'priority' => 10,
            'is_active' => true,
        ]);

        $appointment2 = Appointment::query()->create([
            'branch_id' => $this->branch->getKey(),
            'staff_member_id' => $this->staffMember->getKey(),
            'contact_name' => 'ياسمين',
            'contact_phone' => '01044556677',
            'start_at' => now()->addDays(2),
            'end_at' => now()->addDays(2)->addHour(),
            'duration_minutes' => 90,
            'total_price' => 400,
            'status' => 'completed',
        ]);
        $appointment2->items()->create([
            'salon_service_id' => $this->haircut->id,
            'service_name' => $this->haircut->name,
            'duration_minutes' => 45,
            'unit_price' => 300,
        ]);
        $appointment2->items()->create([
            'salon_service_id' => $this->blowdry->id,
            'service_name' => $this->blowdry->name,
            'duration_minutes' => 45,
            'unit_price' => 200,
        ]);

        $invoice2 = app(CheckoutAppointmentAction::class)->execute($appointment2);
        self::assertSame(500.0, (float) $invoice2->subtotal);
        self::assertSame(100.0, (float) $invoice2->discount_amount);
        self::assertSame(400.0, (float) $invoice2->final_amount);
    }

    public function test_invoice_rounding_and_landing_offers_and_booking_preselection(): void
    {
        $this->withoutMiddleware([
            InitializeTenancyByDomain::class,
            PreventAccessFromCentralDomains::class,
            PreventRequestForgery::class,
        ]);

        $bundle = Offer::query()->create([
            'branch_id' => $this->branch->getKey(),
            'name' => 'باكدج التجهيز',
            'offer_type' => 'bundle_price',
            'discount_type' => 'fixed_price',
            'price' => 420,
            'salon_service_ids' => [$this->haircut->id, $this->blowdry->id],
            'priority' => 10,
            'is_active' => true,
        ]);

        $landingHtml = app(LandingPageController::class)->index(Request::create('/', 'GET'))->render();
        self::assertStringContainsString('id="offers"', $landingHtml);
        self::assertStringContainsString('باكدج التجهيز', $landingHtml);
        self::assertStringContainsString('وفّري 80 ج.م', $landingHtml);

        $this->get('/bookings/create?branch_id='.$this->branch->getKey().'&offer_id='.$bundle->id)
            ->assertOk()
            ->assertSee('باكدج التجهيز')
            ->assertSee('الباكدجات والعروض المتاحة');

        // Test invoice rounding (e.g. 98 -> 100 with step 5)
        SystemConfig::set('round_invoice_active', '1');
        SystemConfig::set('round_invoice_step', '5');

        $catalog = $this->manicure->catalogItem()->firstOrFail();
        $result = app(CreateDirectSaleAction::class)->execute(
            items: [[
                'catalog_item_id' => (int) $catalog->id,
                'quantity' => 1,
                'unit_price' => 98,
                'total_amount' => 98,
            ]],
            actor: $this->user,
        );

        self::assertSame(100.0, (float) $result['invoice']->final_amount);
    }
}
