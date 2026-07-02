<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminFeatureControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_super_admin_login_page(): void
    {
        $this->get('/super-admin/login')
            ->assertOk()
            ->assertSee('Super Admin Login')
            ->assertSee('data-password-toggle-button', false)
            ->assertSee('data-password-toggle-input', false);
    }

    public function test_super_admin_can_log_in_and_assign_modules_to_a_tenant(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'Feature Tenant',
            'code' => 'feature-tenant',
            'timezone' => 'Asia/Kathmandu',
            'currency_code' => 'NPR',
        ]);

        DB::table('super_admins')->insert([
            'name' => 'Platform Owner',
            'email' => 'owner@platform.test',
            'password' => Hash::make('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post('/super-admin/login', [
            'email' => 'owner@platform.test',
            'password' => 'password',
        ])->assertRedirect('/super-admin/dashboard');

        $this->assertAuthenticated('super_admin');

        $this->patch("/super-admin/tenants/{$tenant->id}", [
            'modules' => ['sales', 'ledger_reports'],
        ])->assertRedirect("/super-admin/tenants/{$tenant->id}/edit");

        $this->assertDatabaseHas('tenant_modules', [
            'tenant_id' => $tenant->id,
            'module_key' => 'sales',
        ]);

        $this->assertDatabaseHas('tenant_modules', [
            'tenant_id' => $tenant->id,
            'module_key' => 'ledger_reports',
        ]);

        $this->assertDatabaseHas('tenant_modules', [
            'tenant_id' => $tenant->id,
            'module_key' => 'master_data',
        ]);
    }

    public function test_super_admin_assignment_resolves_restaurant_dependencies(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'Restaurant Tenant',
            'code' => 'restaurant-tenant',
            'timezone' => 'Asia/Kathmandu',
            'currency_code' => 'NPR',
        ]);

        DB::table('super_admins')->insert([
            'name' => 'Platform Owner',
            'email' => 'owner@platform.test',
            'password' => Hash::make('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post('/super-admin/login', [
            'email' => 'owner@platform.test',
            'password' => 'password',
        ])->assertRedirect('/super-admin/dashboard');

        $this->patch("/super-admin/tenants/{$tenant->id}", [
            'modules' => ['restaurant'],
        ])->assertRedirect("/super-admin/tenants/{$tenant->id}/edit");

        $this->assertDatabaseHas('tenant_modules', [
            'tenant_id' => $tenant->id,
            'module_key' => 'restaurant',
        ]);

        $this->assertDatabaseHas('tenant_modules', [
            'tenant_id' => $tenant->id,
            'module_key' => 'inventory',
        ]);

        $this->assertDatabaseHas('tenant_modules', [
            'tenant_id' => $tenant->id,
            'module_key' => 'master_data',
        ]);
    }

    public function test_super_admin_login_ignores_stale_intended_redirects(): void
    {
        DB::table('super_admins')->insert([
            'name' => 'Platform Owner',
            'email' => 'owner@platform.test',
            'password' => Hash::make('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withSession([
            'url.intended' => route('login'),
        ])->post('/super-admin/login', [
            'email' => 'owner@platform.test',
            'password' => 'password',
        ])->assertRedirect('/super-admin/dashboard');

        $this->assertAuthenticated('super_admin');
    }

    public function test_tenant_user_can_log_into_super_admin_without_being_sent_to_tenant_login(): void
    {
        DB::table('super_admins')->insert([
            'name' => 'Platform Owner',
            'email' => 'owner@platform.test',
            'password' => Hash::make('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var User $user */
        $user = User::factory()->create();

        $this->actingAs($user)->post('/super-admin/login', [
            'email' => 'owner@platform.test',
            'password' => 'password',
        ])->assertRedirect('/super-admin/dashboard');

        $this->assertAuthenticated();
        $this->assertAuthenticated('super_admin');
    }

    public function test_tenant_user_cannot_access_super_admin_backend(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/super-admin/tenants')
            ->assertRedirect('/super-admin/login');
    }

    public function test_disabled_modules_are_hidden_from_navigation_and_blocked_by_route_middleware(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'Sales Only Tenant',
            'code' => 'sales-only-tenant',
            'timezone' => 'Asia/Kathmandu',
            'currency_code' => 'NPR',
        ]);

        /** @var User $user */
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 0,
        ]);

        DB::table('tenant_modules')->insert([
            ['tenant_id' => $tenant->id, 'module_key' => 'sales', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenant->id, 'module_key' => 'ledger_reports', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenant->id, 'module_key' => 'master_data', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response
            ->assertOk()
            ->assertSee('Sales')
            ->assertSee('Add Sale')
            ->assertSee('Sales List')
            ->assertSee('Parties')
            ->assertSee('Accounts')
            ->assertDontSee('Add Purchase')
            ->assertDontSee('Purchase List')
            ->assertDontSee('Payments')
            ->assertDontSee('Employee Salary')
            ->assertDontSee('Items');

        $this->actingAs($user)
            ->get(route('sales.create'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('parties.index'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('purchases.index'))
            ->assertForbidden()
            ->assertSee('not enabled');
    }

    public function test_active_sales_and_purchase_routes_expand_the_matching_navigation_groups(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'Operations Tenant',
            'code' => 'operations-tenant',
            'timezone' => 'Asia/Kathmandu',
            'currency_code' => 'NPR',
        ]);

        /** @var User $user */
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 0,
        ]);

        DB::table('tenant_modules')->insert([
            ['tenant_id' => $tenant->id, 'module_key' => 'sales', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenant->id, 'module_key' => 'purchases', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenant->id, 'module_key' => 'master_data', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($user)
            ->get(route('sales.create'))
            ->assertOk()
            ->assertSee('data-nav-group="sales"', false)
            ->assertSee('data-nav-open="true"', false)
            ->assertSee('Add Sale');

        $this->actingAs($user)
            ->get(route('purchases.index'))
            ->assertOk()
            ->assertSee('data-nav-group="purchases"', false)
            ->assertSee('data-nav-open="true"', false)
            ->assertSee('Purchase List');
    }

    public function test_dashboard_hides_ledger_widgets_when_ledger_reports_module_is_disabled(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'No Ledger Tenant',
            'code' => 'no-ledger-tenant',
            'timezone' => 'Asia/Kathmandu',
            'currency_code' => 'NPR',
        ]);

        /** @var User $user */
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 0,
        ]);

        DB::table('tenant_modules')->insert([
            ['tenant_id' => $tenant->id, 'module_key' => 'sales', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenant->id, 'module_key' => 'master_data', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Total Receivable')
            ->assertDontSee('Total Payable')
            ->assertDontSee('Recent Payments')
            ->assertDontSee('Reports');
    }
}
