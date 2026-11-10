<script setup>
import { computed } from 'vue'

const props = defineProps({
  registrationNumber: { type: String, default: '' },
  letterNumber: { type: String, default: '' },
  subject: { type: String, default: '' },
  content: { type: String, default: '' },
  introductoryText: { type: String, default: '' },
  closingText: { type: String, default: '' },
  recipientName: { type: String, default: '' },
  recipientPosition: { type: String, default: '' },
  recipientInstitution: { type: String, default: '' },
  recipientAddress: { type: String, default: '' },
  recipientAlignment: { type: String, default: 'left' },
  attachmentNote: { type: String, default: '' },
  issuedDate: { type: String, default: '' },
  signer: { type: String, default: '' },
  signerPosition: { type: String, default: 'Kepala Sekolah' },
  signedAt: { type: String, default: '' },
  qrSvg: { type: String, default: '' },
  qrCode: { type: String, default: '' },
  signed: { type: Boolean, default: false },
  issued: { type: Boolean, default: false },
})

function formatLetterText(value) {
  return String(value ?? '')
    .replace(/\r\n?/g, '\n')
    .replace(/\n{3,}/g, '\n\n')
    .trim()
}

const displayDate = computed(() => {
  if (!props.issuedDate) return ''
  const date = new Date(`${props.issuedDate.slice(0, 10)}T00:00:00`)
  return Number.isNaN(date.getTime())
    ? ''
    : date.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
})

const qrImage = computed(() => props.qrSvg
  ? `data:image/svg+xml;charset=utf-8,${encodeURIComponent(props.qrSvg)}`
  : '')
const signedDisplayDate = computed(() => {
  if (!props.signedAt) return ''
  const date = new Date(props.signedAt)
  return Number.isNaN(date.getTime())
    ? ''
    : date.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
})
</script>

<template>
  <div class="letter-preview-frame" :class="{ 'is-official': issued }">
    <div class="letter-preview-frame__caption">
      <strong>{{ issued ? 'Pratinjau surat terbit' : 'Pratinjau format surat' }}</strong>
      <span v-if="registrationNumber">Agenda {{ registrationNumber }}</span>
    </div>
    <article class="letter-preview" aria-label="Pratinjau naskah surat keluar">
      <header class="letter-preview__head">
        <img class="letter-preview__logo" src="/logo_pemprov_jabar.png" alt="Lambang Pemerintah Daerah Provinsi Jawa Barat" />
        <div class="letter-preview__school">
          <p class="letter-preview__government">PEMERINTAH DAERAH PROVINSI JAWA BARAT</p>
          <p class="letter-preview__government">DINAS PENDIDIKAN</p>
          <p class="letter-preview__government">CABANG DINAS PENDIDIKAN WILAYAH VII</p>
          <h2>SMK NEGERI 11 BANDUNG</h2>
          <p class="letter-preview__program">Bisnis dan Manajemen - Teknologi Informasi - Seni dan Ekonomi Kreatif</p>
          <p class="letter-preview__contact">Jl. Budi Cilember – Cicendo – Sukaraja Bandung 4017 &nbsp; http://smkn11bdg.sch.id</p>
          <p class="letter-preview__contact">E-mail: official@smkn11bdg.sch.id &nbsp; NPSN: 20219175 &nbsp; NSS: 34.1.02.60.03.00</p>
        </div>
        <span aria-hidden="true" />
      </header>

      <div class="letter-preview__rule" aria-hidden="true" />
      <p v-if="displayDate" class="letter-preview__date">{{ displayDate }}</p>
      <dl class="letter-preview__meta">
        <div>
          <dt>Nomor</dt>
          <dd>{{ letterNumber || '—' }}</dd>
        </div>
        <div>
          <dt>Lampiran</dt>
          <dd>{{ attachmentNote || '-' }}</dd>
        </div>
        <div>
          <dt>Perihal</dt>
          <dd>{{ subject || 'Perihal surat' }}</dd>
        </div>
      </dl>

      <div
        v-if="(recipientName && recipientPosition) || recipientInstitution || recipientAddress"
        class="letter-preview__recipient"
        :class="`is-${recipientAlignment}`"
      >
        <p v-if="recipientName && recipientPosition">Yth. {{ recipientName }}</p>
        <p v-if="recipientName && recipientPosition">{{ recipientPosition }}</p>
        <p v-if="recipientInstitution">{{ recipientInstitution }}</p>
        <p v-for="(line, index) in recipientAddress.split(/\r?\n/).filter(Boolean)" :key="index">{{ line }}</p>
      </div>

      <div v-if="introductoryText" class="letter-preview__content">{{ formatLetterText(introductoryText) }}</div>
      <div class="letter-preview__content">{{ formatLetterText(content) || 'Isi surat yang ditulis akan tampil di sini.' }}</div>
      <div v-if="closingText" class="letter-preview__content">{{ formatLetterText(closingText) }}</div>

      <footer class="letter-preview__signature">
        <p>Hormat kami,</p>
        <p>{{ signerPosition }}</p>
        <img v-if="signed && qrImage" class="letter-preview__qr" :src="qrImage" alt="QR TTE surat" />
        <div v-else class="letter-preview__sign-gap" aria-hidden="true" />
        <p v-if="signed" class="letter-preview__signer">{{ signer || 'Kepala Sekolah' }}</p>
        <p v-else class="letter-preview__pending">Area persetujuan &amp; TTE Kepala Sekolah</p>
        <p v-if="signed" class="letter-preview__verify-note">
          Surat ini disahkan secara elektronik melalui SEVARS. Pindai QR untuk melihat data penandatangan dan penerbitan.
        </p>
        <p v-if="signed && qrCode" class="letter-preview__verify-code">{{ qrCode }}</p>
        <p v-if="signed && signedAt" class="letter-preview__signed-at">
          Disetujui &amp; ditandatangani {{ signedDisplayDate }}
        </p>
      </footer>
    </article>
  </div>
</template>

<style scoped>
.letter-preview-frame {
  container-type: inline-size;
  overflow: auto;
  padding: clamp(0.75rem, 2vw, 1.5rem);
  background: #dfe4ea;
  border: 1px solid #c9d1dc;
  border-radius: 0.5rem;
}
.letter-preview-frame__caption {
  display: flex;
  justify-content: space-between;
  gap: 0.75rem;
  max-width: 52rem;
  margin: 0 auto 0.65rem;
  color: #34445c;
  font-size: 0.72rem;
}
.letter-preview-frame__caption span { color: #64748b; font-family: ui-monospace, monospace; }
.letter-preview {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  width: min(100%, 52rem);
  min-width: 0;
  aspect-ratio: 215 / 330;
  margin: 0 auto;
  padding: 13.95% 9.3% 13.95% 13.95%;
  color: #17212b;
  background: #fff;
  box-shadow: 0 0.35rem 1.4rem rgb(15 23 42 / 16%);
  font-family: "Bookman Old Style", Georgia, serif;
  font-size: 0.75rem;
  line-height: 1.5;
}
.letter-preview-frame.is-official .letter-preview {
  display: flex;
  flex-direction: column;
  aspect-ratio: auto;
  min-height: 80rem;
  overflow: visible;
}
.letter-preview__head { display: grid; grid-template-columns: 17% minmax(0, 1fr) 17%; align-items: center; }
.letter-preview__logo { display: block; width: 100%; aspect-ratio: 300 / 402; object-fit: fill; }
.letter-preview__school { text-align: center; }
.letter-preview__school p { margin: 0; line-height: 1.1; }
.letter-preview__government { font-family: Tahoma, Arial, sans-serif; font-size: 1.75cqw; }
.letter-preview__school h2 { margin: 0; font-family: Tahoma, Arial, sans-serif; font-size: 2.73cqw; font-weight: 700; line-height: 1.1; }
.letter-preview__program { font-family: "Century Gothic", Arial, sans-serif; font-size: 1.45cqw; font-weight: 700; }
.letter-preview__contact { font-family: "Century Gothic", Arial, sans-serif; font-size: 1.29cqw; }
.letter-preview__rule { height: 2mm; margin: 1mm 0 7mm; border-top: 1px solid #17212b; border-bottom: 2px solid #17212b; }
.letter-preview__date { margin: 0 0 0.65rem; text-align: right; color: #4b5563; font-size: 0.78rem; }
.letter-preview__recipient { margin: 0 0 0.65rem; }
.letter-preview__recipient p { margin: 0; }
.letter-preview__recipient.is-right { text-align: right; }
.letter-preview__meta { display: grid; gap: 0.2rem; margin: 0 0 0.65rem; }
.letter-preview__meta > div { display: grid; grid-template-columns: 5rem minmax(0, 1fr); gap: 0.35rem; }
.letter-preview__meta dt, .letter-preview__meta dd { margin: 0; }
.letter-preview__meta dd { overflow-wrap: anywhere; }
.letter-preview__content { margin: 0 0 0.65rem; white-space: pre-wrap; overflow-wrap: anywhere; }
.letter-preview__signature { width: 48%; min-width: 13rem; margin: 2.5rem 0 0 auto; text-align: center; }
.letter-preview-frame.is-official .letter-preview__signature { margin-top: auto; }
.letter-preview__signature > p { margin: 0; }
.letter-preview__sign-gap { height: 7rem; }
.letter-preview__pending, .letter-preview__signed-at { color: #697586; font-size: 0.72rem; }
.letter-preview__signer { font-weight: 700; text-decoration: underline; }
.letter-preview__qr { display: block; width: 6rem; height: 6rem; object-fit: contain; margin: 0.5rem auto; }
.letter-preview__verify-note { max-width: 15rem; margin: 0.3rem auto 0 !important; color: #697586; font-size: 0.62rem; line-height: 1.35; }
.letter-preview__verify-code { margin-top: 0.2rem !important; font-family: ui-monospace, monospace; font-size: 0.62rem; }
@media (max-width: 640px) {
  .letter-preview__signature { min-width: 10rem; }
}
</style>
