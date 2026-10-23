<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>{{ $letter->letter_number }} - {{ $letter->subject }}</title>
  <style>
    @page { margin: 18mm 22mm 18mm; }
    * { box-sizing: border-box; }
    body { color: #17212b; font-family: DejaVu Sans, sans-serif; font-size: 11pt; line-height: 1.55; }
    .letterhead { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    .letterhead td { vertical-align: middle; }
    .logo { width: 76px; height: 88px; object-fit: contain; }
    .school { text-align: center; }
    .school-name { margin: 0; font-size: 16pt; font-weight: bold; text-transform: uppercase; }
    .school-address, .school-contact { margin: 2px 0 0; font-size: 8.5pt; }
    .school-web { margin: 2px 0 0; font-size: 8pt; }
    .rule { border-top: 3px double #17212b; height: 8px; margin-bottom: 22px; }
    .date { text-align: right; margin: 0 0 8px; }
    .letter-meta { width: 100%; border-collapse: collapse; margin-bottom: 24px; }
    .letter-meta td { padding: 1px 0; vertical-align: top; }
    .letter-meta .label { width: 76px; }
    .letter-content { white-space: pre-wrap; overflow-wrap: anywhere; }
    .recipient { margin: 0 0 20px; text-align: {{ $letter->recipient_alignment === 'right' ? 'right' : 'left' }}; }
    .signature { width: 48%; margin: 30px 0 0 auto; text-align: center; page-break-inside: avoid; }
    .signature p { margin: 0; }
    .signature-image { display: block; width: 150px; height: 72px; object-fit: contain; margin: 4px auto; }
    .qr { width: 112px; height: 112px; margin: 12px auto 6px; }
    .verify-note { max-width: 240px; margin: 0 auto; font-size: 8pt; line-height: 1.35; }
    .verify-code { margin-top: 4px !important; font-family: monospace; font-size: 8pt; }
  </style>
</head>
<body>
  <table class="letterhead">
    <tr>
      <td style="width: 88px"><img class="logo" src="{{ $logoDataUri }}" alt="Lambang SMKN 11 Bandung"></td>
      <td class="school">
        <p class="school-name">PEMERINTAH DAERAH PROVINSI JAWA BARAT</p>
        <p class="school-contact">DINAS PENDIDIKAN</p>
        <p class="school-contact">CABANG DINAS PENDIDIKAN WILAYAH VII</p>
        <p class="school-name">SMK NEGERI 11 BANDUNG</p>
        <p class="school-contact">Bisnis dan Manajemen - Teknologi Informasi - Seni dan Ekonomi Kreatif</p>
        <p class="school-address">Jl. Budi Cilember – Cicendo – Sukaraja, Bandung 4017</p>
        <p class="school-web">smkn11bdg.sch.id · official@smkn11bdg.sch.id · NPSN: 20219175 · NSS: 34.1.02.60.03.00</p>
      </td>
      <td style="width: 88px"></td>
    </tr>
  </table>
  <div class="rule"></div>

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
  <table class="letter-meta">
    <tr><td class="label">Nomor</td><td>: {{ $letter->letter_number }}</td></tr>
    <tr><td class="label">Lampiran</td><td>: {{ $letter->attachment_note ?: '-' }}</td></tr>
    <tr><td class="label">Perihal</td><td>: {{ $letter->subject }}</td></tr>
  </table>

  @if ($letter->introductory_text)
    <div class="letter-content">{{ $letter->introductory_text }}</div>
    <br>
  @endif
  <div class="letter-content">{{ $letter->content }}</div>
  @if ($letter->closing_text)
    <br>
    <div class="letter-content">{{ $letter->closing_text }}</div>
  @endif

  <div class="signature">
    <p class="date">{{ $issuedDate }}</p>
    <p>Hormat kami,</p>
    <p>{{ $approverPosition }}</p>
    @if ($signatureDataUri)
      <img class="signature-image" src="{{ $signatureDataUri }}" alt="Tanda tangan elektronik {{ $approverName }}">
    @endif
    <img class="qr" src="{{ $qrDataUri }}" alt="QR verifikasi surat">
    <p><strong>{{ $approverName ?? 'Pejabat yang menyetujui' }}</strong></p>
    <p class="verify-note">Surat resmi ini disahkan secara elektronik oleh Kepala Sekolah melalui SEVARS. Pindai QR untuk melihat identitas penandatangan dan data penerbitan surat.</p>
    <p class="verify-code">{{ $verificationCode }}</p>
  </div>
</body>
</html>
