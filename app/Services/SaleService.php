<?php

namespace App\Services;

use App\Helpers\DateHelper;
use App\Models\Account;
use App\Models\Item;
use App\Models\ItemLedger;
use App\Models\Party;
use App\Models\Payment;
use App\Models\RestaurantOrder;
use App\Models\RestaurantTable;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaleService
{
    public function __construct(private readonly LedgerService $ledger) {}

    public function create(array $data): Sale
    {
        return DB::transaction(function () use ($data) {
            $partyExists = Party::query()->whereKey($data['party_id'])->exists();
            if (! $partyExists) {
                throw new InvalidArgumentException('The selected party is invalid for this tenant.');
            }

            $tipAmount = round((float) ($data['tip_amount'] ?? 0), 2);
            if ($tipAmount < 0) {
                throw new InvalidArgumentException('Tip amount cannot be negative.');
            }

            $sale = Sale::query()->create([
                'party_id' => $data['party_id'],
                'total' => 0,
                'tip_amount' => $tipAmount,
                'date' => (int) ($data['date'] ?? DateHelper::currentBsInt()),
            ]);

            foreach ($data['items'] as $item) {
                $lineType = $item['line_type'] ?? null;
                if (! in_array($lineType, ['item', 'general'], true)) {
                    throw new InvalidArgumentException('Sale item line type must be item or general.');
                }

                if ($lineType === 'item' && ! filled($item['item_id'] ?? null)) {
                    throw new InvalidArgumentException('Item lines require item_id.');
                }

                if ($lineType === 'item' && ! Item::query()->whereKey($item['item_id'])->exists()) {
                    throw new InvalidArgumentException('Selected item is invalid for this tenant.');
                }

                if ($lineType === 'general' && ! filled($item['description'] ?? null)) {
                    throw new InvalidArgumentException('General lines require description.');
                }

                if (! filled($item['qty'] ?? null) || (float) $item['qty'] <= 0) {
                    throw new InvalidArgumentException('Quantity must be greater than zero.');
                }

                if (! array_key_exists('rate', $item) || (float) $item['rate'] < 0) {
                    throw new InvalidArgumentException('Rate must be provided and cannot be negative.');
                }

                $sale->items()->create([
                    'bill_type' => 'sale',
                    'line_type' => $lineType,
                    'item_id' => $item['item_id'] ?? null,
                    'description' => $item['description'] ?? null,
                    'expense_category_id' => null,
                    'qty' => $item['qty'] ?? null,
                    'rate' => $item['rate'],
                ]);
            }

            $itemSubtotal = round((float) $sale->items()->sum('total'), 2);
            $collectibleTipAmount = array_key_exists('collectible_tip_amount', $data)
                ? round((float) $data['collectible_tip_amount'], 2)
                : $tipAmount;
            $collectibleTipAmount = max(0, min($tipAmount, $collectibleTipAmount));

            $sale->update([
                'total' => round($itemSubtotal + $collectibleTipAmount, 2),
            ]);

            $this->ledger->recordSale($sale->fresh());

            foreach ($data['payments'] ?? [] as $paymentData) {
                $accountExists = Account::query()->whereKey($paymentData['account_id'] ?? null)->exists();
                if (! $accountExists) {
                    throw new InvalidArgumentException('Selected payment account is invalid for this tenant.');
                }

                $payment = $sale->payments()->create([
                    'party_id' => $sale->party_id,
                    'amount' => $paymentData['amount'],
                    'type' => 'received',
                    'account_id' => $paymentData['account_id'],
                    'cheque_number' => $paymentData['cheque_number'] ?? null,
                    'purchase_id' => null,
                    'date' => (int) $sale->date,
                ]);

                $this->ledger->recordPayment($payment);
            }

            if (($data['restaurant_order_ids'] ?? []) !== []) {
                $this->attachRestaurantOrders($sale, $data['restaurant_order_ids']);
            }

            return $sale->load(['party', 'items.item', 'items.expenseCategory', 'payments.account']);
        });
    }

    public function delete(Sale $sale): void
    {
        $this->cancel($sale);
    }

    public function cancel(Sale $sale): void
    {
        DB::transaction(function () use ($sale): void {
            if ($sale->status === Sale::STATUS_CANCELLED) {
                return;
            }

            $sale->loadMissing([
                'payments' => fn ($query) => $query->withTrashed(),
                'items.item',
            ]);

            $paymentIds = $sale->payments->pluck('id')->all();

            $this->ledger->removeEntries('sales', $sale->id);
            $this->ledger->removeEntries('payments', $paymentIds);

            if ($paymentIds !== []) {
                Payment::withTrashed()
                    ->whereIn('id', $paymentIds)
                    ->delete();
            }

            $itemLineIds = $sale->items
                ->where('line_type', 'item')
                ->pluck('id')
                ->all();

            foreach ($sale->items->where('line_type', 'item') as $item) {
                $item->item?->increment('qty', (float) $item->qty);
            }

            if ($itemLineIds !== []) {
                ItemLedger::query()
                    ->where('identifier', 'sale')
                    ->whereIn('foreign_key', $itemLineIds)
                    ->delete();
            }

            $sale->forceFill(['status' => Sale::STATUS_CANCELLED])->save();
        });
    }

    private function attachRestaurantOrders(Sale $sale, array $restaurantOrderIds): void
    {
        $orders = RestaurantOrder::query()
            ->whereKey($restaurantOrderIds)
            ->lockForUpdate()
            ->get();

        if ($orders->count() !== count(array_unique($restaurantOrderIds))) {
            throw new InvalidArgumentException('One or more restaurant orders could not be found for billing.');
        }

        $invalidOrder = $orders->first(fn (RestaurantOrder $order) => in_array($order->status, [
            RestaurantOrder::STATUS_CANCELLED,
            RestaurantOrder::STATUS_PROCESSED,
        ], true));

        if ($invalidOrder) {
            throw new InvalidArgumentException('Some pulled restaurant orders are no longer available. Refresh the sales page and pull the table again.');
        }

        RestaurantOrder::query()
            ->whereKey($orders->pluck('id')->all())
            ->update([
                'status' => RestaurantOrder::STATUS_PROCESSED,
                'sale_id' => $sale->id,
                'updated_at' => now(),
            ]);

        $tableIds = $orders
            ->pluck('restaurant_table_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($tableIds === []) {
            return;
        }

        $activeOrderCounts = RestaurantOrder::query()
            ->selectRaw('restaurant_table_id, COUNT(*) as aggregate')
            ->whereIn('restaurant_table_id', $tableIds)
            ->whereNotIn('status', [
                RestaurantOrder::STATUS_CANCELLED,
                RestaurantOrder::STATUS_PROCESSED,
            ])
            ->groupBy('restaurant_table_id')
            ->pluck('aggregate', 'restaurant_table_id');

        RestaurantTable::query()
            ->whereIn('id', $tableIds)
            ->get()
            ->each(function (RestaurantTable $table) use ($activeOrderCounts): void {
                $table->update([
                    'status' => ((int) ($activeOrderCounts[$table->id] ?? 0)) > 0
                        ? RestaurantTable::STATUS_OCCUPIED
                        : RestaurantTable::STATUS_AVAILABLE,
                ]);
            });
    }
}
