<?php

namespace Tests\Feature;

use App\Helpers\DateHelper;
use App\Models\Account;
use App\Models\Item;
use App\Models\Party;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListStatePreservationTest extends TestCase
{
    use RefreshDatabase;

    public function test_item_update_returns_to_filtered_list_context(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $item = Item::query()->create([
            'name' => 'Notebook',
            'qty' => 0,
            'rate' => 100,
            'cost_price' => 80,
        ]);

        $returnUrl = route('items.index', ['keyword' => 'note', 'page' => 2]);

        $this->actingAs($user)
            ->patch(route('items.update', $item), [
                'return_url' => $returnUrl,
                'name' => 'Notebook Updated',
                'qty' => '0',
                'rate' => '120',
                'cost_price' => '90',
            ])
            ->assertRedirect($returnUrl);
    }

    public function test_external_return_url_is_ignored_for_list_actions(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $item = Item::query()->create([
            'name' => 'Unsafe Redirect Item',
            'qty' => 0,
            'rate' => 100,
            'cost_price' => 80,
        ]);

        $this->actingAs($user)
            ->patch(route('items.update', $item), [
                'return_url' => 'https://evil.example/steal',
                'name' => 'Safe Redirect Item',
                'qty' => '0',
                'rate' => '120',
                'cost_price' => '90',
            ])
            ->assertRedirect(route('items.index'));
    }

    public function test_blocked_account_delete_preserves_filtered_list_context(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 0]);

        $account = Account::query()->create([
            'name' => 'Filtered Cash',
            'type' => 'cash',
        ]);

        $party = Party::query()->create([
            'name' => 'Account Party',
            'phone' => null,
        ]);

        Payment::query()->create([
            'party_id' => $party->id,
            'account_id' => $account->id,
            'amount' => 100,
            'type' => 'received',
            'date' => DateHelper::currentBsInt(),
        ]);

        $returnUrl = route('accounts.index', ['keyword' => 'cash', 'page' => 3]);

        $this->actingAs($admin)
            ->delete(route('accounts.destroy', $account), ['return_url' => $returnUrl])
            ->assertRedirect($returnUrl);
    }

    public function test_sale_and_purchase_cancel_preserve_filtered_list_context(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 0]);

        $saleParty = Party::query()->create([
            'name' => 'Sale List Party',
            'phone' => null,
        ]);

        $purchaseParty = Party::query()->create([
            'name' => 'Purchase List Party',
            'phone' => null,
        ]);

        $sale = app(SaleService::class)->create([
            'party_id' => $saleParty->id,
            'date' => DateHelper::currentBsInt(),
            'items' => [
                [
                    'line_type' => 'general',
                    'description' => 'Filtered sale',
                    'qty' => 1,
                    'rate' => 100,
                ],
            ],
            'payments' => [],
        ]);

        $purchase = app(PurchaseService::class)->create([
            'party_id' => $purchaseParty->id,
            'date' => DateHelper::currentBsInt(),
            'items' => [
                [
                    'line_type' => 'general',
                    'description' => 'Filtered purchase',
                    'qty' => 1,
                    'rate' => 200,
                ],
            ],
            'payments' => [],
        ]);

        $saleReturnUrl = route('sales.index', [
            'party_id' => $saleParty->id,
            'keyword' => 'Filtered',
            'show_cancelled' => 1,
            'page' => 4,
        ]);

        $purchaseReturnUrl = route('purchases.index', [
            'party_id' => $purchaseParty->id,
            'keyword' => 'Filtered',
            'show_cancelled' => 1,
            'page' => 5,
        ]);

        $this->actingAs($admin)
            ->delete(route('sales.destroy', $sale), ['return_url' => $saleReturnUrl])
            ->assertRedirect($saleReturnUrl);

        $this->actingAs($admin)
            ->delete(route('purchases.destroy', $purchase), ['return_url' => $purchaseReturnUrl])
            ->assertRedirect($purchaseReturnUrl);
    }

    public function test_payment_created_from_filtered_sale_list_returns_to_same_list(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $account = Account::query()->create([
            'name' => 'Cash',
            'type' => 'cash',
        ]);

        $party = Party::query()->create([
            'name' => 'Payment List Party',
            'phone' => null,
        ]);

        $sale = Sale::query()->create([
            'party_id' => $party->id,
            'total' => 300,
            'date' => DateHelper::currentBsInt(),
        ]);

        $returnUrl = route('sales.index', ['party_id' => $party->id, 'keyword' => 'Payment', 'page' => 2]);

        $this->actingAs($user)
            ->post(route('payments.store'), [
                'return_url' => $returnUrl,
                'party_id' => $party->id,
                'account_id' => $account->id,
                'amount' => '300',
                'type' => 'received',
                'sale_id' => $sale->id,
                'date_bs' => DateHelper::getCurrentBS(),
            ])
            ->assertRedirect($returnUrl);
    }

    public function test_settings_user_delete_preserves_search_context(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 0]);

        $normalUser = User::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'role' => 1,
            'name' => 'Filtered User',
        ]);

        $returnUrl = route('settings.index', ['keyword' => 'Filtered']);

        $this->actingAs($admin)
            ->delete(route('settings.users.destroy', $normalUser), ['return_url' => $returnUrl])
            ->assertRedirect($returnUrl);
    }
}
