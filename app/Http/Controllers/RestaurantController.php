<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProcessRestaurantBillRequest;
use App\Http\Requests\StoreRestaurantOrderRequest;
use App\Http\Requests\StoreRestaurantTableRequest;
use App\Http\Requests\UpdateRestaurantOrderStatusRequest;
use App\Http\Requests\UpdateRestaurantTableRequest;
use App\Models\Account;
use App\Models\Item;
use App\Models\Party;
use App\Models\RestaurantCustomer;
use App\Models\RestaurantOrder;
use App\Models\RestaurantTable;
use App\Services\CashPartyService;
use App\Services\RestaurantCustomerService;
use App\Services\RestaurantService;
use App\Services\TenantFeatureService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

class RestaurantController extends Controller
{
    public function __construct(
        private readonly RestaurantService $restaurant,
        private readonly CashPartyService $cashParties,
        private readonly RestaurantCustomerService $restaurantCustomers,
    ) {}

    public function index(): View
    {
        $this->authorize('viewAny', RestaurantTable::class);
        $user = request()->user();
        $tenantId = (int) ($user?->tenant_id ?? 0);

        $this->restaurantCustomers->ensureWalkInCustomer($tenantId);

        $customers = RestaurantCustomer::query()
            ->with(['orders' => fn ($query) => $query->with('item')->latest()])
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->each(function (RestaurantCustomer $customer): void {
                $activeOrders = $customer->orders->filter(fn (RestaurantOrder $order) => ! in_array($order->status, [
                    RestaurantOrder::STATUS_CANCELLED,
                    RestaurantOrder::STATUS_PROCESSED,
                ], true));

                $this->attachBillingState($customer, $activeOrders->values());
            });

        $tables = RestaurantTable::query()
            ->with(['orders' => fn ($query) => $query->with('item')->latest()])
            ->orderBy('name')
            ->get()
            ->each(function (RestaurantTable $table): void {
                $activeOrders = $table->orders->filter(fn (RestaurantOrder $order) => ! in_array($order->status, [
                    RestaurantOrder::STATUS_CANCELLED,
                    RestaurantOrder::STATUS_PROCESSED,
                ], true));

                $this->attachBillingState($table, $activeOrders->values());
            });

        $cashParty = $this->cashParties->ensureTenantCashParty($tenantId);
        $accounts = Account::query()
            ->whereIn('type', ['cash', 'bank'])
            ->orderByRaw("case when type = 'cash' then 0 else 1 end")
            ->orderBy('name')
            ->get(['id', 'name', 'type']);
        $parties = Party::query()
            ->orderByDesc('is_cash')
            ->orderBy('name')
            ->get(['id', 'name', 'is_cash']);

        return view('restaurant.index', [
            'tables' => $tables,
            'customers' => $customers,
            'items' => Item::query()->orderBy('name')->get(['id', 'name', 'rate']),
            'orderStatuses' => RestaurantOrder::manuallyUpdatableStatuses(),
            'openTableCount' => $tables->where('status', RestaurantTable::STATUS_OCCUPIED)->count(),
            'activeOrderCount' => RestaurantOrder::query()
                ->whereNotIn('status', [
                    RestaurantOrder::STATUS_CANCELLED,
                    RestaurantOrder::STATUS_PROCESSED,
                ])
                ->count(),
            'focusTableId' => (int) request()->integer('focus_table'),
            'focusCustomerId' => (int) request()->integer('focus_customer'),
            'canUseSales' => app(TenantFeatureService::class)->tenantHasModule($user, 'sales'),
            'billingParties' => $parties,
            'billingAccounts' => $accounts,
            'cashPartyId' => $cashParty->id,
            'defaultCashAccountId' => $accounts->firstWhere('type', 'cash')?->id,
        ]);
    }

    public function tables(): View
    {
        $this->authorize('viewAny', RestaurantTable::class);

        return view('restaurant.tables', [
            'tables' => RestaurantTable::query()->orderBy('name')->get(),
        ]);
    }

    public function storeTable(StoreRestaurantTableRequest $request): RedirectResponse
    {
        $this->authorize('create', RestaurantTable::class);

        RestaurantTable::query()->create($request->validated());

        return $this->redirectToReturnUrl('restaurant.tables.index')
            ->with('success', 'Restaurant table created successfully.');
    }

    public function updateTable(UpdateRestaurantTableRequest $request, RestaurantTable $restaurantTable): RedirectResponse
    {
        $this->authorize('update', $restaurantTable);

        $restaurantTable->update($request->validated());

        return $this->redirectToReturnUrl('restaurant.tables.index')
            ->with('success', 'Restaurant table updated successfully.');
    }

    public function destroyTable(RestaurantTable $restaurantTable): RedirectResponse
    {
        $this->authorize('delete', $restaurantTable);

        $hasActiveOrders = RestaurantOrder::query()
            ->where('restaurant_table_id', $restaurantTable->id)
            ->whereNotIn('status', [
                RestaurantOrder::STATUS_CANCELLED,
                RestaurantOrder::STATUS_PROCESSED,
            ])
            ->exists();

        if ($hasActiveOrders) {
            return $this->redirectToReturnUrl('restaurant.tables.index')
                ->with('error', 'This table has active restaurant orders and cannot be deleted.');
        }

        $restaurantTable->delete();

        return $this->redirectToReturnUrl('restaurant.tables.index')
            ->with('success', 'Restaurant table deleted successfully.');
    }

    public function storeOrder(StoreRestaurantOrderRequest $request, RestaurantTable $restaurantTable): RedirectResponse|JsonResponse
    {
        $this->authorize('create', RestaurantOrder::class);
        $this->authorize('update', $restaurantTable);

        try {
            $order = $this->restaurant->createOrder($restaurantTable, $request->validated());
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                ], 422);
            }

            return redirect()
                ->route('restaurant.index', ['context' => 'tables', 'focus_table' => $restaurantTable->id])
                ->with('error', $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Order added to table successfully.',
                'order' => $this->serializeOrder($order),
                'table' => $this->serializeTable($restaurantTable->fresh()),
                'summary' => $this->dashboardSummary(),
            ], 201);
        }

        return redirect()
            ->route('restaurant.index', ['context' => 'tables', 'focus_table' => $restaurantTable->id])
            ->with('success', 'Order added to table successfully.');
    }

    public function updateOrderStatus(UpdateRestaurantOrderStatusRequest $request, RestaurantOrder $restaurantOrder): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $restaurantOrder);

        try {
            $order = $this->restaurant->updateOrderStatus($restaurantOrder, (string) $request->validated('status'));
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                ], 422);
            }

            return back()->with('error', $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Restaurant order status updated successfully.',
                'order' => $this->serializeOrder($order),
                'table' => $order->table ? $this->serializeTable($order->table->fresh()) : null,
                'customer' => $order->customer ? $this->serializeCustomer($order->customer->fresh()) : null,
                'summary' => $this->dashboardSummary(),
            ]);
        }

        return back()->with('success', 'Restaurant order status updated successfully.');
    }

    public function processTableBill(ProcessRestaurantBillRequest $request, RestaurantTable $restaurantTable): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $restaurantTable);
        $validated = $request->validated();

        try {
            $sale = $this->restaurant->checkoutTable($restaurantTable, [
                'party_id' => (int) $validated['party_id'],
                'tip_amount' => (float) ($validated['tip_amount'] ?? 0),
                'payments' => $request->validatedPaymentsInput(),
            ]);
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                ], 422);
            }

            return redirect()
                ->route('restaurant.index', ['context' => 'tables', 'focus_table' => $restaurantTable->id])
                ->with('error', $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Table billed successfully. Sale #{$sale->id} created.",
                'sale' => [
                    'id' => $sale->id,
                    'subtotal' => round((float) $sale->items->sum('total'), 2),
                    'tip_amount' => (float) $sale->tip_amount,
                    'total' => (float) $sale->total,
                ],
                'table' => $this->serializeTable($restaurantTable->fresh()),
                'summary' => $this->dashboardSummary(),
                'cleared_order_ids' => RestaurantOrder::query()
                    ->where('restaurant_table_id', $restaurantTable->id)
                    ->where('sale_id', $sale->id)
                    ->pluck('id')
                    ->all(),
            ]);
        }

        return redirect()
            ->route('restaurant.index', ['context' => 'tables', 'focus_table' => $restaurantTable->id])
            ->with('success', "Table billed successfully. Sale #{$sale->id} created.");
    }

    private function dashboardSummary(): array
    {
        return [
            'open_table_count' => RestaurantTable::query()
                ->where('status', RestaurantTable::STATUS_OCCUPIED)
                ->count(),
            'active_order_count' => RestaurantOrder::query()
                ->whereNotIn('status', [
                    RestaurantOrder::STATUS_CANCELLED,
                    RestaurantOrder::STATUS_PROCESSED,
                ])
                ->count(),
        ];
    }

    private function serializeTable(RestaurantTable $table): array
    {
        $activeOrders = RestaurantOrder::query()
            ->where('restaurant_table_id', $table->id)
            ->whereNotIn('status', [
                RestaurantOrder::STATUS_CANCELLED,
                RestaurantOrder::STATUS_PROCESSED,
            ])
            ->get(['qty', 'rate', 'status']);

        $activeOrderCount = $activeOrders->count();
        $unservedOrderCount = $activeOrders->where('status', '!=', RestaurantOrder::STATUS_SERVED)->count();
        $runningTotal = round($activeOrders->sum(fn ($order) => (float) $order->qty * (float) $order->rate), 2);

        return [
            'id' => $table->id,
            'name' => (string) $table->name,
            'code' => filled($table->code) ? (string) $table->code : null,
            'display_name' => $table->displayName(),
            'status' => (string) $table->status,
            'active_order_count' => $activeOrderCount,
            'unserved_order_count' => $unservedOrderCount,
            'running_total' => $runningTotal,
            'billable_subtotal' => $runningTotal,
            'can_bill' => $activeOrderCount > 0,
            'billing_disabled_reason' => $this->billingDisabledReason($activeOrderCount),
        ];
    }

    private function serializeOrder(RestaurantOrder $order): array
    {
        $order->loadMissing(['item', 'table', 'customer']);

        return [
            'id' => $order->id,
            'table_id' => $order->restaurant_table_id,
            'customer_id' => $order->restaurant_customer_id,
            'item_id' => $order->item_id,
            'item_name' => $order->item?->name ?? 'Unknown Item',
            'qty' => (float) $order->qty,
            'qty_display' => number_format((float) $order->qty, 4),
            'notes' => filled($order->notes) ? (string) $order->notes : '',
            'status' => (string) $order->status,
            'status_label' => ucfirst((string) $order->status),
            'is_active' => ! in_array($order->status, [
                RestaurantOrder::STATUS_CANCELLED,
                RestaurantOrder::STATUS_PROCESSED,
            ], true),
            'table' => $order->table ? $this->serializeTable($order->table) : null,
            'customer' => $order->customer ? $this->serializeCustomer($order->customer) : null,
        ];
    }

    private function serializeCustomer(RestaurantCustomer $customer): array
    {
        $activeOrders = RestaurantOrder::query()
            ->where('restaurant_customer_id', $customer->id)
            ->whereNotIn('status', [
                RestaurantOrder::STATUS_CANCELLED,
                RestaurantOrder::STATUS_PROCESSED,
            ])
            ->get(['qty', 'rate', 'status']);

        $activeOrderCount = $activeOrders->count();
        $unservedOrderCount = $activeOrders->where('status', '!=', RestaurantOrder::STATUS_SERVED)->count();
        $runningTotal = round($activeOrders->sum(fn ($order) => (float) $order->qty * (float) $order->rate), 2);

        return [
            'id' => $customer->id,
            'name' => (string) $customer->name,
            'code' => filled($customer->code) ? (string) $customer->code : null,
            'display_name' => $customer->displayName(),
            'is_default' => (bool) $customer->is_default,
            'active_order_count' => $activeOrderCount,
            'unserved_order_count' => $unservedOrderCount,
            'running_total' => $runningTotal,
            'billable_subtotal' => $runningTotal,
            'can_bill' => $activeOrderCount > 0,
            'billing_disabled_reason' => $this->billingDisabledReason($activeOrderCount),
        ];
    }

    private function attachBillingState(RestaurantCustomer|RestaurantTable $context, $activeOrders): void
    {
        $activeOrderCount = $activeOrders->count();
        $unservedOrderCount = $activeOrders->where('status', '!=', RestaurantOrder::STATUS_SERVED)->count();
        $runningTotal = round((float) $activeOrders->sum(fn (RestaurantOrder $order) => $order->total), 2);

        $context->active_order_count = $activeOrderCount;
        $context->unserved_order_count = $unservedOrderCount;
        $context->running_total = $runningTotal;
        $context->billable_subtotal = $runningTotal;
        $context->can_bill = $activeOrderCount > 0;
        $context->billing_disabled_reason = $this->billingDisabledReason($activeOrderCount);
        $context->activeOrders = $activeOrders;
    }

    private function billingDisabledReason(int $activeOrderCount): ?string
    {
        if ($activeOrderCount === 0) {
            return 'Add at least one item before billing.';
        }

        return null;
    }
}
