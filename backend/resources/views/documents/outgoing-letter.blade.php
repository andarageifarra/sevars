<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>{{ $letter->letter_number }} - {{ $letter->subject }}</title>
  <style>
    @page { size: 215mm 330mm; margin: 30mm 20mm 30mm 30mm; }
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
  </style>
</head>
<body>
  <table class="letterhead">
    <tr>
      <td class="logo-cell"><img class="logo" src="{{ $letterheadSealDataUri }}" alt="Lambang Pemerintah Daerah Provinsi Jawa Barat"></td>
      <td class="school">
        <p class="school-government">PEMERINTAH DAERAH PROVINSI JAWA BARAT</p>
        <p class="school-government">DINAS PENDIDIKAN</p>
        <p class="school-government">CABANG DINAS PENDIDIKAN WILAYAH VII</p>
        <p class="school-name">SMK NEGERI 11 BANDUNG</p>
        <p class="school-program">Bisnis dan Manajemen - Teknologi Informasi - Seni dan Ekonomi Kreatif</p>
        <p class="school-contact">Jl. Budi Cilember – Cicendo – Sukaraja Bandung 4017 &nbsp; http://smkn11bdg.sch.id</p>
        <p class="school-contact">E-mail: official@smkn11bdg.sch.id &nbsp; NPSN: 20219175 &nbsp; NSS: 34.1.02.60.03.00</p>
      </td>
      <td class="letterhead-spacer"></td>
    </tr>
  </table>
  <div class="rule"></div>
  <p class="date">{{ $issuedDate }}</p>

  <table class="letter-meta">
    <tr><td class="label">Nomor</td><td>: {{ $letter->letter_number }}</td></tr>
    <tr><td class="label">Lampiran</td><td>: {{ $letter->attachment_note ?: '-' }}</td></tr>
    <tr><td class="label">Perihal</td><td>: {{ $letter->subject }}</td></tr>
  </table>

  @if ($letter->recipient_name && $letter->recipient_position || $letter->recipient_institution || $letter->recipient_address)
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

  <table class="signature">
    <tr>
      <td colspan="2" class="signature-main">
        <p>Hormat kami,</p>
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
      <td colspan="2"><p class="verify-note">Surat disahkan secara elektronik melalui SEVARS. Pindai QR untuk memverifikasi penandatangan dan penerbitan.</p></td>
    </tr>
  </table>
</body>
</html>
