<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conference_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('conference_id');
            $table->uuid('user_id');
            $table->enum('action', ['created', 'updated', 'deleted', 'restored']);
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->foreign('conference_id')->references('id')->on('conferences')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conference_audit_logs');
    }
};
