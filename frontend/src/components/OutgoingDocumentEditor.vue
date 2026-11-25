<script setup>
import { Extension, Node, mergeAttributes } from '@tiptap/core'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Editor, EditorContent } from '@tiptap/vue-3'
import Color from '@tiptap/extension-color'
import FontFamily from '@tiptap/extension-font-family'
import Highlight from '@tiptap/extension-highlight'
import Image from '@tiptap/extension-image'
import Link from '@tiptap/extension-link'
import Paragraph from '@tiptap/extension-paragraph'
import StarterKit from '@tiptap/starter-kit'
import Subscript from '@tiptap/extension-subscript'
import Superscript from '@tiptap/extension-superscript'
import { Table, TableCell, TableHeader, TableRow } from '@tiptap/extension-table'
import TextAlign from '@tiptap/extension-text-align'
import { TextStyle } from '@tiptap/extension-text-style'
import Underline from '@tiptap/extension-underline'

const props = defineProps({
  modelValue: { type: String, default: '' },
  isSppd: { type: Boolean, default: false },
  readonly: { type: Boolean, default: false },
  masterHeaderHtml: { type: String, default: '' },
  masterPageSetup: { type: Object, default: null },
  showRibbon: { type: Boolean, default: false },
  templates: { type: Array, default: () => [] },
  templateId: { type: [String, Number], default: '' },
  variantId: { type: String, default: '' },
})

const emit = defineEmits(['update:modelValue', 'select-template'])
const editor = ref(null)
const editorRevision = ref(0)
const activeTab = ref('template')
const isToolsCollapsed = ref(false)
const zoom = ref(100)
const insertError = ref('')
const imageInput = ref(null)
const paperSize = ref('template')
const orientation = ref('portrait')
const showRuler = ref(true)
const pageCount = ref(1)
let pageObserver

const FontSize = Extension.create({
  name: 'fontSize',
  addGlobalAttributes() {
    return [{
      types: ['textStyle'],
      attributes: {
        fontSize: {
          default: null,
          parseHTML: (element) => element.style.fontSize || null,
          renderHTML: (attributes) => attributes.fontSize
            ? { style: `font-size: ${attributes.fontSize}` }
            : {},
        },
      },
    }]
  },
})

const DocumentParagraph = Paragraph.extend({
  addAttributes() {
    const spacingAttributes = Object.fromEntries(
      ['marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'lineHeight', 'textIndent']
        .map((attribute) => {
          const cssName = attribute.replace(/[A-Z]/g, (letter) => `-${letter.toLowerCase()}`)
          return [attribute, {
            default: null,
            parseHTML: (element) => element.style.getPropertyValue(cssName) || null,
            renderHTML: (attributes) => attributes[attribute]
              ? { style: `${cssName}: ${attributes[attribute]}` }
              : {},
          }]
        }),
    )

    return { ...this.parent?.(), ...spacingAttributes }
  },
})

const PageBreak = Node.create({
  name: 'pageBreak',
  group: 'block',
  atom: true,
  parseHTML() {
    return [{ tag: 'div[data-page-break]' }]
  },
  renderHTML({ HTMLAttributes }) {
    return ['div', mergeAttributes(HTMLAttributes, {
      'data-page-break': 'true',
      class: 'outgoing-document-page-break',
      style: 'break-before: page; page-break-before: always',
    })]
  },
})

function readTableCellStyle(element) {
  const allowedProperties = [
    'background-color',
    'border',
    'border-bottom',
    'border-color',
    'border-left',
    'border-right',
    'border-style',
    'border-top',
    'border-width',
    'height',
    'min-width',
    'padding',
    'padding-bottom',
    'padding-left',
    'padding-right',
    'padding-top',
    'vertical-align',
    'width',
    'white-space',
  ]

  return allowedProperties
    .map((property) => {
      const value = element.style.getPropertyValue(property)
      return value && !/(?:url|expression|javascript)/i.test(value) ? `${property}: ${value}` : ''
    })
    .filter(Boolean)
    .join('; ')
}

function readTableStyle(element) {
  const allowedProperties = [
    'border',
    'border-collapse',
    'margin',
    'margin-left',
    'margin-right',
    'max-width',
    'min-width',
    'table-layout',
    'width',
  ]

  return allowedProperties
    .map((property) => {
      const value = element.style.getPropertyValue(property)
      return value && !/(?:url|expression|javascript)/i.test(value) ? `${property}: ${value}` : ''
    })
    .filter(Boolean)
    .join('; ')
}

const DocumentTable = Table.extend({
  addAttributes() {
    return {
      ...this.parent?.(),
      documentTableStyle: {
        default: null,
        parseHTML: readTableStyle,
        renderHTML: (attributes) => attributes.documentTableStyle
          ? { style: attributes.documentTableStyle }
          : {},
      },
    }
  },
})

function withTableCellStyle(extension) {
  return extension.extend({
    addAttributes() {
      return {
        ...this.parent?.(),
        documentCellStyle: {
          default: null,
          parseHTML: readTableCellStyle,
          renderHTML: (attributes) => attributes.documentCellStyle
            ? { style: attributes.documentCellStyle }
            : {},
        },
      }
    },
  })
}

const DocumentTableCell = withTableCellStyle(TableCell)
const DocumentTableHeader = withTableCellStyle(TableHeader)
const DocumentImage = Image.extend({
  addAttributes() {
    const readDimension = (element, property) => {
      const value = element.style.getPropertyValue(property) || element.getAttribute(property)
      return value && /^\d{1,4}(?:px|mm|cm|%)?$/.test(value) ? value : null
    }

    return {
      ...this.parent?.(),
      width: {
        default: null,
        parseHTML: (element) => readDimension(element, 'width'),
        renderHTML: ({ width }) => width ? { style: `width: ${width}` } : {},
      },
      height: {
        default: null,
        parseHTML: (element) => readDimension(element, 'height'),
        renderHTML: ({ height }) => height ? { style: `height: ${height}` } : {},
      },
    }
  },
})

const selectedFontFamily = computed(() => {
  editorRevision.value
  return editor.value?.getAttributes('textStyle').fontFamily || 'Bookman Old Style'
})
const selectedFontSize = computed(() => {
  editorRevision.value
  return editor.value?.getAttributes('textStyle').fontSize || '12pt'
})
const selectedColor = computed(() => {
  editorRevision.value
  return editor.value?.getAttributes('textStyle').color || '#17212b'
})
const selectedHighlight = computed(() => {
  editorRevision.value
  return editor.value?.getAttributes('highlight').color || '#fff176'
})
const isInTable = computed(() => {
  editorRevision.value
  return editor.value?.isActive('table') ?? false
})

const paperMetrics = computed(() => {
  const setup = paperSize.value === 'template' ? props.masterPageSetup : null
  const dimensions = setup && Number.isFinite(Number(setup.width_mm)) && Number.isFinite(Number(setup.height_mm))
    ? { width: Number(setup.width_mm), height: Number(setup.height_mm) }
    : paperSize.value === 'a4'
      ? { width: 210, height: 297 }
      : { width: 215, height: 330 }
  const isLandscape = orientation.value === 'landscape'
  const shouldSwap = (dimensions.width > dimensions.height) !== isLandscape
  const width = shouldSwap ? dimensions.height : dimensions.width
  const height = shouldSwap ? dimensions.width : dimensions.height
  const setupMargins = props.masterPageSetup
  const margin = (name, fallback) => {
    const value = Number(setupMargins?.[name])
    return Number.isFinite(value) ? Math.max(0, value) : fallback
  }

  return {
    width,
    height,
    marginTop: margin('margin_top_mm', props.isSppd && isLandscape ? 15 : 30),
    marginRight: margin('margin_right_mm', props.isSppd && isLandscape ? 15 : 20),
    marginBottom: margin('margin_bottom_mm', props.isSppd && isLandscape ? 15 : 30),
    marginLeft: margin('margin_left_mm', props.isSppd && isLandscape ? 15 : 30),
  }
})
const paperLabel = computed(() => {
  if (paperSize.value === 'a4') return 'A4'
  if (paperSize.value === 'folio') return 'Folio/F4'
  if (props.masterPageSetup?.paper_size === 'a4') return 'A4'
  if (props.masterPageSetup?.paper_size === 'folio') return 'Folio/F4'
  return 'ukuran asli template'
})
const pageStyle = computed(() => ({
  width: `min(${paperMetrics.value.width}mm, 100%)`,
  minHeight: `${paperMetrics.value.height}mm`,
  padding: `${paperMetrics.value.marginTop}mm ${paperMetrics.value.marginRight}mm ${paperMetrics.value.marginBottom}mm ${paperMetrics.value.marginLeft}mm`,
  '--master-header-flow-top': `${Number(props.masterPageSetup?.header_top_mm ?? props.masterPageSetup?.header_distance_mm ?? 0) - paperMetrics.value.marginTop}mm`,
  '--master-header-height': `${Number(props.masterPageSetup?.header_height_mm ?? 0)}mm`,
  '--master-header-left-offset': `${Number(props.masterPageSetup?.header_left_mm ?? paperMetrics.value.marginLeft) - paperMetrics.value.marginLeft}mm`,
  fontFamily: props.masterPageSetup?.default_font_family
    ? `"${props.masterPageSetup.default_font_family}", serif`
    : '"Bookman Old Style", Georgia, serif',
  fontSize: `${Number(props.masterPageSetup?.default_font_size_pt) || 12}pt`,
  lineHeight: Number(props.masterPageSetup?.default_line_height) || 1.15,
  zoom: `${zoom.value}%`,
}))
const rulerStyle = computed(() => ({
  width: `min(${paperMetrics.value.width}mm, 100%)`,
  paddingLeft: `${paperMetrics.value.marginLeft}mm`,
  paddingRight: `${paperMetrics.value.marginRight}mm`,
}))
const rulerTicks = computed(() => Array.from(
  { length: Math.floor(paperMetrics.value.width / 10) + 1 },
  (_, index) => index * 10,
))
const wordCount = computed(() => {
  editorRevision.value
  const text = editor.value?.getText().trim() || ''
  return text === '' ? 0 : text.split(/\s+/u).length
})

function isActive(name, attributes) {
  editorRevision.value
  return editor.value?.isActive(name, attributes) ?? false
}

function canRun(command) {
  editorRevision.value
  const chain = editor.value?.can().chain()
  return Boolean(chain && typeof chain[command] === 'function' && chain[command]().run())
}

function chooseTemplate(id, variantId = '') {
  emit('select-template', String(id), variantId)
  activeTab.value = 'template'
}

function toggleTab(id) {
  activeTab.value = id === 'template' && activeTab.value === 'template' ? 'home' : id
}

function editorContent(content) {
  const value = String(content ?? '')
  if (/<\s*(?:p|br|div|table|ol|ul|h[1-6]|img|a|span|hr|blockquote|li|mark)\b/i.test(value)) return value

  return value.split(/\r?\n/).map((line) => {
    const escaped = line.replace(/[&<>"']/g, (character) => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#039;',
    })[character])
    return `<p>${escaped || '<br>'}</p>`
  }).join('')
}

function setContent(content) {
  const normalized = editorContent(content)
  if (!editor.value || editor.value.getHTML() === normalized) return
  editor.value.commands.setContent(normalized || '<p></p>', {
    emitUpdate: false,
    parseOptions: { preserveWhitespace: 'full' },
  })
  editorRevision.value++
}

function setFontSize(value) {
  editor.value?.chain().focus().setMark('textStyle', { fontSize: value }).run()
}

function setIndent(delta) {
  if (!editor.value) return
  const current = Number.parseFloat(editor.value.getAttributes('paragraph').marginLeft) || 0
  const next = Math.max(0, current + delta)
  editor.value.chain().focus().updateAttributes('paragraph', {
    marginLeft: next === 0 ? null : `${next}pt`,
  }).run()
}

function setLineSpacing(value) {
  editor.value?.chain().focus().updateAttributes('paragraph', {
    lineHeight: value === '1.0' ? null : value,
  }).run()
}

function clearFormatting() {
  editor.value?.chain().focus().unsetAllMarks().clearNodes().run()
}

function setNormalStyle() {
  editor.value?.chain().focus().setParagraph().run()
}

function insertLink() {
  const entered = window.prompt('Masukkan alamat tautan (https:// atau mailto:)')
  if (!entered) return

  try {
    const url = new URL(entered)
    if (!['https:', 'http:', 'mailto:'].includes(url.protocol)) {
      throw new Error('Skema tautan tidak diizinkan.')
    }
    editor.value?.chain().focus().extendMarkRange('link').setLink({ href: url.href }).run()
  } catch {
    insertError.value = 'Alamat tautan tidak valid. Gunakan http, https, atau mailto.'
  }
}

function triggerImagePicker() {
  insertError.value = ''
  imageInput.value?.click()
}

function insertImage(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return
  if (!['image/png', 'image/jpeg', 'image/gif', 'image/webp'].includes(file.type) || file.size > 48 * 1024) {
    insertError.value = 'Pilih gambar PNG, JPEG, GIF, atau WebP berukuran maksimal 48 KB.'
    return
  }

  const reader = new FileReader()
  reader.onload = () => {
    if (typeof reader.result !== 'string') {
      insertError.value = 'Gambar tidak dapat dibaca.'
      return
    }
    editor.value?.chain().focus().setImage({ src: reader.result, alt: file.name }).run()
  }
  reader.onerror = () => {
    insertError.value = 'Gambar tidak dapat dibaca.'
  }
  reader.readAsDataURL(file)
}

function insertPageBreak() {
  editor.value?.chain().focus().insertContent({ type: 'pageBreak' }).run()
}

function updatePageCount() {
  const content = editor.value?.view.dom
  if (!content) {
    pageCount.value = 1
    return
  }

  const availableHeight = (paperMetrics.value.height
    - paperMetrics.value.marginTop
    - paperMetrics.value.marginBottom) * 96 / 25.4
  pageCount.value = Math.max(1, Math.ceil(content.scrollHeight / availableHeight))
}

watch([() => props.isSppd, () => props.masterPageSetup], ([isSppd, setup]) => {
  paperSize.value = 'template'
  orientation.value = setup?.orientation || (isSppd ? 'landscape' : 'portrait')
}, { immediate: true, deep: true })

watch([paperMetrics, editorRevision], updatePageCount)

onMounted(() => {
  editor.value = new Editor({
    content: '',
    editable: !props.readonly,
    extensions: [
      StarterKit.configure({ paragraph: false }),
      DocumentParagraph,
      TextStyle,
      FontFamily,
      FontSize,
      Color,
      Highlight.configure({ multicolor: true }),
      Underline,
      Subscript,
      Superscript,
      Link.configure({
        openOnClick: false,
        autolink: true,
        linkOnPaste: true,
        HTMLAttributes: { rel: 'noopener noreferrer' },
      }),
      DocumentImage.configure({ allowBase64: true }),
      TextAlign.configure({ types: ['heading', 'paragraph', 'tableCell', 'tableHeader'] }),
      DocumentTable.configure({ resizable: true }),
      TableRow,
      DocumentTableHeader,
      DocumentTableCell,
      PageBreak,
    ],
    editorProps: {
      attributes: {
        class: 'outgoing-document-editor__content',
        'aria-label': 'Kanvas dokumen surat keluar',
        spellcheck: 'true',
      },
    },
    onUpdate: ({ editor: currentEditor }) => emit('update:modelValue', currentEditor.getHTML()),
    onSelectionUpdate: () => { editorRevision.value++ },
    onTransaction: () => { editorRevision.value++ },
  })
  setContent(props.modelValue)
  if (typeof ResizeObserver !== 'undefined') {
    pageObserver = new ResizeObserver(updatePageCount)
    pageObserver.observe(editor.value.view.dom)
  }
  updatePageCount()
})

watch(() => props.modelValue, setContent)
watch(() => props.readonly, (readonly) => editor.value?.setEditable(!readonly))
watch(() => props.templateId, (id) => {
  if (id) activeTab.value = 'template'
}, { immediate: true })

onBeforeUnmount(() => {
  pageObserver?.disconnect()
  editor.value?.destroy()
})
</script>

<template>
  <section
    class="outgoing-document-editor"
    :class="{
      'is-sppd': isSppd,
      'is-readonly': readonly,
      'has-tools': showRibbon,
      'is-tools-collapsed': isToolsCollapsed,
    }"
  >
    <aside v-if="showRibbon" class="outgoing-document-editor__tools-panel">
      <header class="outgoing-document-editor__tools-heading">
        <h2 v-if="!isToolsCollapsed">Surat Keluar</h2>
        <button
          type="button"
          class="outgoing-document-editor__collapse"
          :aria-label="isToolsCollapsed ? 'Buka panel pengaturan' : 'Sembunyikan panel pengaturan'"
          :title="isToolsCollapsed ? 'Buka panel pengaturan' : 'Sembunyikan panel pengaturan'"
          @click="isToolsCollapsed = !isToolsCollapsed"
        >
          <span aria-hidden="true">{{ isToolsCollapsed ? '»' : '«' }}</span>
        </button>
      </header>

      <template v-if="!isToolsCollapsed">
        <nav class="outgoing-document-editor__tools-tabs" role="tablist" aria-label="Panel pengaturan dokumen">
          <button
            v-for="tab in [
              { id: 'template', label: 'Template' },
              { id: 'home', label: 'Home' },
              { id: 'insert', label: 'Insert' },
              { id: 'layout', label: 'Layout' },
              { id: 'view', label: 'View' },
            ]"
            :key="tab.id"
            type="button"
            role="tab"
            :aria-selected="activeTab === tab.id"
            :class="{ 'is-active': activeTab === tab.id }"
            @click="toggleTab(tab.id)"
          >
            {{ tab.label }}
          </button>
        </nav>

        <div
          id="outgoing-tools-panel"
          class="outgoing-document-editor__ribbon"
          role="tabpanel"
          :aria-label="`Pengaturan ${activeTab}`"
        >
        <div
          v-if="activeTab === 'template'"
          class="outgoing-document-editor__template-panel"
        >
          <div class="outgoing-document-editor__template-heading">
            <h2>Pilih Template Surat</h2>
            <p>Pilih salah satu dari sembilan format surat. Isinya akan dimuat ke lembar dokumen.</p>
          </div>
          <div class="outgoing-document-editor__template-list" role="group" aria-label="Pilih format surat">
            <div v-for="template in templates" :key="template.value" class="outgoing-document-editor__template-option">
              <button
                type="button"
                class="outgoing-document-editor__template-card"
                :class="{ 'is-selected': String(templateId) === String(template.value) && (!template.variants?.length || variantId === template.variants[0].id) }"
                :aria-pressed="String(templateId) === String(template.value) && (!template.variants?.length || variantId === template.variants[0].id)"
                @click="chooseTemplate(template.value)"
              >
                <span class="outgoing-document-editor__template-icon" aria-hidden="true">▤</span>
                <span>{{ template.label }}</span>
              </button>
              <div v-if="template.variants?.length" class="outgoing-document-editor__template-variants" role="group" :aria-label="`Variasi ${template.label}`">
                <button
                  v-for="variant in template.variants"
                  :key="variant.id"
                  type="button"
                  :class="{ 'is-selected': String(templateId) === String(template.value) && variantId === variant.id }"
                  :aria-pressed="String(templateId) === String(template.value) && variantId === variant.id"
                  @click.stop="chooseTemplate(template.value, variant.id)"
                >
                  {{ variant.label }}
                </button>
              </div>
            </div>
          </div>
          <div class="outgoing-document-editor__template-controls">
            <slot name="template-panel" />
          </div>
        </div>

        <div v-else-if="activeTab === 'home'" class="outgoing-document-editor__toolbar" :class="{ 'is-disabled': readonly }" role="toolbar" aria-label="Pemformatan dokumen">
        <div v-if="canRun('undo') || canRun('redo')" class="outgoing-document-editor__group" aria-label="Riwayat">
          <button v-if="canRun('undo')" type="button" aria-label="Urungkan" title="Urungkan" @click="editor?.chain().focus().undo().run()">↶</button>
          <button v-if="canRun('redo')" type="button" aria-label="Ulangi" title="Ulangi" @click="editor?.chain().focus().redo().run()">↷</button>
          <span class="outgoing-document-editor__group-label">Riwayat</span>
        </div>
        <div class="outgoing-document-editor__group" aria-label="Font">
          <label>
            <span>Huruf</span>
            <select aria-label="Jenis huruf" :value="selectedFontFamily" @change="editor?.chain().focus().setFontFamily($event.target.value).run()">
              <option>Bookman Old Style</option><option>Times New Roman</option><option>Arial</option><option>Tahoma</option><option>Calibri</option>
            </select>
          </label>
          <label>
            <span>Ukuran</span>
            <select aria-label="Ukuran huruf" :value="selectedFontSize" @change="setFontSize($event.target.value)">
              <option v-for="size in ['8pt', '9pt', '10pt', '11pt', '12pt', '14pt', '16pt', '18pt', '24pt', '36pt']" :key="size">{{ size }}</option>
            </select>
          </label>
          <button type="button" aria-label="Tebal" title="Tebal" :class="{ 'is-active': isActive('bold') }" @click="editor?.chain().focus().toggleBold().run()"><strong>B</strong></button>
          <button type="button" aria-label="Miring" title="Miring" :class="{ 'is-active': isActive('italic') }" @click="editor?.chain().focus().toggleItalic().run()"><em>I</em></button>
          <button type="button" aria-label="Garis bawah" title="Garis bawah" :class="{ 'is-active': isActive('underline') }" @click="editor?.chain().focus().toggleUnderline().run()"><u>U</u></button>
          <button type="button" aria-label="Coret" title="Coret" :class="{ 'is-active': isActive('strike') }" @click="editor?.chain().focus().toggleStrike().run()"><s>S</s></button>
          <button type="button" aria-label="Subskrip" title="Subskrip" :class="{ 'is-active': isActive('subscript') }" @click="editor?.chain().focus().toggleSubscript().run()">x₂</button>
          <button type="button" aria-label="Superskrip" title="Superskrip" :class="{ 'is-active': isActive('superscript') }" @click="editor?.chain().focus().toggleSuperscript().run()">x²</button>
          <label class="outgoing-document-editor__color" title="Warna teks">
            <span>A</span>
            <input aria-label="Warna teks" type="color" :value="selectedColor" @input="editor?.chain().focus().setColor($event.target.value).run()" />
          </label>
          <label class="outgoing-document-editor__color" title="Sorotan">
            <span>▰</span>
            <input aria-label="Warna sorotan" type="color" :value="selectedHighlight" @input="editor?.chain().focus().toggleHighlight({ color: $event.target.value }).run()" />
          </label>
          <button type="button" title="Hapus format" @click="clearFormatting">Hapus format</button>
          <span class="outgoing-document-editor__group-label">Huruf</span>
        </div>
        <div class="outgoing-document-editor__group" aria-label="Paragraf">
          <button type="button" aria-label="Rata kiri" title="Rata kiri" :class="{ 'is-active': isActive('paragraph', { textAlign: 'left' }) }" @click="editor?.chain().focus().setTextAlign('left').run()">Kiri</button>
          <button type="button" aria-label="Rata tengah" title="Rata tengah" :class="{ 'is-active': isActive('paragraph', { textAlign: 'center' }) }" @click="editor?.chain().focus().setTextAlign('center').run()">Tengah</button>
          <button type="button" aria-label="Rata kanan" title="Rata kanan" :class="{ 'is-active': isActive('paragraph', { textAlign: 'right' }) }" @click="editor?.chain().focus().setTextAlign('right').run()">Kanan</button>
          <button type="button" aria-label="Rata kiri-kanan" title="Rata kiri-kanan" :class="{ 'is-active': isActive('paragraph', { textAlign: 'justify' }) }" @click="editor?.chain().focus().setTextAlign('justify').run()">Kiri-kanan</button>
          <button type="button" aria-label="Daftar berpoin" title="Daftar berpoin" :class="{ 'is-active': isActive('bulletList') }" @click="editor?.chain().focus().toggleBulletList().run()">• Daftar</button>
          <button type="button" aria-label="Daftar bernomor" title="Daftar bernomor" :class="{ 'is-active': isActive('orderedList') }" @click="editor?.chain().focus().toggleOrderedList().run()">1. Daftar</button>
          <button type="button" aria-label="Tambah inden" title="Tambah inden" @click="setIndent(18)">Inden +</button>
          <button type="button" aria-label="Kurangi inden" title="Kurangi inden" @click="setIndent(-18)">Inden −</button>
          <label>
            <span>Spasi</span>
            <select aria-label="Spasi baris" @change="setLineSpacing($event.target.value)">
              <option value="1.0">1,0</option><option value="1.15">1,15</option><option value="1.5">1,5</option><option value="2">2,0</option>
            </select>
          </label>
          <span class="outgoing-document-editor__group-label">Paragraf</span>
        </div>
        <div class="outgoing-document-editor__group" aria-label="Gaya teks">
          <button type="button" @click="setNormalStyle">Normal</button>
          <button type="button" :class="{ 'is-active': isActive('heading', { level: 1 }) }" @click="editor?.chain().focus().toggleHeading({ level: 1 }).run()">Judul 1</button>
          <button type="button" :class="{ 'is-active': isActive('heading', { level: 2 }) }" @click="editor?.chain().focus().toggleHeading({ level: 2 }).run()">Judul 2</button>
          <span class="outgoing-document-editor__group-label">Gaya teks</span>
        </div>
      </div>

        <div v-else-if="activeTab === 'insert'" class="outgoing-document-editor__toolbar" :class="{ 'is-disabled': readonly }" role="toolbar" aria-label="Sisipkan elemen">
        <div class="outgoing-document-editor__group" aria-label="Tabel">
          <button type="button" @click="editor?.chain().focus().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run()">▦ Tabel</button>
          <button type="button" :disabled="!canRun('addRowBefore')" @click="editor?.chain().focus().addRowBefore().run()">Baris ↑</button>
          <button type="button" :disabled="!canRun('addRowAfter')" @click="editor?.chain().focus().addRowAfter().run()">Baris ↓</button>
          <button type="button" :disabled="!canRun('deleteRow')" @click="editor?.chain().focus().deleteRow().run()">Hapus baris</button>
          <button type="button" :disabled="!canRun('addColumnBefore')" @click="editor?.chain().focus().addColumnBefore().run()">Kolom ←</button>
          <button type="button" :disabled="!canRun('addColumnAfter')" @click="editor?.chain().focus().addColumnAfter().run()">Kolom →</button>
          <button type="button" :disabled="!canRun('deleteColumn')" @click="editor?.chain().focus().deleteColumn().run()">Hapus kolom</button>
          <button type="button" :disabled="!canRun('mergeCells')" @click="editor?.chain().focus().mergeCells().run()">Gabung sel</button>
          <button type="button" :disabled="!canRun('splitCell')" @click="editor?.chain().focus().splitCell().run()">Pisah sel</button>
          <button type="button" :disabled="!isInTable" @click="editor?.chain().focus().deleteTable().run()">Hapus tabel</button>
          <span class="outgoing-document-editor__group-label">Tabel</span>
        </div>
        <div class="outgoing-document-editor__group" aria-label="Media dan tautan">
          <button type="button" @click="triggerImagePicker">▧ Gambar</button>
          <button type="button" @click="insertLink">↗ Tautan</button>
          <button type="button" @click="editor?.chain().focus().setHorizontalRule().run()">Garis horizontal</button>
          <button type="button" @click="insertPageBreak">↵ Pemisah halaman</button>
          <input ref="imageInput" class="outgoing-document-editor__file" type="file" accept="image/png,image/jpeg,image/gif,image/webp" @change="insertImage" />
          <span class="outgoing-document-editor__group-label">Media</span>
        </div>
        <p v-if="insertError" class="outgoing-document-editor__insert-error" role="alert">{{ insertError }}</p>
      </div>

        <div v-else-if="activeTab === 'layout'" class="outgoing-document-editor__toolbar" role="toolbar" aria-label="Tata letak halaman">
        <div class="outgoing-document-editor__group" aria-label="Halaman">
          <label>
            <span>Ukuran kertas</span>
            <select v-model="paperSize" aria-label="Ukuran kertas">
              <option value="template">Asli template ({{ paperLabel }})</option>
              <option value="folio">Folio / F4</option>
              <option value="a4">A4</option>
            </select>
          </label>
          <label>
            <span>Orientasi</span>
            <select v-model="orientation" aria-label="Orientasi halaman">
              <option value="portrait">Potret</option>
              <option value="landscape">Lanskap</option>
            </select>
          </label>
        </div>
      </div>

        <div v-else-if="activeTab === 'view'" class="outgoing-document-editor__toolbar" role="toolbar" aria-label="Tampilan dokumen">
        <div class="outgoing-document-editor__group" aria-label="Tampilan">
          <label class="outgoing-document-editor__toggle">
            <input v-model="showRuler" type="checkbox" />
            Penggaris
          </label>
          <button type="button" @click="zoom = 100">Ukuran asli</button>
          <span class="outgoing-document-editor__group-label">Tampilan</span>
        </div>
      </div>
      </div>
      </template>
    </aside>

    <div class="outgoing-document-editor__document-column">
      <div
        v-if="showRuler"
        class="outgoing-document-editor__ruler"
        :style="rulerStyle"
        aria-label="Penggaris horizontal dalam sentimeter"
      >
        <span
          v-for="tick in rulerTicks"
          :key="tick"
          :class="{ 'is-major': tick % 50 === 0 }"
          :style="{ left: `${tick / paperMetrics.width * 100}%` }"
        >{{ tick % 50 === 0 ? tick / 10 : '' }}</span>
      </div>

      <div class="outgoing-document-editor__viewport">
        <article
          class="outgoing-document-editor__page"
          :aria-label="`Kertas ${paperLabel} ${orientation === 'landscape' ? 'lanskap' : 'potret'}`"
          :style="pageStyle"
        >
          <header
            v-if="masterHeaderHtml"
            class="outgoing-document-editor__master-header"
            contenteditable="false"
            v-html="masterHeaderHtml"
          />
          <EditorContent v-if="editor" :editor="editor" />
        </article>
      </div>
      <footer class="outgoing-document-editor__status">
        <span>Halaman 1 dari {{ pageCount }}</span>
        <span>Jumlah kata: {{ wordCount }}</span>
        <label>
          <span>Perbesaran {{ zoom }}%</span>
          <input v-model.number="zoom" aria-label="Perbesaran dokumen" type="range" min="50" max="150" step="10" />
        </label>
      </footer>
    </div>
  </section>
</template>

<style>
.outgoing-document-editor {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-items: start;
  gap: 1rem;
  color: #17212b;
  font-family: "Bookman Old Style", Georgia, serif;
  height: auto;
  max-height: none;
  overflow: visible;
}
.outgoing-document-editor.has-tools {
  grid-template-columns: minmax(18.75rem, 21.25rem) minmax(0, 1fr);
}
.outgoing-document-editor.has-tools.is-tools-collapsed {
  grid-template-columns: 2.75rem minmax(0, 1fr);
}
.outgoing-document-editor__tools-panel {
  position: sticky;
  top: var(--topbar-height, 4rem);
  display: flex;
  flex-direction: column;
  align-self: start;
  min-width: 0;
  max-height: calc(100vh - var(--topbar-height, 4rem) - 1rem);
  overflow: hidden;
  border: 1px solid #c9d1dc;
  background: #f8fafc;
  box-shadow: 0 0.25rem 0.75rem rgb(15 23 42 / 10%);
}
.outgoing-document-editor__tools-heading {
  display: flex;
  min-height: 2.75rem;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.35rem 0.5rem;
  border-bottom: 1px solid #c9d1dc;
  font-family: var(--font-sans, Arial, sans-serif);
}
.outgoing-document-editor__tools-heading h2 {
  margin: 0;
  color: #1b2b3d;
  font: 600 0.9rem/1.2 var(--font-sans, Arial, sans-serif);
}
.outgoing-document-editor__collapse {
  display: grid;
  flex: 0 0 1.9rem;
  width: 1.9rem;
  height: 1.9rem;
  place-items: center;
  border: 1px solid #c9d1dc;
  border-radius: 0.3rem;
  background: #fff;
  color: #27364a;
  font: 1.1rem/1 var(--font-sans, Arial, sans-serif);
  cursor: pointer;
}
.outgoing-document-editor__tools-tabs {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 0.1rem;
  padding: 0.3rem;
  border-bottom: 1px solid #c9d1dc;
}
.outgoing-document-editor__tools-tabs button,
.outgoing-document-editor__toolbar button {
  min-height: 1.75rem;
  padding: 0.2rem 0.4rem;
  border: 1px solid transparent;
  border-radius: 0.3rem;
  background: transparent;
  color: #27364a;
  font-family: inherit;
  font-size: 0.75rem;
  line-height: 1.2;
  cursor: pointer;
}
.outgoing-document-editor__tools-tabs button {
  width: 100%;
  padding-inline: 0.1rem;
  text-align: center;
  white-space: nowrap;
  font-size: 0.68rem;
}
.outgoing-document-editor__tools-tabs button.is-active,
.outgoing-document-editor__toolbar button:hover,
.outgoing-document-editor__toolbar button.is-active {
  border-color: #b6c3d2;
  background: #e8eef5;
}
.outgoing-document-editor__tools-tabs button.is-active {
  border-color: #173c62;
  background: #173c62;
  color: #fff;
}
.outgoing-document-editor__ribbon {
  min-width: 0;
  min-height: 0;
  overflow-y: auto;
  font-family: var(--font-sans, Arial, sans-serif);
}
.outgoing-document-editor__template-panel {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  padding: 0.55rem;
}
.outgoing-document-editor__template-heading {
  display: block;
}
.outgoing-document-editor__template-heading h2 {
  margin: 0;
  color: #1b2b3d;
  font: 600 0.85rem/1.3 var(--font-sans, Arial, sans-serif);
}
.outgoing-document-editor__template-heading p {
  margin: 0.15rem 0 0;
  color: #657487;
  font: 0.7rem/1.3 var(--font-sans, Arial, sans-serif);
}
.outgoing-document-editor__template-list {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.25rem;
}
.outgoing-document-editor__template-option {
  display: grid;
  gap: 0.15rem;
  min-width: 0;
}
.outgoing-document-editor__template-card {
  display: flex;
  align-items: center;
  gap: 0.3rem;
  min-height: 2rem;
  min-width: 0;
  padding: 0.25rem;
  border: 1px solid #d5dce5;
  border-radius: 0.35rem;
  background: #fff;
  color: #27364a;
  font: 0.7rem/1.15 var(--font-sans, Arial, sans-serif);
  text-align: left;
  cursor: pointer;
}
.outgoing-document-editor__template-card > span:last-child {
  min-width: 0;
  overflow-wrap: anywhere;
}
.outgoing-document-editor__template-card:hover,
.outgoing-document-editor__template-card.is-selected {
  border-color: #315d85;
  background: #edf4fa;
}
.outgoing-document-editor__template-card.is-selected { box-shadow: inset 3px 0 #315d85; }
.outgoing-document-editor__template-variants {
  display: grid;
  gap: 0.15rem;
  margin-left: 1.5rem;
  padding-left: 0.4rem;
  border-left: 1px solid #c9d1dc;
}
.outgoing-document-editor__template-variants button {
  min-height: 1.65rem;
  padding: 0.2rem 0.4rem;
  border: 1px solid transparent;
  border-radius: 0.25rem;
  background: transparent;
  color: #526174;
  font: 0.68rem/1.2 var(--font-sans, Arial, sans-serif);
  text-align: left;
  cursor: pointer;
}
.outgoing-document-editor__template-variants button:hover,
.outgoing-document-editor__template-variants button.is-selected {
  border-color: #b8cadb;
  background: #edf4fa;
  color: #1b4266;
}
.outgoing-document-editor__template-icon {
  display: grid;
  flex: 0 0 1.2rem;
  height: 1.35rem;
  place-items: center;
  border: 1px solid #c9d1dc;
  border-radius: 0.2rem;
  background: #f8fafc;
  color: #315d85;
  font-size: 1rem;
}
.outgoing-document-editor__template-controls {
  padding-top: 0.5rem;
  border-top: 1px solid #d8dfe8;
}
.outgoing-document-editor__document-column {
  display: flex;
  min-width: 0;
  flex-direction: column;
}
.outgoing-document-editor__toolbar {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 0;
  padding: 0.35rem 0.5rem 0.25rem;
}
.outgoing-document-editor__group {
  display: flex;
  flex: 0 1 auto;
  min-width: 0;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.2rem;
  padding: 0.4rem 0;
  border-right: 0;
  border-bottom: 1px solid #d5dce5;
}
.outgoing-document-editor__group:last-child { border-bottom: 0; }
.outgoing-document-editor__group-label {
  flex: 1 0 100%;
  order: 1;
  color: #657487;
  font: 0.62rem/1.2 var(--font-sans, Arial, sans-serif);
  text-align: left;
}
.outgoing-document-editor__group[aria-label="Halaman"] {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  justify-items: stretch;
}
.outgoing-document-editor__group[aria-label="Halaman"] label:not(.outgoing-document-editor__color) {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 0.3rem;
}
.outgoing-document-editor__group[aria-label="Halaman"] select {
  width: 100%;
  max-width: none;
}
.outgoing-document-editor__group[aria-label="Halaman"] .outgoing-document-editor__group-label {
  grid-column: 1;
}
.outgoing-document-editor__toolbar.is-disabled {
  opacity: 0.5;
  pointer-events: none;
}
.outgoing-document-editor__group label:not(.outgoing-document-editor__color) {
  display: inline-flex;
  flex-direction: row;
  align-items: center;
  gap: 0.2rem;
  color: #526174;
  font-size: 0.7rem;
}
.outgoing-document-editor__group select {
  min-height: 1.75rem;
  max-width: 9rem;
  padding: 0.15rem 0.3rem;
  border: 1px solid #c9d1dc;
  border-radius: 0.3rem;
  background: #fff;
  color: #27364a;
  font: inherit;
}
.outgoing-document-editor__toolbar button:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.outgoing-document-editor__toolbar button { max-width: 100%; white-space: normal; }
.outgoing-document-editor__toolbar button:focus-visible,
.outgoing-document-editor__tools-tabs button:focus-visible,
.outgoing-document-editor__collapse:focus-visible,
.outgoing-document-editor__toolbar select:focus-visible {
  outline: 2px solid #2563eb;
  outline-offset: 1px;
}
.outgoing-document-editor__color {
  display: inline-flex;
  align-items: center;
  gap: 0.2rem;
  font-weight: 700;
  cursor: pointer;
}
.outgoing-document-editor__color input { width: 1.5rem; height: 1.5rem; padding: 0; border: 0; }
.outgoing-document-editor__toggle {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  color: #27364a;
  font-size: 0.8rem;
}
.outgoing-document-editor__file { display: none; }
.outgoing-document-editor__insert-error {
  flex: 1 1 100%;
  margin: 0;
  color: #a11b1b;
  font-size: 0.8rem;
}
.outgoing-document-editor__viewport {
  flex: 1 1 auto;
  height: auto;
  max-height: none;
  overflow: visible !important;
  padding: clamp(0.75rem, 2vw, 1.5rem);
  padding-bottom: clamp(1.5rem, 4vw, 3rem);
  border: 1px solid #c9d1dc;
  background: #dfe4ea;
}
.outgoing-document-editor__ruler {
  box-sizing: border-box;
  position: relative;
  width: min(215mm, 100%);
  height: 1.35rem;
  margin: 0 auto;
  padding: 0 30mm;
  border-bottom: 1px solid #9aa8b8;
  background: repeating-linear-gradient(90deg, transparent 0, transparent calc(10mm - 1px), #9aa8b8 10mm);
  color: #526174;
  font: 0.625rem/1.2 var(--font-sans, Arial, sans-serif);
}
.outgoing-document-editor__ruler span {
  position: absolute;
  bottom: 0;
  transform: translateX(-50%);
}
.outgoing-document-editor__ruler span.is-major { height: 0.55rem; border-left: 1px solid #79889a; }
.outgoing-document-editor__ruler.is-landscape {
  width: min(330mm, 100%);
  padding-inline: 15mm;
}
.outgoing-document-editor__page {
  display: flow-root;
  position: relative;
  box-sizing: border-box;
  width: min(215mm, 100%);
  min-height: 330mm;
  margin: 0 auto;
  height: auto;
  max-height: none;
  overflow: visible !important;
  padding: 30mm 20mm 30mm 30mm;
  background: #fff;
  box-shadow: 0 0.35rem 1.4rem rgb(15 23 42 / 16%);
  font-family: "Bookman Old Style", Georgia, serif;
  font-size: 12pt;
  line-height: 1.5;
}
.outgoing-document-editor.is-sppd .outgoing-document-editor__page {
  width: min(330mm, 100%);
  min-height: 215mm;
  padding: 15mm;
}
.outgoing-document-editor__content {
  min-height: 0;
  outline: 0;
  white-space: pre-wrap;
  tab-size: 12.7mm;
  overflow-wrap: anywhere;
  height: auto;
  max-height: none;
  overflow: visible !important;
  font-family: inherit;
  font-size: inherit;
  line-height: inherit;
}
.outgoing-document-editor__content > *:first-child { margin-top: 0; }
.outgoing-document-editor__master-header {
  position: relative;
  clear: both;
  width: 100%;
  min-height: var(--master-header-height, 0);
  margin: var(--master-header-flow-top, 0) 0 0;
  left: var(--master-header-left-offset, 0);
  white-space: pre-wrap;
}
.outgoing-document-editor__master-header img { max-width: 100%; height: auto; }
.outgoing-document-editor__content p { margin: 0; white-space: pre-wrap; }
.outgoing-document-editor__content table {
  width: 100%;
  border-collapse: collapse;
  table-layout: auto;
}
.outgoing-document-editor__content td,
.outgoing-document-editor__content th {
  min-width: 1em;
  padding: 0.25rem 0.4rem;
  border: 1px solid #333;
  vertical-align: middle;
}
.outgoing-document-editor__content th { font-weight: 700; }
.outgoing-document-editor__content img { max-width: 100%; height: auto; }
.outgoing-document-editor__content hr {
  height: 0;
  border: 0;
  border-top: 4px double #000;
  margin: 0.25em 0 0.5em;
}
.outgoing-document-page-break {
  display: block;
  min-height: 1px;
  margin: 1rem 0;
  border-top: 1px dashed #9aa8b8;
}
.outgoing-document-editor__status {
  position: static;
  flex: 0 0 auto;
  display: flex;
  margin-top: 0.75rem;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 0.4rem 0.75rem;
  border: 1px solid #c9d1dc;
  border-top: 0;
  background: #f8fafc;
  box-shadow: 0 0.15rem 0.5rem rgb(15 23 42 / 8%);
  color: #526174;
  font: 0.75rem/1.3 sans-serif;
}
.outgoing-document-editor__status label {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
}
.outgoing-document-editor__status input { width: 8rem; }
@media (max-width: 700px) {
  .outgoing-document-editor__viewport { padding: 0.5rem; }
  .outgoing-document-editor__page { padding: 1.5rem !important; }
  .outgoing-document-editor__status { flex-wrap: wrap; }
}
@media (max-width: 900px) {
  .outgoing-document-editor.has-tools,
  .outgoing-document-editor.has-tools.is-tools-collapsed {
    grid-template-columns: minmax(0, 1fr);
  }
  .outgoing-document-editor__tools-panel {
    position: static;
    max-height: none;
  }
  .outgoing-document-editor__ribbon { overflow: visible; }
  .outgoing-document-editor__tools-tabs button { text-align: center; }
  .outgoing-document-editor.is-tools-collapsed .outgoing-document-editor__tools-heading {
    justify-content: flex-end;
  }
}
@media (max-width: 420px) {
  .outgoing-document-editor__template-list { grid-template-columns: 1fr; }
}
@media print {
  body * { visibility: hidden !important; }
  .outgoing-document-editor,
  .outgoing-document-editor * { visibility: visible !important; }
  .outgoing-document-editor { display: block; }
  .outgoing-document-editor__tools-panel,
  .outgoing-document-editor__ruler,
  .outgoing-document-editor__status { display: none !important; }
  .outgoing-document-editor__viewport {
    position: absolute;
    inset: 0 auto auto 0;
    width: 100%;
    padding: 0 !important;
    border: 0;
    background: #fff;
  }
  .outgoing-document-editor__page { margin: 0 auto; box-shadow: none; }
}
</style>
