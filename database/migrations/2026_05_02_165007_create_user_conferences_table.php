<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_conferences', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id');
            $table->uuid('conference_id');
            $table->enum('rsvp_status', ['going', 'interested', 'not_going'])->nullable();
            $table->text('personal_notes')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'conference_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('conference_id')->references('id')->on('conferences')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_conferences');
    }
};
