<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('incoming_letters', function (Blueprint $table) {
            $table->unsignedInteger('agenda_sequence')->nullable()->unique();
            $table->unsignedSmallInteger('agenda_year')->nullable()->index();
            $table->foreignId('classification_code_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('outgoing_letters', function (Blueprint $table) {
            $table->unsignedInteger('agenda_sequence')->nullable()->unique();
            $table->unsignedSmallInteger('agenda_year')->nullable()->index();
            $table->foreignId('classification_code_id')->nullable()->constrained()->nullOnDelete();
            $table->string('classification_code_snapshot', 32)->nullable();
            $table->string('security_classification', 16)->default('B');
            $table->unsignedInteger('official_sequence')->nullable()->unique();
            $table->unsignedSmallInteger('official_year')->nullable()->index();
        });

        Schema::create('letter_number_counters', function (Blueprint $table) {
            $table->id();
            $table->string('series', 32);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['series', 'year']);
        });

        $outgoingMax = DB::table('outgoing_letters')
            ->whereNotNull('letter_number')
            ->whereYear('issued_at', now()->year)
            ->count();

        if ($outgoingMax > 0) {
            DB::table('letter_number_counters')->insert([
                'series' => 'official-out',
                'year' => now()->year,
                'last_number' => $outgoingMax,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('letter_number_counters');

        Schema::table('outgoing_letters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('classification_code_id');
            $table->dropColumn('classification_code_snapshot');
            $table->dropUnique(['agenda_sequence']);
            $table->dropIndex(['agenda_year']);
            $table->dropUnique(['official_sequence']);
            $table->dropIndex(['official_year']);
            $table->dropColumn(['agenda_sequence', 'agenda_year', 'official_sequence', 'official_year']);
        });

        Schema::table('incoming_letters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('classification_code_id');
            $table->dropUnique(['agenda_sequence']);
            $table->dropIndex(['agenda_year']);
            $table->dropColumn(['agenda_sequence', 'agenda_year']);
        });
    }
};
