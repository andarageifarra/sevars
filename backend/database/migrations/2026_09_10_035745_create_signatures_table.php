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
        Schema::create('signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outgoing_letter_id')->constrained('outgoing_letters')->cascadeOnDelete();
            $table->foreignId('signer_id')->constrained('users')->restrictOnDelete();
            $table->string('mode', 16)->default('sequential');
            $table->unsignedInteger('sign_order')->default(1);
            $table->string('status', 16)->default('pending');
            $table->string('payload_hash', 64)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();

            $table->index('outgoing_letter_id');
            $table->index('signer_id');
            $table->index('status');
            $table->unique(['outgoing_letter_id', 'signer_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('signatures');
    }
};
