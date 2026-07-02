<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProcessRestaurantBillRequest;
use App\Http\Requests\StoreRestaurantCustomerRequest;
use App\Http\Requests\StoreRestaurantOrderRequest;
use App\Http\Requests\UpdateRestaurantCustomerRequest;
use App\Models\RestaurantCustomer;
use App\Models\RestaurantOrder;
use App\Models\RestaurantTable;
use App\Services\RestaurantCustomerService;
use App\Services\RestaurantService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

class RestaurantCustomerController extends Controller
{
    public function __construct(
        private readonly RestaurantService $restaurant,
        private readonly RestaurantCustomerService $customers,
    ) {}

    public function index(): View
    {
        $this->authorize('viewAny', RestaurantCustomer::class);

        $this->customers->ensureWalkInCustomer((int) request()->user()?->tenant_id);

        return view('restaurant.customers', [
            'customers' => RestaurantCustomer::query()
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(StoreRestaurantCustomerRequest $request): RedirectResponse|JsonResponse
    {
        $this->authorize('create', RestaurantCustomer::class);

        $customer = RestaurantCustomer::query()->create($request->validated());

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Restaurant customer created successfully.',
                'customer' => $this->serializeCustomer($customer->fresh()),
            ], 201);
        }

        return $this->redirectToReturnUrl('restaurant.customers.index')
            ->with('success', 'Restaurant customer created successfully.');
    }

    public function update(UpdateRestaurantCustomerRequest $request, RestaurantCustomer $restaurantCustomer): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $restaurantCustomer);

        $restaurantCustomer->update($request->validated());

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Restaurant customer updated successfully.',
                'customer' => $this->serializeCustomer($restaurantCustomer->fresh()),
            ]);
        }

        return $this->redirectToReturnUrl('restaurant.customers.index')
            ->with('success', 'Restaurant customer updated successfully.');
    }

    public function destroy(RestaurantCustomer $restaurantCustomer): RedirectResponse
    {
        $this->authorize('delete', $restaurantCustomer);

        if ($restaurantCustomer->is_default) {
            return $this->redirectToReturnUrl('restaurant.customers.index')
                ->with('error', 'Walk-in customer is protected and cannot be deleted.');
        }

        $hasActiveOrders = RestaurantOrder::query()
            ->where('restaurant_customer_id', $restaurantCustomer->id)
            ->whereNotIn('status', [
                RestaurantOrder::STATUS_CANCELLED,
                RestaurantOrder::STATUS_PROCESSED,
            ])
            ->exists();

        if ($hasActiveOrders) {
            return $this->redirectToReturnUrl('restaurant.customers.index')
                ->with('error', 'This customer has active restaurant orders and cannot be deleted.');
        }

        $restaurantCustomer->delete();

        return $this->redirectToReturnUrl('restaurant.customers.index')
            ->with('success', 'Restaurant customer deleted successfully.');
    }

    public function storeOrder(StoreRestaurantOrderRequest $request, RestaurantCustomer $restaurantCustomer): RedirectResponse|JsonResponse
    {
        $this->authorize('create', RestaurantOrder::class);
        $this->authorize('update', $restaurantCustomer);

        try {
            $order = $this->restaurant->createCustomerOrder($restaurantCustomer, $request->validated());
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                ], 422);
            }

            return redirect()
                ->route('restaurant.index', ['context' => 'customers', 'focus_customer' => $restaurantCustomer->id])
                ->with('error', $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Order added to customer successfully.',
                'order' => $this->serializeOrder($order),
                'customer' => $this->serializeCustomer($restaurantCustomer->fresh()),
                'summary' => $this->dashboardSummary(),
            ], 201);
        }

        return redirect()
            ->route('restaurant.index', ['context' => 'customers', 'focus_customer' => $restaurantCustomer->id])
            ->with('success', 'Order added to customer successfully.');
    }

    public function processBill(ProcessRestaurantBillRequest $request, RestaurantCustomer $restaurantCustomer): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $restaurantCustomer);
        $validated = $request->validated();

        try {
            $sale = $this->restaurant->checkoutCustomer($restaurantCustomer, [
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
                ->route('restaurant.index', ['context' => 'customers', 'focus_customer' => $restaurantCustomer->id])
                ->with('error', $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Customer billed successfully. Sale #{$sale->id} created.",
                'sale' => [
                    'id' => $sale->id,
                    'subtotal' => round((float) $sale->items->sum('total'), 2),
                    'tip_amount' => (float) $sale->tip_amount,
                    'total' => (float) $sale->total,
                ],
                'customer' => $this->serializeCustomer($restaurantCustomer->fresh()),
                'summary' => $this->dashboardSummary(),
                'cleared_order_ids' => RestaurantOrder::query()
                    ->where('restaurant_customer_id', $restaurantCustomer->id)
                    ->where('sale_id', $sale->id)
                    ->pluck('id')
                    ->all(),
            ]);
        }

        return redirect()
            ->route('restaurant.index', ['context' => 'customers', 'focus_customer' => $restaurantCustomer->id])
            ->with('success', "Customer billed successfully. Sale #{$sale->id} created.");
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
            'table' => null,
            'customer' => $order->customer ? $this->serializeCustomer($order->customer) : null,
        ];
    }

    private function billingDisabledReason(int $activeOrderCount): ?string
    {
        if ($activeOrderCount === 0) {
            return 'Add at least one item before billing.';
        }

        return null;
    }
}
