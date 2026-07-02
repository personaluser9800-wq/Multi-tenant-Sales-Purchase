<?php

namespace App\Services;

use App\Helpers\DateHelper;
use App\Models\Item;
use App\Models\RestaurantCustomer;
use App\Models\RestaurantOrder;
use App\Models\RestaurantTable;
use App\Models\Sale;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RestaurantService
{
    public function __construct(private readonly SaleService $sales) {}

    public function createOrder(RestaurantTable $table, array $data): RestaurantOrder
    {
        return DB::transaction(function () use ($table, $data): RestaurantOrder {
            /** @var Item|null $item */
            $item = Item::query()->find($data['item_id']);
            if (! $item) {
                throw new InvalidArgumentException('Selected menu item is invalid for this tenant.');
            }

            $order = $table->orders()->create([
                'item_id' => $item->id,
                'qty' => $data['qty'],
                'rate' => $item->rate,
                'notes' => $data['notes'] ?? null,
                'status' => RestaurantOrder::STATUS_PENDING,
            ]);

            $this->syncTableStatus($table);

            return $order->load('item', 'table', 'customer');
        });
    }

    public function createCustomerOrder(RestaurantCustomer $customer, array $data): RestaurantOrder
    {
        return DB::transaction(function () use ($customer, $data): RestaurantOrder {
            /** @var Item|null $item */
            $item = Item::query()->find($data['item_id']);
            if (! $item) {
                throw new InvalidArgumentException('Selected menu item is invalid for this tenant.');
            }

            $order = $customer->orders()->create([
                'restaurant_table_id' => null,
                'item_id' => $item->id,
                'qty' => $data['qty'],
                'rate' => $item->rate,
                'notes' => $data['notes'] ?? null,
                'status' => RestaurantOrder::STATUS_PENDING,
            ]);

            return $order->load('item', 'table', 'customer');
        });
    }

    public function updateOrderStatus(RestaurantOrder $order, string $status): RestaurantOrder
    {
        if (! in_array($status, RestaurantOrder::manuallyUpdatableStatuses(), true)) {
            throw new InvalidArgumentException('Invalid restaurant order status.');
        }

        return DB::transaction(function () use ($order, $status): RestaurantOrder {
            $order->update([
                'status' => $status,
            ]);

            if ($order->table) {
                $this->syncTableStatus($order->table);
            }

            return $order->fresh(['item', 'table', 'customer']);
        });
    }

    public function checkoutTable(RestaurantTable $table, array $data): Sale
    {
        return DB::transaction(function () use ($table, $data): Sale {
            /** @var Collection<int, RestaurantOrder> $orders */
            $orders = $table->orders()
                ->with('item')
                ->whereNotIn('status', [
                    RestaurantOrder::STATUS_CANCELLED,
                    RestaurantOrder::STATUS_PROCESSED,
                ])
                ->orderBy('id')
                ->get();

            return $this->checkoutOrders($orders, $data, 'This table has no billable orders.');
        });
    }

    public function checkoutCustomer(RestaurantCustomer $customer, array $data): Sale
    {
        return DB::transaction(function () use ($customer, $data): Sale {
            /** @var Collection<int, RestaurantOrder> $orders */
            $orders = $customer->orders()
                ->with('item')
                ->whereNotIn('status', [
                    RestaurantOrder::STATUS_CANCELLED,
                    RestaurantOrder::STATUS_PROCESSED,
                ])
                ->orderBy('id')
                ->get();

            return $this->checkoutOrders($orders, $data, 'This customer has no billable orders.');
        });
    }

    public function syncTableStatus(RestaurantTable $table): void
    {
        $hasActiveOrders = RestaurantOrder::query()
            ->where('restaurant_table_id', $table->id)
            ->whereNotIn('status', [
                RestaurantOrder::STATUS_CANCELLED,
                RestaurantOrder::STATUS_PROCESSED,
            ])
            ->exists();

        $table->update([
            'status' => $hasActiveOrders ? RestaurantTable::STATUS_OCCUPIED : RestaurantTable::STATUS_AVAILABLE,
        ]);
    }

    private function normalizeRate(float|string $rate): string
    {
        return number_format((float) $rate, 4, '.', '');
    }

    /**
     * @param  Collection<int, RestaurantOrder>  $orders
     */
    private function checkoutOrders(Collection $orders, array $data, string $emptyMessage): Sale
    {
        if ($orders->isEmpty()) {
            throw new InvalidArgumentException($emptyMessage);
        }

        $items = $orders
            ->groupBy(fn (RestaurantOrder $order) => $order->item_id.'|'.$this->normalizeRate($order->rate))
            ->map(function (Collection $group): array {
                /** @var RestaurantOrder $first */
                $first = $group->first();

                if (! $first->item_id) {
                    throw new InvalidArgumentException('A restaurant order is missing its menu item.');
                }

                return [
                    'line_type' => 'item',
                    'item_id' => $first->item_id,
                    'description' => null,
                    'qty' => $group->sum(fn (RestaurantOrder $order) => (float) $order->qty),
                    'rate' => (float) $first->rate,
                ];
            })
            ->values()
            ->all();

        $payments = collect($data['payments'] ?? [])
            ->map(function ($payment): array {
                $payment = is_array($payment) ? $payment : [];

                return [
                    'account_id' => filled($payment['account_id'] ?? null) ? (int) $payment['account_id'] : null,
                    'amount' => filled($payment['amount'] ?? null) ? (float) $payment['amount'] : null,
                    'cheque_number' => filled($payment['cheque_number'] ?? null)
                        ? (string) $payment['cheque_number']
                        : null,
                ];
            })
            ->filter(fn (array $payment) => filled($payment['account_id']) || filled($payment['amount']) || filled($payment['cheque_number']))
            ->values();

        $invalidPayment = $payments->first(fn (array $payment) => ! filled($payment['account_id'] ?? null) || ! filled($payment['amount'] ?? null));
        if ($invalidPayment) {
            throw new InvalidArgumentException('Each payment method needs both an account and an amount.');
        }

        $subtotal = round($orders->sum(fn (RestaurantOrder $order) => (float) $order->total), 2);
        $requestedTipAmount = round((float) ($data['tip_amount'] ?? 0), 2);
        if ($requestedTipAmount < 0) {
            throw new InvalidArgumentException('Tip amount cannot be negative.');
        }

        $paidTotal = round($payments->sum(fn (array $payment) => (float) ($payment['amount'] ?? 0)), 2);
        $paidTipAmount = max(0, round($paidTotal - $subtotal, 2));
        $displayTipAmount = max($requestedTipAmount, $paidTipAmount);
        $collectibleTipAmount = min($displayTipAmount, $paidTipAmount);

        $sale = $this->sales->create([
            'party_id' => $data['party_id'],
            'date' => DateHelper::currentBsInt(),
            'tip_amount' => $displayTipAmount,
            'collectible_tip_amount' => $collectibleTipAmount,
            'items' => $items,
            'payments' => $payments->all(),
            'restaurant_order_ids' => $orders->pluck('id')->all(),
        ]);

        return $sale->fresh(['party', 'items.item', 'payments.account']);
    }
}
