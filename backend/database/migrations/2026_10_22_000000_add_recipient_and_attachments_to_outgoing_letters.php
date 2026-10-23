<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outgoing_letters', function (Blueprint $table) {
            $table->string('recipient_name')->nullable();
            $table->string('recipient_position')->nullable();
            $table->string('recipient_institution')->nullable();
            $table->text('recipient_address')->nullable();
            $table->string('recipient_alignment', 8)->default('left');
            $table->string('attachment_note', 255)->nullable();
            $table->json('attachments')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('outgoing_letters', function (Blueprint $table) {
            $table->dropColumn([
                'recipient_name',
                'recipient_position',
                'recipient_institution',
                'recipient_address',
                'recipient_alignment',
                'attachment_note',
                'attachments',
            ]);
        });
    }
};
