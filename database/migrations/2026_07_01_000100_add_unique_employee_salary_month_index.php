<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicate = DB::table('employee_salaries')
            ->select('tenant_id', 'employee_id', 'salary_month', DB::raw('COUNT(*) as row_count'))
            ->whereNotNull('tenant_id')
            ->whereNotNull('employee_id')
            ->groupBy('tenant_id', 'employee_id', 'salary_month')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicate !== null) {
            throw new RuntimeException(sprintf(
                'Cannot add unique salary sheet index; duplicate rows exist for tenant_id=%s, employee_id=%s, salary_month=%s.',
                $duplicate->tenant_id,
                $duplicate->employee_id,
                $duplicate->salary_month
            ));
        }

        Schema::table('employee_salaries', function (Blueprint $table): void {
            $table->dropIndex('employee_salaries_tenant_employee_month_idx');
            $table->unique(['tenant_id', 'employee_id', 'salary_month'], 'employee_salaries_tenant_employee_month_idx');
        });
    }

    public function down(): void
    {
        Schema::table('employee_salaries', function (Blueprint $table): void {
            $table->dropUnique('employee_salaries_tenant_employee_month_idx');
            $table->index(['tenant_id', 'employee_id', 'salary_month'], 'employee_salaries_tenant_employee_month_idx');
        });
    }
};
