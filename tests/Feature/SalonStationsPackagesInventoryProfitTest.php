<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Tenant\BulkCreateSalonStationsAction;
use App\Actions\Tenant\CheckoutAppointmentAction;
use App\Actions\Tenant\ManageStationVisitAction;
use App\Actions\Tenant\RecordStaffCommissionPayoutAction;
use App\Actions\Tenant\SaveSalonPackageAction;
use App\Actions\Tenant\SaveSalonServiceAction;
use App\Filament\Pages\ProfitLossReport;
use App\Models\Tenant;
use App\Models\Tenant\Branch;
use App\Models\Tenant\CashBox;
use App\Models\Tenant\CatalogItem;
use App\Models\Tenant\Customer;
use App\Models\Tenant\MarketHistory;
use App\Models\Tenant\Shift;
use App\Models\Tenant\StaffCommission;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\StockMovement;
use App\Models\Tenant\SystemConfig;
use App\Models\Tenant\User;
use App\Models\Tenant\Warehouse;
use App\Models\Tenant\WarehouseStock;
use App\Services\Tenant\LoyaltySummary;
use App\Support\Tenant\TenantClock;
use App\Support\Tenant\TenantLocale;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class SalonStationsPackagesInventoryProfitTest extends TestCase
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

    private function bootIsolatedTenant(string $tenantId = 'esalone-stations-pkg'): void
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
            'domain' => 'groom-salon.example.test',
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

    public function test_bulk_stations_groom_package_multi_staff_inventory_deduction_commissions_and_profit(): void
    {
        $this->bootIsolatedTenant('esalone-groom-flow');

        SystemConfig::set('sys_country', 'SA');
        SystemConfig::set('sys_country_code', '966');
        SystemConfig::set('sys_locale_currency', 'SAR');
        SystemConfig::set('sys_system_time_zone', 'Asia/Riyadh');

        $otherBranch = Branch::query()->create(['name' => 'فرع آخر', 'code' => 'OTH', 'is_active' => true]);
        $branch = Branch::query()->where('code', 'MAIN')->first()
            ?? Branch::query()->create(['name' => 'الفرع الرئيسي', 'code' => 'MAIN', 'is_active' => true]);

        $ownerRole = Role::create(['name' => 'owner', 'guard_name' => 'web']);
        $updateStaffPermission = Permission::create(['name' => 'Update:StaffMember', 'guard_name' => 'web']);
        $ownerRole->givePermissionTo($updateStaffPermission);
        $user = User::query()->create([
            'name' => 'المدير',
            'email' => 'owner@groom.test',
            'password' => 'secret',
        ]);
        $user->assignRole($ownerRole);
        $user->branches()->attach($branch);
        $this->actingAs($user);
        session(['active_branch_id' => $branch->getKey()]);

        $cashBox = CashBox::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'الخزنة الرئيسية',
            'code' => 'MAIN-CB',
            'is_active' => true,
            'current_balance' => 0,
        ]);

        $otherWarehouse = Warehouse::query()->create([
            'branch_id' => $otherBranch->getKey(),
            'name' => 'مخزن الفرع الآخر',
            'code' => 'WH-OTH',
            'is_active' => true,
        ]);
        $branchWarehouse = Warehouse::query()->where('branch_id', $branch->getKey())->first()
            ?? Warehouse::query()->create([
                'branch_id' => $branch->getKey(),
                'name' => 'مخزن الفرع الرئيسي',
                'code' => 'WH-MAIN',
                'is_active' => true,
            ]);

        Shift::query()->create([
            'branch_id' => $branch->getKey(),
            'shift_no' => 1,
            'user_id' => $user->getKey(),
            'status' => 'open',
            'is_active' => true,
            'expenses_amount' => 0,
        ]);

        // Bulk create 3 barber chairs and 1 massage room
        $chairs = app(BulkCreateSalonStationsAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'station_type' => 'barber_chair',
            'name_prefix' => 'كرسي حلاقة',
            'count' => 3,
            'gender_scope' => 'men',
        ]);
        $massageRooms = app(BulkCreateSalonStationsAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'station_type' => 'massage_room',
            'name_prefix' => 'غرفة مساج',
            'count' => 1,
            'gender_scope' => 'men',
        ]);

        self::assertCount(3, $chairs);
        self::assertSame('كرسي حلاقة 1', $chairs->first()->name);
        self::assertSame('غرفة مساج 1', $massageRooms->first()->name);

        $barber = StaffMember::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'أحمد الحلاق',
            'job_title' => 'حلاق',
            'commission_rate' => 20,
            'is_active' => true,
        ]);
        $therapist = StaffMember::query()->create([
            'branch_id' => $branch->getKey(),
            'name' => 'كريم المساج',
            'job_title' => 'أخصائي مساج',
            'commission_rate' => 30,
            'is_active' => true,
        ]);

        // Raw consumables & retail product
        $blade = CatalogItem::query()->create([
            'name' => 'شفرة حلاقة',
            'purchase_price' => 10,
            'sale_price' => 0,
            'is_product' => false,
            'is_component' => true,
            'is_active' => true,
        ]);
        $massageOil = CatalogItem::query()->create([
            'name' => 'زيت مساج',
            'purchase_price' => 50,
            'sale_price' => 0,
            'is_product' => false,
            'is_component' => true,
            'is_active' => true,
        ]);
        $groomKit = CatalogItem::query()->create([
            'name' => 'شنطة عناية العريس',
            'purchase_price' => 40,
            'sale_price' => 0,
            'is_product' => false,
            'is_component' => true,
            'is_active' => true,
        ]);
        $hairWax = CatalogItem::query()->create([
            'name' => 'واكس شعر للبيع',
            'purchase_price' => 30,
            'sale_price' => 80,
            'direct_sale_price' => 80,
            'is_product' => true,
            'is_component' => false,
            'is_active' => true,
        ]);

        foreach ([$blade, $massageOil, $groomKit, $hairWax] as $stockItem) {
            WarehouseStock::query()->create([
                'warehouse_id' => $branchWarehouse->getKey(),
                'catalog_item_id' => $stockItem->getKey(),
                'quantity' => 10,
                'amount' => 10 * (float) $stockItem->purchase_price,
            ]);
            WarehouseStock::query()->create([
                'warehouse_id' => $otherWarehouse->getKey(),
                'catalog_item_id' => $stockItem->getKey(),
                'quantity' => 10,
                'amount' => 10 * (float) $stockItem->purchase_price,
            ]);
        }

        // Create services (Haircut = 200, Massage = 400)
        $haircut = app(SaveSalonServiceAction::class)->execute([
            'name' => 'حلاقة وتجهيز عريس',
            'category' => 'barber',
            'required_station_type' => 'barber_chair',
            'gender_scope' => 'men',
            'duration_minutes' => 45,
            'price' => 200,
            'is_active' => true,
            'component_usages' => [
                ['component_id' => $blade->getKey(), 'quantity' => 1.0],
            ],
        ]);
        $massage = app(SaveSalonServiceAction::class)->execute([
            'name' => 'مساج استرخائي',
            'category' => 'massage',
            'required_station_type' => 'massage_room',
            'gender_scope' => 'men',
            'duration_minutes' => 60,
            'price' => 400,
            'is_active' => true,
            'component_usages' => [
                ['component_id' => $massageOil->getKey(), 'quantity' => 0.5],
            ],
        ]);

        // Create Groom Package (600 original -> 450 package price + extra groom kit consumable)
        $groomPackage = app(SaveSalonPackageAction::class)->execute([
            'branch_id' => $branch->getKey(),
            'name' => 'باكدج العريس VIP',
            'category' => 'groom_bride',
            'gender_scope' => 'men',
            'price' => 450,
            'is_active' => true,
            'package_services' => [
                ['salon_service_id' => $haircut->getKey(), 'quantity' => 1],
                ['salon_service_id' => $massage->getKey(), 'quantity' => 1],
            ],
            'component_usages' => [
                ['component_id' => $groomKit->getKey(), 'quantity' => 1.0],
            ],
        ]);

        // Estimated BOM cost: blade (10) + 0.5*oil (25) + groomKit (40) = 75.00
        self::assertSame(75.0, $groomPackage->estimatedMaterialsCost($branch->getKey()));

        $customer = Customer::on('tenant')->create([
            'name' => 'محمد العريس',
            'phone' => '0559998877',
            'is_active' => true,
        ]);

        $floor = app(ManageStationVisitAction::class);
        $chair1 = $chairs->first();
        $massageRoom = $massageRooms->first();

        // Start walk-in on Chair 1 with Groom Package
        $visit = $floor->startWalkIn($chair1, [
            'customer_id' => $customer->getKey(),
            'package_ids' => [$groomPackage->getKey()],
        ], $user);

        self::assertSame('in_progress', $visit->status);
        self::assertSame('occupied', $chair1->fresh()->status);
        self::assertSame('450.00', $visit->total_price);

        $haircutLine = $visit->items->firstWhere('salon_service_id', $haircut->getKey());
        $massageLine = $visit->items->firstWhere('salon_service_id', $massage->getKey());
        self::assertNotNull($haircutLine);
        self::assertNotNull($massageLine);

        // Assign Barber to haircut line, Therapist to massage line
        $floor->assignStaff($visit, $barber->getKey(), $haircutLine->getKey(), $user);
        $floor->assignStaff($visit, $therapist->getKey(), $massageLine->getKey(), $user);

        // Transfer massage step to massage room (chair 1 becomes available, massage room occupied)
        $floor->transferStation($visit, $massageRoom, $massageLine->getKey(), $user);
        self::assertSame('available', $chair1->fresh()->status);
        self::assertSame('occupied', $massageRoom->fresh()->status);

        // Add retail product (Hair Wax = 80 SAR)
        $visit = $floor->addItemsToVisit($visit, [], [], [
            ['catalog_item_id' => $hairWax->getKey(), 'quantity' => 1],
        ], $user);
        self::assertSame('530.00', $visit->total_price);

        // Complete & checkout
        $visit = $floor->completeVisit($visit, $user);
        self::assertSame('available', $massageRoom->fresh()->status);

        $invoice = app(CheckoutAppointmentAction::class)->execute($visit, $cashBox->getKey());
        self::assertSame('530.00', $invoice->final_amount);

        // Verify branch warehouse stock deducted, NOT other branch!
        self::assertSame('9.000', WarehouseStock::query()->where('warehouse_id', $branchWarehouse->getKey())->where('catalog_item_id', $blade->getKey())->value('quantity'));
        self::assertSame('9.500', WarehouseStock::query()->where('warehouse_id', $branchWarehouse->getKey())->where('catalog_item_id', $massageOil->getKey())->value('quantity'));
        self::assertSame('9.000', WarehouseStock::query()->where('warehouse_id', $branchWarehouse->getKey())->where('catalog_item_id', $groomKit->getKey())->value('quantity'));
        self::assertSame('9.000', WarehouseStock::query()->where('warehouse_id', $branchWarehouse->getKey())->where('catalog_item_id', $hairWax->getKey())->value('quantity'));
        self::assertSame('10.000', WarehouseStock::query()->where('warehouse_id', $otherWarehouse->getKey())->where('catalog_item_id', $blade->getKey())->value('quantity'));
        self::assertGreaterThan(0, StockMovement::query()->count());

        // Verify exact COGS in MarketHistory: 10 + 25 + 40 + 30 = 105.00
        $totalCogs = (float) MarketHistory::query()->where('invoice_no', $invoice->invoice_no)->sum('total_cost');
        self::assertSame(105.0, round($totalCogs, 2));

        // Verify both staff members received commissions on their allocated service portions (150 * 20% = 30, 300 * 30% = 90)
        $barberComm = StaffCommission::query()->where('appointment_id', $visit->getKey())->where('staff_member_id', $barber->getKey())->firstOrFail();
        $therapistComm = StaffCommission::query()->where('appointment_id', $visit->getKey())->where('staff_member_id', $therapist->getKey())->firstOrFail();
        self::assertSame('150.00', $barberComm->commission_base);
        self::assertSame('30.00', $barberComm->amount);
        self::assertSame('300.00', $therapistComm->commission_base);
        self::assertSame('90.00', $therapistComm->amount);

        // Pay out Barber's 30 SAR commission (creates ExpenseHistory) & leave Therapist's 90 SAR unpaid
        app(RecordStaffCommissionPayoutAction::class)->execute($barberComm, $cashBox->getKey(), 30.0);

        // ProfitLossReport: Revenue (530) - Expenses (30 payout) - COGS (105) - Unpaid Commission (90) = 305.00
        $report = app(ProfitLossReport::class);
        $report->mount();
        $financials = $report->getFinancials();

        self::assertSame('ر.س', $financials['currency_symbol']);
        self::assertSame(530.0, round((float) $financials['total_revenue'], 2));
        self::assertSame(105.0, round((float) $financials['cost_of_sales'], 2));
        self::assertSame(30.0, round((float) $financials['expenses'], 2));
        self::assertSame(120.0, round((float) $financials['staff_commissions_total'], 2));
        self::assertSame(90.0, round((float) $financials['unpaid_staff_commissions'], 2));
        self::assertSame(305.0, round((float) $financials['net_profit'], 2));

        // Verify Multi-Country TenantLocale + TenantClock
        self::assertSame('SAR', TenantLocale::currencyCode());
        self::assertSame('ر.س', TenantLocale::currencySymbol());
        self::assertSame('966', TenantLocale::dialCode());
        self::assertSame('Asia/Riyadh', app(TenantClock::class)->timezone());
        $loyaltySummary = app(LoyaltySummary::class)->forCustomer((int) $customer->getKey());
        self::assertStringEndsWith('ر.س', $loyaltySummary['wallet_balance_value']);
    }
}
