<?php

namespace App\Services;

use App\Helpers\DateHelper;
use App\Models\Party;
use Illuminate\Support\Facades\DB;

class CashPartyService
{
    public function ensureTenantCashParty(int $tenantId): Party
    {
        return DB::transaction(function () use ($tenantId): Party {
            $cashParty = Party::query()
                ->where('tenant_id', $tenantId)
                ->where('is_cash', true)
                ->lockForUpdate()
                ->orderBy('id')
                ->first();

            if ($cashParty) {
                Party::query()
                    ->where('tenant_id', $tenantId)
                    ->where('is_cash', true)
                    ->where('id', '!=', $cashParty->id)
                    ->update(['is_cash' => false]);

                if ($cashParty->name !== Party::CASH_PARTY_NAME) {
                    $cashParty->update(['name' => Party::CASH_PARTY_NAME]);
                }

                return $cashParty->fresh();
            }

            $namedCashParty = Party::query()
                ->where('tenant_id', $tenantId)
                ->whereRaw('LOWER(name) = ?', [strtolower(Party::CASH_PARTY_NAME)])
                ->lockForUpdate()
                ->orderBy('id')
                ->first();

            if ($namedCashParty) {
                $namedCashParty->update([
                    'name' => Party::CASH_PARTY_NAME,
                    'is_cash' => true,
                ]);

                return $namedCashParty->fresh();
            }

            return Party::query()->create([
                'tenant_id' => $tenantId,
                'name' => Party::CASH_PARTY_NAME,
                'phone' => null,
                'address' => null,
                'opening_balance' => 0,
                'opening_balance_side' => 'dr',
                'opening_balance_date' => DateHelper::currentBsInt(),
                'is_cash' => true,
            ]);
        });
    }

    public function findForTenant(int $tenantId): ?Party
    {
        return Party::query()
            ->where('tenant_id', $tenantId)
            ->where('is_cash', true)
            ->orderBy('id')
            ->first();
    }
}
