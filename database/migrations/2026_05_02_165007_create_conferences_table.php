<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('location', 255)->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('website_url', 500)->nullable();
            $table->uuid('category_id')->nullable();
            $table->string('external_id', 100)->nullable()->unique();
            $table->uuid('source_api_id')->nullable();
            $table->enum('status', ['draft', 'published', 'cancelled'])->default('published');
            $table->boolean('is_featured')->default(false);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('category_id')->references('id')->on('categories')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conferences');
    }
};
