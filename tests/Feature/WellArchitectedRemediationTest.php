<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\Tenant\Customers\Tables\CustomersTable;
use App\Http\Middleware\EnsureTenantIsActive;
use App\Mail\ShiftClosedMail;
use App\Mail\TenantProvisionedMail;
use App\Models\Tenant\Shift;
use App\Models\Tenant\SystemConfig;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WellArchitectedRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customers_table_configures_whatsapp_return_action_with_open_url_in_new_tab(): void
    {
        $livewire = $this->createMock(HasTable::class);
        $table = CustomersTable::configure(new Table($livewire));

        $actionGroup = collect($table->getRecordActions())
            ->first(fn ($action): bool => $action instanceof ActionGroup);

        $groupedActions = collect($actionGroup?->getActions() ?? [])
            ->keyBy(fn ($action): string => $action->getName());

        $contactAction = $groupedActions->get('contactForReturn');

        $this->assertInstanceOf(Action::class, $contactAction);
        $this->assertTrue($contactAction->shouldOpenUrlInNewTab());
    }

    public function test_store_tenant_request_normalizes_and_validates_domains(): void
    {
        Queue::fake();
        config()->set('services.tenant_provisioning.token', 'valid-secret-token');
        config()->set('tenancy.central_domains', ['esalon.vip']);
        config()->set('tenancy.allowed_domain_suffix', 'esalon.vip');

        $basePayload = [
            'name' => 'Test Salon',
            'email' => 'owner@example.com',
            'started_at' => '2026-09-27T10:00:00Z',
            'ended_at' => '2027-08-31T10:00:00Z',
            'user_id' => 101,
            'external_subscription_id' => 'online-instance:101',
            'auto_renew' => true,
        ];

        $this->withToken('valid-secret-token')
            ->postJson('/api/tenants', array_merge($basePayload, ['domain' => 'not a domain']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['domain']);

        $this->withToken('valid-secret-token')
            ->postJson('/api/tenants', array_merge($basePayload, ['domain' => 'esalon.vip']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['domain']);

        $this->withToken('valid-secret-token')
            ->postJson('/api/tenants', array_merge($basePayload, ['domain' => 'test.esalon']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['domain']);

        $this->withToken('valid-secret-token')
            ->postJson('/api/tenants', array_merge($basePayload, ['domain' => '  TEST.ESALON.VIP. ']))
            ->assertStatus(202)
            ->assertJsonPath('domain', 'test.esalon.vip');
    }

    public function test_tenant_emails_use_salon_branding_and_dynamic_currency(): void
    {
        $previousConnection = DB::getDefaultConnection();

        try {
            config()->set('database.connections.tenant', config('database.connections.sqlite'));
            config()->set('database.connections.tenant.database', ':memory:');
            DB::purge('tenant');
            DB::setDefaultConnection('tenant');

            Schema::connection('tenant')->dropIfExists('system_configs');
            Schema::connection('tenant')->create('system_configs', function (Blueprint $table): void {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->string('group')->default('general');
                $table->timestamps();
            });

            SystemConfig::set('sys_locale_currency', 'SAR');

            $provisionedHtml = (new TenantProvisionedMail('Ahmed', 'test.esalon.vip'))->render();
            $this->assertStringContainsString('نظام إدارة الصالونات', $provisionedHtml);
            $this->assertStringNotContainsString('نظام إدارة الصالات', $provisionedHtml);

            $shift = new Shift([
                'shift_no' => 12,
                'shift_date' => Carbon::parse('2026-12-06'),
                'start_amount' => 100.0,
                'playstation_amount' => 250.0,
                'sales_amount' => 50.0,
                'service_amount' => 0.0,
                'tax_amount' => 0.0,
                'discount_amount' => 0.0,
                'purchase_amount' => 0.0,
                'expenses_amount' => 0.0,
                'credit_amount' => 0.0,
                'actual_amount' => 420.0,
                'notes' => 'تمت المراجعة',
            ]);

            $mail = new ShiftClosedMail($shift);
            $subject = $mail->envelope()->subject;
            $rendered = $mail->render();

            $this->assertStringContainsString('ر.س', (string) $subject);
            $this->assertStringNotContainsString('ج.م', (string) $subject);
            $this->assertStringContainsString('ر.س', $rendered);
            $this->assertStringContainsString('إيرادات الجلسات والخدمات', $rendered);
            $this->assertStringContainsString('نظام إدارة الصالونات', $rendered);
            $this->assertStringNotContainsString('ج.م', $rendered);
            $this->assertStringNotContainsString('البلاي ستيشن', $rendered);
            $this->assertStringNotContainsString('نظام إدارة الصالات', $rendered);
        } finally {
            DB::setDefaultConnection($previousConnection);
            DB::purge('tenant');
        }
    }

    public function test_customer_panel_enforces_active_tenant_middleware_and_health_endpoint_responds(): void
    {
        $customerPanel = Filament::getPanel('customer');
        $this->assertContains(EnsureTenantIsActive::class, $customerPanel->getMiddleware());

        $this->getJson('/health')
            ->assertOk()
            ->assertExactJson([
                'app' => 'ok',
                'db' => 'ok',
            ]);
    }
}
