<!doctype html>
<html lang="id">
<head>
  @php($isSppd = $letter->template_key === 'surat-perjalanan-dinas')
  @php($isDocumentHtml = preg_match('/<\s*(?:p|br|div|table|ol|ul|h[1-6])\b/i', (string) $letter->content) === 1)
  @php($hasInlineLetterhead = $isDocumentHtml && preg_match('/\bclass\s*=\s*["\'][^"\']*\b(?:master-letterhead|sppd-letterhead)\b/i', (string) $letter->content) === 1)
  @php($hasInlineSignature = $isDocumentHtml && ($letter->template_key !== null || $letter->template_source_path !== null || preg_match('/\bclass\s*=\s*["\'][^"\']*\bsppd-signature-block\b/i', (string) $letter->content) === 1 || preg_match('/(?:Hormat kami,|Pejabat yang berwenang)/iu', (string) $letter->content) === 1))
  @php($sppd = $letter->placeholder_values ?? [])
  @php($masterHeaderHtml = $masterHeaderHtml ?? '')
  <meta charset="utf-8">
  <title>{{ $letter->letter_number }} - {{ $letter->subject }}</title>
  <style>
    @page { size: {{ $isSppd ? '330mm 215mm' : '215mm 330mm' }}; margin: {{ $isSppd ? '10mm' : '30mm 20mm 30mm 30mm' }}; }
    * { box-sizing: border-box; }
    body { color: #17212b; font-family: "Bookman Old Style", serif; font-size: 12pt; line-height: 1.5; }
    .letterhead { width: 100%; height: 39.4mm; margin-bottom: 1mm; border-collapse: collapse; table-layout: fixed; }
    .letterhead td { vertical-align: middle; }
    .logo-cell, .letterhead-spacer { width: 17%; }
    .logo { display: block; width: 29.25mm; height: 39.4mm; object-fit: fill; }
    .school { width: 66%; text-align: center; }
    .school p { margin: 0; line-height: 1.1; }
    .school-government { font-family: Tahoma, sans-serif; font-size: 11pt; }
    .school-name { margin: 0; font-family: Tahoma, sans-serif; font-size: 17pt; font-weight: bold; }
    .school-program { font-family: "Century Gothic", sans-serif; font-size: 9pt; font-weight: bold; }
    .school-contact { font-family: "Century Gothic", sans-serif; font-size: 8pt; }
    .rule { height: 2mm; margin: 1mm 0 7mm; border-top: 1px solid #17212b; border-bottom: 2px solid #17212b; }
    .date { text-align: right; margin: 0 0 8px; }
    .letter-meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    .letter-meta td { padding: 1px 0; vertical-align: top; }
    .letter-meta .label { width: 76px; }
    .letter-content { margin: 0 0 8px; white-space: pre-wrap; overflow-wrap: anywhere; }
    .letter-document-content { white-space: normal; }
    .master-document-header { margin-bottom: 1mm; }
    .letter-document-content table { width: 100%; border-collapse: collapse; }
    .letter-document-content td, .letter-document-content th { padding: 3px 5px; vertical-align: middle; }
    .letter-document-content table:not(.master-letterhead):not(.sppd-letterhead):not(.outgoing-letter-fields):not(.sppd-signature-block):not([border="0"]):not([style*="border:0"]):not([style*="border: 0"]):not([style*="border:none"]):not([style*="border: none"]):not([style*="border-style:none"]):not([style*="border-style: none"]) td:not([border="0"]):not([style*="border:0"]):not([style*="border: 0"]):not([style*="border:none"]):not([style*="border: none"]):not([style*="border-style:none"]):not([style*="border-style: none"]),
    .letter-document-content table:not(.master-letterhead):not(.sppd-letterhead):not(.outgoing-letter-fields):not(.sppd-signature-block):not([border="0"]):not([style*="border:0"]):not([style*="border: 0"]):not([style*="border:none"]):not([style*="border: none"]):not([style*="border-style:none"]):not([style*="border-style: none"]) th:not([border="0"]):not([style*="border:0"]):not([style*="border: 0"]):not([style*="border:none"]):not([style*="border: none"]):not([style*="border-style:none"]):not([style*="border-style: none"]) { border: 1px solid #17212b; }
    .recipient { margin: 0 0 10px; text-align: {{ $letter->recipient_alignment === 'right' ? 'right' : 'left' }}; }
    .signature { width: 58%; margin: 30px 0 0 auto; border-collapse: collapse; table-layout: fixed; page-break-inside: avoid; }
    .signature td { padding: 0; vertical-align: middle; }
    .signature-main { width: 78%; text-align: center; }
    .signature-main p, .signature-verification p { margin: 0; }
    .signature-image { display: block; width: 110px; height: 52px; object-fit: contain; margin: 3px auto; }
    .signature-verification { width: 22%; text-align: center; }
    .qr { display: block; width: 64px; height: 64px; margin: 0 auto 3px; }
    .verify-label { font-size: 7pt; font-weight: bold; }
    .verify-code { font-family: monospace; font-size: 6pt; overflow-wrap: anywhere; }
    .signer-name { font-weight: bold; text-decoration: underline; }
    .verify-note { margin: 8px auto 0; text-align: center; font-size: 8pt; line-height: 1.35; }
    .sppd-title, .sppd-travel-title { margin: 0 0 4px; text-align: center; font-size: 12pt; font-weight: bold; text-decoration: underline; }
    .sppd-number { margin: 0 0 6px; text-align: center; }
    .sppd-table, .sppd-travel { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9pt; line-height: 1.25; }
    .sppd-table td, .sppd-travel th, .sppd-travel td { border: 1px solid #17212b; padding: 3px 5px; vertical-align: middle; }
    .sppd-table .sppd-index { width: 4%; text-align: center; }
    .sppd-table .sppd-label { width: 30%; }
    .sppd-issued { margin: 4px 0 0; text-align: right; font-size: 9pt; }
    .sppd-signature { margin-top: 2px; }
    .sppd-travel-page { page-break-before: always; }
    .sppd-travel-title { margin-bottom: 8px; }
    .sppd-travel th { text-align: center; }
    .sppd-document .letterhead { height: 25mm; }
    .sppd-document .logo { width: 18mm; height: 24mm; }
    .sppd-document .rule { height: 1.5mm; margin: 1mm 0 2mm; }
    .sppd-document .sppd-title { margin-bottom: 2px; font-size: 10pt; }
    .sppd-document .sppd-number { margin-bottom: 3px; font-size: 9pt; }
    .sppd-document .sppd-table { font-size: 8pt; line-height: 1.05; }
    .sppd-document .sppd-table td { padding: 1px 3px; }
    .sppd-document .sppd-issued { margin-top: 2px; font-size: 8pt; line-height: 1.1; }
    .sppd-document .signature { width: 48%; }
    .sppd-document .signature-image { width: 90px; height: 34px; margin: 1px auto; }
    .sppd-document .qr { width: 42px; height: 42px; margin-bottom: 1px; }
    .sppd-document .verify-note { margin-top: 2px; font-size: 6.5pt; line-height: 1.1; }
    .sppd-document .verify-code { font-size: 5.5pt; }
  </style>
</head>
<body class="{{ $isSppd ? 'sppd-document' : '' }}">
  @unless ($isDocumentHtml)
    <table class="letterhead">
      <tr>
        <td class="logo-cell"><img class="logo" src="{{ $letterheadSealDataUri }}" alt="Lambang Pemerintah Daerah Provinsi Jawa Barat"></td>
        <td class="school">
          <p class="school-government">PEMERINTAH DAERAH PROVINSI JAWA BARAT</p>
          <p class="school-government">DINAS PENDIDIKAN</p>
          <p class="school-government">CABANG DINAS PENDIDIKAN WILAYAH VII</p>
          <p class="school-name">SMK NEGERI 11 BANDUNG</p>
          <p class="school-contact">Jl. Budi Cilember, Sukaraja, Cicendo, Bandung 40175</p>
          <p class="school-contact">Telepon: 022-6652442, E-mail: smkn11bdg@gmail.com</p>
          <p class="school-contact">NPSN: 20219175, NSS: 341026003001, www.smkn11bdg.sch.id</p>
        </td>
        <td class="letterhead-spacer"></td>
      </tr>
    </table>
    <div class="rule"></div>
  @endunless
  @if ($isDocumentHtml && $masterHeaderHtml !== '' && ! $hasInlineLetterhead)
    <div class="master-document-header">{!! $masterHeaderHtml !!}</div>
  @endif
  @if ($isSppd && ! $isDocumentHtml)
    <h1 class="sppd-title">SURAT PERJALANAN DINAS (SPD)</h1>
    <p class="sppd-number">Nomor: {{ $letter->letter_number }}</p>
    <table class="sppd-table">
      <tbody>
        <tr><td class="sppd-index">I.</td><td class="sppd-label">Pejabat yang memberi perintah</td><td>{{ $approverName ?: 'Kepala Sekolah' }}</td></tr>
        <tr><td class="sppd-index">II.</td><td class="sppd-label">Nama / NIP pegawai yang melaksanakan perjalanan dinas</td><td>Nama: {{ $sppd['nama_pegawai'] ?? '................................' }}<br>NIP: {{ $sppd['nip_pegawai'] ?? '................................' }}</td></tr>
        <tr><td class="sppd-index">III.</td><td class="sppd-label">Pangkat dan golongan / Jabatan / Tingkat biaya perjalanan dinas</td><td>a. {{ $sppd['pangkat_golongan'] ?? '................................' }}<br>b. {{ $sppd['jabatan_pegawai'] ?? '................................' }}<br>c. {{ $sppd['tingkat_biaya'] ?? '................................' }}</td></tr>
        <tr><td class="sppd-index">IV.</td><td class="sppd-label">Maksud perjalanan dinas</td><td>{{ $sppd['maksud_perjalanan'] ?? '................................' }}</td></tr>
        <tr><td class="sppd-index">V.</td><td class="sppd-label">Alat angkutan yang dipergunakan</td><td>{{ $sppd['alat_angkutan'] ?? '................................' }}</td></tr>
        <tr><td class="sppd-index">VI.</td><td class="sppd-label">Tempat berangkat / Tempat tujuan</td><td>a. {{ $sppd['tempat_berangkat'] ?? '................................' }}<br>b. {{ $sppd['tempat_tujuan'] ?? '................................' }}</td></tr>
        <tr><td class="sppd-index">VII.</td><td class="sppd-label">Lama perjalanan / Tanggal berangkat / Tanggal kembali</td><td>a. {{ $sppd['lama_perjalanan'] ?? '................................' }}<br>b. {{ $sppd['tanggal_berangkat'] ?? '................................' }}<br>c. {{ $sppd['tanggal_kembali'] ?? '................................' }}</td></tr>
        <tr><td class="sppd-index">VIII.</td><td class="sppd-label">Pengikut (Nama / NIP / Keterangan)</td><td>{!! nl2br(e($sppd['pengikut'] ?? '................................')) !!}</td></tr>
        <tr><td class="sppd-index">IX.</td><td class="sppd-label">Pembebanan anggaran (Instansi / Akun)</td><td>a. {{ $sppd['pembebanan_instansi'] ?? '................................' }}<br>b. {{ $sppd['pembebanan_akun'] ?? '................................' }}</td></tr>
        <tr><td class="sppd-index">X.</td><td class="sppd-label">Keterangan lain-lain</td><td>{{ $sppd['keterangan_lain'] ?? '................................' }}</td></tr>
      </tbody>
    </table>
    <p class="sppd-issued">Dikeluarkan di: Kota Bandung<br>Tanggal: {{ $issuedDate }}</p>
  @elseif ($isDocumentHtml)
    <div class="letter-document-content">{!! $letter->content !!}</div>
  @else
    <p class="date">{{ $issuedDate }}</p>
    <table class="letter-meta">
      <tr><td class="label">Nomor</td><td>: {{ $letter->letter_number }}</td></tr>
      <tr><td class="label">Lampiran</td><td>: {{ $letter->attachment_note ?: 'Tidak ada' }}</td></tr>
      <tr><td class="label">Perihal</td><td>: {{ $letter->subject }}</td></tr>
    </table>

    @if (($letter->recipient_name && $letter->recipient_position) || $letter->recipient_institution || $letter->recipient_address)
      <div class="recipient">
        @if ($letter->recipient_name && $letter->recipient_position)
          <div>Yth. {{ $letter->recipient_name }}</div>
          <div>{{ $letter->recipient_position }}</div>
        @endif
        @if ($letter->recipient_institution)<div>{{ $letter->recipient_institution }}</div>@endif
        @if ($letter->recipient_address)<div>{!! nl2br(e($letter->recipient_address)) !!}</div>@endif
      </div>
    @endif
    @if (trim((string) $letter->introductory_text) !== '')
      <div class="letter-content">{{ \App\Services\OutgoingLetterTextFormatter::format($letter->introductory_text) }}</div>
    @endif
    <div class="letter-content">{{ \App\Services\OutgoingLetterTextFormatter::format($letter->content) }}</div>
    @if (trim((string) $letter->closing_text) !== '')
      <div class="letter-content">{{ \App\Services\OutgoingLetterTextFormatter::format($letter->closing_text) }}</div>
    @endif
  @endif

  @unless ($hasInlineSignature)
  <table class="signature {{ $isSppd ? 'sppd-signature' : '' }}">
    <tr>
      <td colspan="2" class="signature-main">
        <p>{{ $isSppd ? 'Pejabat yang berwenang' : 'Hormat kami,' }}</p>
        <p>{{ $approverPosition }}</p>
      </td>
    </tr>
    <tr>
      <td class="signature-main">
        @if ($signatureDataUri)
          <img class="signature-image" src="{{ $signatureDataUri }}" alt="Tanda tangan elektronik {{ $approverName }}">
        @else
          <br><br><br>
        @endif
      </td>
      <td class="signature-verification">
        <img class="qr" src="{{ $qrDataUri }}" alt="QR verifikasi TTE">
        <p class="verify-label">Verifikasi TTE</p>
        <p class="verify-code">{{ $verificationCode }}</p>
      </td>
    </tr>
    <tr>
      <td colspan="2" class="signature-main">
        <p class="signer-name">{{ $approverName ?? 'Pejabat yang menyetujui' }}</p>
        @if ($approverNip)<p>NIP. {{ $approverNip }}</p>@endif
        @if ($approverRankGrade)<p>{{ $approverRankGrade }}</p>@endif
      </td>
    </tr>
    <tr>
      <td colspan="2"><p class="verify-note">{{ $isSppd ? 'Dokumen diterbitkan melalui SEVARS. Data pejabat mengikuti akun penandatangan yang tercatat.' : 'Surat disahkan secara elektronik melalui SEVARS. Pindai QR untuk memverifikasi penandatangan dan penerbitan.' }}</p></td>
    </tr>
  </table>
  @endunless
  @if ($isSppd && ! $isDocumentHtml)
    <div class="sppd-travel-page">
      <h2 class="sppd-travel-title">LEMBAR PERJALANAN DINAS</h2>
      <table class="sppd-travel">
        <thead><tr><th>Uraian perjalanan</th><th>Tempat / tujuan</th><th>Tanggal</th><th>Tanda tangan pejabat berwenang</th></tr></thead>
        <tbody>
          <tr><td>Berangkat dari tempat kedudukan</td><td>{{ $sppd['tempat_berangkat'] ?? '................................' }}</td><td>{{ $sppd['tanggal_berangkat'] ?? '................................' }}</td><td>Nama / tanda tangan: ........................</td></tr>
          <tr><td>Tiba di tempat tujuan</td><td>{{ $sppd['tempat_tujuan'] ?? '................................' }}</td><td>................................</td><td>Nama / tanda tangan: ........................</td></tr>
          <tr><td>Berangkat dari tempat tujuan</td><td>................................</td><td>................................</td><td>Nama / tanda tangan: ........................</td></tr>
          <tr><td>Tiba di tempat berikutnya</td><td>................................</td><td>................................</td><td>Nama / tanda tangan: ........................</td></tr>
          <tr><td>Tiba kembali di SMKN 11 Bandung</td><td>SMKN 11 Bandung</td><td>{{ $sppd['tanggal_kembali'] ?? '................................' }}</td><td>Nama / tanda tangan: ........................</td></tr>
          <tr><td colspan="4"><strong>PERHATIAN:</strong> PA/KPA yang menerbitkan SPD, pegawai yang melakukan perjalanan dinas, pejabat yang mengesahkan tanggal berangkat dan tiba, serta bendahara pengeluaran bertanggung jawab sesuai ketentuan keuangan negara.</td></tr>
        </tbody>
      </table>
      <p class="sppd-issued">{{ $approverPosition }}<br><strong>{{ $approverName ?: 'Pejabat yang berwenang' }}</strong>@if ($approverNip)<br>NIP. {{ $approverNip }}@endif</p>
    </div>
  @endif
</body>
</html>
