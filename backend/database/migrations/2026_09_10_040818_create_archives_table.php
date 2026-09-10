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
        Schema::create('archives', function (Blueprint $table) {
            $table->id();
            $table->string('archivable_type', 128);
            $table->unsignedBigInteger('archivable_id');
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('classification_code_id')->nullable()->constrained('classification_codes')->nullOnDelete();
            $table->foreignId('retention_id')->nullable()->constrained('retentions')->nullOnDelete();
            $table->unsignedSmallInteger('retention_active_years')->nullable();
            $table->unsignedSmallInteger('retention_inactive_years')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('archived_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['archivable_type', 'archivable_id']);
            $table->index('archived_at');
            $table->index('expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('archives');
    }
};
