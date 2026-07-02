<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable()->after('currency_code');
            $table->timestamp('blocked_at')->nullable()->after('expires_at');
            $table->text('block_message')->nullable()->after('blocked_at');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn(['expires_at', 'blocked_at', 'block_message']);
        });
    }
};
