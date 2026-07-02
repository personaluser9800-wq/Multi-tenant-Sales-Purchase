<?php

namespace Tests\Feature;

use App\Models\PlatformBillingSetting;
use App\Models\PlatformPaymentMethod;
use App\Models\SubscriptionInvoice;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\TenantModulePrice;
use App\Models\TenantPaymentSubmission;
use App\Models\User;
use App\Services\SubscriptionBillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TenantSubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_policy_is_public(): void
    {
        $this->get(route('privacy-policy'))
            ->assertOk()
            ->assertSee('Tenants own the business data')
            ->assertSee('government');
    }

    public function test_active_tenant_sees_remaining_days(): void
    {
        [$tenant, $user] = $this->tenantUser([
            'expires_at' => now()->addDays(10)->endOfDay(),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('days remaining');

        $this->assertSame('active', $tenant->refresh()->subscriptionStatus());
    }

    public function test_grace_tenant_can_open_bill_entry_but_not_reports_payments_or_master_data(): void
    {
        [, $user] = $this->tenantUser([
            'expires_at' => now()->subDays(5)->endOfDay(),
        ]);

        $this->actingAs($user)
            ->get(route('sales.create'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('purchases.create'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('payments.index'))
            ->assertRedirect(route('billing.index'));

        $this->actingAs($user)
            ->get(route('reports.sales'))
            ->assertRedirect(route('billing.index'));

        $this->actingAs($user)
            ->get(route('parties.index'))
            ->assertRedirect(route('billing.index'));
    }

    public function test_locked_tenant_can_only_open_billing(): void
    {
        [, $user] = $this->tenantUser([
            'expires_at' => now()->subDays(31)->endOfDay(),
        ]);

        $this->actingAs($user)
            ->get(route('sales.create'))
            ->assertRedirect(route('billing.index'));

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertSee('Renew to unlock');
    }

    public function test_blocked_tenant_sees_block_message_on_billing_page(): void
    {
        [, $user] = $this->tenantUser([
            'blocked_at' => now(),
            'block_message' => 'Blocked for transaction of illegal substance.',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('billing.index'));

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertSee('Blocked for transaction of illegal substance.');
    }

    public function test_tenant_generates_invoice_and_submits_manual_payment(): void
    {
        [$tenant, $user] = $this->tenantUser();

        PlatformBillingSetting::query()->create(['base_monthly_price' => 3000]);
        TenantModulePrice::query()->create(['module_key' => 'restaurant', 'monthly_price' => 600]);
        PlatformPaymentMethod::query()->create(['name' => 'eSewa', 'account_number' => '9800000000']);

        $this->actingAs($user)
            ->post(route('billing.invoices.store'), [
                'days' => 30,
                'modules' => ['restaurant'],
            ])
            ->assertRedirect(route('billing.index'));

        $invoice = SubscriptionInvoice::query()->where('tenant_id', $tenant->id)->first();

        $this->assertNotNull($invoice);
        $this->assertStringStartsWith('INV-', $invoice->invoice_number);
        $this->assertSame('3600.00', (string) $invoice->total_amount);

        $method = PlatformPaymentMethod::query()->first();

        $this->actingAs($user)
            ->post(route('billing.payments.store', $invoice), [
                'platform_payment_method_id' => $method->id,
                'reference' => $invoice->invoice_number,
                'amount' => 3600,
            ])
            ->assertRedirect(route('billing.index'));

        $this->assertDatabaseHas('tenant_payment_submissions', [
            'tenant_id' => $tenant->id,
            'subscription_invoice_id' => $invoice->id,
            'status' => TenantPaymentSubmission::STATUS_PENDING,
            'reference' => $invoice->invoice_number,
        ]);
    }

    public function test_tenant_billing_payment_qr_is_rendered_with_bounded_dimensions(): void
    {
        [, $user] = $this->tenantUser();

        PlatformPaymentMethod::query()->create([
            'name' => 'Bank Account',
            'qr_path' => 'platform-payment-methods/bank-qr.jpg',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertSee('Bank Account')
            ->assertSee('style="width: 9rem; height: 9rem; max-width: 9rem;"', false);
    }

    public function test_super_admin_approves_payment_extends_expiry_and_enables_requested_modules(): void
    {
        [$tenant] = $this->tenantUser([
            'expires_at' => now()->subDay(),
        ]);

        PlatformBillingSetting::query()->create(['base_monthly_price' => 3000]);
        TenantModulePrice::query()->create(['module_key' => 'restaurant', 'monthly_price' => 600]);

        $invoice = app(SubscriptionBillingService::class)->createInvoice($tenant, 30, ['restaurant']);
        $submission = TenantPaymentSubmission::query()->create([
            'subscription_invoice_id' => $invoice->id,
            'tenant_id' => $tenant->id,
            'amount' => $invoice->total_amount,
            'status' => TenantPaymentSubmission::STATUS_PENDING,
        ]);

        $this->actingAs($this->superAdmin(), 'super_admin')
            ->post(route('super-admin.tenants.payment-submissions.approve', [$tenant, $submission]), [
                'admin_note' => 'Paid via remarks '.$invoice->invoice_number,
            ])
            ->assertRedirect(route('super-admin.tenants.edit', $tenant));

        $this->assertSame(SubscriptionInvoice::STATUS_PAID, $invoice->refresh()->status);
        $this->assertTrue($tenant->refresh()->expires_at->greaterThan(now()->addDays(29)));
        $this->assertDatabaseHas('tenant_modules', [
            'tenant_id' => $tenant->id,
            'module_key' => 'restaurant',
        ]);
    }

    public function test_super_admin_can_update_expiry_block_tenant_and_reset_password(): void
    {
        [$tenant, $user] = $this->tenantUser();
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin, 'super_admin')
            ->patch(route('super-admin.tenants.subscription.update', $tenant), [
                'expires_at' => now()->addDays(15)->toDateString(),
            ])
            ->assertRedirect(route('super-admin.tenants.edit', $tenant));

        $this->assertNotNull($tenant->refresh()->expires_at);

        $this->actingAs($superAdmin, 'super_admin')
            ->post(route('super-admin.tenants.block', $tenant), [
                'block_message' => 'Blocked for illegal activity.',
            ])
            ->assertRedirect(route('super-admin.tenants.edit', $tenant));

        $this->assertSame('Blocked for illegal activity.', $tenant->refresh()->block_message);

        $this->actingAs($superAdmin, 'super_admin')
            ->patch(route('super-admin.tenants.password.update', $tenant), [
                'user_id' => $user->id,
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertRedirect(route('super-admin.tenants.edit', $tenant));

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    /**
     * @param  array<string, mixed>  $tenantAttributes
     * @return array{0: Tenant, 1: User}
     */
    private function tenantUser(array $tenantAttributes = []): array
    {
        $tenant = Tenant::query()->create(array_merge([
            'name' => 'Subscription Tenant',
            'code' => 'subscription-tenant-'.strtolower(str()->random(6)),
            'timezone' => 'Asia/Kathmandu',
            'currency_code' => 'NPR',
        ], $tenantAttributes));

        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 0,
        ]);

        return [$tenant, $user];
    }

    private function superAdmin(): SuperAdmin
    {
        return SuperAdmin::query()->create([
            'name' => 'Platform Owner',
            'email' => 'owner-'.strtolower(str()->random(6)).'@platform.test',
            'password' => Hash::make('password'),
        ]);
    }
}
