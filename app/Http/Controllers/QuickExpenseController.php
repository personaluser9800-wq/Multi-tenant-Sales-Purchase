<?php

namespace App\Http\Controllers;

use App\Helpers\DateHelper;
use App\Http\Requests\StoreQuickExpenseRequest;
use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\Purchase;
use App\Services\CashPartyService;
use App\Services\LedgerService;
use App\Services\PurchaseService;
use App\Services\TenantFeatureService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class QuickExpenseController extends Controller
{
    public function __construct(
        private readonly CashPartyService $cashParty,
        private readonly LedgerService $ledger,
        private readonly PurchaseService $purchases,
        private readonly TenantFeatureService $features,
    ) {}

    public function create(): View
    {
        $this->authorize('create', Purchase::class);
        $this->ensurePaymentsEnabled();
        $this->ledger->ensureCompatibilitySchema();

        $accounts = Account::query()
            ->orderByRaw("case when type = 'cash' then 0 else 1 end")
            ->orderBy('name')
            ->get();

        return view('quick-expenses.create', [
            'accounts' => $accounts,
            'hasAccounts' => $accounts->isNotEmpty(),
            'accountsCreateUrl' => route('accounts.create'),
            'expenseCategories' => ExpenseCategory::query()->orderBy('name')->get(['id', 'name', 'parent_id']),
            'defaultCashAccountId' => $accounts->firstWhere('type', 'cash')?->id,
            'currentBsDate' => DateHelper::getCurrentBS(),
            'currentBsDateInt' => DateHelper::currentBsInt(),
        ]);
    }

    public function store(StoreQuickExpenseRequest $request): RedirectResponse
    {
        $this->authorize('create', Purchase::class);
        $this->ensurePaymentsEnabled();
        $this->ledger->ensureCompatibilitySchema();

        $validated = $request->validated();
        $cashParty = $this->cashParty->ensureTenantCashParty((int) $request->user()->tenant_id);
        $amount = round((float) $validated['amount'], 2);

        $purchase = $this->purchases->create([
            'party_id' => $cashParty->id,
            'date' => DateHelper::toDateInt($validated['date_bs']),
            'items' => [
                [
                    'line_type' => 'expense',
                    'description' => $validated['description'] ?? null,
                    'expense_category_id' => $validated['expense_category_id'],
                    'is_quick_expense' => true,
                    'qty' => 1,
                    'rate' => $amount,
                ],
            ],
            'payments' => [
                [
                    'account_id' => $validated['account_id'],
                    'amount' => $amount,
                    'cheque_number' => $validated['cheque_number'] ?? null,
                ],
            ],
        ]);

        return redirect()
            ->route('quick-expenses.create')
            ->with('success', 'Quick expense saved successfully. Purchase #'.$purchase->id.' was fully paid.');
    }

    private function ensurePaymentsEnabled(): void
    {
        abort_unless($this->features->tenantHasModule(request()->user(), 'payments'), 403, 'Payments module is required for Quick Expense.');
    }
}
