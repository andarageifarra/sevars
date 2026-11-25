<?php

namespace Database\Seeders;

use App\Models\LetterTemplate;
use App\Models\User;
use Illuminate\Database\Seeder;

class LetterTemplateSeeder extends Seeder
{
    /**
     * Seeds the configured letter library; the six Kepala Sekolah forms are listed
     * in Pasal 38 ayat (1) of Pergub Jabar Nomor 30 Tahun 2018.
     */
    public function run(): void
    {
        $admin = User::where('email', 'andarageifarra@gmail.com')->firstOrFail();
        $headOfSchoolForms = [
            'surat-biasa',
            'nota-dinas',
            'surat-undangan',
            'pengumuman',
            'telaahan-staf',
            'laporan',
        ];

        $legacyNames = [
            'surat-undangan' => 'Undangan Rapat (CONTOH SEED)',
            'surat-perintah-tugas-spd' => 'Surat Tugas (CONTOH SEED)',
        ];
        $masterFiles = [
            'surat-dispensasi' => 'Format Dispensasi.docx',
            'surat-edaran' => 'Format Edaran.docx',
            'surat-keterangan-siswa' => 'Format Keterangan Siswa.docx',
            'surat-permohonan' => 'Format Permohonan.docx',
            'surat-perjalanan-dinas' => 'Format SPPD.docx',
            'surat-izin' => 'Format Surat Izin.docx',
            'surat-keterangan-bekerja' => 'Format Surat Keterangan Bekerja.docx',
            'surat-perintah' => 'Format Surat Perintah.docx',
            'surat-undangan' => 'Format Undangan.docx',
        ];

        foreach ($this->templates() as [$key, $name, $category, $type, $body]) {
            $template = LetterTemplate::query()
                ->where('metadata->official_template_key', $key)
                ->first();

            if ($template === null && isset($legacyNames[$key])) {
                $template = LetterTemplate::query()
                    ->where('name', $legacyNames[$key])
                    ->first();
            }

            $template ??= new LetterTemplate;
            $metadata = $template->metadata ?? [];
            if (isset($masterFiles[$key])) {
                $metadata['word_template_path'] = 'templates/word/'.$masterFiles[$key];
            } else {
                unset($metadata['word_template_path']);
            }
            $template->forceFill([
                'name' => $name,
                'category' => $category,
                'type' => $type,
                'body' => $body,
                'placeholders' => LetterTemplate::extractPlaceholders($body),
                'status' => LetterTemplate::STATUS_ACTIVE,
                'created_by' => $admin->id,
                'metadata' => [
                    ...$metadata,
                    'official_template_key' => $key,
                    'legal_reference' => in_array($key, $headOfSchoolForms, true)
                        ? 'Pasal 38 ayat (1) Peraturan Gubernur Jawa Barat Nomor 30 Tahun 2018'
                        : null,
                ],
            ])->save();
        }
    }

    /**
     * @return list<array{string, string, string, string, string}>
     */
    private function templates(): array
    {
        return [
            ['surat-edaran', 'Surat Edaran', 'Naskah Dinas Umum', 'resmi',
                "Dengan hormat,\n\n{{pengantar_edaran}}\n\n{{isi_edaran}}\n\nKetentuan ini mulai berlaku pada {{tanggal_berlaku}}. Demikian surat edaran ini disampaikan untuk menjadi perhatian dan dilaksanakan sebagaimana mestinya."],
            ['surat-biasa', 'Surat Biasa', 'Naskah Dinas Umum', 'resmi',
                "Dengan hormat,\n\n{{isi_surat}}\n\nSehubungan dengan hal tersebut, kami mohon {{tindak_lanjut}}.\n\nAtas perhatian dan kerja sama Saudara, disampaikan terima kasih."],
            ['surat-keterangan', 'Surat Keterangan', 'Keterangan', 'resmi',
                "Yang bertanda tangan di bawah ini:\nNama: {{nama_pejabat}}\nJabatan: {{jabatan_pejabat}}\nNIP: {{nip_pejabat}}\n\nmenerangkan bahwa:\nNama: {{nama_yang_diterangkan}}\nIdentitas: {{identitas_yang_diterangkan}}\n\n{{isi_keterangan}}\n\nSurat keterangan ini dibuat untuk {{keperluan}}."],
            ['surat-dispensasi', 'Surat Dispensasi', 'Keterangan Siswa', 'resmi',
                "SURAT DISPENSASI\n\nYang bertanda tangan di bawah ini, Kepala SMK Negeri 11 Bandung memberikan dispensasi kepada:\n{{daftar_siswa}}\n\nUntuk mengikuti kegiatan {{nama_kegiatan}}, yang akan dilaksanakan pada:\nHari dan tanggal: {{hari_tanggal}}\nWaktu: {{waktu}}\nTempat: {{tempat}}\n\nDemikian surat dispensasi ini dibuat untuk dipergunakan sebagaimana mestinya."],
            ['surat-permohonan', 'Surat Permohonan', 'Naskah Dinas Umum', 'resmi',
                "Dengan hormat,\n\n{{isi_permohonan}}\n\nDemikian permohonan ini kami sampaikan. Atas kerja sama dan bantuan Bapak/Ibu, kami ucapkan terima kasih."],
            ['surat-keterangan-siswa', 'Surat Keterangan Siswa', 'Keterangan Siswa', 'resmi',
                "SURAT KETERANGAN\n\nYang bertanda tangan di bawah ini, Kepala SMK Negeri 11 Bandung menerangkan bahwa:\nNama: {{nama_siswa}}\nNIS: {{nis}}\nNISN: {{nisn}}\nKelas: {{kelas}}\nTempat dan tanggal lahir: {{tempat_tanggal_lahir}}\nAsal sekolah: {{asal_sekolah}}\n\nAdalah benar berstatus sebagai siswa aktif SMK Negeri 11 Bandung Tahun Pelajaran {{tahun_pelajaran}} pada Program Keahlian {{program_keahlian}}.\n\nSurat keterangan ini berlaku selama siswa berada di kelas {{kelas_berlaku}} ({{keterangan_kelas}}).\n\nDemikian surat keterangan ini dibuat untuk dipergunakan sebagaimana mestinya."],
            ['surat-perintah', 'Surat Perintah', 'Perintah', 'resmi',
                "SURAT PERINTAH\n\nDasar: {{dasar_perintah}}\nNomor: {{nomor_dasar}}\nTanggal: {{tanggal_dasar}}\n\nMEMERINTAHKAN\nNama: {{nama_pelaksana}}\nNIP: {{nip_pelaksana}}\nPangkat dan golongan: {{pangkat_golongan}}\nJabatan: {{jabatan_pelaksana}}\nUnit kerja: {{unit_kerja}}\n\nUntuk: {{uraian_tugas}}\nHari dan tanggal: {{hari_tanggal}}\nWaktu: {{waktu_pelaksanaan}}\nTempat: {{tempat_pelaksanaan}}\n\nDemikian surat perintah ini dibuat untuk diindahkan dan dilaksanakan sebagaimana mestinya."],
            ['surat-izin', 'Surat Izin', 'Perizinan', 'resmi',
                "SURAT IZIN\n\nDasar: Surat dari {{asal_surat}}\nNomor: {{nomor_dasar}}\nTanggal: {{tanggal_dasar}}\n\nKepala SMK Negeri 11 Bandung pada Cabang Dinas Pendidikan Wilayah VII Dinas Pendidikan Provinsi Jawa Barat memberikan izin kepada:\nNama: {{nama_penerima}}\nNIP: {{nip_penerima}}\nPangkat dan golongan: {{pangkat_golongan}}\nJabatan: {{jabatan_penerima}}\nUnit kerja: {{unit_kerja}}\n\nUntuk: {{keperluan_izin}}\nHari dan tanggal: {{hari_tanggal}}\nWaktu: {{waktu}}\nTempat: {{tempat}}\nAlamat: {{alamat}}\n\nDemikian surat izin ini dibuat untuk diindahkan dan dilaksanakan sebagaimana mestinya."],
            ['surat-perintah-tugas-spd', 'Surat Perintah Tugas dan Surat Perjalanan Dinas (SPD)', 'Kepegawaian dan Perjalanan Dinas', 'resmi',
                "Menugaskan:\nNama: {{nama_petugas}}\nNIP: {{nip_petugas}}\nPangkat dan golongan: {{pangkat_golongan}}\nJabatan: {{jabatan_petugas}}\n\nTujuan perjalanan: {{tujuan_perjalanan}}\nMaksud perjalanan: {{maksud_perjalanan}}\nTempat berangkat: {{tempat_berangkat}}\nTempat tujuan: {{tempat_tujuan}}\nLama perjalanan: {{lama_perjalanan}}\nTanggal berangkat: {{tanggal_berangkat}}\nTanggal kembali: {{tanggal_kembali}}\nPembebanan biaya: {{pembebanan_biaya}}\n\nSetelah selesai melaksanakan tugas agar menyampaikan laporan."],
            ['surat-kuasa', 'Surat Kuasa Khusus', 'Kuasa', 'resmi',
                "Yang bertanda tangan di bawah ini:\nNama: {{nama_pemberi_kuasa}}\nIdentitas: {{identitas_pemberi_kuasa}}\nJabatan: {{jabatan_pemberi_kuasa}}\n\nmemberikan kuasa kepada:\nNama: {{nama_penerima_kuasa}}\nIdentitas: {{identitas_penerima_kuasa}}\nJabatan: {{jabatan_penerima_kuasa}}\n\nUntuk {{ruang_lingkup_kuasa}}.\n\nKuasa ini berlaku sejak {{tanggal_mulai}} sampai dengan {{tanggal_berakhir}}."],
            ['surat-undangan', 'Surat Undangan', 'Undangan Kedinasan', 'dinas',
                "Dengan hormat,\n\n{{pengantar_undangan}}\n\nHari dan tanggal: {{hari_tanggal}}\nPukul: {{pukul}}\nTempat: {{tempat}}\nAcara: {{acara}}\n\nMengingat pentingnya acara tersebut, dimohon kehadiran Saudara tepat waktu.\n\nDemikian surat undangan ini kami sampaikan. Atas perhatian Bapak/Ibu, kami ucapkan terima kasih."],
            ['surat-keterangan-bekerja', 'Surat Keterangan Bekerja', 'Kepegawaian', 'resmi',
                "SURAT KETERANGAN BEKERJA\n\nYang bertanda tangan di bawah ini:\nNama: {{nama_pejabat}}\nNIP: {{nip_pejabat}}\nPangkat dan golongan: {{pangkat_golongan_pejabat}}\nJabatan: {{jabatan_pejabat}}\nUnit kerja: SMK Negeri 11 Bandung\n\nDengan ini menerangkan:\nNama: {{nama_pegawai}}\nNUPTK: {{nuptk}}\nNIP: {{nip_pegawai}}\nTempat dan tanggal lahir: {{tempat_tanggal_lahir}}\nJabatan: {{jabatan_pegawai}}\nUnit kerja: SMK Negeri 11 Bandung\n\nYang bersangkutan benar bekerja sebagai {{pekerjaan}} di SMK Negeri 11 Bandung sejak {{tanggal_mulai}} sampai dengan sekarang tanpa terputus dan berkinerja dengan baik.\n\nDemikian surat keterangan ini dibuat untuk diketahui dan dipergunakan sebagaimana mestinya."],
            ['surat-perjalanan-dinas', 'Surat Perjalanan Dinas (SPPD)', 'Kepegawaian dan Perjalanan Dinas', 'resmi',
                "SURAT PERJALANAN DINAS (SPD)\nNama pegawai: {{nama_pegawai}}\nNIP: {{nip_pegawai}}\nPangkat dan golongan: {{pangkat_golongan}}\nJabatan: {{jabatan_pegawai}}\nTingkat biaya perjalanan: {{tingkat_biaya}}\nMaksud perjalanan: {{maksud_perjalanan}}\nAlat angkutan: {{alat_angkutan}}\nTempat berangkat: {{tempat_berangkat}}\nTempat tujuan: {{tempat_tujuan}}\nLama perjalanan: {{lama_perjalanan}}\nTanggal berangkat: {{tanggal_berangkat}}\nTanggal kembali: {{tanggal_kembali}}\nPengikut (Nama / NIP / Keterangan): {{pengikut}}\nInstansi pembebanan anggaran: {{pembebanan_instansi}}\nAkun pembebanan anggaran: {{pembebanan_akun}}\nKeterangan lain: {{keterangan_lain}}"],
            ['surat-keterangan-melaksanakan-tugas', 'Surat Keterangan Melaksanakan Tugas', 'Kepegawaian', 'resmi',
                "Yang bertanda tangan di bawah ini menerangkan bahwa:\nNama: {{nama_pegawai}}\nNIP: {{nip_pegawai}}\nPangkat dan golongan: {{pangkat_golongan}}\nJabatan: {{jabatan_pegawai}}\nUnit Kerja: {{unit_kerja}}\n\ntelah melaksanakan tugas {{uraian_tugas}} pada {{tanggal_pelaksanaan}} di {{tempat_pelaksanaan}}.\n\nKeterangan tambahan: {{keterangan_tambahan}}."],
            ['surat-panggilan', 'Surat Panggilan', 'Pemanggilan', 'resmi',
                "Dengan ini diminta kehadiran:\nNama: {{nama}}\nJabatan atau unit kerja: {{jabatan_unit}}\n\nHari dan tanggal: {{hari_tanggal}}\nPukul: {{pukul}}\nTempat: {{tempat}}\nKeperluan: {{keperluan}}\n\nApabila berhalangan, agar menyampaikan keterangan kepada {{kontak}}."],
            ['nota-dinas', 'Nota Dinas', 'Naskah Dinas Internal', 'internal',
                "Kepada: {{kepada}}\nDari: {{dari}}\nTanggal: {{tanggal_nota}}\nSifat: {{sifat}}\nLampiran: {{lampiran}}\nHal: {{hal}}\n\n{{isi_nota}}\n\nDemikian untuk menjadi perhatian dan dilaksanakan sebagaimana mestinya."],
            ['lembar-disposisi', 'Lembar Disposisi', 'Disposisi Surat Masuk', 'internal',
                "Nomor Agenda: {{nomor_agenda}}\nAsal Surat: {{asal_surat}}\nNomor Surat: {{nomor_surat}}\nTanggal Surat: {{tanggal_surat}}\nTanggal Diterima: {{tanggal_diterima}}\nSifat: {{sifat_surat}}\nPerihal: {{perihal}}\n\nDiteruskan kepada: {{unit_tujuan}}\nInstruksi: {{instruksi}}\nCatatan: {{catatan_disposisi}}\nBatas tindak lanjut: {{batas_tindak_lanjut}}"],
            ['telaahan-staf', 'Telaahan Staf', 'Kajian dan Telaahan', 'internal',
                "Kepada: {{kepada}}\nDari: {{dari}}\nTanggal: {{tanggal}}\nPerihal: {{perihal}}\n\nA. Persoalan\n{{persoalan}}\n\nB. Praanggapan\n{{praanggapan}}\n\nC. Fakta yang memengaruhi\n{{fakta}}\n\nD. Analisis\n{{analisis}}\n\nE. Kesimpulan\n{{kesimpulan}}\n\nF. Saran\n{{saran}}"],
            ['pengumuman', 'Pengumuman', 'Pengumuman', 'resmi',
                "Diumumkan kepada {{sasaran_pengumuman}} bahwa:\n{{isi_pengumuman}}\n\nWaktu pelaksanaan: {{waktu}}\nTempat: {{tempat}}\nKetentuan: {{ketentuan}}\n\nDemikian untuk diketahui dan dilaksanakan."],
            ['laporan', 'Laporan', 'Laporan Kedinasan', 'resmi',
                "Perihal: {{perihal_laporan}}\nPelaksana: {{pelaksana}}\nWaktu dan tempat: {{waktu_tempat}}\n\nI. Pendahuluan\n{{pendahuluan}}\n\nII. Pelaksanaan\n{{pelaksanaan}}\n\nIII. Hasil\n{{hasil}}\n\nIV. Kendala dan tindak lanjut\n{{kendala_tindak_lanjut}}\n\nV. Penutup\n{{penutup_laporan}}"],
            ['rekomendasi', 'Rekomendasi', 'Rekomendasi Kedinasan', 'resmi',
                "Berdasarkan {{dasar_rekomendasi}}, setelah mempertimbangkan {{pertimbangan}}, dengan ini diberikan rekomendasi kepada:\nNama atau instansi: {{penerima_rekomendasi}}\nKeperluan: {{keperluan}}\n\nRekomendasi: {{isi_rekomendasi}}\n\nRekomendasi ini berlaku sampai dengan {{masa_berlaku}}."],
            ['surat-pengantar', 'Surat Pengantar', 'Pengiriman dan Penerimaan', 'resmi',
                "Bersama ini disampaikan:\n{{daftar_barang_surat}}\n\nJumlah: {{jumlah}}\nKeperluan: {{keperluan_pengiriman}}\n\nMohon tanda terima setelah dokumen atau barang diterima."],
            ['radiogram', 'Radiogram', 'Komunikasi Kedinasan', 'dinas',
                "Dari: {{pengirim}}\nKepada: {{penerima}}\nTanggal dan waktu: {{tanggal_waktu}}\nKlasifikasi: {{klasifikasi}}\nPerihal: {{perihal}}\n\n{{isi_radiogram}}\n\nInstruksi dan tindak lanjut: {{tindak_lanjut}}"],
            ['berita-acara', 'Berita Acara', 'Berita Acara', 'resmi',
                "Pada hari {{hari}}, tanggal {{tanggal}}, bertempat di {{tempat}}, kami yang bertanda tangan di bawah ini:\n1. {{pihak_pertama}}\n2. {{pihak_kedua}}\n\nmenerangkan bahwa {{uraian_peristiwa}}.\n\nDemikian berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya."],
            ['notulen', 'Notulen', 'Rapat dan Sidang', 'internal',
                "Nama rapat: {{nama_rapat}}\nHari dan tanggal: {{hari_tanggal}}\nWaktu: {{waktu}}\nTempat: {{tempat}}\nPimpinan: {{pimpinan_rapat}}\nNotulis: {{notulis}}\nPeserta: {{peserta}}\n\nAgenda:\n{{agenda}}\n\nJalannya rapat:\n{{jalannya_rapat}}\n\nKeputusan dan tindak lanjut:\n{{keputusan_tindak_lanjut}}"],
            ['memo', 'Memo', 'Naskah Dinas Internal', 'internal',
                "Kepada: {{kepada}}\nDari: {{dari}}\nTanggal: {{tanggal}}\nHal: {{hal}}\n\n{{isi_memo}}\n\nTindak lanjut: {{tindak_lanjut}}"],
            ['daftar-hadir', 'Daftar Hadir', 'Administrasi Kegiatan', 'internal',
                "Nama kegiatan: {{nama_kegiatan}}\nHari dan tanggal: {{hari_tanggal}}\nWaktu: {{waktu}}\nTempat: {{tempat}}\nPenyelenggara: {{penyelenggara}}\n\nDaftar peserta:\n{{daftar_peserta}}\n\nKeterangan: {{keterangan}}"],
            ['piagam-sertifikat-sttpp', 'Piagam dan Sertifikat Pelatihan (STTPP)', 'Penghargaan dan Pelatihan', 'resmi',
                "Diberikan kepada:\nNama: {{nama_penerima}}\nNIP atau identitas: {{identitas_penerima}}\nInstansi: {{instansi_penerima}}\n\nAtas {{penghargaan_atau_kegiatan}} yang diselenggarakan pada {{tanggal_kegiatan}} di {{tempat_kegiatan}}.\n\nNomor registrasi sertifikat: {{nomor_sertifikat}}."],
        ];
    }
}
