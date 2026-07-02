<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('item_ledgers', 'business_date')) {
            Schema::table('item_ledgers', function (Blueprint $table): void {
                $table->unsignedInteger('business_date')->nullable()->after('foreign_key');
                $table->index(['tenant_id', 'item_id', 'business_date'], 'item_ledgers_tenant_item_business_date_idx');
            });
        }

        DB::table('item_ledgers')
            ->leftJoin('bill_line_items', 'item_ledgers.foreign_key', '=', 'bill_line_items.id')
            ->leftJoin('sales', function ($join): void {
                $join->on('bill_line_items.bill_id', '=', 'sales.id')
                    ->where('bill_line_items.bill_type', '=', 'sale');
            })
            ->leftJoin('purchases', function ($join): void {
                $join->on('bill_line_items.bill_id', '=', 'purchases.id')
                    ->where('bill_line_items.bill_type', '=', 'purchase');
            })
            ->whereIn('item_ledgers.identifier', ['sale', 'purchase'])
            ->whereNull('item_ledgers.business_date')
            ->update([
                'item_ledgers.business_date' => DB::raw('COALESCE(sales.date, purchases.date)'),
            ]);

        DB::table('item_ledgers')
            ->where('identifier', 'opening_stock')
            ->whereNull('business_date')
            ->update([
                'business_date' => 1,
            ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('item_ledgers', 'business_date')) {
            Schema::table('item_ledgers', function (Blueprint $table): void {
                $table->dropIndex('item_ledgers_tenant_item_business_date_idx');
                $table->dropColumn('business_date');
            });
        }
    }
};
