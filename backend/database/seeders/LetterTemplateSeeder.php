<?php

namespace Database\Seeders;

use App\Models\LetterTemplate;
use App\Models\User;
use Illuminate\Database\Seeder;

class LetterTemplateSeeder extends Seeder
{
    /**
     * Blank naskah-dinas structures requested for Pergub Jabar 50/2018.
     * User-entered content is represented only by empty placeholders.
     */
    public function run(): void
    {
        $admin = User::where('email', 'andarageifarra@gmail.com')->firstOrFail();

        $legacyNames = [
            'surat-undangan' => 'Undangan Rapat (CONTOH SEED)',
            'surat-perintah-tugas-spd' => 'Surat Tugas (CONTOH SEED)',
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
                    'legal_reference' => 'Peraturan Gubernur Jawa Barat Nomor 50 Tahun 2018',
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
                "Kepada:\n{{penerima}}\n\nDalam rangka {{latar_belakang}}, disampaikan hal-hal sebagai berikut:\n{{isi_edaran}}\n\nKetentuan ini mulai berlaku pada {{tanggal_berlaku}}. Untuk menjadi perhatian dan dilaksanakan sebagaimana mestinya."],
            ['surat-biasa', 'Surat Biasa', 'Naskah Dinas Umum', 'resmi',
                "Dengan hormat,\n\n{{isi_surat}}\n\nSehubungan dengan hal tersebut, kami mohon {{tindak_lanjut}}.\n\nAtas perhatian dan kerja sama Saudara, disampaikan terima kasih."],
            ['surat-keterangan', 'Surat Keterangan', 'Keterangan', 'resmi',
                "Yang bertanda tangan di bawah ini:\nNama: {{nama_pejabat}}\nJabatan: {{jabatan_pejabat}}\nNIP: {{nip_pejabat}}\n\nmenerangkan bahwa:\nNama: {{nama_yang_diterangkan}}\nIdentitas: {{identitas_yang_diterangkan}}\n\n{{isi_keterangan}}\n\nSurat keterangan ini dibuat untuk {{keperluan}}."],
            ['surat-perintah', 'Surat Perintah', 'Perintah', 'resmi',
                "Dasar: {{dasar_perintah}}\n\nMEMERINTAHKAN:\nKepada: {{nama_pelaksana}}\nJabatan: {{jabatan_pelaksana}}\n\nUntuk: {{uraian_tugas}}\nWaktu: {{waktu_pelaksanaan}}\nTempat: {{tempat_pelaksanaan}}\n\nPerintah ini dilaksanakan dengan penuh tanggung jawab."],
            ['surat-izin', 'Surat Izin', 'Perizinan', 'resmi',
                "Berdasarkan permohonan {{pemohon}} tanggal {{tanggal_permohonan}}, dengan ini diberikan izin untuk:\nKegiatan: {{kegiatan}}\nWaktu: {{waktu}}\nTempat: {{tempat}}\n\nKetentuan: {{ketentuan_izin}}\n\nIzin ini berlaku sejak {{tanggal_mulai}} sampai dengan {{tanggal_selesai}}."],
            ['surat-perintah-tugas-spd', 'Surat Perintah Tugas / Surat Perjalanan Dinas (SPD)', 'Kepegawaian dan Perjalanan Dinas', 'resmi',
                "Menugaskan:\nNama: {{nama_petugas}}\nNIP: {{nip_petugas}}\nPangkat/Golongan: {{pangkat_golongan}}\nJabatan: {{jabatan_petugas}}\n\nTujuan perjalanan: {{tujuan_perjalanan}}\nMaksud perjalanan: {{maksud_perjalanan}}\nTempat berangkat: {{tempat_berangkat}}\nTempat tujuan: {{tempat_tujuan}}\nLama perjalanan: {{lama_perjalanan}}\nTanggal berangkat: {{tanggal_berangkat}}\nTanggal kembali: {{tanggal_kembali}}\nPembebanan biaya: {{pembebanan_biaya}}\n\nSetelah selesai melaksanakan tugas agar menyampaikan laporan."],
            ['surat-kuasa', 'Surat Kuasa / Surat Kuasa Khusus', 'Kuasa', 'resmi',
                "Yang bertanda tangan di bawah ini:\nNama: {{nama_pemberi_kuasa}}\nIdentitas: {{identitas_pemberi_kuasa}}\nJabatan: {{jabatan_pemberi_kuasa}}\n\nmemberikan kuasa kepada:\nNama: {{nama_penerima_kuasa}}\nIdentitas: {{identitas_penerima_kuasa}}\nJabatan: {{jabatan_penerima_kuasa}}\n\nUntuk {{ruang_lingkup_kuasa}}.\n\nKuasa ini berlaku sejak {{tanggal_mulai}} sampai dengan {{tanggal_berakhir}}."],
            ['surat-undangan', 'Surat Undangan', 'Undangan Kedinasan', 'dinas',
                "Dengan hormat, kami mengundang Saudara untuk menghadiri:\nHari/Tanggal: {{hari_tanggal}}\nPukul: {{pukul}}\nTempat: {{tempat}}\nAcara: {{acara}}\n\nMengingat pentingnya acara tersebut, dimohon hadir tepat waktu. Konfirmasi kehadiran: {{kontak_konfirmasi}}."],
            ['surat-keterangan-melaksanakan-tugas', 'Surat Keterangan Melaksanakan Tugas', 'Kepegawaian', 'resmi',
                "Yang bertanda tangan di bawah ini menerangkan bahwa:\nNama: {{nama_pegawai}}\nNIP: {{nip_pegawai}}\nPangkat/Golongan: {{pangkat_golongan}}\nJabatan: {{jabatan_pegawai}}\nUnit Kerja: {{unit_kerja}}\n\ntelah melaksanakan tugas {{uraian_tugas}} pada {{tanggal_pelaksanaan}} di {{tempat_pelaksanaan}}.\n\nKeterangan tambahan: {{keterangan_tambahan}}."],
            ['surat-panggilan', 'Surat Panggilan', 'Pemanggilan', 'resmi',
                "Dengan ini diminta kehadiran:\nNama: {{nama}}\nJabatan/Unit Kerja: {{jabatan_unit}}\n\nHari/Tanggal: {{hari_tanggal}}\nPukul: {{pukul}}\nTempat: {{tempat}}\nKeperluan: {{keperluan}}\n\nApabila berhalangan, agar menyampaikan keterangan kepada {{kontak}}."],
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
                "Berdasarkan {{dasar_rekomendasi}}, setelah mempertimbangkan {{pertimbangan}}, dengan ini diberikan rekomendasi kepada:\nNama/Instansi: {{penerima_rekomendasi}}\nKeperluan: {{keperluan}}\n\nRekomendasi: {{isi_rekomendasi}}\n\nRekomendasi ini berlaku sampai dengan {{masa_berlaku}}."],
            ['surat-pengantar', 'Surat Pengantar', 'Pengiriman dan Penerimaan', 'resmi',
                "Bersama ini disampaikan:\n{{daftar_barang_surat}}\n\nJumlah: {{jumlah}}\nKeperluan: {{keperluan_pengiriman}}\n\nMohon tanda terima setelah dokumen/barang diterima."],
            ['radiogram', 'Radiogram', 'Komunikasi Kedinasan', 'dinas',
                "Dari: {{pengirim}}\nKepada: {{penerima}}\nTanggal/Waktu: {{tanggal_waktu}}\nKlasifikasi: {{klasifikasi}}\nPerihal: {{perihal}}\n\n{{isi_radiogram}}\n\nInstruksi/Tindak lanjut: {{tindak_lanjut}}"],
            ['berita-acara', 'Berita Acara', 'Berita Acara', 'resmi',
                "Pada hari {{hari}}, tanggal {{tanggal}}, bertempat di {{tempat}}, kami yang bertanda tangan di bawah ini:\n1. {{pihak_pertama}}\n2. {{pihak_kedua}}\n\nmenerangkan bahwa {{uraian_peristiwa}}.\n\nDemikian berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya."],
            ['notulen', 'Notulen', 'Rapat dan Sidang', 'internal',
                "Nama rapat: {{nama_rapat}}\nHari/Tanggal: {{hari_tanggal}}\nWaktu: {{waktu}}\nTempat: {{tempat}}\nPimpinan: {{pimpinan_rapat}}\nNotulis: {{notulis}}\nPeserta: {{peserta}}\n\nAgenda:\n{{agenda}}\n\nJalannya rapat:\n{{jalannya_rapat}}\n\nKeputusan dan tindak lanjut:\n{{keputusan_tindak_lanjut}}"],
            ['memo', 'Memo', 'Naskah Dinas Internal', 'internal',
                "Kepada: {{kepada}}\nDari: {{dari}}\nTanggal: {{tanggal}}\nHal: {{hal}}\n\n{{isi_memo}}\n\nTindak lanjut: {{tindak_lanjut}}"],
            ['daftar-hadir', 'Daftar Hadir', 'Administrasi Kegiatan', 'internal',
                "Nama kegiatan: {{nama_kegiatan}}\nHari/Tanggal: {{hari_tanggal}}\nWaktu: {{waktu}}\nTempat: {{tempat}}\nPenyelenggara: {{penyelenggara}}\n\nDaftar peserta:\n{{daftar_peserta}}\n\nKeterangan: {{keterangan}}"],
            ['piagam-sertifikat-sttpp', 'Piagam & Sertifikat / STTPP', 'Penghargaan dan Pelatihan', 'resmi',
                "Diberikan kepada:\nNama: {{nama_penerima}}\nNIP/Identitas: {{identitas_penerima}}\nInstansi: {{instansi_penerima}}\n\nAtas {{penghargaan_atau_kegiatan}} yang diselenggarakan pada {{tanggal_kegiatan}} di {{tempat_kegiatan}}.\n\nNomor registrasi sertifikat: {{nomor_sertifikat}}."],
        ];
    }
}
