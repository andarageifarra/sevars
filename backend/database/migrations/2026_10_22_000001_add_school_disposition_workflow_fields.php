<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incoming_letters', function (Blueprint $table) {
            $table->string('letter_nature', 24)->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
        });

        Schema::table('dispositions', function (Blueprint $table) {
            $table->string('target_unit', 32)->nullable();
            $table->text('instruction_note')->nullable();
            $table->foreignId('forwarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('forwarded_at')->nullable();
        });

        DB::table('dispositions')->whereNull('forwarded_at')->update([
            'forwarded_at' => DB::raw('created_at'),
        ]);
    }

    public function down(): void
    {
        Schema::table('dispositions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('forwarded_by');
            $table->dropColumn(['target_unit', 'instruction_note', 'forwarded_at']);
        });

        Schema::table('incoming_letters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['letter_nature', 'verified_at']);
        });
    }
};
