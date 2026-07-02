<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->makePartyForeignNullable('sales');
        $this->makePartyForeignNullable('purchases');
        $this->makePartyForeignNullable('payments');
    }

    public function down(): void
    {
        $this->makePartyForeignRequired('sales');
        $this->makePartyForeignRequired('purchases');
        $this->makePartyForeignRequired('payments');
    }

    private function makePartyForeignNullable(string $table): void
    {
        Schema::table($table, function (Blueprint $table): void {
            $table->dropForeign(['party_id']);
        });

        Schema::table($table, function (Blueprint $table): void {
            $table->unsignedBigInteger('party_id')->nullable()->change();
        });

        Schema::table($table, function (Blueprint $table): void {
            $table->foreign('party_id')->references('id')->on('parties')->nullOnDelete();
        });
    }

    private function makePartyForeignRequired(string $table): void
    {
        Schema::table($table, function (Blueprint $table): void {
            $table->dropForeign(['party_id']);
        });

        Schema::table($table, function (Blueprint $table): void {
            $table->unsignedBigInteger('party_id')->nullable(false)->change();
        });

        Schema::table($table, function (Blueprint $table): void {
            $table->foreign('party_id')->references('id')->on('parties');
        });
    }
};
