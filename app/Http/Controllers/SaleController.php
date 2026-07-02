<?php

namespace App\Http\Controllers;

use App\Helpers\DateHelper;
use App\Http\Requests\StoreSaleRequest;
use App\Models\Account;
use App\Models\Item;
use App\Models\ItemLedger;
use App\Models\Payment;
use App\Models\RestaurantOrder;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Services\LedgerService;
use App\Services\PartyCacheService;
use App\Services\SaleBalanceService;
use App\Services\SaleService;
use App\Services\TenantFeatureService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SaleController extends Controller
{
    public function __construct(
        private readonly SaleService $service,
        private readonly PartyCacheService $partyCache,
        private readonly LedgerService $ledger,
        private readonly SaleBalanceService $saleBalances,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Sale::class);
        $this->ledger->ensureCompatibilitySchema();

        $tenantId = (int) ($request->user()?->tenant_id ?? 0);

        $filters = $request->validate([
            'party_id' => ['nullable', 'integer', Rule::exists('parties', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            'keyword' => ['nullable', 'string', 'max:120'],
            'from_date_bs' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            'to_date_bs' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            'show_cancelled' => ['nullable', 'boolean'],
        ]);

        $todayBs = DateHelper::getCurrentBS();

        try {
            [$fromBsInt, $toBsInt] = DateHelper::getBsIntRangeFromFilters($filters['from_date_bs'] ?? null, $filters['to_date_bs'] ?? null);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'from_date_bs' => $exception->getMessage(),
                'to_date_bs' => $exception->getMessage(),
            ]);
        }

        $hasSearched = filled($filters['party_id'] ?? null)
            || filled($filters['keyword'] ?? null)
            || filled($filters['from_date_bs'] ?? null)
            || filled($filters['to_date_bs'] ?? null)
            || filled($filters['show_cancelled'] ?? null);

        if ($hasSearched) {
            $showCancelled = (bool) ($filters['show_cancelled'] ?? false);

            $sales = Sale::query()
                ->with(['party', 'payments'])
                ->when(! $showCancelled, fn ($query) => $query->where('status', Sale::STATUS_ACTIVE))
                ->when($filters['party_id'] ?? null, fn ($query, $partyId) => $query->where('party_id', $partyId))
                ->when($filters['keyword'] ?? null, function ($query, $keyword) {
                    $term = trim((string) $keyword);
                    $likeTerm = '%'.$term.'%';

                    $query->where(function ($subQuery) use ($term, $likeTerm) {
                        if (is_numeric($term)) {
                            $subQuery
                                ->whereKey((int) $term)
                                ->orWhere('total', (float) $term)
                                ->orWhere('total', 'like', $likeTerm);
                        } else {
                            $subQuery->where('total', 'like', $likeTerm);
                        }

                        $subQuery->orWhereHas('party', function ($partyQuery) use ($likeTerm) {
                            $partyQuery
                                ->where('name', 'like', $likeTerm)
                                ->orWhere('phone', 'like', $likeTerm);
                        });
                    });
                })
                ->when($fromBsInt, fn ($query) => $query->where('date', '>=', $fromBsInt))
                ->when($toBsInt, fn ($query) => $query->where('date', '<=', $toBsInt))
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString();

            $sales->through(function (Sale $sale) {
                $sale->created_at_bs = DateHelper::fromDateInt((int) $sale->date);

                return $sale;
            });
            $this->saleBalances->attachToPaginator($sales);
        } else {
            $sales = new LengthAwarePaginator(
                items: [],
                total: 0,
                perPage: 20,
                currentPage: 1,
                options: ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        return view('sales.index', [
            'sales' => $sales,
            'parties' => $this->partyCache->all(),
            'canUsePayments' => app(TenantFeatureService::class)->tenantHasModule($request->user(), 'payments'),
            'filters' => [
                'party_id' => $filters['party_id'] ?? null,
                'keyword' => $filters['keyword'] ?? null,
                'from_date_bs' => $filters['from_date_bs'] ?? $todayBs,
                'to_date_bs' => $filters['to_date_bs'] ?? $todayBs,
                'show_cancelled' => (bool) ($filters['show_cancelled'] ?? false),
            ],
            'hasSearched' => $hasSearched,
            'currentBsDateInt' => DateHelper::currentBsInt(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Sale::class);
        $this->ledger->ensureCompatibilitySchema();

        $accounts = Account::query()
            ->orderByRaw("case when type = 'cash' then 0 else 1 end")
            ->orderBy('name')
            ->get();
        $featureService = app(TenantFeatureService::class);
        $canUsePayments = $featureService->tenantHasModule(request()->user(), 'payments');
        $canUseRestaurant = $featureService->tenantHasModule(request()->user(), 'restaurant');
        $selectedRestaurantTable = null;
        $restaurantSourceOrders = collect();
        $restaurantSourceOrderIds = [];

        if ($canUseRestaurant) {
            $validated = request()->validate([
                'restaurant_table_id' => ['nullable', 'integer', Rule::exists('restaurant_tables', 'id')->where(fn ($query) => $query->where('tenant_id', request()->user()?->tenant_id))],
            ]);

            if (filled($validated['restaurant_table_id'] ?? null)) {
                $selectedRestaurantTable = RestaurantTable::query()
                    ->whereKey((int) $validated['restaurant_table_id'])
                    ->first();

                if ($selectedRestaurantTable) {
                    $restaurantSourceOrders = RestaurantOrder::query()
                        ->with('item')
                        ->where('restaurant_table_id', $selectedRestaurantTable->id)
                        ->whereNotIn('status', [
                            RestaurantOrder::STATUS_CANCELLED,
                            RestaurantOrder::STATUS_PROCESSED,
                        ])
                        ->orderBy('id')
                        ->get();

                    $restaurantSourceOrderIds = $restaurantSourceOrders->pluck('id')->all();
                }
            }
        }

        return view('sales.create', [
            'parties' => $this->partyCache->all(),
            'accounts' => $accounts,
            'hasAccounts' => $accounts->isNotEmpty(),
            'canUsePayments' => $canUsePayments,
            'accountsCreateUrl' => route('accounts.create'),
            'itemsCatalog' => Item::query()->orderBy('name')->get(['id', 'name', 'qty', 'rate', 'cost_price']),
            'defaultCashAccountId' => $accounts->firstWhere('type', 'cash')?->id,
            'currentBsDate' => DateHelper::getCurrentBS(),
            'currentBsDateInt' => DateHelper::currentBsInt(),
            'canUseRestaurant' => $canUseRestaurant,
            'restaurantTables' => $canUseRestaurant
                ? RestaurantTable::query()
                    ->whereHas('orders', function ($query) {
                        $query->whereNotIn('status', [
                            RestaurantOrder::STATUS_CANCELLED,
                            RestaurantOrder::STATUS_PROCESSED,
                        ]);
                    })
                    ->orderBy('name')
                    ->get()
                : collect(),
            'selectedRestaurantTable' => $selectedRestaurantTable,
            'restaurantSourceOrders' => $restaurantSourceOrders,
            'restaurantSourceOrderIds' => $restaurantSourceOrderIds,
        ]);
    }

    public function store(StoreSaleRequest $request): RedirectResponse
    {
        $this->authorize('create', Sale::class);
        $this->ledger->ensureCompatibilitySchema();

        $validated = $request->validated();
        $validated['date'] = DateHelper::toDateInt($validated['date_bs']);

        if (! app(TenantFeatureService::class)->tenantHasModule($request->user(), 'payments')) {
            $validated['payments'] = [];
        }

        try {
            $this->service->create($validated);
        } catch (\InvalidArgumentException $exception) {
            return back()
                ->withInput()
                ->withErrors([
                    'restaurant_order_ids' => $exception->getMessage(),
                ]);
        }

        return $this->redirectToReturnUrl('sales.create')
            ->with('success', 'Sale created successfully.');
    }

    public function show(Sale $sale): View
    {
        $this->authorize('view', $sale);
        $this->ledger->ensureCompatibilitySchema();

        $sale->load(['party', 'items.item', 'items.expenseCategory']);
        $sale->created_at_bs = DateHelper::fromDateInt((int) $sale->date);
        $this->saleBalances->attachToSale($sale);

        $linkedPayments = $sale->payments()
            ->with('account')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();
        $canUsePayments = app(TenantFeatureService::class)->tenantHasModule(request()->user(), 'payments');

        return view('sales.show', [
            'sale' => $sale,
            'canUsePayments' => $canUsePayments,
            'linkedPayments' => $linkedPayments,
        ]);
    }

    public function destroy(Sale $sale): RedirectResponse
    {
        $this->authorize('delete', $sale);
        $this->ledger->ensureCompatibilitySchema();

        if ($sale->badDebtAllocations()->exists()) {
            return $this->redirectToReturnUrl('sales.show', $sale)
                ->with('error', 'This sale has bad debt history and cannot be cancelled.');
        }

        $this->service->cancel($sale);

        return $this->redirectToReturnUrl('sales.index')
            ->with('success', 'Sale cancelled successfully.');
    }
}
