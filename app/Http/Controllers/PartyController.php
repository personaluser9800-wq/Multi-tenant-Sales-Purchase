<?php

namespace App\Http\Controllers;

use App\Helpers\DateHelper;
use App\Http\Requests\StorePartyRequest;
use App\Http\Requests\UpdatePartyOpeningBalanceRequest;
use App\Models\Account;
use App\Models\Ledger;
use App\Models\Party;
use App\Models\Purchase;
use App\Models\Sale;
use App\Services\BadDebtService;
use App\Services\LedgerService;
use App\Services\PartyCacheService;
use App\Services\SaleBalanceService;
use App\Services\TenantFeatureService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class PartyController extends Controller
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly PartyCacheService $partyCache,
        private readonly BadDebtService $badDebts,
        private readonly SaleBalanceService $saleBalances,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Party::class);
        $this->ledger->ensureCompatibilitySchema();

        $filters = $request->validate([
            'keyword' => ['nullable', 'string', 'max:255'],
        ]);

        $parties = Party::query()
            ->when($filters['keyword'] ?? null, function ($query, $keyword) {
                $term = '%'.trim((string) $keyword).'%';

                $query->where(function ($subQuery) use ($term) {
                    $subQuery
                        ->where('name', 'like', $term)
                        ->orWhere('phone', 'like', $term)
                        ->orWhere('address', 'like', $term);
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $partyIds = $parties->getCollection()->pluck('id')->all();
        $ledgerBalances = empty($partyIds)
            ? collect()
            : Ledger::query()
                ->whereIn('party_id', $partyIds)
                ->selectRaw('party_id, COALESCE(SUM(dr_amount) - SUM(cr_amount), 0) as balance')
                ->groupBy('party_id')
                ->pluck('balance', 'party_id');

        $parties->setCollection(
            $parties->getCollection()->map(function (Party $party) use ($ledgerBalances) {
                $party->balance = (float) ($ledgerBalances[$party->id] ?? 0);

                return $party;
            })
        );

        return view('parties.index', [
            'parties' => $parties,
            'filters' => [
                'keyword' => $filters['keyword'] ?? null,
            ],
        ]);
    }

    public function store(StorePartyRequest $request): RedirectResponse|JsonResponse
    {
        $this->authorize('create', Party::class);
        $this->ledger->ensureCompatibilitySchema();

        $validated = $request->validated();

        $validated['opening_balance'] = (float) ($validated['opening_balance'] ?? 0);
        $validated['opening_balance_side'] = $validated['opening_balance_side'] ?? 'dr';
        $validated['opening_balance_date'] = filled($validated['opening_balance_date_bs'] ?? null)
            ? DateHelper::toDateInt((string) $validated['opening_balance_date_bs'])
            : DateHelper::currentBsInt();
        unset($validated['opening_balance_date_bs']);

        $party = Party::query()->create($validated);
        $this->ledger->syncPartyOpeningBalance($party);

        $this->partyCache->refreshAll();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => 'Party created successfully.',
                'party' => [
                    'id' => $party->id,
                    'name' => $party->name,
                    'phone' => $party->phone,
                    'address' => $party->address,
                    'opening_balance' => (float) ($party->opening_balance ?? 0),
                    'opening_balance_side' => $party->opening_balance_side,
                    'opening_balance_date' => (int) ($party->opening_balance_date ?? DateHelper::currentBsInt()),
                ],
            ], 201);
        }

        return redirect()
            ->route('parties.show', $party)
            ->with('success', 'Party created successfully.');
    }

    public function show(Party $party): View
    {
        $this->authorize('view', $party);
        $this->ledger->ensureCompatibilitySchema();

        return view('parties.show', [
            'party' => $party->loadCount(['sales', 'purchases', 'payments']),
            'balance' => $this->ledger->partyBalance($party->id),
            'openingBalanceSigned' => $this->openingSigned((float) ($party->opening_balance ?? 0), $party->opening_balance_side ?? 'dr'),
        ] + $this->badDebts->summaryForParty($party));
    }

    public function ledgerStatement(Request $request, Party $party): View
    {
        $this->authorize('view', $party);
        $this->ledger->ensureCompatibilitySchema();

        $filters = $request->validate([
            'from_date_bs' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            'to_date_bs' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
        ]);

        try {
            [$fromBsInt, $toBsInt] = DateHelper::getBsIntRangeFromFilters($filters['from_date_bs'] ?? null, $filters['to_date_bs'] ?? null);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'from_date_bs' => $exception->getMessage(),
                'to_date_bs' => $exception->getMessage(),
            ]);
        }

        $query = Ledger::query()->where('party_id', $party->id);

        $openingBalance = $fromBsInt
            ? ((clone $query)
                ->where('date', '<', $fromBsInt)
                ->selectRaw('COALESCE(SUM(dr_amount) - SUM(cr_amount), 0) as balance')
                ->value('balance') ?? 0)
            : 0;

        $ledgerRows = (clone $query)
            ->when($fromBsInt, fn ($builder) => $builder->where('date', '>=', $fromBsInt))
            ->when($toBsInt, fn ($builder) => $builder->where('date', '<=', $toBsInt))
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $this->ledger->attachReferenceText($ledgerRows);

        $accounts = Account::query()
            ->orderByRaw("case when type = 'cash' then 0 else 1 end")
            ->orderBy('name')
            ->get();

        $currentBalance = (float) $this->ledger->partyBalance($party->id);
        $canUsePayments = app(TenantFeatureService::class)->tenantHasModule($request->user(), 'payments');
        $badDebtSummary = $this->badDebts->summaryForParty($party);
        $ledgerBadDebts = $this->badDebts->ledgerRecordsForParty($party);
        $recoverableBadDebts = $ledgerBadDebts
            ->filter(fn ($badDebt) => (float) $badDebt->remaining_amount > 0.00001)
            ->values();
        $outstandingSales = $this->saleBalances->activeOutstandingSalesForParty($party);
        $writeOffCapacity = round(min(
            max(0, $currentBalance),
            (float) $outstandingSales->sum(fn (Sale $sale) => (float) $sale->remaining_amount)
        ), 2);

        return view('parties.ledger', [
            'party' => $party,
            'ledgerRows' => $ledgerRows,
            'openingBalance' => (float) $openingBalance,
            'currentBalance' => $currentBalance,
            'canUsePayments' => $canUsePayments,
            'quickPaymentDefaultType' => $this->quickPaymentDefaultType($party, $currentBalance),
            'accounts' => $accounts,
            'hasAccounts' => $accounts->isNotEmpty(),
            'defaultCashAccountId' => $accounts->firstWhere('type', 'cash')?->id,
            'badDebts' => $ledgerBadDebts,
            'recoverableBadDebts' => $recoverableBadDebts,
            'openBadDebtAmount' => $badDebtSummary['open_bad_debt_amount'],
            'recoveredBadDebtAmount' => $badDebtSummary['recovered_bad_debt_amount'],
            'canWriteOffBadDebt' => $writeOffCapacity > 0.00001,
            'canRecoverBadDebt' => $canUsePayments && $accounts->isNotEmpty() && $recoverableBadDebts->isNotEmpty(),
            'writeOffCapacity' => $writeOffCapacity,
            'filters' => [
                'from_date_bs' => $filters['from_date_bs'] ?? null,
                'to_date_bs' => $filters['to_date_bs'] ?? null,
            ],
        ]);
    }

    public function updateOpeningBalance(UpdatePartyOpeningBalanceRequest $request, Party $party): RedirectResponse
    {
        $this->authorize('update', $party);
        $this->ledger->ensureCompatibilitySchema();

        if ($party->isProtectedSystemParty()) {
            return $this->redirectToReturnUrl('parties.show', $party)
                ->with('error', 'CashParty is a protected system party and cannot be edited.');
        }

        $validated = $request->validated();

        $party->update([
            'opening_balance' => (float) $validated['opening_balance'],
            'opening_balance_side' => $validated['opening_balance_side'],
            'opening_balance_date' => filled($validated['opening_balance_date_bs'] ?? null)
                ? DateHelper::toDateInt((string) $validated['opening_balance_date_bs'])
                : (int) ($party->opening_balance_date ?? DateHelper::currentBsInt()),
        ]);
        $this->ledger->syncPartyOpeningBalance($party);

        return $this->redirectToReturnUrl('parties.show', $party)
            ->with('success', 'Opening balance updated successfully.');
    }

    private function openingSigned(float $amount, string $side): float
    {
        return $side === 'cr' ? -$amount : $amount;
    }

    private function quickPaymentDefaultType(Party $party, float $currentBalance): string
    {
        $epsilon = 0.00001;

        if ($currentBalance < -$epsilon) {
            return 'given';
        }

        if ($currentBalance > $epsilon) {
            return 'received';
        }

        return $party->employees()->exists() ? 'given' : 'received';
    }

    public function destroy(Party $party): RedirectResponse
    {
        $this->authorize('delete', $party);
        $this->ledger->ensureCompatibilitySchema();

        if ($party->isProtectedSystemParty()) {
            return $this->redirectToReturnUrl('parties.index')
                ->with('error', 'CashParty is a protected system party and cannot be deleted.');
        }

        $blockMessage = $this->partyDeleteBlockMessage($party);
        if ($blockMessage !== null) {
            return $this->redirectToReturnUrl('parties.index')
                ->with('error', $blockMessage);
        }

        DB::transaction(function () use ($party): void {
            Ledger::query()
                ->where('type', 'opening_balance')
                ->where('ref_table', 'parties')
                ->where('ref_id', $party->id)
                ->where('party_id', $party->id)
                ->delete();

            $party->delete();
        });

        $this->partyCache->refreshAll();

        return $this->redirectToReturnUrl('parties.index')
            ->with('success', 'Party deleted successfully.');
    }

    private function partyDeleteBlockMessage(Party $party): ?string
    {
        if ($party->employees()->exists()) {
            return 'This party is linked to employee records and cannot be deleted.';
        }

        $hasActiveSales = $party->sales()
            ->where('status', Sale::STATUS_ACTIVE)
            ->exists();

        $hasActivePurchases = $party->purchases()
            ->where('status', Purchase::STATUS_ACTIVE)
            ->exists();

        $hasActivePayments = $party->payments()->exists();
        $hasBadDebtHistory = $party->badDebts()->exists();

        if ($hasActiveSales || $hasActivePurchases || $hasActivePayments || $hasBadDebtHistory) {
            return 'This party has active transaction history and cannot be deleted.';
        }

        return null;
    }
}
