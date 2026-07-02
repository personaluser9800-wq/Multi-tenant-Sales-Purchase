<?php

namespace App\Services;

use App\Helpers\DateHelper;
use App\Models\Account;
use App\Models\BadDebt;
use App\Models\BadDebtAllocation;
use App\Models\BadDebtRecovery;
use App\Models\Party;
use App\Models\Payment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BadDebtService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly PaymentService $payments,
        private readonly SaleBalanceService $saleBalances,
    ) {}

    public function writeOff(Party $party, array $data): BadDebt
    {
        return DB::transaction(function () use ($party, $data) {
            $currentBalance = (float) $this->ledger->partyBalance((string) $party->id);

            if ($currentBalance <= 0.00001) {
                throw new InvalidArgumentException('Bad debt can only be written off for a receivable party balance.');
            }

            $amount = round((float) ($data['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('Bad debt amount must be greater than zero.');
            }

            $outstandingSales = $this->saleBalances->activeOutstandingSalesForParty($party);
            if ($outstandingSales->isEmpty()) {
                throw new InvalidArgumentException('Bad debt can only be written off against active unpaid sales in this version.');
            }

            $allocatableAmount = round((float) $outstandingSales->sum(fn ($sale) => (float) $sale->remaining_amount), 2);
            $maximumWriteOff = round(min($currentBalance, $allocatableAmount), 2);

            if ($amount > $maximumWriteOff + 0.00001) {
                throw new InvalidArgumentException('Only '.number_format($maximumWriteOff, 2).' can be written off from the current unpaid sales balance.');
            }

            $badDebt = BadDebt::query()->create([
                'party_id' => $party->id,
                'amount' => $amount,
                'date' => (int) ($data['date'] ?? DateHelper::currentBsInt()),
                'notes' => $data['notes'] ?? null,
            ]);

            $this->ledger->recordBadDebt($badDebt);
            $this->allocateAcrossSales($badDebt, $outstandingSales);

            return $this->loadBadDebt($badDebt);
        });
    }

    public function recover(BadDebt $badDebt, array $data): BadDebtRecovery
    {
        return DB::transaction(function () use ($badDebt, $data) {
            $badDebt->loadMissing(['party', 'allocations.sale']);

            $remainingAmount = $this->remainingAmount($badDebt);
            if ($remainingAmount <= 0.00001) {
                throw new InvalidArgumentException('This bad debt is already fully recovered.');
            }

            $amount = round((float) ($data['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('Recovery amount must be greater than zero.');
            }

            if ($amount > $remainingAmount + 0.00001) {
                throw new InvalidArgumentException('Recovery amount cannot exceed the remaining bad debt balance of '.number_format($remainingAmount, 2).'.');
            }

            $accountExists = Account::query()->whereKey($data['account_id'] ?? null)->exists();
            if (! $accountExists) {
                throw new InvalidArgumentException('The selected recovery account is invalid for this tenant.');
            }

            $payment = $this->payments->create([
                'party_id' => $badDebt->party_id,
                'amount' => $amount,
                'type' => 'received',
                'account_id' => $data['account_id'],
                'cheque_number' => $data['cheque_number'] ?? null,
                'sale_id' => null,
                'purchase_id' => null,
                'notes' => $data['notes'] ?? null,
                'date' => (int) ($data['date'] ?? DateHelper::currentBsInt()),
            ]);

            $recovery = BadDebtRecovery::query()->create([
                'bad_debt_id' => $badDebt->id,
                'payment_id' => $payment->id,
                'amount' => $amount,
                'date' => (int) ($data['date'] ?? DateHelper::currentBsInt()),
                'notes' => $data['notes'] ?? null,
            ]);

            $this->ledger->recordBadDebtRecovery($recovery);
            $this->allocateRecovery($badDebt, $amount);

            return $recovery->load(['payment.account', 'badDebt.party']);
        });
    }

    public function summaryForParty(Party $party): array
    {
        $rows = BadDebt::query()
            ->where('party_id', $party->id)
            ->withSum('recoveries as recovered_amount', 'amount')
            ->get();

        $openAmount = (float) $rows->sum(function (BadDebt $badDebt) {
            return max(0, (float) $badDebt->amount - (float) ($badDebt->recovered_amount ?? 0));
        });

        return [
            'open_bad_debt_amount' => round($openAmount, 2),
            'recovered_bad_debt_amount' => round((float) $rows->sum(fn (BadDebt $badDebt) => (float) ($badDebt->recovered_amount ?? 0)), 2),
        ];
    }

    public function ledgerRecordsForParty(Party $party): Collection
    {
        return BadDebt::query()
            ->where('party_id', $party->id)
            ->withSum('recoveries as recovered_amount', 'amount')
            ->latest('date')
            ->latest('id')
            ->get()
            ->map(function (BadDebt $badDebt) {
                $badDebt->recovered_amount = round((float) ($badDebt->recovered_amount ?? 0), 2);
                $badDebt->remaining_amount = round(max(0, (float) $badDebt->amount - $badDebt->recovered_amount), 2);

                return $badDebt;
            });
    }

    private function allocateAcrossSales(BadDebt $badDebt, Collection $sales): void
    {
        $remaining = round((float) $badDebt->amount, 2);

        foreach ($sales as $sale) {
            $remainingAmount = round((float) $sale->remaining_amount, 2);
            if ($remainingAmount <= 0) {
                continue;
            }

            $allocatedAmount = min($remaining, $remainingAmount);
            if ($allocatedAmount <= 0) {
                continue;
            }

            BadDebtAllocation::query()->create([
                'bad_debt_id' => $badDebt->id,
                'sale_id' => $sale->id,
                'amount' => $allocatedAmount,
                'recovered_amount' => 0,
            ]);

            $remaining = round($remaining - $allocatedAmount, 2);
            if ($remaining <= 0) {
                break;
            }
        }

        if ($remaining > 0.00001) {
            throw new InvalidArgumentException('Could not allocate the full bad debt amount across unpaid sales.');
        }
    }

    private function allocateRecovery(BadDebt $badDebt, float $amount): void
    {
        $remaining = round($amount, 2);

        $allocations = $badDebt->allocations()
            ->with('sale:id,date')
            ->get()
            ->sortBy(fn (BadDebtAllocation $allocation) => [$allocation->sale?->date ?? 0, $allocation->sale_id, $allocation->id])
            ->values();

        foreach ($allocations as $allocation) {
            $available = round((float) $allocation->amount - (float) $allocation->recovered_amount, 2);
            if ($available <= 0) {
                continue;
            }

            $applied = min($remaining, $available);
            if ($applied <= 0) {
                continue;
            }

            $allocation->update([
                'recovered_amount' => round((float) $allocation->recovered_amount + $applied, 2),
            ]);

            $remaining = round($remaining - $applied, 2);
            if ($remaining <= 0) {
                break;
            }
        }

        if ($remaining > 0.00001) {
            throw new InvalidArgumentException('Could not apply the full recovery amount against written-off sales.');
        }
    }

    private function remainingAmount(BadDebt $badDebt): float
    {
        $recovered = (float) $badDebt->recoveries()->sum('amount');

        return round(max(0, (float) $badDebt->amount - $recovered), 2);
    }

    private function loadBadDebt(BadDebt $badDebt): BadDebt
    {
        return $badDebt->load([
            'party',
            'allocations.sale',
            'recoveries.payment.account',
        ]);
    }
}
