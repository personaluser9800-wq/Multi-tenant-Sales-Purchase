<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class TenantContextHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_owned_model_creation_without_context_or_explicit_tenant_id_fails(): void
    {
        Tenant::query()->create([
            'name' => 'Existing Tenant',
            'code' => 'existing-tenant',
            'timezone' => 'Asia/Kathmandu',
            'currency_code' => 'NPR',
        ]);

        app(TenantContext::class)->clear();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot create tenant-scoped record without tenant context or explicit tenant_id.');

        Party::query()->create([
            'name' => 'Contextless Party',
            'phone' => '9800000000',
        ]);
    }

    public function test_user_creation_without_context_no_longer_falls_back_to_first_tenant(): void
    {
        Tenant::query()->create([
            'name' => 'Existing Tenant',
            'code' => 'existing-tenant',
            'timezone' => 'Asia/Kathmandu',
            'currency_code' => 'NPR',
        ]);

        app(TenantContext::class)->clear();

        $user = User::query()->create([
            'name' => 'Contextless User',
            'phone' => 9811111111,
            'role' => 1,
            'email' => 'contextless@example.com',
            'password' => 'password',
        ]);

        $this->assertNull($user->tenant_id);
    }

    public function test_explicit_tenant_id_still_allows_controlled_tenant_owned_creation(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'Explicit Tenant',
            'code' => 'explicit-tenant',
            'timezone' => 'Asia/Kathmandu',
            'currency_code' => 'NPR',
        ]);

        app(TenantContext::class)->clear();

        $party = Party::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Explicit Party',
            'phone' => '9800000001',
        ]);

        $this->assertSame($tenant->id, $party->tenant_id);
    }
}
