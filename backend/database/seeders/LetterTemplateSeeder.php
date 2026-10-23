<?php

namespace Database\Seeders;

use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use App\Models\User;
use Illuminate\Database\Seeder;

class LetterTemplateSeeder extends Seeder
{
    /**
     * Minimal development samples. Clearly labeled, safe to delete.
     */
    public function run(): void
    {
        $admin = User::where('email', 'admin@sevars.local')->first();
        $staf = User::where('email', 'hata@sevars.local')->first();

        if ($admin === null || $staf === null) {
            return;
        }

        $tugas = LetterTemplate::updateOrCreate(
            ['name' => 'Surat Tugas (CONTOH SEED)'],
            [
                'category' => 'Kepegawaian',
                'type' => 'resmi',
                'body' => "SURAT TUGAS\nNomor: {{nomor}}\n\nYang bertanda tangan di bawah ini menugaskan:\n\nNama: {{nama}}\nNIP: {{nip}}\n\nUntuk: {{keperluan}}\nPada: {{tanggal}}",
                'placeholders' => ['nomor', 'nama', 'nip', 'keperluan', 'tanggal'],
                'status' => LetterTemplate::STATUS_ACTIVE,
                'created_by' => $admin->id,
            ]
        );

        LetterTemplate::updateOrCreate(
            ['name' => 'Undangan Rapat (CONTOH SEED)'],
            [
                'category' => 'Rapat',
                'type' => 'dinas',
                'body' => "UNDANGAN RAPAT\n\nYth. {{penerima}}\n\nMengharap kehadiran pada:\nHari/Tanggal: {{hari_tanggal}}\nTempat: {{tempat}}\nAcara: {{acara}}",
                'placeholders' => ['penerima', 'hari_tanggal', 'tempat', 'acara'],
                'status' => LetterTemplate::STATUS_ACTIVE,
                'created_by' => $admin->id,
            ]
        );

        // Keep previously seeded examples clean without changing user-authored templates.
        LetterTemplate::query()
            ->whereIn('name', ['Surat Tugas (CONTOH SEED)', 'Undangan Rapat (CONTOH SEED)'])
            ->each(function (LetterTemplate $template): void {
                $template->body = preg_replace('/\n*\(CONTOH SEED\s*[—–-]\s*aman untuk dihapus\)\s*$/u', '', $template->body);
                $template->save();
            });

        OutgoingLetter::query()
            ->where('template_name', 'Undangan Rapat (CONTOH SEED)')
            ->where('status', OutgoingLetter::STATUS_DRAFT)
            ->each(function (OutgoingLetter $letter): void {
                $letter->content = preg_replace('/\n*\(CONTOH SEED\s*[—–-]\s*aman untuk dihapus\)\s*/u', '', $letter->content);
                $letter->content = preg_replace('/\\\\\s*$/', '', $letter->content);
                $letter->save();
            });

        OutgoingLetter::updateOrCreate(
            ['registration_number' => 'SEED-OUT-0001'],
            [
                'subject' => 'Draf surat tugas (CONTOH SEED)',
                'content' => "SURAT TUGAS\nNomor: 094/SEED/2026\n\nYang bertanda tangan di bawah ini menugaskan:\n\nNama: Pegawai Contoh\n\nUntuk: Koordinasi (CONTOH SEED — aman untuk dihapus)",
                'placeholder_values' => ['nomor' => '094/SEED/2026', 'nama' => 'Pegawai Contoh'],
                'template_id' => $tugas->id,
                'template_name' => $tugas->name,
                'priority' => 'normal',
                'status' => OutgoingLetter::STATUS_DRAFT,
                'created_by' => $staf->id,
            ]
        );
    }
}
