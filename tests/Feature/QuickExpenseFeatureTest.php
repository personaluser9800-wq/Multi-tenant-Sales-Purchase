<?php

namespace Tests\Feature;

use App\Helpers\DateHelper;
use App\Models\Account;
use App\Models\BillLineItem;
use App\Models\ExpenseCategory;
use App\Models\Ledger;
use App\Models\Party;
use App\Models\Purchase;
use App\Models\User;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuickExpenseFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_expense_create_page_renders_required_fields_without_party_selection(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        Account::query()->create([
            'name' => 'Cash Account',
            'type' => 'cash',
        ]);

        ExpenseCategory::query()->create([
            'name' => 'Office Expense',
            ExpenseCategory::parentColumn() => null,
        ]);

        $this->actingAs($user)
            ->get(route('quick-expenses.create'))
            ->assertOk()
            ->assertSee('Quick Expense')
            ->assertSee('Expense Category')
            ->assertSee('Payment Method')
            ->assertSee('Office Expense')
            ->assertDontSee('name="party_id"', false);
    }

    public function test_quick_expense_creates_cash_party_purchase_expense_line_payment_and_ledgers(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $account = Account::query()->create([
            'name' => 'Cash Account',
            'type' => 'cash',
        ]);

        $category = ExpenseCategory::query()->create([
            'name' => 'Office Expense',
            ExpenseCategory::parentColumn() => null,
        ]);

        $this->actingAs($user)
            ->post(route('quick-expenses.store'), [
                'date_bs' => DateHelper::getCurrentBS(),
                'expense_category_id' => $category->id,
                'description' => 'Printer paper',
                'amount' => '1250.50',
                'account_id' => $account->id,
                'cheque_number' => 'REF-100',
            ])
            ->assertRedirect(route('quick-expenses.create'));

        $cashParty = Party::query()->where('is_cash', true)->firstOrFail();
        $this->assertSame(Party::CASH_PARTY_NAME, $cashParty->name);

        $purchase = Purchase::query()->with(['items', 'payments'])->firstOrFail();
        $this->assertSame($cashParty->id, $purchase->party_id);
        $this->assertEqualsWithDelta(1250.50, (float) $purchase->total, 0.01);
        $this->assertCount(1, $purchase->items);
        $this->assertCount(1, $purchase->payments);

        $line = $purchase->items->first();
        $this->assertSame('expense', $line->line_type);
        $this->assertSame($category->id, $line->expense_category_id);
        $this->assertTrue((bool) $line->is_quick_expense);
        $this->assertEqualsWithDelta(1.0, (float) $line->qty, 0.0001);
        $this->assertEqualsWithDelta(1250.50, (float) $line->rate, 0.01);
        $this->assertEqualsWithDelta(1250.50, (float) $line->total, 0.01);

        $payment = $purchase->payments->first();
        $this->assertSame($purchase->id, $payment->purchase_id);
        $this->assertSame($cashParty->id, $payment->party_id);
        $this->assertSame('given', $payment->type);
        $this->assertSame($account->id, $payment->account_id);
        $this->assertEqualsWithDelta(1250.50, (float) $payment->amount, 0.01);
        $this->assertSame('REF-100', $payment->cheque_number);

        $this->assertSame(1, Ledger::query()->where('ref_table', 'purchases')->where('ref_id', $purchase->id)->count());
        $this->assertSame(2, Ledger::query()->where('ref_table', 'payments')->where('ref_id', $payment->id)->count());
    }

    public function test_quick_expense_validation_requires_core_fields(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('quick-expenses.store'), [
                'date_bs' => '2083-99-99',
                'amount' => '0',
            ])
            ->assertSessionHasErrors([
                'date_bs',
                'expense_category_id',
                'amount',
                'account_id',
            ]);
    }

    public function test_expense_report_filters_quick_purchase_category_and_excludes_cancelled(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $cash = Account::query()->create([
            'name' => 'Cash',
            'type' => 'cash',
        ]);

        $bank = Account::query()->create([
            'name' => 'Bank',
            'type' => 'bank',
        ]);

        $travel = ExpenseCategory::query()->create([
            'name' => 'Travel',
            ExpenseCategory::parentColumn() => null,
        ]);

        $rent = ExpenseCategory::query()->create([
            'name' => 'Rent',
            ExpenseCategory::parentColumn() => null,
        ]);

        $dateBs = DateHelper::adToBs('2026-04-15');

        $this->actingAs($user)
            ->post(route('quick-expenses.store'), [
                'date_bs' => $dateBs,
                'expense_category_id' => $travel->id,
                'description' => 'Taxi',
                'amount' => '500',
                'account_id' => $cash->id,
            ])
            ->assertRedirect(route('quick-expenses.create'));

        $vendor = Party::query()->create([
            'name' => 'Manual Vendor',
            'phone' => null,
        ]);

        app(PurchaseService::class)->create([
            'party_id' => $vendor->id,
            'date' => DateHelper::toDateInt($dateBs),
            'items' => [
                [
                    'line_type' => 'expense',
                    'expense_category_id' => $rent->id,
                    'description' => 'Office rent',
                    'qty' => 1,
                    'rate' => 1000,
                ],
            ],
            'payments' => [
                [
                    'account_id' => $bank->id,
                    'amount' => 1000,
                ],
            ],
        ]);

        $cancelled = Purchase::query()->create([
            'party_id' => $vendor->id,
            'total' => 900,
            'status' => Purchase::STATUS_CANCELLED,
            'date' => DateHelper::toDateInt($dateBs),
        ]);

        $cancelled->items()->create([
            'bill_type' => 'purchase',
            'line_type' => 'expense',
            'expense_category_id' => $travel->id,
            'qty' => 1,
            'rate' => 900,
        ]);

        $allResponse = $this->actingAs($user)->get(route('reports.expenses', [
            'from_date_bs' => $dateBs,
            'to_date_bs' => $dateBs,
            'source' => 'all',
        ]));

        $allResponse
            ->assertOk()
            ->assertViewHas('expenseRows', fn ($rows): bool => $rows->count() === 2)
            ->assertViewHas('summary', fn (array $summary): bool => (float) $summary['total_amount'] === 1500.0 && (float) $summary['quick_amount'] === 500.0);

        $quickResponse = $this->actingAs($user)->get(route('reports.expenses', [
            'from_date_bs' => $dateBs,
            'to_date_bs' => $dateBs,
            'source' => 'quick',
        ]));

        $quickResponse
            ->assertOk()
            ->assertViewHas('expenseRows', fn ($rows): bool => $rows->count() === 1
                && $rows->first()['category_name'] === 'Travel'
                && $rows->first()['payment_method'] === 'Cash');

        $purchaseResponse = $this->actingAs($user)->get(route('reports.expenses', [
            'from_date_bs' => $dateBs,
            'to_date_bs' => $dateBs,
            'source' => 'purchase',
            'expense_category_id' => $rent->id,
        ]));

        $purchaseResponse
            ->assertOk()
            ->assertViewHas('expenseRows', fn ($rows): bool => $rows->count() === 1
                && $rows->first()['category_name'] === 'Rent'
                && $rows->first()['payment_method'] === 'Bank');

        $this->assertSame(1, BillLineItem::query()->where('is_quick_expense', true)->count());
    }
}
