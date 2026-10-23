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
        Schema::table('outgoing_letters', function (Blueprint $table) {
            $table->string('signed_file_path')->nullable()->after('signed_at');
            $table->string('signed_file_name')->nullable()->after('signed_file_path');
            $table->string('signed_file_mime', 128)->nullable()->after('signed_file_name');
            $table->unsignedBigInteger('signed_file_size')->nullable()->after('signed_file_mime');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('outgoing_letters', function (Blueprint $table) {
            $table->dropColumn([
                'signed_file_path',
                'signed_file_name',
                'signed_file_mime',
                'signed_file_size',
            ]);
        });
    }
};
