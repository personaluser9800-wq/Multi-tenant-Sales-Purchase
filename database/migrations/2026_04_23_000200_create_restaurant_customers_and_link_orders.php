<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'name']);
            $table->index(['tenant_id', 'is_default']);
        });

        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->foreignId('restaurant_customer_id')
                ->nullable()
                ->after('restaurant_table_id')
                ->constrained('restaurant_customers')
                ->nullOnDelete();

            $table->index(['restaurant_customer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('restaurant_customer_id');
        });

        Schema::dropIfExists('restaurant_customers');
    }
};
