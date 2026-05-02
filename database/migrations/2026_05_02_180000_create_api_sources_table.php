<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_sources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->string('base_url', 500);
            $table->enum('auth_type', ['none', 'bearer', 'api_key', 'oauth2'])->default('none');
            $table->text('auth_credentials')->nullable(); // Encrypted JSON
            $table->jsonb('mapping_config')->nullable();
            $table->enum('sync_frequency', ['manual', 'hourly', 'daily', 'weekly', 'custom'])->default('manual');
            $table->string('sync_cron', 100)->nullable();
            $table->string('sync_timezone', 50)->default('UTC');
            $table->timestamp('last_sync_at')->nullable();
            $table->enum('last_sync_status', ['success', 'partial', 'failed', 'running'])->nullable();
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_sources');
    }
};
