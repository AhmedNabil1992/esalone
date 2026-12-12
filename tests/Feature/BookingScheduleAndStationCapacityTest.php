<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Tenant\CreatePublicAppointmentRequestAction;
use App\Actions\Tenant\SaveAppointmentAction;
use App\Actions\Tenant\SaveSalonPackageAction;
use App\Actions\Tenant\SaveSalonServiceAction;
use App\Filament\Resources\Tenant\Branches\Schemas\BranchForm;
use App\Filament\Resources\Tenant\SalonStations\Schemas\SalonStationForm;
use App\Filament\Resources\Tenant\StaffMembers\Schemas\StaffMemberForm;
use App\Filament\Resources\Tenant\StaffMembers\Schemas\StaffMemberInfolist;
use App\Models\Tenant;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SalonStation;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\SystemConfig;
use App\Models\Tenant\User;
use App\Services\Tenant\AgentBooking\AgentBookingService;
use App\Support\Tenant\WeeklySchedule;
use App\Tenancy\TenantBackgroundsProvider;
use Carbon\CarbonImmutable;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema as FilamentSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

final class BookingScheduleAndStationCapacityTest extends TestCase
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
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        parent::tearDown();
    }

    private function bootIsolatedTenant(string $tenantId = 'esalone-schedule-cap'): void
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
            'domain' => 'schedule.example.test',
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

        SystemConfig::set('sys_system_time_zone', 'Asia/Riyadh');
        SystemConfig::set('sys_locale_currency', 'SAR');
        SystemConfig::set('sys_shop_name', 'صالون التوقيت');
    }

    private function actingAsOwner(Branch $branch): User
    {
        $role = Role::query()->firstOrCreate(['name' => 'owner', 'guard_name' => 'web']);
        $user = User::query()->create([
            'name' => 'مالك الصالون',
            'email' => 'owner-'.uniqid().'@esalone.test',
            'password' => 'secret',
        ]);
        $user->assignRole($role);
        $user->branches()->attach($branch);
        $this->actingAs($user);

        return $user;
    }

    public function test_branch_working_hours_are_enforced_across_public_admin_and_ai_booking(): void
    {
        $this->bootIsolatedTenant('esalone-branch-hours');

        $tomorrow = CarbonImmutable::now('Asia/Riyadh')->addDay();
        $branch = Branch::query()->create([
            'name' => 'فرع الساعات الرسمية',
            'code' => 'BR-HRS',
            'is_active' => true,
            'weekly_schedule' => [
                [
                    'day_of_week' => $tomorrow->dayOfWeek,
                    'opens_at' => '10:00',
                    'closes_at' => '18:00',
                ],
            ],
        ]);
        $this->actingAsOwner($branch);

        $staff = StaffMember::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'سالم الحلاق',
            'is_active' => true,
            'weekly_schedule' => [
                [
                    'day_of_week' => $tomorrow->dayOfWeek,
                    'opens_at' => '08:00',
                    'closes_at' => '22:00',
                ],
            ],
        ]);

        $station = SalonStation::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'كرسي 1',
            'code' => 'CH-01',
            'station_type' => 'barber_chair',
            'gender_scope' => 'men',
            'status' => 'available',
            'is_active' => true,
        ]);

        $service = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'حلاقة شعر',
            'category' => 'حلاقة',
            'required_station_type' => 'barber_chair',
            'duration_minutes' => 45,
            'price' => 50,
            'is_active' => true,
        ]);

        $customer = Customer::query()->create([
            'name' => 'يوسف العميل',
            'phone' => '0559988776',
            'password' => '1234',
            'is_active' => true,
            'allow_ai_agent_booking' => true,
        ]);

        $publicAction = app(CreatePublicAppointmentRequestAction::class);

        try {
            $publicAction->execute([
                'branch_id' => $branch->getKey(),
                'staff_member_id' => $staff->getKey(),
                'service_ids' => [$service->getKey()],
                'start_at' => $tomorrow->toDateString().' 08:30',
                'contact_name' => $customer->name,
                'contact_phone' => $customer->phone,
            ], (int) $customer->getKey());
            self::fail('Expected public booking before branch opening to fail.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('start_at', $e->errors());
        }

        try {
            app(SaveAppointmentAction::class)->execute([
                'branch_id' => $branch->getKey(),
                'staff_member_id' => $staff->getKey(),
                'salon_station_id' => $station->getKey(),
                'customer_id' => $customer->getKey(),
                'service_ids' => [$service->getKey()],
                'start_at' => $tomorrow->setTime(19, 0)->toIso8601String(),
                'status' => 'confirmed',
            ]);
            self::fail('Expected admin booking after branch closing to fail.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('start_at', $e->errors());
        }

        $agentService = app(AgentBookingService::class);
        $availability = $agentService->checkAvailability(
            (int) $branch->getKey(),
            $tomorrow->toDateString(),
            [(int) $service->getKey()],
        );
        $slotStarts = array_column($availability['slots'], 'start_at');
        self::assertNotEmpty($slotStarts);
        foreach ($slotStarts as $slotStart) {
            $hhmm = substr((string) $slotStart, 11, 5);
            self::assertGreaterThanOrEqual('10:00', $hhmm);
            self::assertLessThanOrEqual('17:15', $hhmm);
        }

        try {
            $agentService->bookAppointment($customer, [
                'branch_id' => $branch->getKey(),
                'staff_member_id' => $staff->getKey(),
                'service_ids' => [$service->getKey()],
                'start_at' => $tomorrow->toDateString().' 08:30',
            ]);
            self::fail('Expected AI agent booking outside branch hours to fail.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('start_at', $e->errors());
        }

        $booked = $publicAction->execute([
            'branch_id' => $branch->getKey(),
            'staff_member_id' => $staff->getKey(),
            'service_ids' => [$service->getKey()],
            'start_at' => $tomorrow->toDateString().' 14:00',
            'contact_name' => $customer->name,
            'contact_phone' => $customer->phone,
        ], (int) $customer->getKey());

        self::assertSame((int) $station->getKey(), (int) $booked['appointment']->salon_station_id);
    }

    public function test_station_capacity_and_station_weekly_schedule_are_enforced_across_all_channels(): void
    {
        $this->bootIsolatedTenant('esalone-station-cap');

        $tomorrow = CarbonImmutable::now('Asia/Riyadh')->addDay();
        $branch = Branch::query()->create([
            'name' => 'فرع السبا',
            'code' => 'BR-SPA',
            'is_active' => true,
            'weekly_schedule' => [
                [
                    'day_of_week' => $tomorrow->dayOfWeek,
                    'opens_at' => '09:00',
                    'closes_at' => '21:00',
                ],
            ],
        ]);
        $this->actingAsOwner($branch);

        $staffOne = StaffMember::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'أخصائي 1',
            'is_active' => true,
            'weekly_schedule' => [
                ['day_of_week' => $tomorrow->dayOfWeek, 'opens_at' => '09:00', 'closes_at' => '21:00'],
            ],
        ]);
        $staffTwo = StaffMember::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'أخصائي 2',
            'is_active' => true,
            'weekly_schedule' => [
                ['day_of_week' => $tomorrow->dayOfWeek, 'opens_at' => '09:00', 'closes_at' => '21:00'],
            ],
        ]);

        // Only ONE massage room, open only 13:00 - 20:00
        $massageRoom = SalonStation::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'غرفة مساج VIP',
            'code' => 'MSG-1',
            'station_type' => 'massage_room',
            'gender_scope' => 'unisex',
            'status' => 'available',
            'is_active' => true,
            'weekly_schedule' => [
                [
                    'day_of_week' => $tomorrow->dayOfWeek,
                    'opens_at' => '13:00',
                    'closes_at' => '20:00',
                ],
            ],
        ]);

        $massageService = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'مساج علاجي 60 دقيقة',
            'category' => 'مساج',
            'required_station_type' => 'massage_room',
            'duration_minutes' => 60,
            'price' => 200,
            'is_active' => true,
        ]);

        $customerA = Customer::query()->create([
            'name' => 'عميل أول',
            'phone' => '0551000001',
            'password' => '1111',
            'is_active' => true,
            'allow_ai_agent_booking' => true,
        ]);
        $customerB = Customer::query()->create([
            'name' => 'عميل ثاني',
            'phone' => '0551000002',
            'password' => '2222',
            'is_active' => true,
            'allow_ai_agent_booking' => true,
        ]);

        $publicAction = app(CreatePublicAppointmentRequestAction::class);
        $agentService = app(AgentBookingService::class);

        // 1. Booking at 10:00 fails because massageRoom schedule starts at 13:00
        try {
            $publicAction->execute([
                'branch_id' => $branch->getKey(),
                'staff_member_id' => $staffOne->getKey(),
                'service_ids' => [$massageService->getKey()],
                'start_at' => $tomorrow->toDateString().' 10:00',
                'contact_name' => $customerA->name,
                'contact_phone' => $customerA->phone,
            ], (int) $customerA->getKey());
            self::fail('Expected booking before station operating schedule to fail.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('start_at', $e->errors());
        }

        // 2. AI availability hides 10:00-12:30 and shows 14:00 with available_stations_count = 1
        $beforeSlots = $agentService->checkAvailability(
            (int) $branch->getKey(),
            $tomorrow->toDateString(),
            [(int) $massageService->getKey()],
        )['slots'];
        $beforeStarts = array_column($beforeSlots, 'start_at');
        self::assertNotContains($tomorrow->toDateString().' 10:00', $beforeStarts);
        self::assertNotContains($tomorrow->toDateString().' 12:30', $beforeStarts);
        self::assertContains($tomorrow->toDateString().' 14:00', $beforeStarts);

        // 3. First booking at 14:00 with staffOne locks the sole massageRoom
        $first = $publicAction->execute([
            'branch_id' => $branch->getKey(),
            'staff_member_id' => $staffOne->getKey(),
            'service_ids' => [$massageService->getKey()],
            'start_at' => $tomorrow->toDateString().' 14:00',
            'contact_name' => $customerA->name,
            'contact_phone' => $customerA->phone,
        ], (int) $customerA->getKey());
        self::assertSame((int) $massageRoom->getKey(), (int) $first['appointment']->salon_station_id);

        // 4. AI availability must now exclude 14:00 even though staffTwo is free
        $afterSlots = $agentService->checkAvailability(
            (int) $branch->getKey(),
            $tomorrow->toDateString(),
            [(int) $massageService->getKey()],
        )['slots'];
        $afterStarts = array_column($afterSlots, 'start_at');
        self::assertNotContains($tomorrow->toDateString().' 14:00', $afterStarts);
        self::assertNotContains($tomorrow->toDateString().' 14:30', $afterStarts);
        self::assertContains($tomorrow->toDateString().' 16:00', $afterStarts);

        // 5. Second overlapping booking at 14:00 on FREE staffTwo must be rejected across ALL 3 channels
        try {
            $publicAction->execute([
                'branch_id' => $branch->getKey(),
                'staff_member_id' => $staffTwo->getKey(),
                'service_ids' => [$massageService->getKey()],
                'start_at' => $tomorrow->toDateString().' 14:00',
                'contact_name' => $customerB->name,
                'contact_phone' => $customerB->phone,
            ], (int) $customerB->getKey());
            self::fail('Expected second public booking on exhausted station capacity to fail.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('start_at', $e->errors());
        }

        try {
            app(SaveAppointmentAction::class)->execute([
                'branch_id' => $branch->getKey(),
                'staff_member_id' => $staffTwo->getKey(),
                'customer_id' => $customerB->getKey(),
                'service_ids' => [$massageService->getKey()],
                'start_at' => $tomorrow->setTime(14, 0)->toIso8601String(),
                'status' => 'confirmed',
            ]);
            self::fail('Expected staff/admin booking on exhausted station capacity to fail.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('salon_station_id', $e->errors());
        }

        try {
            $agentService->bookAppointment($customerB, [
                'branch_id' => $branch->getKey(),
                'staff_member_id' => $staffTwo->getKey(),
                'service_ids' => [$massageService->getKey()],
                'start_at' => $tomorrow->toDateString().' 14:00',
            ]);
            self::fail('Expected AI agent booking on exhausted station capacity to fail.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('start_at', $e->errors());
        }

        // 6. Booking at 16:00 succeeds on massageRoom
        $later = $agentService->bookAppointment($customerB, [
            'branch_id' => $branch->getKey(),
            'staff_member_id' => $staffTwo->getKey(),
            'service_ids' => [$massageService->getKey()],
            'start_at' => $tomorrow->toDateString().' 16:00',
        ]);
        self::assertSame((int) $massageRoom->getKey(), (int) $later['salon_station_id']);
    }

    public function test_customer_cannot_be_double_booked_for_overlapping_times_across_any_channel(): void
    {
        $this->bootIsolatedTenant('esalone-customer-overlap');

        $tomorrow = CarbonImmutable::now('Asia/Riyadh')->addDay();
        $branch = Branch::query()->create(['name' => 'الفرع الرئيسي', 'code' => 'BR-MAIN', 'is_active' => true]);
        $this->actingAsOwner($branch);

        $staffOne = StaffMember::query()->create(['branch_id' => $branch->getKey(), 'name' => 'حلاق 1', 'is_active' => true]);
        $staffTwo = StaffMember::query()->create(['branch_id' => $branch->getKey(), 'name' => 'حلاق 2', 'is_active' => true]);

        SalonStation::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'كرسي 1',
            'code' => 'C-1',
            'station_type' => 'barber_chair',
            'status' => 'available',
            'is_active' => true,
        ]);
        $chairTwo = SalonStation::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'كرسي 2',
            'code' => 'C-2',
            'station_type' => 'barber_chair',
            'status' => 'available',
            'is_active' => true,
        ]);

        $service = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'قص شعر',
            'category' => 'حلاقة',
            'required_station_type' => 'barber_chair',
            'duration_minutes' => 45,
            'price' => 60,
            'is_active' => true,
        ]);

        $customer = Customer::query()->create([
            'name' => 'طارق',
            'phone' => '0557778899',
            'password' => '3456',
            'is_active' => true,
            'allow_ai_agent_booking' => true,
        ]);

        $publicAction = app(CreatePublicAppointmentRequestAction::class);
        $publicAction->execute([
            'branch_id' => $branch->getKey(),
            'staff_member_id' => $staffOne->getKey(),
            'service_ids' => [$service->getKey()],
            'start_at' => $tomorrow->toDateString().' 15:00',
            'contact_name' => $customer->name,
            'contact_phone' => $customer->phone,
        ], (int) $customer->getKey());

        // Same customer trying to book on staffTwo + chairTwo at overlapping 15:15 must fail everywhere
        try {
            $publicAction->execute([
                'branch_id' => $branch->getKey(),
                'staff_member_id' => $staffTwo->getKey(),
                'service_ids' => [$service->getKey()],
                'start_at' => $tomorrow->toDateString().' 15:15',
                'contact_name' => $customer->name,
                'contact_phone' => $customer->phone,
            ]);
            self::fail('Expected public customer overlap booking to fail.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('start_at', $e->errors());
        }

        try {
            app(SaveAppointmentAction::class)->execute([
                'branch_id' => $branch->getKey(),
                'staff_member_id' => $staffTwo->getKey(),
                'salon_station_id' => $chairTwo->getKey(),
                'customer_id' => $customer->getKey(),
                'service_ids' => [$service->getKey()],
                'start_at' => $tomorrow->setTime(15, 15)->toIso8601String(),
                'status' => 'confirmed',
            ]);
            self::fail('Expected admin customer overlap booking to fail.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('start_at', $e->errors());
        }

        try {
            app(AgentBookingService::class)->bookAppointment($customer, [
                'branch_id' => $branch->getKey(),
                'staff_member_id' => $staffTwo->getKey(),
                'service_ids' => [$service->getKey()],
                'start_at' => $tomorrow->toDateString().' 15:15',
            ]);
            self::fail('Expected AI agent customer overlap booking to fail.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('start_at', $e->errors());
        }
    }

    public function test_tenant_backgrounds_provider_returns_single_default_luxury_background(): void
    {
        self::assertFileExists(public_path('images/backgrounds/default.png'));
        self::assertGreaterThan(1024, filesize(public_path('images/backgrounds/default.png')));

        $image = TenantBackgroundsProvider::make()->getImage();

        self::assertStringStartsWith('url("', $image->image);
        self::assertStringEndsWith('")', $image->image);
        self::assertStringContainsString('images/backgrounds/default.png', $image->image);
    }

    public function test_public_and_wallet_bookings_support_package_pricing_auto_staff_station_and_dynamic_currency(): void
    {
        $this->bootIsolatedTenant('esalone-public-pkg-flow');

        $tomorrow = CarbonImmutable::now('Asia/Riyadh')->addDay();
        $branch = Branch::query()->create([
            'name' => 'فرع العليا',
            'code' => 'BR-OL',
            'is_active' => true,
        ]);
        $this->actingAsOwner($branch);

        $staff = StaffMember::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'أحمد الحلاق',
            'is_active' => true,
        ]);

        $station = SalonStation::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'كرسي VIP 1',
            'code' => 'VIP-01',
            'station_type' => 'barber_chair',
            'status' => 'available',
            'is_active' => true,
        ]);

        $haircut = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'حلاقة شعر',
            'category' => 'حلاقة',
            'required_station_type' => 'barber_chair',
            'duration_minutes' => 30,
            'price' => 80,
            'is_active' => true,
        ]);
        $beard = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'تهذيب لحية',
            'category' => 'حلاقة',
            'required_station_type' => 'barber_chair',
            'duration_minutes' => 30,
            'price' => 70,
            'is_active' => true,
        ]);

        $groomPackage = app(SaveSalonPackageAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'باكدج العريس',
            'category' => 'باكدجات',
            'price' => 120,
            'duration_minutes' => 60,
            'is_active' => true,
            'package_services' => [
                ['salon_service_id' => $haircut->getKey(), 'quantity' => 1],
                ['salon_service_id' => $beard->getKey(), 'quantity' => 1],
            ],
        ]);

        $customer = Customer::query()->create([
            'name' => 'سلمان الدوسري',
            'phone' => '0552223344',
            'password' => '1234',
            'is_active' => true,
        ]);
        $walletToken = $customer->ensureWalletToken();

        $this->withoutMiddleware([
            InitializeTenancyByDomain::class,
            PreventAccessFromCentralDomains::class,
            PreventRequestForgery::class,
        ]);

        // 1. Public booking with package_ids and omitted staff_member_id
        $storeResp = $this->post('/bookings', [
            'branch_id' => $branch->getKey(),
            'staff_member_id' => '',
            'package_ids' => [$groomPackage->getKey()],
            'start_at' => $tomorrow->toDateString().'T14:00',
            'contact_name' => 'عميل زائر',
            'contact_phone' => '0558889900',
        ]);
        $storeResp->assertRedirect();
        $confirmUrl = (string) $storeResp->headers->get('Location');

        $publicAppt = Appointment::query()->latest('id')->firstOrFail();
        self::assertSame(120.0, (float) $publicAppt->total_price);
        self::assertSame((int) $staff->getKey(), (int) $publicAppt->staff_member_id);
        self::assertSame((int) $station->getKey(), (int) $publicAppt->salon_station_id);
        self::assertSame((int) $groomPackage->getKey(), (int) $publicAppt->items()->firstOrFail()->salon_package_id);

        // Confirmation page shows SAR currency (not ج.م) and assigned station name
        $this->get($confirmUrl)
            ->assertOk()
            ->assertSee('120.00 ر.س')
            ->assertSee('كرسي VIP 1')
            ->assertSee('باكدج العريس')
            ->assertDontSee('ج.م');

        // 2. Wallet Quick Booking with package_ids and omitted staff_member_id
        $this->post('/wallet/'.$walletToken.'/book', [
            'branch_id' => $branch->getKey(),
            'staff_member_id' => '',
            'package_ids' => [$groomPackage->getKey()],
            'start_at' => $tomorrow->toDateString().'T16:00',
        ])->assertRedirect('/wallet/'.$walletToken);

        $walletAppt = Appointment::query()->where('customer_id', $customer->getKey())->latest('id')->firstOrFail();
        self::assertSame(120.0, (float) $walletAppt->total_price);
        self::assertSame((int) $staff->getKey(), (int) $walletAppt->staff_member_id);
        self::assertSame((int) $station->getKey(), (int) $walletAppt->salon_station_id);
    }

    public function test_public_live_availability_endpoint_and_booking_form_work_even_when_ai_agent_is_disabled(): void
    {
        $this->bootIsolatedTenant('esalone-public-avail');

        SystemConfig::set('sys_ai_agent_booking_enabled', '0');

        $tomorrow = CarbonImmutable::now('Asia/Riyadh')->addDay();
        $branch = Branch::query()->where('code', 'MAIN')->first()
            ?? Branch::query()->create(['name' => 'فرع التحلية', 'code' => 'BR-TH', 'is_active' => true]);
        $branch->forceFill([
            'is_active' => true,
            'weekly_schedule' => [
                ['day_of_week' => $tomorrow->dayOfWeek, 'opens_at' => '11:00', 'closes_at' => '15:00'],
            ],
        ])->save();

        StaffMember::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'ماجد',
            'is_active' => true,
        ]);

        SalonStation::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'كرسي 1',
            'code' => 'CH-1',
            'station_type' => 'barber_chair',
            'status' => 'available',
            'is_active' => true,
        ]);

        $haircut = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'قص شعر',
            'category' => 'حلاقة',
            'required_station_type' => 'barber_chair',
            'duration_minutes' => 30,
            'price' => 60,
            'is_active' => true,
        ]);

        $groomPackage = app(SaveSalonPackageAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'باكدج الأناقة',
            'category' => 'باكدجات',
            'price' => 50,
            'duration_minutes' => 30,
            'is_active' => true,
            'package_services' => [
                ['salon_service_id' => $haircut->getKey(), 'quantity' => 1],
            ],
        ]);

        $this->withoutMiddleware([
            InitializeTenancyByDomain::class,
            PreventAccessFromCentralDomains::class,
            PreventRequestForgery::class,
        ]);

        // Public form renders SAR, packages, and optional auto-assign staff even when AI agent is disabled
        $this->get('/bookings/create')
            ->assertOk()
            ->assertSee('ر.س')
            ->assertSee('باكدج الأناقة')
            ->assertSee('أي موظف متاح')
            ->assertDontSee('ج.م');

        // Public live availability endpoint works regardless of AI agent setting and obeys branch hours (11:00-15:00)
        $availResp = $this->getJson('/bookings/availability?'.http_build_query([
            'branch_id' => $branch->getKey(),
            'date' => $tomorrow->toDateString(),
            'package_ids' => [$groomPackage->getKey()],
        ]))->assertOk();

        $starts = array_column((array) $availResp->json('slots'), 'start_at');
        self::assertContains($tomorrow->toDateString().' 11:00', $starts);
        self::assertNotContains($tomorrow->toDateString().' 10:00', $starts);
        self::assertNotContains($tomorrow->toDateString().' 16:00', $starts);
    }

    public function test_filament_staff_branch_and_station_forms_build_without_missing_schema_classes(): void
    {
        $this->bootIsolatedTenant('esalone-filament-schemas');

        $staffSchema = StaffMemberForm::configure(FilamentSchema::make());
        $branchSchema = BranchForm::configure(FilamentSchema::make());
        $stationSchema = SalonStationForm::configure(FilamentSchema::make());

        self::assertNotEmpty($staffSchema->getComponents(withHidden: true));
        self::assertNotEmpty($branchSchema->getComponents(withHidden: true));
        self::assertNotEmpty($stationSchema->getComponents(withHidden: true));

        $branch = Branch::query()->create(['name' => 'فرع العرض', 'code' => 'BR-VW', 'is_active' => true]);
        $staffMember = StaffMember::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'كريم',
            'is_active' => true,
            'weekly_schedule' => [
                ['day_of_week' => 0, 'opens_at' => '09:00', 'closes_at' => '17:00'],
                ['day_of_week' => 1, 'opens_at' => '12:00', 'closes_at' => '20:00'],
            ],
        ]);

        $infolist = StaffMemberInfolist::configure(FilamentSchema::make()->record($staffMember));
        $scheduleEntry = collect($infolist->getComponents(withHidden: true))
            ->first(fn ($component): bool => $component instanceof TextEntry && $component->getName() === 'weekly_schedule');

        self::assertInstanceOf(TextEntry::class, $scheduleEntry);
        $formatted = $scheduleEntry->formatState($scheduleEntry->getState());
        self::assertSame('الأحد 09:00–17:00، الاثنين 12:00–20:00', $formatted);
        self::assertSame('غير محدد', WeeklySchedule::formatSummary([]));
    }
}
