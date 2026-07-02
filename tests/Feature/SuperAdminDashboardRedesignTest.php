<?php

namespace Tests\Feature;

use App\Helpers\DateHelper;
use App\Models\PlatformBillingSetting;
use App\Models\PlatformPaymentMethod;
use App\Models\SubscriptionInvoice;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\TenantPaymentSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SuperAdminDashboardRedesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_super_admin_lands_on_dashboard(): void
    {
        $superAdmin = $this->superAdmin();

        $this->post(route('super-admin.login.store'), [
            'email' => $superAdmin->email,
            'password' => 'password',
        ])->assertRedirect(route('super-admin.dashboard'));
    }

    public function test_dashboard_renders_tenant_health_and_pending_payment_queues(): void
    {
        $active = $this->tenant('Active Tenant', ['expires_at' => now()->addDays(10)]);
        $this->tenant('Grace Tenant', ['expires_at' => now()->subDays(4)]);
        $this->tenant('Locked Tenant', ['expires_at' => now()->subDays(35)]);
        $this->tenant('Blocked Tenant', ['blocked_at' => now(), 'block_message' => 'Blocked']);

        $invoice = SubscriptionInvoice::query()->create([
            'tenant_id' => $active->id,
            'invoice_number' => 'INV-20260428-000001',
            'days' => 30,
            'requested_modules' => [],
            'base_amount' => 1000,
            'module_amount' => 0,
            'total_amount' => 1000,
            'status' => SubscriptionInvoice::STATUS_PENDING,
        ]);

        TenantPaymentSubmission::query()->create([
            'subscription_invoice_id' => $invoice->id,
            'tenant_id' => $active->id,
            'amount' => 1000,
            'reference' => 'INV-20260428-000001',
            'status' => TenantPaymentSubmission::STATUS_PENDING,
        ]);

        $this->actingAs($this->superAdmin(), 'super_admin')
            ->get(route('super-admin.dashboard'))
            ->assertOk()
            ->assertSee('Super Admin Dashboard')
            ->assertSee('Total Tenants')
            ->assertSee('Pending Payment Approvals')
            ->assertSee('Active Tenant')
            ->assertSee('Blocked Tenant')
            ->assertSee('INV-20260428-000001');
    }

    public function test_tenant_list_filters_by_search_status_and_expiry(): void
    {
        $this->tenant('Alpha Active', ['code' => 'alpha-active', 'expires_at' => now()->addDays(7)]);
        $this->tenant('Beta Blocked', ['code' => 'beta-blocked', 'blocked_at' => now(), 'block_message' => 'Blocked']);
        $this->tenant('Gamma Open', ['code' => 'gamma-open', 'expires_at' => null]);

        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin, 'super_admin')
            ->get(route('super-admin.tenants.index', ['q' => 'Alpha', 'status' => 'active', 'expiry' => 'expiring_soon']))
            ->assertOk()
            ->assertSee('Tenant Directory')
            ->assertSee('Alpha Active')
            ->assertDontSee('Beta Blocked');

        $this->actingAs($superAdmin, 'super_admin')
            ->get(route('super-admin.tenants.index', ['expiry' => 'no_expiry']))
            ->assertOk()
            ->assertSee('Gamma Open')
            ->assertDontSee('Alpha Active');
    }

    public function test_tenant_list_status_badges_do_not_inherit_filter_labels(): void
    {
        $this->tenant('Active Without Expiry', ['code' => 'active-without-expiry', 'expires_at' => null]);

        $response = $this->actingAs($this->superAdmin(), 'super_admin')
            ->get(route('super-admin.tenants.index'))
            ->assertOk()
            ->assertSee('Active Without Expiry');

        $content = $response->getContent();

        $this->assertMatchesRegularExpression('/>\s*Active\s*<\/span>/', $content);
        $this->assertMatchesRegularExpression('/>\s*No Expiry\s*<\/span>/', $content);
        $this->assertSame(1, substr_count($content, '>Blocked</option>'));
        $this->assertSame(0, preg_match_all('/>\s*Blocked\s*<\/span>/', $content));
    }

    public function test_tenant_detail_keeps_operational_forms_visible(): void
    {
        $tenant = $this->tenant('Detail Tenant');
        $invoice = SubscriptionInvoice::query()->create([
            'tenant_id' => $tenant->id,
            'invoice_number' => 'INV-20260428-000002',
            'days' => 30,
            'requested_modules' => ['restaurant'],
            'base_amount' => 1000,
            'module_amount' => 250,
            'total_amount' => 1250,
            'status' => SubscriptionInvoice::STATUS_PENDING,
        ]);
        $submission = TenantPaymentSubmission::query()->create([
            'subscription_invoice_id' => $invoice->id,
            'tenant_id' => $tenant->id,
            'amount' => 1250,
            'status' => TenantPaymentSubmission::STATUS_PENDING,
        ]);

        $this->actingAs($this->superAdmin(), 'super_admin')
            ->get(route('super-admin.tenants.edit', $tenant))
            ->assertOk()
            ->assertSee('Data Summary')
            ->assertSee(route('super-admin.tenants.subscription.update', $tenant), false)
            ->assertSee(route('super-admin.tenants.update', $tenant), false)
            ->assertSee(route('super-admin.tenants.password.update', $tenant), false)
            ->assertSee(route('super-admin.tenants.block', $tenant), false)
            ->assertSee(route('super-admin.tenants.payment-submissions.approve', [$tenant, $submission]), false)
            ->assertSee('INV-20260428-000002');
    }

    public function test_tenant_detail_shows_latest_tenant_transaction(): void
    {
        $tenant = $this->tenant('Transaction Tenant');
        User::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Tenant Admin',
            'email' => 'tenant-admin@example.test',
            'phone' => 9800000000,
            'role' => 0,
            'password' => 'password',
        ]);

        $partyId = DB::table('parties')->insertGetId([
            'tenant_id' => $tenant->id,
            'name' => 'Cash Customer',
            'phone' => null,
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

        $accountId = DB::table('accounts')->insertGetId([
            'tenant_id' => $tenant->id,
            'name' => 'Main Cash',
            'type' => 'cash',
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

        DB::table('sales')->insert([
            'tenant_id' => $tenant->id,
            'party_id' => $partyId,
            'total' => 1100,
            'status' => 'active',
            'date' => 20810101,
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);

        DB::table('purchases')->insert([
            'tenant_id' => $tenant->id,
            'party_id' => $partyId,
            'total' => 2200,
            'date' => 20810102,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $paymentId = DB::table('payments')->insertGetId([
            'tenant_id' => $tenant->id,
            'party_id' => $partyId,
            'account_id' => $accountId,
            'amount' => 3300,
            'type' => 'received',
            'date' => 20810103,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->superAdmin(), 'super_admin')
            ->get(route('super-admin.tenants.edit', $tenant))
            ->assertOk()
            ->assertSee('Last Tenant Transaction')
            ->assertSee('Payment #'.$paymentId)
            ->assertSee(DateHelper::fromDateInt(20810103))
            ->assertSee('3,300.00')
            ->assertSee('Tenant activity, not per-user attribution.');
    }

    public function test_tenant_detail_shows_empty_transaction_state(): void
    {
        $tenant = $this->tenant('Empty Transaction Tenant');

        $this->actingAs($this->superAdmin(), 'super_admin')
            ->get(route('super-admin.tenants.edit', $tenant))
            ->assertOk()
            ->assertSee('Last Tenant Transaction')
            ->assertSee('No transaction yet');
    }

    public function test_tenant_list_does_not_show_last_transaction_detail(): void
    {
        $tenant = $this->tenant('Directory Transaction Tenant');

        $partyId = DB::table('parties')->insertGetId([
            'tenant_id' => $tenant->id,
            'name' => 'Directory Customer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $accountId = DB::table('accounts')->insertGetId([
            'tenant_id' => $tenant->id,
            'name' => 'Directory Cash',
            'type' => 'cash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $paymentId = DB::table('payments')->insertGetId([
            'tenant_id' => $tenant->id,
            'party_id' => $partyId,
            'account_id' => $accountId,
            'amount' => 4400,
            'type' => 'received',
            'date' => 20810104,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->superAdmin(), 'super_admin')
            ->get(route('super-admin.tenants.index'))
            ->assertOk()
            ->assertDontSee('Last Tenant Transaction')
            ->assertDontSee('Payment #'.$paymentId);
    }

    public function test_billing_settings_updates_pricing_and_renders_payment_methods(): void
    {
        PlatformBillingSetting::query()->create(['base_monthly_price' => 500]);
        PlatformPaymentMethod::query()->create([
            'name' => 'Bank Transfer',
            'account_name' => 'LedgerApp Pvt Ltd',
            'account_number' => '123456',
            'is_active' => true,
        ]);

        $this->actingAs($this->superAdmin(), 'super_admin')
            ->get(route('super-admin.billing.index'))
            ->assertOk()
            ->assertSee('Billing Settings')
            ->assertSee('Bank Transfer')
            ->assertSee('Payment Methods');

        $this->actingAs($this->superAdmin(), 'super_admin')
            ->patch(route('super-admin.billing.pricing.update'), [
                'base_monthly_price' => 1200,
                'module_prices' => [
                    'restaurant' => 300,
                ],
            ])
            ->assertRedirect(route('super-admin.billing.index'));

        $this->assertDatabaseHas('platform_billing_settings', [
            'base_monthly_price' => 1200,
        ]);

        $this->assertDatabaseHas('tenant_module_prices', [
            'module_key' => 'restaurant',
            'monthly_price' => 300,
        ]);
    }

    public function test_billing_payment_method_qr_upload_is_stored_as_qr_path(): void
    {
        Storage::fake('public');
        $qrImage = UploadedFile::fake()->createWithContent(
            'payment-qr.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=')
        );

        $this->actingAs($this->superAdmin(), 'super_admin')
            ->post(route('super-admin.billing.payment-methods.store'), [
                'name' => 'Esewa QR',
                'account_name' => 'LedgerApp Pvt Ltd',
                'account_number' => '9800000000',
                'instructions' => 'Use invoice number as remarks.',
                'sort_order' => 3,
                'is_active' => '1',
                'qr' => $qrImage,
            ])
            ->assertRedirect(route('super-admin.billing.index'));

        $paymentMethod = PlatformPaymentMethod::query()
            ->where('name', 'Esewa QR')
            ->firstOrFail();

        $this->assertSame('platform-payment-methods', dirname($paymentMethod->qr_path));
        Storage::disk('public')->assertExists($paymentMethod->qr_path);
        $this->assertDatabaseHas('platform_payment_methods', [
            'name' => 'Esewa QR',
            'account_name' => 'LedgerApp Pvt Ltd',
            'account_number' => '9800000000',
            'sort_order' => 3,
            'is_active' => true,
        ]);
    }

    private function superAdmin(): SuperAdmin
    {
        return SuperAdmin::query()->create([
            'name' => 'Platform Owner',
            'email' => 'owner-'.strtolower(str()->random(6)).'@platform.test',
            'password' => Hash::make('password'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function tenant(string $name, array $attributes = []): Tenant
    {
        return Tenant::query()->create(array_merge([
            'name' => $name,
            'code' => str($name)->slug('-').'-'.strtolower(str()->random(5)),
            'timezone' => 'Asia/Kathmandu',
            'currency_code' => 'NPR',
        ], $attributes));
    }
}
