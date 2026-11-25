<?php

namespace App\Services;

use App\Models\OutgoingLetter;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Html;
use PhpOffice\PhpWord\SimpleType\Jc;
use RuntimeException;
use ZipArchive;

class OutgoingLetterWordDocumentService
{
    public function __construct(
        private readonly OutgoingLetterMasterTemplateService $masterTemplates,
        private readonly OutgoingLetterMasterPackageService $masterPackages
    ) {}

    public function generate(OutgoingLetter $letter): string
    {
        $templateKey = $this->masterTemplateKey($letter);

        if ($letter->exists) {
            $letter->loadMissing(['signer', 'qrVerification']);
        } else {
            $letter->loadMissing('signer');
        }

        $word = new PhpWord;
        $word->setDefaultFontName('Bookman Old Style');
        $word->setDefaultFontSize(12);
        $isMaster = $templateKey !== null;
        $isSppd = $templateKey === 'surat-perjalanan-dinas';
        $isDocumentHtml = preg_match('/<\s*(?:p|br|div|table|ol|ul|h[1-6])\b/i', (string) $letter->content) === 1;
        if ($isSppd && $letter->exists && $letter->signer === null) {
            throw new RuntimeException('Data pejabat penandatangan SPPD tidak ditemukan.');
        }
        $letterheadSealPath = public_path('logo_pemprov_jabar.png');
        if (! is_file($letterheadSealPath)) {
            throw new RuntimeException('Lambang resmi Provinsi Jawa Barat untuk kop surat tidak ditemukan.');
        }
        $section = $word->addSection([
            'pageSizeW' => $isSppd ? 18711 : 12189,
            'pageSizeH' => $isSppd ? 12191 : 18709,
            'orientation' => $isSppd ? 'landscape' : 'portrait',
            'marginTop' => $isSppd ? 567 : 3402,
            'marginBottom' => $isSppd ? 567 : 1701,
            'marginLeft' => $isSppd ? 397 : 1701,
            'marginRight' => $isSppd ? 397 : 1134,
        ]);
        if (! $isMaster) {
            $section->addFooter()
                ->addText('…', ['name' => 'Bookman Old Style', 'size' => 12], ['alignment' => Jc::END]);

            $header = $section->addHeader();
            $letterheadWidth = $isSppd ? 17917 : 9354;
            $logoCellWidth = 1595;
            $schoolCellWidth = $letterheadWidth - ($logoCellWidth * 2);
            $letterhead = $header->addTable([
                'alignment' => 'center',
                'borderSize' => 0,
                'borderColor' => 'FFFFFF',
                'cellMargin' => 0,
                'width' => $letterheadWidth,
            ]);
            $letterhead->addRow();
            $letterhead->addCell(1595, ['valign' => 'center', 'borderSize' => 0])->addImage($letterheadSealPath, [
                'width' => 111,
                'height' => 149,
                'alignment' => Jc::CENTER,
            ]);
            $school = $letterhead->addCell($schoolCellWidth, ['valign' => 'center', 'borderSize' => 0]);
            foreach ([
                ['PEMERINTAH DAERAH PROVINSI JAWA BARAT', ['name' => 'Tahoma', 'size' => 11]],
                ['DINAS PENDIDIKAN', ['name' => 'Tahoma', 'size' => 11]],
                ['CABANG DINAS PENDIDIKAN WILAYAH VII', ['name' => 'Tahoma', 'size' => 11]],
                ['SMK NEGERI 11 BANDUNG', ['name' => 'Tahoma', 'size' => 17, 'bold' => true]],
                ['Jl. Budi Cilember, Sukaraja, Cicendo, Bandung 40175', ['name' => 'Century Gothic', 'size' => 8]],
                ['Telepon: 022-6652442, E-mail: smkn11bdg@gmail.com', ['name' => 'Century Gothic', 'size' => 8]],
                ['NPSN: 20219175, NSS: 341026003001, www.smkn11bdg.sch.id', ['name' => 'Century Gothic', 'size' => 8]],
            ] as [$line, $font]) {
                $school->addText($line, $font, ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            }
            $letterhead->addCell($logoCellWidth, ['borderSize' => 0]);
            $rule = $header->addTable([
                'alignment' => 'center',
                'borderSize' => 0,
                'borderColor' => 'FFFFFF',
                'cellMargin' => 0,
                'width' => $letterheadWidth,
            ]);
            $rule->addRow(160, ['exactHeight' => true]);
            $rule->addCell($letterheadWidth, [
                'borderTopSize' => 6,
                'borderTopColor' => '17212B',
                'borderBottomSize' => 12,
                'borderBottomColor' => '17212B',
            ])->addText(' ', [], ['spaceAfter' => 0]);
        }
        if ($isDocumentHtml) {
            Html::addHtml($section, $this->xhtmlForWord((string) $letter->content), false, false);
        } elseif ($isSppd) {
            $issuedDate = Carbon::parse($letter->issued_at)->locale('id')->translatedFormat('d F Y');
            $section->addText('SURAT PERJALANAN DINAS (SPD)', ['bold' => true, 'underline' => 'single'], ['alignment' => Jc::CENTER, 'spaceAfter' => 4]);
            $section->addText('Nomor : '.$letter->letter_number, [], ['alignment' => Jc::CENTER, 'spaceAfter' => 6]);
            $this->addSppdMainTable($section, $letter);
            foreach (OutgoingLetterTextFormatter::lines($letter->content) as $line) {
                $section->addText($line === '' ? ' ' : $line, [], ['spaceAfter' => 2]);
            }
            $section->addText('Dikeluarkan di : Kota Bandung', [], ['alignment' => Jc::END, 'spaceBefore' => 4, 'spaceAfter' => 0]);
            $section->addText('Tanggal : '.$issuedDate, [], ['alignment' => Jc::END, 'spaceAfter' => 4]);
        } else {
            $section->addTextBreak(1);
            $section->addText(
                Carbon::parse($letter->issued_at)->locale('id')->translatedFormat('d F Y'),
                [],
                ['alignment' => Jc::END, 'spaceAfter' => 8]
            );
            $alignment = $letter->recipient_alignment === 'right' ? Jc::END : Jc::START;
            foreach ([
                'Nomor' => $letter->letter_number,
                'Lampiran' => $letter->attachment_note ?: 'Tidak ada',
                'Perihal' => $letter->subject,
            ] as $label => $value) {
                $line = $section->addTextRun(['spaceAfter' => 0]);
                $line->addText($label, ['bold' => true]);
                $line->addText(' : '.(string) $value);
            }
            $section->addTextBreak(1);
            if ($letter->recipient_name && $letter->recipient_position) {
                $section->addText('Yth. '.$letter->recipient_name, [], ['alignment' => $alignment]);
                $section->addText($letter->recipient_position, [], ['alignment' => $alignment]);
            }
            if ($letter->recipient_institution) {
                $section->addText($letter->recipient_institution, [], ['alignment' => $alignment]);
            }
            if ($letter->recipient_address) {
                foreach (preg_split('/\R/', $letter->recipient_address) ?: [] as $line) {
                    $section->addText($line, [], ['alignment' => $alignment]);
                }
            }
            if ($letter->recipient_name || $letter->recipient_position || $letter->recipient_institution || $letter->recipient_address) {
                $section->addTextBreak(1);
            }
            $introductoryLines = OutgoingLetterTextFormatter::lines($letter->introductory_text);
            if ($introductoryLines !== []) {
                foreach ($introductoryLines as $line) {
                    $section->addText($line === '' ? ' ' : $line, [], ['spaceAfter' => 2]);
                }
                $section->addTextBreak(1);
            }
            foreach (OutgoingLetterTextFormatter::lines($letter->content) as $line) {
                $section->addText($line === '' ? ' ' : $line, [], ['spaceAfter' => 2]);
            }
            $closingLines = OutgoingLetterTextFormatter::lines($letter->closing_text);
            if ($closingLines !== []) {
                $section->addTextBreak(1);
                foreach ($closingLines as $line) {
                    $section->addText($line === '' ? ' ' : $line, [], ['spaceAfter' => 2]);
                }
            }

            $section->addTextBreak(2);
        }
        $signatureTemporaryPath = null;
        $qrTemporaryPath = null;
        try {
            if ($letter->signature_type !== 'wet' && $letter->signer?->signatureImageBytes() !== null) {
                $signatureTemporaryPath = tempnam(sys_get_temp_dir(), 'sevars-signature-');
                if ($signatureTemporaryPath === false) {
                    throw new RuntimeException('Berkas sementara tanda tangan tidak dapat dibuat.');
                }
                if (file_put_contents($signatureTemporaryPath, $letter->signer->signatureImageBytes()) === false) {
                    @unlink($signatureTemporaryPath);
                    throw new RuntimeException('Gambar tanda tangan tidak dapat disiapkan untuk dokumen Word.');
                }
                $signatureSource = $signatureTemporaryPath;
            } elseif ($letter->signature_type !== 'wet' && $letter->signer?->signature_image_path) {
                $signatureDisk = Storage::disk('public');
                $signaturePath = $letter->signer->signature_image_path;
                if (! $signatureDisk->exists($signaturePath)) {
                    throw new RuntimeException('Berkas tanda tangan Kepala Sekolah tidak ditemukan.');
                }
                $signatureSource = $signatureDisk->path($signaturePath);
            } else {
                $signatureSource = null;
            }
            $qrSource = null;
            $verificationCode = $letter->qrVerification?->is_active ? $letter->qrVerification->code : null;
            if ($verificationCode !== null) {
                $verificationUrl = rtrim(config('app.frontend_url'), '/').'/verifikasi/'.$verificationCode;
                $qrTemporaryPath = tempnam(sys_get_temp_dir(), 'sevars-qr-');
                if ($qrTemporaryPath === false) {
                    throw new RuntimeException('Berkas sementara QR verifikasi tidak dapat dibuat.');
                }
                if (! $this->writeQrPng($verificationUrl, $qrTemporaryPath)) {
                    @unlink($qrTemporaryPath);
                    throw new RuntimeException('QR verifikasi tidak dapat disiapkan untuk dokumen Word.');
                }
                $qrSource = $qrTemporaryPath;
            }
            $signatureWidth = $isSppd ? 6000 : 5000;
            $signatureDetailsWidth = $isSppd ? 4500 : 3700;
            $verificationWidth = $isSppd ? 1500 : 1300;
            $signatureBlock = $section->addTable([
                'alignment' => 'right',
                'borderSize' => 0,
                'borderColor' => 'FFFFFF',
                'borderStyle' => 'nil',
                'borderInsideHSize' => 0,
                'borderInsideHColor' => 'FFFFFF',
                'borderInsideVSize' => 0,
                'borderInsideVColor' => 'FFFFFF',
                'cellMargin' => 0,
                'width' => $signatureWidth,
            ]);
            $signatureBlock->addRow();
            $signatureHeader = $signatureBlock->addCell($signatureWidth, [
                'gridSpan' => 2,
                'borderSize' => 0,
                'borderColor' => 'FFFFFF',
                'borderStyle' => 'nil',
                'valign' => 'center',
            ]);
            $signatureHeader->addText($isSppd ? 'Pejabat yang berwenang' : 'Hormat kami,', [], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            $signatureHeader->addText($letter->signer?->position ?: 'Kepala Sekolah', [], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);

            $signatureBlock->addRow();
            $details = $signatureBlock->addCell($signatureDetailsWidth, [
                'borderSize' => 0,
                'borderColor' => 'FFFFFF',
                'borderStyle' => 'nil',
                'valign' => 'center',
            ]);
            if ($signatureSource !== null) {
                $details->addImage($signatureSource, [
                    'width' => 110,
                    'height' => 52,
                    'alignment' => Jc::CENTER,
                ]);
            } else {
                $details->addTextBreak(3);
            }
            $verification = $signatureBlock->addCell($verificationWidth, [
                'borderSize' => 0,
                'borderColor' => 'FFFFFF',
                'borderStyle' => 'nil',
                'valign' => 'center',
            ]);
            if ($qrSource !== null) {
                $verification->addImage($qrSource, [
                    'width' => 66,
                    'height' => 66,
                    'alignment' => Jc::CENTER,
                ]);
                $verification->addText('Verifikasi TTE', ['size' => 8], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                $verification->addText($verificationCode, ['name' => 'Courier New', 'size' => 7], ['alignment' => Jc::CENTER]);
            }

            $signatureBlock->addRow();
            $signerDetails = $signatureBlock->addCell($signatureWidth, [
                'gridSpan' => 2,
                'borderSize' => 0,
                'borderColor' => 'FFFFFF',
                'borderStyle' => 'nil',
                'valign' => 'center',
            ]);
            $signerDetails->addText($letter->signer?->name ?: 'Menunggu persetujuan Kepala Sekolah', ['bold' => true, 'underline' => 'single'], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            if ($letter->signer?->nip) {
                $signerDetails->addText('NIP. '.$letter->signer->nip, [], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            }
            if ($letter->signer?->rank_grade) {
                $signerDetails->addText($letter->signer->rank_grade, [], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            }
            $signatureBlock->addRow();
            $signatureBlock->addCell($signatureWidth, [
                'gridSpan' => 2,
                'borderSize' => 0,
                'borderColor' => 'FFFFFF',
                'borderStyle' => 'nil',
                'valign' => 'center',
            ])->addText(
                $isSppd
                    ? 'Dokumen diterbitkan melalui SEVARS. Data pejabat mengikuti akun penandatangan yang tercatat.'
                    : 'Surat disahkan secara elektronik melalui SEVARS. Pindai QR untuk memverifikasi penandatangan dan penerbitan.',
                ['size' => 8],
                ['alignment' => Jc::CENTER, 'spaceBefore' => 4]
            );
            if ($isSppd && ! $isDocumentHtml) {
                $section->addPageBreak();
                $this->addSppdTravelTable($section, $letter);
            }
            $pdfAttachments = [];
            foreach ($letter->attachments ?? [] as $index => $attachment) {
                $disk = Storage::disk('local');
                if (! $disk->exists($attachment['path'])) {
                    throw new RuntimeException("Lampiran {$attachment['name']} tidak ditemukan.");
                }
                $source = $disk->path($attachment['path']);
                $extension = strtolower(pathinfo($attachment['name'], PATHINFO_EXTENSION));

                $section->addPageBreak();
                $section->addText('Lampiran: '.$attachment['name'], ['bold' => true, 'size' => 12]);
                if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
                    $section->addImage($source, [
                        'width' => 500,
                        'height' => 650,
                        'wrappingStyle' => 'inline',
                    ]);
                } elseif ($extension === 'docx') {
                    $section->addText('Dokumen Word disematkan; buka objek berikut untuk melihat isinya.');
                    $section->addOLEObject($source, ['width' => 360, 'height' => 80]);
                } elseif ($extension === 'pdf') {
                    $section->addText('PDF disematkan di dalam dokumen Word. Klik tautan untuk membuka lampiran.');
                    $pdfAttachments[] = [
                        'index' => $index + 1,
                        'name' => $attachment['name'],
                        'content' => $disk->get($attachment['path']),
                    ];
                } else {
                    throw new RuntimeException("Jenis lampiran {$attachment['name']} belum didukung.");
                }
            }

            $temporaryPath = tempnam(sys_get_temp_dir(), 'sevars-word-');
            if ($temporaryPath === false) {
                throw new RuntimeException('Berkas sementara untuk ekspor Word tidak dapat dibuat.');
            }
            try {
                IOFactory::createWriter($word, 'Word2007')->save($temporaryPath);
                $masterPath = $this->masterTemplates->pathForKey($templateKey);
                if ($masterPath === null) {
                    $this->setConditionalContinuationFooter($temporaryPath);
                }
                $content = file_get_contents($temporaryPath);
                if ($content === false) {
                    throw new RuntimeException('Dokumen Word hasil ekspor tidak dapat dibaca.');
                }

                if ($pdfAttachments !== []) {
                    $this->embedPdfAttachments($temporaryPath, $pdfAttachments);
                    $content = file_get_contents($temporaryPath);
                    if ($content === false) {
                        throw new RuntimeException('Dokumen Word dengan lampiran PDF tidak dapat dibaca.');
                    }
                }

                if ($masterPath !== null) {
                    return $this->masterPackages->mergeBody($temporaryPath, $masterPath);
                }

                return $content;
            } finally {
                if (is_file($temporaryPath)) {
                    unlink($temporaryPath);
                }
            }
        } finally {
            if ($signatureTemporaryPath !== null && is_file($signatureTemporaryPath)) {
                unlink($signatureTemporaryPath);
            }
            if ($qrTemporaryPath !== null && is_file($qrTemporaryPath)) {
                unlink($qrTemporaryPath);
            }
        }
    }

    private function setConditionalContinuationFooter(string $docxPath): void
    {
        $zip = new ZipArchive;
        if ($zip->open($docxPath) !== true) {
            throw new RuntimeException('Dokumen Word tidak dapat dibuka untuk menambahkan kata penyambung.');
        }

        try {
            if ($zip->getFromName('word/footer1.xml') === false) {
                return;
            }

            $footer = <<<'XML'
                <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
                <w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
                  <w:p>
                    <w:pPr><w:jc w:val="right"/></w:pPr>
                    <w:r><w:fldChar w:fldCharType="begin"/></w:r>
                    <w:r><w:instrText xml:space="preserve"> IF </w:instrText></w:r>
                    <w:r><w:fldChar w:fldCharType="begin"/></w:r>
                    <w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r>
                    <w:r><w:fldChar w:fldCharType="separate"/></w:r>
                    <w:r><w:t>1</w:t></w:r>
                    <w:r><w:fldChar w:fldCharType="end"/></w:r>
                    <w:r><w:instrText xml:space="preserve"> &lt; </w:instrText></w:r>
                    <w:r><w:fldChar w:fldCharType="begin"/></w:r>
                    <w:r><w:instrText xml:space="preserve"> NUMPAGES </w:instrText></w:r>
                    <w:r><w:fldChar w:fldCharType="separate"/></w:r>
                    <w:r><w:t>1</w:t></w:r>
                    <w:r><w:fldChar w:fldCharType="end"/></w:r>
                    <w:r><w:instrText xml:space="preserve"> &quot;…&quot; &quot;&quot; </w:instrText></w:r>
                    <w:r><w:fldChar w:fldCharType="separate"/></w:r>
                    <w:r>
                      <w:rPr>
                        <w:rFonts w:ascii="Bookman Old Style" w:hAnsi="Bookman Old Style"/>
                        <w:sz w:val="24"/>
                      </w:rPr>
                      <w:t>…</w:t>
                    </w:r>
                    <w:r><w:fldChar w:fldCharType="end"/></w:r>
                  </w:p>
                </w:ftr>
                XML;
            $settings = $zip->getFromName('word/settings.xml');
            if ($settings === false) {
                throw new RuntimeException('Pengaturan dokumen Word tidak ditemukan.');
            }

            $zip->addFromString('word/footer1.xml', $footer);
            $settings = str_replace(
                '</w:settings>',
                '<w:updateFields w:val="true"/></w:settings>',
                $settings,
            );
            $zip->addFromString('word/settings.xml', $settings);
        } finally {
            $zip->close();
        }
    }

    private function addSppdMainTable(Section $section, OutgoingLetter $letter): void
    {
        $signer = $letter->signer;
        $rows = [
            ['I.', 'Pejabat yang memberi perintah', $signer?->name ?: 'Kepala Sekolah'],
            ['II.', 'Nama / NIP pegawai yang melaksanakan perjalanan dinas', 'Nama: '.$this->sppdValue($letter, 'nama_pegawai')."\nNIP: ".$this->sppdValue($letter, 'nip_pegawai')],
            ['III.', 'Pangkat dan golongan / Jabatan / Tingkat biaya perjalanan dinas', 'a. '.$this->sppdValue($letter, 'pangkat_golongan')."\nb. ".$this->sppdValue($letter, 'jabatan_pegawai')."\nc. ".$this->sppdValue($letter, 'tingkat_biaya')],
            ['IV.', 'Maksud perjalanan dinas', $this->sppdValue($letter, 'maksud_perjalanan')],
            ['V.', 'Alat angkutan yang dipergunakan', $this->sppdValue($letter, 'alat_angkutan')],
            ['VI.', 'Tempat berangkat / Tempat tujuan', 'a. '.$this->sppdValue($letter, 'tempat_berangkat')."\nb. ".$this->sppdValue($letter, 'tempat_tujuan')],
            ['VII.', 'Lama perjalanan / Tanggal berangkat / Tanggal kembali', 'a. '.$this->sppdValue($letter, 'lama_perjalanan')."\nb. ".$this->sppdValue($letter, 'tanggal_berangkat')."\nc. ".$this->sppdValue($letter, 'tanggal_kembali')],
            ['VIII.', 'Pengikut (Nama / NIP / Keterangan)', $this->sppdValue($letter, 'pengikut')],
            ['IX.', 'Pembebanan anggaran (Instansi / Akun)', 'a. '.$this->sppdValue($letter, 'pembebanan_instansi')."\nb. ".$this->sppdValue($letter, 'pembebanan_akun')],
            ['X.', 'Keterangan lain-lain', $this->sppdValue($letter, 'keterangan_lain')],
        ];
        $table = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '000000',
            'borderInsideHSize' => 6,
            'borderInsideVSize' => 6,
            'cellMargin' => 70,
            'width' => 17917,
        ]);

        foreach ($rows as [$number, $label, $value]) {
            $table->addRow(null, ['cantSplit' => true]);
            $table->addCell(650, ['valign' => 'center'])->addText($number, ['size' => 9], ['spaceAfter' => 0]);
            $table->addCell(5400, ['valign' => 'center'])->addText($label, ['size' => 9], ['spaceAfter' => 0]);
            $valueCell = $table->addCell(11867, ['valign' => 'center']);
            foreach (preg_split('/\R/', $value) ?: [] as $line) {
                $valueCell->addText($line === '' ? ' ' : $line, ['size' => 9], ['spaceAfter' => 0]);
            }
        }
    }

    private function addSppdTravelTable(Section $section, OutgoingLetter $letter): void
    {
        $section->addText('LEMBAR PERJALANAN DINAS', ['bold' => true, 'underline' => 'single'], ['alignment' => Jc::CENTER, 'spaceAfter' => 8]);
        $table = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '000000',
            'borderInsideHSize' => 6,
            'borderInsideVSize' => 6,
            'cellMargin' => 80,
            'width' => 17917,
        ]);
        $headers = ['Uraian perjalanan', 'Tempat / tujuan', 'Tanggal', 'Tanda tangan pejabat berwenang'];
        $widths = [4000, 4800, 3300, 5817];
        $table->addRow(500, ['tblHeader' => true, 'cantSplit' => true]);
        foreach ($headers as $index => $label) {
            $table->addCell($widths[$index], ['valign' => 'center'])->addText($label, ['bold' => true, 'size' => 9], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
        }

        $journeys = [
            ['Berangkat dari tempat kedudukan', $this->sppdValue($letter, 'tempat_berangkat'), $this->sppdValue($letter, 'tanggal_berangkat')],
            ['Tiba di tempat tujuan', $this->sppdValue($letter, 'tempat_tujuan'), '................................'],
            ['Berangkat dari tempat tujuan', '................................', '................................'],
            ['Tiba di tempat berikutnya', '................................', '................................'],
            ['Tiba kembali di SMKN 11 Bandung', 'SMKN 11 Bandung', $this->sppdValue($letter, 'tanggal_kembali')],
        ];
        foreach ($journeys as [$description, $place, $date]) {
            $table->addRow(900, ['cantSplit' => true]);
            foreach ([$description, $place, $date, 'Nama / tanda tangan: ................................'] as $index => $value) {
                $cell = $table->addCell($widths[$index], ['valign' => 'center']);
                foreach (preg_split('/\R/', $value) ?: [] as $line) {
                    $cell->addText($line === '' ? ' ' : $line, ['size' => 9], ['spaceAfter' => 0]);
                }
            }
        }

        $table->addRow(null, ['cantSplit' => true]);
        $table->addCell(17917, ['gridSpan' => 4])->addText(
            'PERHATIAN: PA/KPA yang menerbitkan SPD, pegawai yang melakukan perjalanan dinas, pejabat yang mengesahkan tanggal berangkat dan tiba, serta bendahara pengeluaran bertanggung jawab sesuai ketentuan keuangan negara.',
            ['size' => 8],
            ['spaceAfter' => 0]
        );
        $section->addTextBreak(1);
        $section->addText($letter->signer?->position ?: 'Kepala Sekolah', [], ['alignment' => Jc::END, 'spaceAfter' => 0]);
        $section->addText($letter->signer?->name ?: 'Pejabat yang berwenang', ['bold' => true, 'underline' => 'single'], ['alignment' => Jc::END, 'spaceAfter' => 0]);
        if ($letter->signer?->nip) {
            $section->addText('NIP. '.$letter->signer->nip, [], ['alignment' => Jc::END, 'spaceAfter' => 0]);
        }
    }

    private function sppdValue(OutgoingLetter $letter, string $key): string
    {
        $values = $letter->placeholder_values ?? [];
        $value = trim((string) ($values[$key] ?? ''));

        return $value !== '' ? $value : '................................';
    }

    private function writeQrPng(string $content, string $path): bool
    {
        $matrix = Encoder::encode($content, ErrorCorrectionLevel::M())->getMatrix();
        $size = 180;
        $margin = 4;
        $moduleSize = intdiv($size, $matrix->getWidth() + 2 * $margin);
        $drawnSize = $moduleSize * ($matrix->getWidth() + 2 * $margin);
        $offset = intdiv($size - $drawnSize, 2);
        $image = imagecreatetruecolor($size, $size);
        if ($image === false) {
            return false;
        }

        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, $white);
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                if ($matrix->get($x, $y) !== 1) {
                    continue;
                }

                $left = $offset + ($x + $margin) * $moduleSize;
                $top = $offset + ($y + $margin) * $moduleSize;
                imagefilledrectangle($image, $left, $top, $left + $moduleSize - 1, $top + $moduleSize - 1, $black);
            }
        }

        $written = imagepng($image, $path);
        imagedestroy($image);

        return $written;
    }

    /**
     * @param  list<array{index: int, name: string, content: string}>  $attachments
     */
    private function embedPdfAttachments(string $docxPath, array $attachments): void
    {
        $zip = new ZipArchive;
        if ($zip->open($docxPath) !== true) {
            throw new RuntimeException('Dokumen Word tidak dapat dibuka untuk menyematkan PDF.');
        }

        try {
            $relationships = $zip->getFromName('word/_rels/document.xml.rels');
            $document = $zip->getFromName('word/document.xml');
            $contentTypes = $zip->getFromName('[Content_Types].xml');
            if ($relationships === false || $document === false || $contentTypes === false) {
                throw new RuntimeException('Struktur dokumen Word tidak lengkap untuk menyematkan PDF.');
            }

            preg_match_all('/Id="rId(\d+)"/', $relationships, $ids);
            $nextId = empty($ids[1]) ? 1 : max(array_map('intval', $ids[1])) + 1;
            $links = '';
            foreach ($attachments as $attachment) {
                $partName = 'sevars-attachment-'.$attachment['index'].'.pdf';
                $target = 'embeddings/'.$partName;
                $relationshipId = 'rId'.$nextId++;
                if (! $zip->addFromString('word/'.$target, $attachment['content'])) {
                    throw new RuntimeException("Lampiran {$attachment['name']} tidak dapat disematkan ke Word.");
                }

                $relationships = str_replace(
                    '</Relationships>',
                    '<Relationship Id="'.$relationshipId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="'.$target.'"/></Relationships>',
                    $relationships,
                );
                $label = htmlspecialchars('Buka lampiran PDF: '.$attachment['name'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $links .= '<w:p><w:hyperlink r:id="'.$relationshipId.'"><w:r><w:rPr><w:color w:val="0563C1"/><w:u w:val="single"/></w:rPr><w:t>'.$label.'</w:t></w:r></w:hyperlink></w:p>';

                if (! preg_match('/<Default\b[^>]*Extension="pdf"/i', $contentTypes)) {
                    $contentTypes = str_replace(
                        '</Types>',
                        '<Default Extension="pdf" ContentType="application/pdf"/></Types>',
                        $contentTypes,
                    );
                }
            }

            $document = str_replace('</w:body>', $links.'</w:body>', $document);
            $zip->addFromString('word/_rels/document.xml.rels', $relationships);
            $zip->addFromString('word/document.xml', $document);
            $zip->addFromString('[Content_Types].xml', $contentTypes);
        } finally {
            $zip->close();
        }
    }

    public function filename(OutgoingLetter $letter): string
    {
        $templateKey = $this->masterTemplateKey($letter);
        if ($templateKey !== null) {
            return $this->masterTemplates->filenameForKey($templateKey)
                ?? 'master-surat-keluar.docx';
        }

        return 'surat-keluar-'.Str::slug($letter->letter_number ?: $letter->registration_number).'.docx';
    }

    private function xhtmlForWord(string $html): string
    {
        return preg_replace_callback(
            '/<(br|hr|img)\b([^>]*)>/i',
            static function (array $matches): string {
                $attributes = rtrim($matches[2]);
                if (str_ends_with($attributes, '/')) {
                    return '<'.$matches[1].$attributes.'>';
                }

                return '<'.$matches[1].$attributes.' />';
            },
            $html
        ) ?? $html;
    }

    private function masterTemplateKey(OutgoingLetter $letter): ?string
    {
        if ($this->masterTemplates->isMasterDocument($letter->template_key)) {
            return $letter->template_key;
        }

        $letter->loadMissing('template');
        $metadata = $letter->template?->metadata ?? [];

        return $this->masterTemplates->keyForTemplate(
            $metadata['official_template_key'] ?? null,
            $metadata['word_template_path'] ?? null
        );
    }
}
