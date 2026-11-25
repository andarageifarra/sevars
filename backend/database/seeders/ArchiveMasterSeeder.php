<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Retention;
use Illuminate\Database\Seeder;

class ArchiveMasterSeeder extends Seeder
{
    /**
     * Functional reference data for the archive module.
     * Generic administrative values, safe to keep or extend.
     * The retention periods are a temporary operational baseline, not a
     * verified school-specific Jadwal Retensi Arsip.
     */
    public function run(): void
    {
        foreach ([
            ['name' => 'Umum', 'code' => 'UM', 'description' => 'Administrasi umum sekolah.'],
            ['name' => 'Kepegawaian', 'code' => 'KP', 'description' => 'Kepegawaian dan SDM.'],
            ['name' => 'Keuangan', 'code' => 'KU', 'description' => 'Keuangan dan sarana.'],
        ] as $category) {
            Category::updateOrCreate(['name' => $category['name']], $category);
        }

        Retention::updateOrCreate(
            ['name' => 'Jadwal Retensi Umum (5 tahun)'],
            [
                'classification_code_id' => null,
                'active_years' => 2,
                'inactive_years' => 3,
                'status' => Retention::STATUS_ACTIVE,
                'description' => 'Acuan operasional sementara yang merujuk pada standar umum kearsipan pemerintah daerah: aktif 2 tahun dan inaktif 3 tahun. Bukan Jadwal Retensi Arsip resmi sekolah; verifikasi dengan JRA yang berlaku sebelum pemindahan atau pemusnahan arsip.',
            ]
        );
    }
}
