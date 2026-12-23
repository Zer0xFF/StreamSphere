<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('m3u8_proxy_logs');

        Schema::create('xtream_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action_type', 40)->index();
            $table->foreignId('provider_id')->nullable()->constrained('providers')->nullOnDelete();
            $table->string('category', 20)->nullable();
            $table->string('device_username')->nullable()->index();
            $table->string('filename')->nullable();
            $table->string('action_detail')->nullable();
            $table->string('status', 20)->index();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('effective_host')->nullable();
            $table->boolean('rewritten')->default(false);
            $table->boolean('cache_hit')->default(false);
            $table->string('client_ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['action_type', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xtream_logs');
    }
};
