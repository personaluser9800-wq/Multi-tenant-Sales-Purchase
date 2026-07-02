<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEDGER_TYPES = ['sale', 'purchase', 'payment', 'opening_balance', 'bad_debt', 'bad_debt_recovery'];

    private const LEDGER_REBUILD_TABLE_PREFIX = 'ledger_bd_tmp_';

    public function up(): void
    {
        if (! Schema::hasTable('bad_debts')) {
            Schema::create('bad_debts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants');
                $table->foreignId('party_id')->constrained('parties');
                $table->decimal('amount', 15, 2);
                $table->unsignedInteger('date');
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'party_id', 'date'], 'bad_debts_tenant_party_date_idx');
                $table->index(['tenant_id', 'date'], 'bad_debts_tenant_date_idx');
            });
        }

        if (! Schema::hasTable('bad_debt_allocations')) {
            Schema::create('bad_debt_allocations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bad_debt_id')->constrained('bad_debts')->cascadeOnDelete();
                $table->foreignId('sale_id')->constrained('sales');
                $table->decimal('amount', 15, 2);
                $table->decimal('recovered_amount', 15, 2)->default(0);
                $table->timestamps();

                $table->unique(['bad_debt_id', 'sale_id'], 'bad_debt_allocations_bad_debt_sale_unique');
                $table->index('sale_id', 'bad_debt_allocations_sale_idx');
            });
        }

        if (! Schema::hasTable('bad_debt_recoveries')) {
            Schema::create('bad_debt_recoveries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants');
                $table->foreignId('bad_debt_id')->constrained('bad_debts')->cascadeOnDelete();
                $table->foreignId('payment_id')->constrained('payments');
                $table->decimal('amount', 15, 2);
                $table->unsignedInteger('date');
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->unique('payment_id', 'bad_debt_recoveries_payment_unique');
                $table->index(['tenant_id', 'date'], 'bad_debt_recoveries_tenant_date_idx');
            });
        }

        $this->rebuildLedgerTable(self::LEDGER_TYPES);
    }

    public function down(): void
    {
        if (Schema::hasTable('ledger')) {
            DB::table('ledger')
                ->whereIn('ref_table', ['bad_debts', 'bad_debt_recoveries'])
                ->delete();
        }

        Schema::dropIfExists('bad_debt_recoveries');
        Schema::dropIfExists('bad_debt_allocations');
        Schema::dropIfExists('bad_debts');

        $this->rebuildLedgerTable(['sale', 'purchase', 'payment', 'opening_balance']);
    }

    private function rebuildLedgerTable(array $types): void
    {
        if (! Schema::hasTable('ledger') || $this->ledgerSupportsTypes($types)) {
            return;
        }

        $temporaryTable = self::LEDGER_REBUILD_TABLE_PREFIX.substr(str_replace('.', '', uniqid('', true)), -12);

        Schema::create($temporaryTable, function (Blueprint $table) use ($temporaryTable, $types) {
            $table->id();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->decimal('dr_amount', 15, 2)->default(0);
            $table->decimal('cr_amount', 15, 2)->default(0);
            $table->enum('type', $types);
            $table->unsignedBigInteger('ref_id');
            $table->string('ref_table');
            $table->unsignedInteger('date')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unsignedBigInteger('tenant_id')->nullable();

            $table->foreign('party_id', $temporaryTable.'_party_fk')->references('id')->on('parties');
            $table->foreign('account_id', $temporaryTable.'_account_fk')->references('id')->on('accounts');
        });

        DB::table('ledger')
            ->orderBy('id')
            ->chunk(200, function (Collection $rows) use ($temporaryTable): void {
                DB::table($temporaryTable)->insert(
                    $rows->map(fn (object $row) => [
                        'id' => $row->id,
                        'party_id' => $row->party_id,
                        'account_id' => $row->account_id,
                        'dr_amount' => $row->dr_amount,
                        'cr_amount' => $row->cr_amount,
                        'type' => $row->type,
                        'ref_id' => $row->ref_id,
                        'ref_table' => $row->ref_table,
                        'date' => $row->date,
                        'created_at' => $row->created_at,
                        'tenant_id' => $row->tenant_id,
                    ])->all()
                );
            });

        Schema::drop('ledger');
        Schema::rename($temporaryTable, 'ledger');

        Schema::table('ledger', function (Blueprint $table) {
            $table->index('tenant_id', 'ledger_tenant_id_index');
            $table->index(['type', 'created_at'], 'ledger_type_created_at_idx');
            $table->index(['ref_table', 'ref_id'], 'ledger_ref_table_ref_id_idx');
            $table->index(['party_id', 'created_at'], 'ledger_party_created_at_idx');
            $table->index(['account_id', 'created_at'], 'ledger_account_created_at_idx');
            $table->index(['tenant_id', 'date'], 'ledger_tenant_date_idx');
            $table->index(['tenant_id', 'created_at'], 'ledger_tenant_created_idx');
            $table->index(['tenant_id', 'type', 'date'], 'ledger_tenant_type_date_idx');
            $table->index(['tenant_id', 'type', 'created_at'], 'ledger_tenant_type_created_idx');
            $table->index(['tenant_id', 'party_id', 'date'], 'ledger_tenant_party_date_idx');
            $table->index(['tenant_id', 'party_id', 'created_at'], 'ledger_tenant_party_created_idx');
            $table->index(['tenant_id', 'account_id', 'date'], 'ledger_tenant_account_date_idx');
            $table->index(['tenant_id', 'account_id', 'created_at'], 'ledger_tenant_account_created_idx');
            $table->index(['tenant_id', 'ref_table', 'ref_id'], 'ledger_tenant_ref_idx');
        });
    }

    private function ledgerSupportsTypes(array $types): bool
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            $record = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'ledger'");
            $sql = (string) ($record->sql ?? '');

            return collect($types)->every(fn (string $type) => str_contains($sql, "'".$type."'"));
        }

        if ($driver === 'mysql') {
            $record = DB::selectOne('SHOW CREATE TABLE ledger');
            $columns = array_values((array) $record);
            $sql = (string) ($columns[1] ?? '');

            return collect($types)->every(fn (string $type) => str_contains($sql, "'".$type."'"));
        }

        if ($driver === 'pgsql') {
            $constraints = DB::select("
                SELECT pg_get_constraintdef(oid) AS definition
                FROM pg_constraint
                WHERE conrelid = 'ledger'::regclass
                  AND contype = 'c'
            ");

            if ($constraints === []) {
                return true;
            }

            $definitions = collect($constraints)->pluck('definition')->implode(' ');

            return collect($types)->every(fn (string $type) => str_contains($definitions, "'".$type."'"));
        }

        return true;
    }
};
