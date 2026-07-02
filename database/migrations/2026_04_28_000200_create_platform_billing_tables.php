<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_billing_settings', function (Blueprint $table): void {
            $table->id();
            $table->decimal('base_monthly_price', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('tenant_module_prices', function (Blueprint $table): void {
            $table->id();
            $table->string('module_key', 80)->unique();
            $table->decimal('monthly_price', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('platform_payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('account_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('qr_path')->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('subscription_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('invoice_number')->unique();
            $table->unsignedInteger('days');
            $table->json('requested_modules')->nullable();
            $table->decimal('base_amount', 12, 2)->default(0);
            $table->decimal('module_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('status', 30)->default('pending');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('subscription_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->string('module_key', 80)->nullable();
            $table->decimal('monthly_price', 12, 2)->default(0);
            $table->unsignedInteger('days');
            $table->decimal('amount', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('tenant_payment_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_payment_method_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference')->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('proof_path')->nullable();
            $table->string('status', 30)->default('pending');
            $table->text('tenant_note')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_payment_submissions');
        Schema::dropIfExists('subscription_invoice_lines');
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('platform_payment_methods');
        Schema::dropIfExists('tenant_module_prices');
        Schema::dropIfExists('platform_billing_settings');
    }
};
