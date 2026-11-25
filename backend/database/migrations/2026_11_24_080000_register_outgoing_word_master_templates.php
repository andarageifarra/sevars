<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var list<array{string, string, string, string, string, string}>
     */
    private const TEMPLATES = [
        [
            'surat-dispensasi',
            'Surat Dispensasi',
            'Keterangan Siswa',
            'resmi',
            "SURAT DISPENSASI\n\nYang bertanda tangan di bawah ini, Kepala SMK Negeri 11 Bandung memberikan dispensasi kepada:\n{{daftar_siswa}}\n\nUntuk mengikuti kegiatan {{nama_kegiatan}}, yang akan dilaksanakan pada:\nHari dan tanggal: {{hari_tanggal}}\nWaktu: {{waktu}}\nTempat: {{tempat}}\n\nDemikian surat dispensasi ini dibuat untuk dipergunakan sebagaimana mestinya.",
            'Format Dispensasi.docx',
        ],
        [
            'surat-edaran',
            'Surat Edaran',
            'Naskah Dinas Umum',
            'resmi',
            "Dengan hormat,\n\n{{pengantar_edaran}}\n\n{{isi_edaran}}\n\nKetentuan ini mulai berlaku pada {{tanggal_berlaku}}. Demikian surat edaran ini disampaikan untuk menjadi perhatian dan dilaksanakan sebagaimana mestinya.",
            'Format Edaran.docx',
        ],
        [
            'surat-keterangan-siswa',
            'Surat Keterangan Siswa',
            'Keterangan Siswa',
            'resmi',
            "SURAT KETERANGAN\n\nYang bertanda tangan di bawah ini, Kepala SMK Negeri 11 Bandung menerangkan bahwa:\nNama: {{nama_siswa}}\nNIS: {{nis}}\nNISN: {{nisn}}\nKelas: {{kelas}}\nTempat dan tanggal lahir: {{tempat_tanggal_lahir}}\nAsal sekolah: {{asal_sekolah}}\n\nAdalah benar berstatus sebagai siswa aktif SMK Negeri 11 Bandung Tahun Pelajaran {{tahun_pelajaran}} pada Program Keahlian {{program_keahlian}}.\n\nSurat keterangan ini berlaku selama siswa berada di kelas {{kelas_berlaku}} ({{keterangan_kelas}}).\n\nDemikian surat keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.",
            'Format Keterangan Siswa.docx',
        ],
        [
            'surat-permohonan',
            'Surat Permohonan',
            'Naskah Dinas Umum',
            'resmi',
            "Dengan hormat,\n\n{{isi_permohonan}}\n\nDemikian permohonan ini kami sampaikan. Atas kerja sama dan bantuan Bapak/Ibu, kami ucapkan terima kasih.",
            'Format Permohonan.docx',
        ],
        [
            'surat-perjalanan-dinas',
            'Surat Perjalanan Dinas (SPPD)',
            'Kepegawaian dan Perjalanan Dinas',
            'resmi',
            "SURAT PERJALANAN DINAS (SPD)\nNama pegawai: {{nama_pegawai}}\nNIP: {{nip_pegawai}}\nPangkat dan golongan: {{pangkat_golongan}}\nJabatan: {{jabatan_pegawai}}\nTingkat biaya perjalanan: {{tingkat_biaya}}\nMaksud perjalanan: {{maksud_perjalanan}}\nAlat angkutan: {{alat_angkutan}}\nTempat berangkat: {{tempat_berangkat}}\nTempat tujuan: {{tempat_tujuan}}\nLama perjalanan: {{lama_perjalanan}}\nTanggal berangkat: {{tanggal_berangkat}}\nTanggal kembali: {{tanggal_kembali}}\nPengikut (Nama / NIP / Keterangan): {{pengikut}}\nInstansi pembebanan anggaran: {{pembebanan_instansi}}\nAkun pembebanan anggaran: {{pembebanan_akun}}\nKeterangan lain: {{keterangan_lain}}",
            'Format SPPD.docx',
        ],
        [
            'surat-izin',
            'Surat Izin',
            'Perizinan',
            'resmi',
            "SURAT IZIN\n\nDasar: Surat dari {{asal_surat}}\nNomor: {{nomor_dasar}}\nTanggal: {{tanggal_dasar}}\n\nKepala SMK Negeri 11 Bandung pada Cabang Dinas Pendidikan Wilayah VII Dinas Pendidikan Provinsi Jawa Barat memberikan izin kepada:\nNama: {{nama_penerima}}\nNIP: {{nip_penerima}}\nPangkat dan golongan: {{pangkat_golongan}}\nJabatan: {{jabatan_penerima}}\nUnit kerja: {{unit_kerja}}\n\nUntuk: {{keperluan_izin}}\nHari dan tanggal: {{hari_tanggal}}\nWaktu: {{waktu}}\nTempat: {{tempat}}\nAlamat: {{alamat}}\n\nDemikian surat izin ini dibuat untuk diindahkan dan dilaksanakan sebagaimana mestinya.",
            'Format Surat Izin.docx',
        ],
        [
            'surat-keterangan-bekerja',
            'Surat Keterangan Bekerja',
            'Kepegawaian',
            'resmi',
            "SURAT KETERANGAN BEKERJA\n\nYang bertanda tangan di bawah ini:\nNama: {{nama_pejabat}}\nNIP: {{nip_pejabat}}\nPangkat dan golongan: {{pangkat_golongan_pejabat}}\nJabatan: {{jabatan_pejabat}}\nUnit kerja: SMK Negeri 11 Bandung\n\nDengan ini menerangkan:\nNama: {{nama_pegawai}}\nNUPTK: {{nuptk}}\nNIP: {{nip_pegawai}}\nTempat dan tanggal lahir: {{tempat_tanggal_lahir}}\nJabatan: {{jabatan_pegawai}}\nUnit kerja: SMK Negeri 11 Bandung\n\nYang bersangkutan benar bekerja sebagai {{pekerjaan}} di SMK Negeri 11 Bandung sejak {{tanggal_mulai}} sampai dengan sekarang tanpa terputus dan berkinerja dengan baik.\n\nDemikian surat keterangan ini dibuat untuk diketahui dan dipergunakan sebagaimana mestinya.",
            'Format Surat Keterangan Bekerja.docx',
        ],
        [
            'surat-perintah',
            'Surat Perintah',
            'Perintah',
            'resmi',
            "SURAT PERINTAH\n\nDasar: {{dasar_perintah}}\nNomor: {{nomor_dasar}}\nTanggal: {{tanggal_dasar}}\n\nMEMERINTAHKAN\nNama: {{nama_pelaksana}}\nNIP: {{nip_pelaksana}}\nPangkat dan golongan: {{pangkat_golongan}}\nJabatan: {{jabatan_pelaksana}}\nUnit kerja: {{unit_kerja}}\n\nUntuk: {{uraian_tugas}}\nHari dan tanggal: {{hari_tanggal}}\nWaktu: {{waktu_pelaksanaan}}\nTempat: {{tempat_pelaksanaan}}\n\nDemikian surat perintah ini dibuat untuk diindahkan dan dilaksanakan sebagaimana mestinya.",
            'Format Surat Perintah.docx',
        ],
        [
            'surat-undangan',
            'Surat Undangan',
            'Undangan Kedinasan',
            'dinas',
            "Dengan hormat,\n\n{{pengantar_undangan}}\n\nHari dan tanggal: {{hari_tanggal}}\nPukul: {{pukul}}\nTempat: {{tempat}}\nAcara: {{acara}}\n\nMengingat pentingnya acara tersebut, dimohon kehadiran Saudara tepat waktu.\n\nDemikian surat undangan ini kami sampaikan. Atas perhatian Bapak/Ibu, kami ucapkan terima kasih.",
            'Format Undangan.docx',
        ],
    ];

    public function up(): void
    {
        $createdBy = DB::table('letter_templates')->orderBy('id')->value('created_by')
            ?? DB::table('users')->orderBy('id')->value('id');
        if ($createdBy === null) {
            return;
        }

        foreach (self::TEMPLATES as [$key, $name, $category, $type, $body, $filename]) {
            $template = DB::table('letter_templates')
                ->where('metadata->official_template_key', $key)
                ->first();

            if ($template === null) {
                $template = DB::table('letter_templates')->where('name', $name)->first();
            }

            $metadata = $template === null ? [] : json_decode($template->metadata ?? '[]', true);
            $metadata = is_array($metadata) ? $metadata : [];
            $metadata['official_template_key'] = $key;
            $metadata['word_template_path'] = 'templates/word/'.$filename;
            $timestamp = now();

            if ($template !== null) {
                DB::table('letter_templates')->where('id', $template->id)->update([
                    'metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $timestamp,
                ]);

                continue;
            }

            preg_match_all('/\{\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}\}/', $body, $matches);
            DB::table('letter_templates')->insert([
                'name' => $name,
                'category' => $category,
                'type' => $type,
                'body' => $body,
                'placeholders' => json_encode(array_values(array_unique($matches[1] ?? []))),
                'status' => 'active',
                'metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE),
                'created_by' => $createdBy,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }
    }

    public function down(): void
    {
        foreach (self::TEMPLATES as [$key]) {
            $template = DB::table('letter_templates')
                ->where('metadata->official_template_key', $key)
                ->first();
            if ($template === null) {
                continue;
            }

            $metadata = json_decode($template->metadata ?? '[]', true);
            if (! is_array($metadata) || ! isset($metadata['word_template_path'])) {
                continue;
            }

            unset($metadata['word_template_path']);
            DB::table('letter_templates')->where('id', $template->id)->update([
                'metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }
};
