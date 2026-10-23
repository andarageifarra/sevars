<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('signature_image_path')->nullable();
        });

        Schema::table('outgoing_letters', function (Blueprint $table) {
            $table->string('signature_type', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('outgoing_letters', function (Blueprint $table) {
            $table->dropColumn('signature_type');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('signature_image_path');
        });
    }
};
