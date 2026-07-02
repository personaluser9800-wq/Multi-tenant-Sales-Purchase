<?php

namespace App\Services;

use App\Models\BadDebtAllocation;
use App\Models\Party;
use App\Models\Payment;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SaleBalanceService
{
    public function attachToCollection(Collection $sales): Collection
    {
        if ($sales->isEmpty()) {
            return $sales;
        }

        if ($sales instanceof EloquentCollection) {
            $sales->loadMissing(['payments', 'items']);
        } else {
            $sales->each(fn (Sale $sale) => $sale->loadMissing(['payments', 'items']));
        }

        $saleIds = $sales->pluck('id')->all();

        $receivedMap = Payment::query()
            ->whereIn('sale_id', $saleIds)
            ->where('type', 'received')
            ->selectRaw('sale_id, COALESCE(SUM(amount), 0) as total_received')
            ->groupBy('sale_id')
            ->pluck('total_received', 'sale_id');

        $linkedRecoveryReceivedMap = Payment::query()
            ->whereIn('sale_id', $saleIds)
            ->where('type', 'received')
            ->whereHas('badDebtRecovery')
            ->selectRaw('sale_id, COALESCE(SUM(amount), 0) as total_received')
            ->groupBy('sale_id')
            ->pluck('total_received', 'sale_id');

        $allocationSummary = BadDebtAllocation::query()
            ->whereIn('sale_id', $saleIds)
            ->selectRaw('sale_id, COALESCE(SUM(amount), 0) as total_written_off, COALESCE(SUM(recovered_amount), 0) as total_recovered')
            ->groupBy('sale_id')
            ->get()
            ->keyBy('sale_id');

        foreach ($sales as $sale) {
            $allocation = $allocationSummary->get($sale->id);
            $recoveredAmount = (float) ($allocation?->total_recovered ?? 0);
            $linkedReceivedAmount = (float) ($receivedMap[$sale->id] ?? $sale->payments->where('type', 'received')->sum('amount'));
            $linkedRecoveryReceivedAmount = (float) ($linkedRecoveryReceivedMap[$sale->id] ?? 0);
            $standaloneRecoveredAmount = max(0, $recoveredAmount - $linkedRecoveryReceivedAmount);
            $receivedAmount = $linkedReceivedAmount + $standaloneRecoveredAmount;
            $writtenOffAmount = max(0, (float) ($allocation?->total_written_off ?? 0) - $recoveredAmount);
            $itemSubtotal = (float) $sale->items->sum('total');
            $tipAmount = (float) ($sale->tip_amount ?? 0);
            $displayTotal = $tipAmount > 0 && $itemSubtotal > 0
                ? round($itemSubtotal + $tipAmount, 2)
                : (float) $sale->total;

            $sale->received_amount = $receivedAmount;
            $sale->recovered_bad_debt_amount = $recoveredAmount;
            $sale->written_off_amount = $writtenOffAmount;
            $sale->remaining_amount = max(0, (float) $sale->total - $receivedAmount - $writtenOffAmount);
            $sale->advance_received_amount = max(0, $receivedAmount - (float) $sale->total);
            $sale->display_total = $displayTotal;
        }

        return $sales;
    }

    public function attachToPaginator(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        $paginator->setCollection(
            $this->attachToCollection($paginator->getCollection())
        );

        return $paginator;
    }

    public function attachToSale(Sale $sale): Sale
    {
        $this->attachToCollection(collect([$sale]));

        return $sale;
    }

    public function activeOutstandingSalesForParty(Party $party): Collection
    {
        $sales = Sale::query()
            ->with('payments')
            ->where('party_id', $party->id)
            ->where('status', Sale::STATUS_ACTIVE)
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        return $this->attachToCollection($sales)
            ->filter(fn (Sale $sale) => (float) $sale->remaining_amount > 0.00001)
            ->values();
    }
}
