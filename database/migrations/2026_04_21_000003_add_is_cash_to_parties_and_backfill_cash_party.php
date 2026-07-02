<?php

use App\Helpers\DateHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('parties', 'is_cash')) {
            Schema::table('parties', function (Blueprint $table) {
                $table->boolean('is_cash')->default(false)->after('opening_balance_date');
            });
        }

        DB::table('parties')
            ->whereNull('is_cash')
            ->update(['is_cash' => false]);

        DB::table('tenants')
            ->select(['id'])
            ->orderBy('id')
            ->chunkById(100, function (Collection $tenants): void {
                foreach ($tenants as $tenant) {
                    $this->ensureTenantCashParty((int) $tenant->id);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('parties', 'is_cash')) {
            Schema::table('parties', function (Blueprint $table) {
                $table->dropColumn('is_cash');
            });
        }
    }

    private function ensureTenantCashParty(int $tenantId): void
    {
        $existingCashParty = DB::table('parties')
            ->where('tenant_id', $tenantId)
            ->where('is_cash', true)
            ->orderBy('id')
            ->first();

        if ($existingCashParty) {
            DB::table('parties')
                ->where('tenant_id', $tenantId)
                ->where('is_cash', true)
                ->where('id', '!=', $existingCashParty->id)
                ->update([
                    'is_cash' => false,
                    'updated_at' => now(),
                ]);

            return;
        }

        $namedCashParty = DB::table('parties')
            ->where('tenant_id', $tenantId)
            ->whereRaw('LOWER(name) = ?', ['cashparty'])
            ->orderBy('id')
            ->first();

        if ($namedCashParty) {
            DB::table('parties')
                ->where('id', $namedCashParty->id)
                ->update([
                    'name' => 'CashParty',
                    'is_cash' => true,
                    'updated_at' => now(),
                ]);

            return;
        }

        $timestamp = now();

        DB::table('parties')->insert([
            'tenant_id' => $tenantId,
            'name' => 'CashParty',
            'phone' => null,
            'address' => null,
            'opening_balance' => 0,
            'opening_balance_side' => 'dr',
            'opening_balance_date' => DateHelper::currentBsInt(),
            'is_cash' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }
};
