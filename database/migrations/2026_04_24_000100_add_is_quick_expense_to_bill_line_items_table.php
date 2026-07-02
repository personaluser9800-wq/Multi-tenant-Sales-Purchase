<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bill_line_items', function (Blueprint $table) {
            $table->boolean('is_quick_expense')->default(false)->after('expense_category_id');
            $table->index(['line_type', 'is_quick_expense'], 'bill_line_items_line_quick_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bill_line_items', function (Blueprint $table) {
            $table->dropIndex('bill_line_items_line_quick_idx');
            $table->dropColumn('is_quick_expense');
        });
    }
};
