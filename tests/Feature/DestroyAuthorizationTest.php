<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Party;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DestroyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_cannot_delete_financial_records(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['role' => 1]);

        $party = Party::query()->create([
            'name' => 'Protected Party',
            'phone' => null,
        ]);

        $account = Account::query()->create([
            'name' => 'Cash',
            'type' => 'cash',
        ]);

        $sale = Sale::query()->create([
            'party_id' => $party->id,
            'total' => 100,
        ]);

        $purchase = Purchase::query()->create([
            'party_id' => $party->id,
            'total' => 100,
        ]);

        $payment = Payment::query()->create([
            'party_id' => $party->id,
            'amount' => 50,
            'type' => 'received',
            'account_id' => $account->id,
            'sale_id' => null,
            'purchase_id' => null,
        ]);

        $this->actingAs($user)
            ->delete(route('parties.destroy', $party))
            ->assertForbidden();

        $this->actingAs($user)
            ->delete(route('sales.destroy', $sale))
            ->assertForbidden();

        $this->actingAs($user)
            ->delete(route('purchases.destroy', $purchase))
            ->assertForbidden();

        $this->actingAs($user)
            ->delete(route('payments.destroy', $payment))
            ->assertForbidden();

        $this->actingAs($user)
            ->delete(route('accounts.destroy', $account))
            ->assertForbidden();
    }

    public function test_admin_can_delete_party(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 0]);

        $party = Party::query()->create([
            'name' => 'Delete Allowed Party',
            'phone' => null,
        ]);

        $this->actingAs($admin)
            ->delete(route('parties.destroy', $party))
            ->assertRedirect(route('parties.index'));

        $this->assertDatabaseMissing('parties', [
            'id' => $party->id,
        ]);
    }

    public function test_admin_cannot_delete_party_with_active_financial_records(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 0]);

        app(LedgerService::class)->ensureCompatibilitySchema();

        $party = Party::query()->create([
            'name' => 'Active History Party',
            'phone' => null,
            'tenant_id' => $admin->tenant_id,
        ]);

        $account = Account::query()->create([
            'name' => 'Delete Check Cash',
            'type' => 'cash',
            'tenant_id' => $admin->tenant_id,
        ]);

        Sale::query()->create([
            'party_id' => $party->id,
            'tenant_id' => $admin->tenant_id,
            'total' => 100,
            'status' => Sale::STATUS_ACTIVE,
        ]);

        Payment::query()->create([
            'party_id' => $party->id,
            'tenant_id' => $admin->tenant_id,
            'amount' => 50,
            'type' => 'received',
            'account_id' => $account->id,
            'sale_id' => null,
            'purchase_id' => null,
        ]);

        $this->actingAs($admin)
            ->delete(route('parties.destroy', $party))
            ->assertRedirect(route('parties.index'))
            ->assertSessionHas('error', 'This party has active transaction history and cannot be deleted.');

        $this->assertDatabaseHas('parties', [
            'id' => $party->id,
        ]);
    }

    public function test_admin_can_delete_party_when_only_cancelled_history_remains(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 0]);

        app(LedgerService::class)->ensureCompatibilitySchema();

        $party = Party::query()->create([
            'name' => 'Cancelled History Party',
            'phone' => null,
            'tenant_id' => $admin->tenant_id,
        ]);

        $account = Account::query()->create([
            'name' => 'Cancelled History Cash',
            'type' => 'cash',
            'tenant_id' => $admin->tenant_id,
        ]);

        $cancelledSale = Sale::query()->create([
            'party_id' => $party->id,
            'tenant_id' => $admin->tenant_id,
            'total' => 120,
            'status' => Sale::STATUS_CANCELLED,
        ]);

        $cancelledPurchase = Purchase::query()->create([
            'party_id' => $party->id,
            'tenant_id' => $admin->tenant_id,
            'total' => 90,
            'status' => Purchase::STATUS_CANCELLED,
        ]);

        $deletedSalePayment = Payment::query()->create([
            'party_id' => $party->id,
            'tenant_id' => $admin->tenant_id,
            'amount' => 30,
            'type' => 'received',
            'account_id' => $account->id,
            'sale_id' => $cancelledSale->id,
            'purchase_id' => null,
        ]);
        $deletedSalePayment->delete();

        $deletedPurchasePayment = Payment::query()->create([
            'party_id' => $party->id,
            'tenant_id' => $admin->tenant_id,
            'amount' => 20,
            'type' => 'given',
            'account_id' => $account->id,
            'sale_id' => null,
            'purchase_id' => $cancelledPurchase->id,
        ]);
        $deletedPurchasePayment->delete();

        $deletedStandalonePayment = Payment::query()->create([
            'party_id' => $party->id,
            'tenant_id' => $admin->tenant_id,
            'amount' => 10,
            'type' => 'received',
            'account_id' => $account->id,
            'sale_id' => null,
            'purchase_id' => null,
        ]);
        $deletedStandalonePayment->delete();

        $this->actingAs($admin)
            ->delete(route('parties.destroy', $party))
            ->assertRedirect(route('parties.index'))
            ->assertSessionHas('success', 'Party deleted successfully.');

        $this->assertDatabaseMissing('parties', [
            'id' => $party->id,
        ]);
        $this->assertDatabaseHas('sales', [
            'id' => $cancelledSale->id,
            'party_id' => null,
            'status' => Sale::STATUS_CANCELLED,
        ]);
        $this->assertDatabaseHas('purchases', [
            'id' => $cancelledPurchase->id,
            'party_id' => null,
            'status' => Purchase::STATUS_CANCELLED,
        ]);
        $this->assertSoftDeleted('payments', [
            'id' => $deletedSalePayment->id,
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $deletedSalePayment->id,
            'party_id' => null,
        ]);
        $this->assertSoftDeleted('payments', [
            'id' => $deletedPurchasePayment->id,
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $deletedPurchasePayment->id,
            'party_id' => null,
        ]);
        $this->assertSoftDeleted('payments', [
            'id' => $deletedStandalonePayment->id,
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $deletedStandalonePayment->id,
            'party_id' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('sales.index', ['show_cancelled' => 1]))
            ->assertOk()
            ->assertSee('Unknown Party');

        $this->actingAs($admin)
            ->get(route('purchases.index', ['show_cancelled' => 1]))
            ->assertOk()
            ->assertSee('Unknown Party');

        $this->actingAs($admin)
            ->get(route('sales.show', $cancelledSale))
            ->assertOk()
            ->assertSee('Unknown Party');

        $this->actingAs($admin)
            ->get(route('purchases.show', $cancelledPurchase))
            ->assertOk()
            ->assertSee('Unknown Party');
    }
}
