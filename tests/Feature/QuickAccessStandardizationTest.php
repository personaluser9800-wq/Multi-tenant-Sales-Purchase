<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QuickAccessStandardizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_access_hooks_exist_on_report_filters(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['ledger_reports', 'sales', 'purchases', 'inventory']);

        $this->actingAs($user)
            ->get(route('reports.sales'))
            ->assertOk()
            ->assertSee('data-party-select-id="sales-report-party-filter"', false)
            ->assertSee('data-quick-party-hide-opening="true"', false);

        $this->actingAs($user)
            ->get(route('reports.purchases'))
            ->assertOk()
            ->assertSee('data-party-select-id="purchase-report-party-filter"', false)
            ->assertSee('data-quick-party-hide-opening="true"', false);

        $this->actingAs($user)
            ->get(route('reports.stock-ledger'))
            ->assertOk()
            ->assertSee('data-item-select-id="stock-ledger-item-filter"', false);
    }

    public function test_quick_access_hooks_exist_on_payment_forms(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['payments', 'master_data']);

        $this->actingAs($user)
            ->get(route('payments.create'))
            ->assertOk()
            ->assertSee('data-party-select-id="payment-party-select"', false)
            ->assertSee('data-quick-party-hide-opening="true"', false);

        $this->actingAs($user)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSee('data-party-select-id="payments-filter-party-select"', false)
            ->assertSee('data-quick-party-hide-opening="true"', false);
    }

    public function test_quick_access_hooks_exist_on_mass_payment_entry_pages(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['payments', 'master_data']);

        $this->actingAs($user)
            ->get(route('payments.mass.create'))
            ->assertOk()
            ->assertSee('data-party-select-id="mass-unified-draft-party-select"', false)
            ->assertSee('id="mass-unified-draft-party-select"', false);
    }

    private function enableModules(User $user, array $modules): void
    {
        DB::table('tenant_modules')->insert(
            collect($modules)
                ->unique()
                ->map(fn (string $module) => [
                    'tenant_id' => $user->tenant_id,
                    'module_key' => $module,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
                ->all()
        );
    }
}
