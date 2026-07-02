<?php

namespace Tests\Feature;

use App\Helpers\DateHelper;
use App\Models\Account;
use App\Models\BadDebt;
use App\Models\BadDebtAllocation;
use App\Models\BadDebtRecovery;
use App\Models\Ledger;
use App\Models\Party;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\SaleBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BadDebtFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_party_bad_debt_write_off_creates_ledger_row_and_allocates_oldest_sales_first(): void
    {
        $user = User::factory()->create();
        $party = Party::query()->create(['name' => 'Bad Debt Customer']);
        $oldSale = $this->createReceivableSale($party, 100, '2083-01-01');
        $newSale = $this->createReceivableSale($party, 80, '2083-01-02');

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.store', $party), [
                'date_bs' => '2083-01-03',
                'amount' => '120',
                'notes' => 'Uncollectible balance',
            ])
            ->assertCreated()
            ->assertJsonPath('bad_debt.amount', '120.00');

        $badDebt = BadDebt::query()->firstOrFail();

        $this->assertDatabaseHas('bad_debts', [
            'id' => $badDebt->id,
            'party_id' => $party->id,
            'amount' => '120.00',
            'notes' => 'Uncollectible balance',
        ]);
        $this->assertDatabaseHas('bad_debt_allocations', [
            'bad_debt_id' => $badDebt->id,
            'sale_id' => $oldSale->id,
            'amount' => '100.00',
            'recovered_amount' => '0.00',
        ]);
        $this->assertDatabaseHas('bad_debt_allocations', [
            'bad_debt_id' => $badDebt->id,
            'sale_id' => $newSale->id,
            'amount' => '20.00',
            'recovered_amount' => '0.00',
        ]);
        $this->assertDatabaseHas('ledger', [
            'party_id' => $party->id,
            'type' => 'bad_debt',
            'ref_table' => 'bad_debts',
            'ref_id' => $badDebt->id,
            'dr_amount' => '0.00',
            'cr_amount' => '120.00',
        ]);
        $this->assertEqualsWithDelta(60.0, app(LedgerService::class)->partyBalance((string) $party->id), 0.01);
    }

    public function test_bad_debt_write_off_rejects_invalid_or_unallocatable_amounts(): void
    {
        $user = User::factory()->create();
        $party = Party::query()->create(['name' => 'Limited Customer']);
        $this->createReceivableSale($party, 100, '2083-01-01');

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.store', $party), [
                'date_bs' => '2083-01-02',
                'amount' => '0',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.store', $party), [
                'date_bs' => '2083-01-02',
                'amount' => '150',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $this->assertSame(0, BadDebt::query()->count());
        $this->assertSame(0, BadDebtAllocation::query()->count());
    }

    public function test_bad_debt_write_off_rejects_non_receivable_or_non_sale_balances(): void
    {
        $user = User::factory()->create();

        $payableParty = Party::query()->create([
            'name' => 'Payable Party',
            'opening_balance' => 100,
            'opening_balance_side' => 'cr',
            'opening_balance_date' => DateHelper::toDateInt('2083-01-01'),
        ]);
        app(LedgerService::class)->syncPartyOpeningBalance($payableParty);

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.store', $payableParty), [
                'date_bs' => '2083-01-02',
                'amount' => '25',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $openingOnlyParty = Party::query()->create([
            'name' => 'Opening Only Party',
            'opening_balance' => 100,
            'opening_balance_side' => 'dr',
            'opening_balance_date' => DateHelper::toDateInt('2083-01-01'),
        ]);
        app(LedgerService::class)->syncPartyOpeningBalance($openingOnlyParty);

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.store', $openingOnlyParty), [
                'date_bs' => '2083-01-02',
                'amount' => '25',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $this->assertSame(0, BadDebt::query()->count());
    }

    public function test_sale_pages_reflect_written_off_amount_and_reduced_due(): void
    {
        $user = User::factory()->create();
        $party = Party::query()->create(['name' => 'Written Off Customer']);
        $sale = $this->createReceivableSale($party, 100, '2083-01-01');

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.store', $party), [
                'date_bs' => '2083-01-02',
                'amount' => '60',
            ])
            ->assertCreated();

        $this
            ->actingAs($user)
            ->get(route('sales.index', ['party_id' => $party->id]))
            ->assertOk()
            ->assertSee('Written Off 60.00')
            ->assertSee('Due 40.00');

        $this
            ->actingAs($user)
            ->get(route('sales.show', $sale))
            ->assertOk()
            ->assertSee('Written Off 60.00')
            ->assertSee('Remaining Due 40.00');
    }

    public function test_bad_debt_recovery_creates_payment_recovery_row_and_preserves_party_balance(): void
    {
        $user = User::factory()->create();
        $cash = Account::query()->create(['name' => 'Cash Account', 'type' => 'cash']);
        $party = Party::query()->create(['name' => 'Recovery Customer']);
        $sale = $this->createReceivableSale($party, 100, '2083-01-01');

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.store', $party), [
                'date_bs' => '2083-01-02',
                'amount' => '100',
            ])
            ->assertCreated();

        $badDebt = BadDebt::query()->firstOrFail();

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.recoveries.store', [$party, $badDebt]), [
                'date_bs' => '2083-01-03',
                'account_id' => $cash->id,
                'amount' => '30',
                'cheque_number' => 'QR-1001',
                'notes' => 'QR recovery',
            ])
            ->assertCreated()
            ->assertJsonPath('recovery.amount', '30.00');

        $payment = Payment::query()->firstOrFail();
        $recovery = BadDebtRecovery::query()->firstOrFail();

        $this->assertSame($payment->id, $recovery->payment_id);
        $this->assertSame('received', $payment->type);
        $this->assertNull($payment->sale_id);
        $this->assertSame('QR-1001', $payment->cheque_number);
        $this->assertEqualsWithDelta(0.0, app(LedgerService::class)->partyBalance((string) $party->id), 0.01);
        $this->assertDatabaseHas('ledger', [
            'party_id' => $party->id,
            'type' => 'bad_debt_recovery',
            'ref_table' => 'bad_debt_recoveries',
            'ref_id' => $recovery->id,
            'dr_amount' => '30.00',
            'cr_amount' => '0.00',
        ]);

        app(SaleBalanceService::class)->attachToSale($sale->refresh());
        $this->assertEqualsWithDelta(70.0, (float) $sale->written_off_amount, 0.01);
        $this->assertEqualsWithDelta(30.0, (float) $sale->recovered_bad_debt_amount, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $sale->remaining_amount, 0.01);

        $this
            ->actingAs($user)
            ->get(route('payments.index', ['party_id' => $party->id]))
            ->assertOk()
            ->assertSee('Bad Debt Recovery #'.$recovery->id);

        $this
            ->actingAs($user)
            ->get(route('payments.show', $payment))
            ->assertOk()
            ->assertSee('Bad Debt Recovery #'.$recovery->id)
            ->assertSee('Reference / Transaction ID');
    }

    public function test_partial_bad_debt_recovery_does_not_double_count_received_cash(): void
    {
        $user = User::factory()->create();
        $cash = Account::query()->create(['name' => 'Cash Account', 'type' => 'cash']);
        $party = Party::query()->create(['name' => 'Partial Recovery Customer']);
        $sale = $this->createReceivableSale($party, 100, '2083-01-01');

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.store', $party), [
                'date_bs' => '2083-01-02',
                'amount' => '60',
            ])
            ->assertCreated();

        $badDebt = BadDebt::query()->firstOrFail();

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.recoveries.store', [$party, $badDebt]), [
                'date_bs' => '2083-01-03',
                'account_id' => $cash->id,
                'amount' => '30',
            ])
            ->assertCreated();

        app(SaleBalanceService::class)->attachToSale($sale->refresh());

        $this->assertEqualsWithDelta(30.0, (float) $sale->received_amount, 0.01);
        $this->assertEqualsWithDelta(30.0, (float) $sale->written_off_amount, 0.01);
        $this->assertEqualsWithDelta(30.0, (float) $sale->recovered_bad_debt_amount, 0.01);
        $this->assertEqualsWithDelta(40.0, (float) $sale->remaining_amount, 0.01);
        $this->assertEqualsWithDelta(40.0, app(LedgerService::class)->partyBalance((string) $party->id), 0.01);
    }

    public function test_bad_debt_recovery_rejects_amount_above_unrecovered_balance(): void
    {
        $user = User::factory()->create();
        $cash = Account::query()->create(['name' => 'Cash Account', 'type' => 'cash']);
        $party = Party::query()->create(['name' => 'Over Recovery Customer']);
        $this->createReceivableSale($party, 50, '2083-01-01');

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.store', $party), [
                'date_bs' => '2083-01-02',
                'amount' => '50',
            ])
            ->assertCreated();

        $badDebt = BadDebt::query()->firstOrFail();

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.recoveries.store', [$party, $badDebt]), [
                'date_bs' => '2083-01-03',
                'account_id' => $cash->id,
                'amount' => '60',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, BadDebtRecovery::query()->count());
    }

    public function test_recovery_linked_payments_cannot_be_deleted_or_mass_edited(): void
    {
        $user = User::factory()->create(['role' => 0]);
        $cash = Account::query()->create(['name' => 'Cash Account', 'type' => 'cash']);
        $party = Party::query()->create(['name' => 'Locked Recovery Customer']);
        $this->createReceivableSale($party, 75, '2083-01-01');

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.store', $party), [
                'date_bs' => '2083-01-02',
                'amount' => '75',
            ])
            ->assertCreated();

        $badDebt = BadDebt::query()->firstOrFail();

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.recoveries.store', [$party, $badDebt]), [
                'date_bs' => '2083-01-03',
                'account_id' => $cash->id,
                'amount' => '25',
            ])
            ->assertCreated();

        $payment = Payment::query()->firstOrFail();

        $this
            ->actingAs($user)
            ->delete(route('payments.destroy', $payment))
            ->assertRedirect(route('payments.show', $payment))
            ->assertSessionHas('error', 'Bad debt recovery payments cannot be edited or deleted directly.');

        $this
            ->actingAs($user)
            ->patchJson(route('payments.mass.rows.update', $payment), [
                'date_bs' => '2083-01-04',
                'party_id' => $party->id,
                'account_id' => $cash->id,
                'type' => 'received',
                'amount' => '20',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment');

        $this->assertDatabaseHas('payments', ['id' => $payment->id]);
    }

    public function test_party_show_and_ledger_render_bad_debt_summary_and_actions(): void
    {
        $user = User::factory()->create();
        Account::query()->create(['name' => 'Cash Account', 'type' => 'cash']);
        $party = Party::query()->create(['name' => 'Renderable Bad Debt Customer']);
        $this->createReceivableSale($party, 90, '2083-01-01');

        $this
            ->actingAs($user)
            ->postJson(route('parties.bad-debts.store', $party), [
                'date_bs' => '2083-01-02',
                'amount' => '40',
                'notes' => 'Render check',
            ])
            ->assertCreated();

        $this
            ->actingAs($user)
            ->get(route('parties.show', $party))
            ->assertOk()
            ->assertSee('Open Bad Debt')
            ->assertSee('40.00')
            ->assertSee('Manage Bad Debt');

        $this
            ->actingAs($user)
            ->get(route('parties.ledger', $party))
            ->assertOk()
            ->assertSee('Write Off Bad Debt')
            ->assertSee('Recover Bad Debt')
            ->assertSee('Bad Debt Write-Off')
            ->assertSee('Render check')
            ->assertSee('bad-debt-form', false)
            ->assertSee('bad-debt-recovery-form', false);
    }

    private function createReceivableSale(Party $party, float $total, string $bsDate): Sale
    {
        $sale = Sale::query()->create([
            'party_id' => $party->id,
            'total' => $total,
            'status' => Sale::STATUS_ACTIVE,
            'date' => DateHelper::toDateInt($bsDate),
        ]);

        app(LedgerService::class)->recordSale($sale);

        return $sale;
    }
}
