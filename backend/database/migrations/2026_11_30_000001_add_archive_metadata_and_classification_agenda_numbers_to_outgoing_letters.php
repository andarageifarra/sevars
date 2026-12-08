<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outgoing_letters', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('agenda_year')->constrained()->nullOnDelete();
            $table->dropUnique(['agenda_sequence']);
        });
    }

    public function down(): void
    {
        Schema::table('outgoing_letters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
            $table->unique('agenda_sequence');
        });
    }
};
