<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\ClassificationCode;
use App\Models\Retention;
use Illuminate\Database\Seeder;

class ArchiveMasterSeeder extends Seeder
{
    /**
     * Functional reference data for the archive module.
     * Generic administrative values, safe to keep or extend.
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

        $umum = ClassificationCode::updateOrCreate(
            ['code' => 'UM.01'],
            ['title' => 'Surat-menyurat umum', 'description' => 'Korespondensi administratif umum.']
        );

        ClassificationCode::updateOrCreate(
            ['code' => 'KP.02'],
            ['title' => 'Penugasan pegawai', 'description' => 'Surat tugas dan penugasan.']
        );

        Retention::updateOrCreate(
            ['name' => 'Jadwal Retensi Umum (5 tahun)'],
            [
                'classification_code_id' => $umum->id,
                'active_years' => 2,
                'inactive_years' => 3,
                'status' => Retention::STATUS_ACTIVE,
                'description' => 'Aktif 2 tahun, inaktif 3 tahun.',
            ]
        );
    }
}
