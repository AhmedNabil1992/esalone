<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Tenant\SaveSalonPackageAction;
use App\Actions\Tenant\SaveSalonServiceAction;
use App\Filament\Pages\SalonFloorBoard;
use App\Models\Tenant;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\CatalogItem;
use App\Models\Tenant\InventoryGroup;
use App\Models\Tenant\SalonStation;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\SystemConfig;
use App\Models\Tenant\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class SalonFloorBoardUiAndMultiSelectTest extends TestCase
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

    private function bootIsolatedTenant(string $tenantId): array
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
            'domain' => 'floor-board.example.test',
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

        SystemConfig::set('sys_system_time_zone', 'Africa/Cairo');
        SystemConfig::set('sys_locale_currency', 'EGP');

        $branch = Branch::query()->create([
            'name' => 'فرع الصالة الرئيسي',
            'code' => 'FL-01',
            'is_active' => true,
        ]);

        $role = Role::query()->firstOrCreate(['name' => 'owner', 'guard_name' => 'web']);
        $user = User::query()->create([
            'name' => 'مدير التشغيل',
            'email' => 'ops-'.uniqid().'@esalone.test',
            'password' => 'secret',
        ]);
        $user->assignRole($role);
        $user->branches()->attach($branch);
        $this->actingAs($user);
        session(['active_branch_id' => $branch->getKey()]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $station = SalonStation::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'كرسي رقم 1',
            'code' => 'CH-01',
            'station_type' => 'barber_chair',
            'gender_scope' => 'men',
            'status' => 'available',
            'is_active' => true,
        ]);

        return [$branch, $user, $station];
    }

    public function test_walk_in_supports_categorized_multi_select_for_services_and_packages(): void
    {
        [$branch, , $station] = $this->bootIsolatedTenant('esalone-floor-walkin');

        $haircut = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'قص شعر كلاسيك',
            'category' => 'barber',
            'duration_minutes' => 30,
            'price' => 120,
            'is_active' => true,
        ]);

        $massage = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'مساج استرخاء للكتف',
            'category' => 'massage',
            'duration_minutes' => 45,
            'price' => 250,
            'is_active' => true,
        ]);

        $skinCare = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'تنظيف بشرة عميق',
            'category' => 'skin',
            'duration_minutes' => 40,
            'price' => 300,
            'is_active' => true,
        ]);

        $package = app(SaveSalonPackageAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'باكدج العريس المميز',
            'category' => 'groom_bride',
            'price' => 500,
            'duration_minutes' => 90,
            'is_active' => true,
            'package_services' => [
                ['salon_service_id' => $haircut->getKey(), 'quantity' => 1],
                ['salon_service_id' => $skinCare->getKey(), 'quantity' => 1],
            ],
        ]);

        $component = Livewire::test(SalonFloorBoard::class)
            ->call('openWalkInModal', $station->getKey())
            ->assertSee('الحلاقة والذقن')
            ->assertSee('المساج والاسترخاء')
            ->assertSee('العناية بالبشرة وتنظيف الوجه')
            ->call('toggleWalkInService', $haircut->getKey())
            ->call('toggleWalkInService', $massage->getKey())
            ->call('toggleWalkInPackage', $package->getKey());

        $summary = $component->instance()->walkInSummary;
        self::assertSame(3, $summary['count']);
        self::assertSame(165, $summary['duration']);
        self::assertSame(870.0, $summary['total']);

        $component->call('submitWalkIn')
            ->assertSet('showWalkInModal', false);

        $appointment = Appointment::query()->with(['items', 'salonStation'])->firstOrFail();
        self::assertSame('in_progress', $appointment->status);
        self::assertSame('occupied', $appointment->salonStation?->status);
        self::assertSame(4, $appointment->items->count());
    }

    public function test_assign_staff_button_beside_service_hides_once_staff_is_assigned(): void
    {
        [$branch, , $station] = $this->bootIsolatedTenant('esalone-floor-staff-btn');

        $staff = StaffMember::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'محمود المصفف',
            'job_title' => 'حلاق أول',
            'is_active' => true,
        ]);

        $service = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'حلاقة وتدريج',
            'category' => 'barber',
            'duration_minutes' => 30,
            'price' => 150,
            'is_active' => true,
        ]);

        $component = Livewire::test(SalonFloorBoard::class)
            ->call('openWalkInModal', $station->getKey())
            ->call('toggleWalkInService', $service->getKey())
            ->call('submitWalkIn');

        $component->assertSee('بدون موظف')
            ->assertSee('تعيين موظف')
            ->assertSee('تغيير الموظف');

        $appointment = Appointment::query()->with('items')->firstOrFail();
        $item = $appointment->items->firstOrFail();

        $component->call('openAssignStaffModal', $appointment->getKey(), $item->getKey())
            ->set('assignStaffId', $staff->getKey())
            ->call('submitAssignStaff')
            ->assertSet('showAssignStaffModal', false);

        $component->assertDontSee('تعيين موظف')
            ->assertSee('محمود المصفف')
            ->assertSee('تغيير الموظف');
    }

    public function test_upgraded_add_items_pos_picker_adds_multiple_services_packages_and_retail_quantities(): void
    {
        [$branch, , $station] = $this->bootIsolatedTenant('esalone-floor-pos-picker');

        $initialService = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'تشذيب لحية',
            'category' => 'barber',
            'duration_minutes' => 20,
            'price' => 80,
            'is_active' => true,
        ]);

        $extraService = app(SaveSalonServiceAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'حمام بخار',
            'category' => 'spa',
            'duration_minutes' => 30,
            'price' => 200,
            'is_active' => true,
        ]);

        $extraPackage = app(SaveSalonPackageAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'باكدج العناية السريعة',
            'category' => 'groom_bride',
            'price' => 160,
            'duration_minutes' => 40,
            'is_active' => true,
            'package_services' => [
                ['salon_service_id' => $extraService->getKey(), 'quantity' => 1],
            ],
        ]);

        $hairCareGroup = InventoryGroup::query()->create([
            'name' => 'منتجات العناية بالشعر',
            'is_active' => true,
        ]);

        $serum = CatalogItem::query()->create([
            'inventory_group_id' => $hairCareGroup->getKey(),
            'name' => 'سيروم أرجان للشعر',
            'purchase_price' => 60,
            'sale_price' => 110,
            'direct_sale_price' => 110,
            'is_product' => true,
            'is_active' => true,
        ]);

        $wax = CatalogItem::query()->create([
            'inventory_group_id' => $hairCareGroup->getKey(),
            'name' => 'واكس تصفيف مات',
            'purchase_price' => 45,
            'sale_price' => 90,
            'direct_sale_price' => 90,
            'is_product' => true,
            'is_active' => true,
        ]);

        $component = Livewire::test(SalonFloorBoard::class)
            ->call('openWalkInModal', $station->getKey())
            ->call('toggleWalkInService', $initialService->getKey())
            ->call('submitWalkIn');

        $appointment = Appointment::query()->firstOrFail();

        $component->call('openAddItemsModal', $appointment->getKey())
            ->assertSee('سلة الإضافات')
            ->assertSee('تأكيد الإضافة')
            ->call('toggleExtraService', $extraService->getKey())
            ->call('toggleExtraPackage', $extraPackage->getKey())
            ->set('addItemsTab', 'retail')
            ->assertSee('منتجات العناية بالشعر')
            ->call('incrementExtraRetail', $serum->getKey())
            ->call('incrementExtraRetail', $serum->getKey())
            ->call('incrementExtraRetail', $wax->getKey());

        $addSummary = $component->instance()->addItemsSummary;
        self::assertSame(5, $addSummary['count']);
        self::assertSame(670.0, $addSummary['total']);

        $component->call('submitAddItems')
            ->assertSet('showAddItemsModal', false);

        $updated = $appointment->fresh(['items', 'retailItems']);
        self::assertNotNull($updated);
        self::assertSame(3, $updated->items->count());
        self::assertSame(2, $updated->retailItems->count());
        self::assertSame(750.0, round((float) $updated->total_price, 2));
        self::assertSame(2, (int) $updated->retailItems->firstWhere('catalog_item_id', $serum->getKey())?->quantity);
        self::assertSame(1, (int) $updated->retailItems->firstWhere('catalog_item_id', $wax->getKey())?->quantity);
    }

    public function test_floor_board_renders_semantic_light_dark_contrast_classes_without_unthemed_white_buttons(): void
    {
        [, , $station] = $this->bootIsolatedTenant('esalone-floor-contrast');

        $component = Livewire::test(SalonFloorBoard::class);
        $html = $component->html();

        $this->assertStringContainsString('sfb-root', $html);
        $this->assertStringContainsString('sfb-btn sfb-btn-primary', $html);
        $this->assertStringContainsString('sfb-btn sfb-btn-secondary', $html);
        $this->assertStringNotContainsString('style="padding:9px 10px;border-radius:9px;border:1px solid #e2e8f0;background:#fff;', $html);
        $this->assertSame('كرسي رقم 1', $station->name);
    }
}
