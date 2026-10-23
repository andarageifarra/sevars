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

const displayDate = computed(() => {
  if (!props.issuedDate) return 'Dicantumkan saat penerbitan'
  const date = new Date(`${props.issuedDate.slice(0, 10)}T00:00:00`)
  return Number.isNaN(date.getTime())
    ? 'Dicantumkan saat penerbitan'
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
      <strong>{{ issued ? 'Surat resmi' : 'Pratinjau format surat' }}</strong>
      <span v-if="registrationNumber">Agenda {{ registrationNumber }}</span>
    </div>
    <article class="letter-preview" aria-label="Pratinjau naskah surat keluar">
      <header class="letter-preview__head">
        <img class="letter-preview__logo" src="/logo_11.png" alt="Lambang SMK Negeri 11 Bandung" />
        <div class="letter-preview__school">
          <p>PEMERINTAH DAERAH PROVINSI JAWA BARAT</p>
          <p>DINAS PENDIDIKAN</p>
          <p>CABANG DINAS PENDIDIKAN WILAYAH VII</p>
          <h2>SMK NEGERI 11 BANDUNG</h2>
          <p>Bisnis dan Manajemen - Teknologi Informasi - Seni dan Ekonomi Kreatif</p>
          <p>Jl. Budi Cilember – Cicendo – Sukaraja, Bandung 4017</p>
          <p>smkn11bdg.sch.id · official@smkn11bdg.sch.id · NPSN: 20219175 · NSS: 34.1.02.60.03.00</p>
        </div>
      </header>

      <div class="letter-preview__rule" aria-hidden="true" />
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

      <dl class="letter-preview__meta">
        <div>
          <dt>Nomor</dt>
          <dd>{{ letterNumber || 'Ditetapkan saat penerbitan' }}</dd>
        </div>
        <div>
          <dt>Perihal</dt>
          <dd>{{ subject || 'Perihal surat' }}</dd>
        </div>
        <div>
          <dt>Lampiran</dt>
          <dd>{{ attachmentNote || '-' }}</dd>
        </div>
      </dl>

      <div v-if="introductoryText" class="letter-preview__content">{{ introductoryText }}</div>
      <div class="letter-preview__content">{{ content || 'Isi surat yang ditulis akan tampil di sini.' }}</div>
      <div v-if="closingText" class="letter-preview__content">{{ closingText }}</div>

      <footer class="letter-preview__signature">
        <p class="letter-preview__date">{{ displayDate }}</p>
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
  aspect-ratio: 210 / 297;
  margin: 0 auto;
  padding: 3rem 3.25rem;
  color: #17212b;
  background: #fff;
  box-shadow: 0 0.35rem 1.4rem rgb(15 23 42 / 16%);
  font-family: Arial, Helvetica, sans-serif;
  font-size: 0.875rem;
  line-height: 1.6;
}
.letter-preview__head { display: grid; grid-template-columns: 4.5rem minmax(0, 1fr); align-items: center; gap: 1rem; }
.letter-preview__logo { display: block; width: 4.25rem; height: 4.75rem; object-fit: contain; }
.letter-preview__school { text-align: center; }
.letter-preview__school h2 { margin: 0 0 0.2rem; font-size: 1.15rem; letter-spacing: 0.035em; }
.letter-preview__school p { margin: 0.08rem 0; font-size: 0.67rem; }
.letter-preview__rule { height: 0.3rem; margin: 1rem 0 1.5rem; border-top: 2px solid #17212b; border-bottom: 1px solid #17212b; }
.letter-preview__date { margin: 0 0 1.5rem; text-align: right; color: #4b5563; font-size: 0.78rem; }
.letter-preview__recipient { margin: 0 0 1.2rem; }
.letter-preview__recipient p { margin: 0; }
.letter-preview__recipient.is-right { text-align: right; }
.letter-preview__meta { display: grid; gap: 0.3rem; margin: 0 0 1.8rem; }
.letter-preview__meta > div { display: grid; grid-template-columns: 5rem minmax(0, 1fr); gap: 0.35rem; }
.letter-preview__meta dt, .letter-preview__meta dd { margin: 0; }
.letter-preview__meta dd { overflow-wrap: anywhere; }
.letter-preview__content { min-height: 15rem; white-space: pre-wrap; overflow-wrap: anywhere; }
.letter-preview__signature { width: 48%; min-width: 13rem; margin: 2.5rem 0 0 auto; text-align: center; }
.letter-preview__signature > p { margin: 0; }
.letter-preview__sign-gap { height: 7rem; }
.letter-preview__pending, .letter-preview__signed-at { color: #697586; font-size: 0.72rem; }
.letter-preview__signer { font-weight: 700; text-decoration: underline; }
.letter-preview__qr { display: block; width: 6rem; height: 6rem; object-fit: contain; margin: 0.5rem auto; }
.letter-preview__verify-note { max-width: 15rem; margin: 0.3rem auto 0 !important; color: #697586; font-size: 0.62rem; line-height: 1.35; }
.letter-preview__verify-code { margin-top: 0.2rem !important; font-family: ui-monospace, monospace; font-size: 0.62rem; }
@media (max-width: 640px) {
  .letter-preview { padding: 1.5rem 1.25rem; font-size: 0.8rem; }
  .letter-preview__head { grid-template-columns: 3rem minmax(0, 1fr); gap: 0.5rem; }
  .letter-preview__logo { width: 3rem; height: 3.5rem; }
  .letter-preview__school h2 { font-size: 0.88rem; }
  .letter-preview__school p { font-size: 0.55rem; }
  .letter-preview__signature { min-width: 10rem; }
}
</style>
