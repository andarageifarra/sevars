<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispositions', function (Blueprint $table) {
            $table->json('instructions')->nullable();
            $table->uuid('batch_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('dispositions', function (Blueprint $table) {
            $table->dropIndex(['batch_id']);
            $table->dropColumn(['instructions', 'batch_id']);
        });
    }
};
