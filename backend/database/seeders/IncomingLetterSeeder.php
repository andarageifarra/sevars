<?php

namespace Database\Seeders;

use App\Models\Disposition;
use App\Models\IncomingLetter;
use App\Models\User;
use Illuminate\Database\Seeder;

class IncomingLetterSeeder extends Seeder
{
    /**
     * Minimal development samples. Every record is clearly labeled
     * as seed data and safe to delete.
     */
    public function run(): void
    {
        $staf = User::where('email', 'hata@sevars.local')->first();
        $kepala = User::where('email', 'eka@sevars.local')->first();

        if ($staf === null || $kepala === null) {
            return;
        }

        $first = IncomingLetter::updateOrCreate(
            ['registration_number' => 'SEED-REG-0001'],
            [
                'letter_number' => '421/SEED-001/SMK11/I/2026 (CONTOH)',
                'letter_date' => '2026-01-05',
                'received_date' => '2026-01-06',
                'sender' => 'Dinas Pendidikan (CONTOH SEED)',
                'subject' => 'Undangan rapat koordinasi (CONTOH SEED)',
                'description' => 'Data contoh untuk pengembangan. Aman untuk dihapus.',
                'priority' => IncomingLetter::PRIORITY_NORMAL,
                'status' => IncomingLetter::STATUS_DISPOSED,
                'created_by' => $staf->id,
            ]
        );

        Disposition::updateOrCreate(
            [
                'incoming_letter_id' => $first->id,
                'to_user_id' => $kepala->id,
            ],
            [
                'from_user_id' => $staf->id,
                'instruction' => 'Mohon arahan Bapak/Ibu Kepala Sekolah (CONTOH SEED).',
                'status' => Disposition::STATUS_PENDING,
            ]
        );

        IncomingLetter::updateOrCreate(
            ['registration_number' => 'SEED-REG-0002'],
            [
                'letter_number' => '420/SEED-002/SMK11/I/2026 (CONTOH)',
                'letter_date' => '2026-01-08',
                'received_date' => '2026-01-09',
                'sender' => 'Komite Sekolah (CONTOH SEED)',
                'subject' => 'Permohonan data kegiatan (CONTOH SEED)',
                'description' => 'Data contoh untuk pengembangan. Aman untuk dihapus.',
                'priority' => IncomingLetter::PRIORITY_IMPORTANT,
                'status' => IncomingLetter::STATUS_REGISTERED,
                'created_by' => $staf->id,
            ]
        );
    }
}
