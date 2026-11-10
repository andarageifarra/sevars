<?php

namespace Database\Seeders;

use App\Models\ClassificationCode;
use Illuminate\Database\Seeder;

class ClassificationCodeSeeder extends Seeder
{
    /**
     * Initial archive classification subjects for government and school records.
     *
     * @var array<string, array{title: string, description: string, children: array<string, array{title: string, children?: array<string, string>}>}>
     */
    private const GROUPS = [
        '000' => [
            'title' => 'Umum / Ketatausahaan',
            'description' => 'Administrasi umum dan ketatausahaan.',
            'children' => [
                '000.01' => ['title' => 'Organisasi', 'children' => ['000.01.01' => 'Struktur dan tata kerja', '000.01.02' => 'Pembentukan dan perubahan organisasi']],
                '000.02' => ['title' => 'Tatalaksana', 'children' => ['000.02.01' => 'Prosedur kerja', '000.02.02' => 'Standar pelayanan']],
                '000.03' => ['title' => 'Kepegawaian', 'children' => ['000.03.01' => 'Administrasi kepegawaian umum', '000.03.02' => 'Disiplin pegawai']],
                '000.04' => ['title' => 'Keuangan', 'children' => ['000.04.01' => 'Administrasi keuangan umum', '000.04.02' => 'Pertanggungjawaban umum']],
                '000.05' => ['title' => 'Perlengkapan', 'children' => ['000.05.01' => 'Pengadaan barang', '000.05.02' => 'Inventarisasi barang']],
                '000.06' => ['title' => 'Hukum', 'children' => ['000.06.01' => 'Peraturan dan keputusan', '000.06.02' => 'Perjanjian dan bantuan hukum']],
                '000.07' => ['title' => 'Hubungan masyarakat', 'children' => ['000.07.01' => 'Publikasi dan dokumentasi', '000.07.02' => 'Hubungan kelembagaan']],
                '000.08' => ['title' => 'Persuratan dan kearsipan', 'children' => ['000.08.01' => 'Surat masuk dan keluar', '000.08.02' => 'Pengelolaan arsip']],
            ],
        ],
        '100' => [
            'title' => 'Pemerintahan / Administrasi Wilayah',
            'description' => 'Penyelenggaraan pemerintahan dan administrasi wilayah.',
            'children' => [
                '100.01' => ['title' => 'Penyelenggaraan pemerintahan', 'children' => ['100.01.01' => 'Kebijakan pemerintahan', '100.01.02' => 'Koordinasi pemerintahan']],
                '100.02' => ['title' => 'Administrasi kewilayahan', 'children' => ['100.02.01' => 'Data wilayah', '100.02.02' => 'Kerja sama wilayah']],
            ],
        ],
        '200' => [
            'title' => 'Politik',
            'description' => 'Urusan politik dan kehidupan demokrasi.',
            'children' => [
                '200.01' => ['title' => 'Kebijakan politik', 'children' => ['200.01.01' => 'Peraturan bidang politik', '200.01.02' => 'Koordinasi bidang politik']],
                '200.02' => ['title' => 'Organisasi kemasyarakatan dan politik', 'children' => ['200.02.01' => 'Data organisasi', '200.02.02' => 'Pembinaan organisasi']],
            ],
        ],
        '300' => [
            'title' => 'Keamanan dan Ketertiban',
            'description' => 'Urusan keamanan, ketertiban, dan perlindungan masyarakat.',
            'children' => [
                '300.01' => ['title' => 'Keamanan', 'children' => ['300.01.01' => 'Pengamanan lingkungan', '300.01.02' => 'Kesiapsiagaan keadaan darurat']],
                '300.02' => ['title' => 'Ketertiban', 'children' => ['300.02.01' => 'Ketertiban umum', '300.02.02' => 'Pencegahan gangguan ketertiban']],
            ],
        ],
        '400' => [
            'title' => 'Kesejahteraan Rakyat',
            'description' => 'Urusan pendidikan, kebudayaan, kesehatan, agama, sosial, serta pemuda dan olahraga.',
            'children' => [
                '400.01' => ['title' => 'Pendidikan / Sekolah', 'children' => ['400.01.01' => 'Kurikulum dan pembelajaran', '400.01.02' => 'Kesiswaan', '400.01.03' => 'Pendidik dan tenaga kependidikan', '400.01.04' => 'Sarana dan prasarana pendidikan', '400.01.05' => 'Hubungan industri dan praktik kerja']],
                '400.02' => ['title' => 'Kebudayaan', 'children' => ['400.02.01' => 'Kegiatan kebudayaan', '400.02.02' => 'Pelestarian budaya']],
                '400.03' => ['title' => 'Kesehatan', 'children' => ['400.03.01' => 'Pelayanan kesehatan', '400.03.02' => 'Kesehatan lingkungan']],
                '400.04' => ['title' => 'Agama', 'children' => ['400.04.01' => 'Pembinaan kehidupan beragama', '400.04.02' => 'Kegiatan keagamaan']],
                '400.05' => ['title' => 'Sosial', 'children' => ['400.05.01' => 'Bantuan sosial', '400.05.02' => 'Kesejahteraan sosial']],
                '400.06' => ['title' => 'Pemuda dan olahraga', 'children' => ['400.06.01' => 'Pembinaan pemuda', '400.06.02' => 'Kegiatan olahraga']],
            ],
        ],
        '500' => [
            'title' => 'Perekonomian',
            'description' => 'Urusan perekonomian dan pengembangan usaha.',
            'children' => [
                '500.01' => ['title' => 'Pengembangan ekonomi', 'children' => ['500.01.01' => 'Perencanaan ekonomi', '500.01.02' => 'Data dan evaluasi ekonomi']],
                '500.02' => ['title' => 'Usaha dan kemitraan', 'children' => ['500.02.01' => 'Pengembangan usaha', '500.02.02' => 'Kerja sama kemitraan']],
            ],
        ],
        '600' => [
            'title' => 'Pekerjaan Umum dan Penataan Ruang',
            'description' => 'Pembangunan, pemeliharaan infrastruktur, dan penataan ruang.',
            'children' => [
                '600.01' => ['title' => 'Pekerjaan umum', 'children' => ['600.01.01' => 'Pembangunan gedung', '600.01.02' => 'Pemeliharaan gedung dan prasarana']],
                '600.02' => ['title' => 'Penataan ruang', 'children' => ['600.02.01' => 'Perencanaan ruang', '600.02.02' => 'Pengendalian pemanfaatan ruang']],
            ],
        ],
        '700' => [
            'title' => 'Pengawasan / Pengawasan Internal',
            'description' => 'Pengawasan, pemeriksaan, dan tindak lanjut hasil pengawasan.',
            'children' => [
                '700.01' => ['title' => 'Pengawasan internal', 'children' => ['700.01.01' => 'Program pengawasan', '700.01.02' => 'Pemeriksaan internal']],
                '700.02' => ['title' => 'Tindak lanjut pengawasan', 'children' => ['700.02.01' => 'Rekomendasi hasil pemeriksaan', '700.02.02' => 'Pemantauan tindak lanjut']],
            ],
        ],
        '800' => [
            'title' => 'Kepegawaian / SDM',
            'description' => 'Pengelolaan formasi, pengadaan, mutasi, kesejahteraan pegawai, dan pendidikan/pelatihan.',
            'children' => [
                '800.01' => ['title' => 'Formasi', 'children' => ['800.01.01' => 'Perencanaan kebutuhan pegawai', '800.01.02' => 'Analisis jabatan']],
                '800.02' => ['title' => 'Pengadaan pegawai', 'children' => ['800.02.01' => 'Penerimaan pegawai', '800.02.02' => 'Pengangkatan pegawai']],
                '800.03' => ['title' => 'Mutasi', 'children' => ['800.03.01' => 'Kenaikan pangkat', '800.03.02' => 'Pemindahan dan penempatan']],
                '800.04' => ['title' => 'Kesejahteraan pegawai', 'children' => ['800.04.01' => 'Cuti dan izin', '800.04.02' => 'Penghargaan dan kesejahteraan']],
                '800.05' => ['title' => 'Pendidikan dan pelatihan', 'children' => ['800.05.01' => 'Diklat kepemimpinan', '800.05.02' => 'Diklat teknis dan fungsional']],
            ],
        ],
        '900' => [
            'title' => 'Keuangan',
            'description' => 'Pengelolaan anggaran, perbendaharaan, akuntansi, dan pelaporan keuangan.',
            'children' => [
                '900.01' => ['title' => 'Anggaran', 'children' => ['900.01.01' => 'Penyusunan anggaran', '900.01.02' => 'Perubahan dan pelaksanaan anggaran']],
                '900.02' => ['title' => 'Perbendaharaan', 'children' => ['900.02.01' => 'Penerimaan dan pengeluaran', '900.02.02' => 'Pertanggungjawaban belanja']],
                '900.03' => ['title' => 'Akuntansi dan pelaporan', 'children' => ['900.03.01' => 'Pembukuan keuangan', '900.03.02' => 'Laporan keuangan']],
            ],
        ],
    ];

    public function run(): void
    {
        foreach (self::GROUPS as $groupCode => $group) {
            $root = ClassificationCode::updateOrCreate(
                ['code' => $groupCode],
                [
                    'parent_id' => null,
                    'title' => $group['title'],
                    'description' => $group['description'],
                    'is_active' => true,
                ]
            );

            foreach ($group['children'] as $subjectCode => $subject) {
                $child = ClassificationCode::updateOrCreate(
                    ['code' => $subjectCode],
                    [
                        'parent_id' => $root->id,
                        'title' => $subject['title'],
                        'description' => null,
                        'is_active' => true,
                    ]
                );

                foreach ($subject['children'] ?? [] as $subCode => $subTitle) {
                    ClassificationCode::updateOrCreate(
                        ['code' => $subCode],
                        [
                            'parent_id' => $child->id,
                            'title' => $subTitle,
                            'description' => null,
                            'is_active' => true,
                        ]
                    );
                }
            }

        }
        $this->nestLegacySeedCodes();
    }

    private function nestLegacySeedCodes(): void
    {
        foreach ([
            'UM.01' => ['title' => 'Surat-menyurat umum', 'parent_code' => '000'],
            'KP.02' => ['title' => 'Penugasan pegawai', 'parent_code' => '800'],
        ] as $code => $legacy) {
            $parentId = ClassificationCode::query()->where('code', $legacy['parent_code'])->value('id');
            ClassificationCode::query()
                ->where('code', $code)
                ->where('title', $legacy['title'])
                ->update(['parent_id' => $parentId, 'is_active' => false]);
        }
    }
}
