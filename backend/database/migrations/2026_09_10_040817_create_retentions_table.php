<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('retentions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 128);
            $table->foreignId('classification_code_id')->nullable()->constrained('classification_codes')->nullOnDelete();
            $table->unsignedSmallInteger('active_years')->default(2);
            $table->unsignedSmallInteger('inactive_years')->default(3);
            $table->string('status', 16)->default('active');
            $table->string('description', 255)->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('retentions');
    }
};
