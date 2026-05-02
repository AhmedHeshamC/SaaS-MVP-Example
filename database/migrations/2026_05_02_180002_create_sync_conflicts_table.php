<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_conflicts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('sync_log_id');
            $table->string('external_id', 100);
            $table->jsonb('external_data');
            $table->uuid('existing_conference_id')->nullable();
            $table->enum('conflict_type', ['duplicate', 'validation_failed', 'data_mismatch']);
            $table->enum('resolution', ['pending', 'created', 'updated', 'skipped', 'failed'])->default('pending');
            $table->text('resolution_notes')->nullable();
            $table->uuid('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->foreign('sync_log_id')->references('id')->on('sync_logs')->cascadeOnDelete();
            $table->foreign('existing_conference_id')->references('id')->on('conferences')->nullOnDelete();
            $table->foreign('resolved_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_conflicts');
    }
};
