<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_notices', function (Blueprint $table) {
            $table->id();
            $table->string('source_key');
            $table->string('municipality_name');
            $table->string('unique_key', 64)->unique();
            $table->string('content_hash', 64)->index();
            $table->string('title');
            $table->date('published_on')->nullable()->index();
            $table->text('notice_url');
            $table->text('document_url')->nullable();
            $table->text('excerpt')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('first_seen_at')->nullable()->index();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamps();

            $table->index(['source_key', 'published_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_notices');
    }
};
