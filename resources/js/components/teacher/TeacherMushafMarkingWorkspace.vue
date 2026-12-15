<template>
  <div class="teacher-mushaf-marking" :data-interaction-mode="interactionMode">
    <p v-if="loading" class="teacher-playback__hint" role="status">{{ t('teacher.loading_quran_text') }}</p>
    <template v-else-if="leaves.length">
      <MadaniSpread
        v-for="leaf in leaves"
        :key="leaf.pageNumber"
        class="teacher-mushaf-marking__spread"
        :page="leaf.page"
        :font-family="leaf.fontFamily"
        :font-url="leaf.fontUrl"
        hide-dev-nav
        reader-mode
        page-layout="one"
        :session-header-page-number="headerPageNumber"
        :session-start-ayah="sessionStart"
        :session-end-ayah="sessionEnd"
        :active-ayah="activeAyahKey"
        :annotation-overlays="annotationOverlays"
        :mushaf-interaction-mode="interactionMode"
        :max-word-size="maxWordSize"
        @select="onWordSelect"
      />
    </template>
    <p v-else class="teacher-playback__hint">{{ t('teacher.madani_text_unavailable') }}</p>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import MadaniSpread from '../madani/MadaniSpread.vue'
import { loadMushafVersePageIndex } from '../../scripts/mushaf/qpcMadaniVersePage.js'
import { loadMadaniPageLeaf } from '../../scripts/mushaf/qpcMadaniPageData.js'
import { parseMushafWordLocation } from '../../scripts/teacher/mushafAnnotationOverlays.js'
import { MUSHAF_LAYOUT_MADANI_V2 } from '../../scripts/mushaf/mushafLayouts.js'
export default {
  name: 'TeacherMushafMarkingWorkspace',
  components: { MadaniSpread },
  mixins: [i18nMixin],
  props: {
    surah: { type: Number, required: true },
    ayahFrom: { type: Number, required: true },
    ayahTo: { type: Number, required: true },
    interactionMode: { type: String, default: 'reading' },
    annotationOverlays: { type: Object, default: () => ({}) },
    maxWordSize: { type: Number, default: 0 },
    activeAyah: { type: Number, default: null },
    activeWordIndex: { type: Number, default: null },
    pageLayoutMode: { type: String, default: '' },
  },
  emits: ['update:interactionMode', 'select-word'],
  data() {
    return {
      loading: false,
      leaves: [],
      loadToken: 0,
    }
  },
  computed: {
    activeAyahKey() {
      if (!this.activeAyah) return ''
      return `${this.surah}:${this.activeAyah}`
    },
    headerPageNumber() {
      return this.leaves[0]?.pageNumber || null
    },
    sessionStart() {
      const surah = Number(this.surah)
      const from = Number(this.ayahFrom)
      if (!Number.isInteger(surah) || surah < 1 || !Number.isInteger(from) || from < 1) return ''
      return `${surah}:${from}`
    },
    sessionEnd() {
      if (!this.sessionStart) return ''
      const from = Number(this.ayahFrom)
      const to = Math.max(from, Number(this.ayahTo || from))
      return `${Number(this.surah)}:${to}`
    },
  },
  watch: {
    surah: { immediate: true, handler() { this.loadLeaves() } },
    ayahFrom() { this.loadLeaves() },
    ayahTo() { this.loadLeaves() },
  },
  methods: {
    pageNumberFor(index, verseKey) {
      return Number(index?.[verseKey] || index?.get?.(verseKey) || 0)
    },
    async loadLeaves() {
      const surah = Number(this.surah)
      const from = Number(this.ayahFrom)
      const to = Math.max(from, Number(this.ayahTo || from))
      if (!Number.isInteger(surah) || surah < 1 || !Number.isInteger(from) || from < 1) {
        this.leaves = []
        return
      }
      const token = ++this.loadToken
      this.loading = true
      try {
        const index = await loadMushafVersePageIndex(MUSHAF_LAYOUT_MADANI_V2)
        const pageNumbers = []
        const seen = new Set()
        for (let ayah = from; ayah <= to; ayah += 1) {
          const pageNumber = this.pageNumberFor(index, `${surah}:${ayah}`)
          if (!pageNumber || seen.has(pageNumber)) continue
          seen.add(pageNumber)
          pageNumbers.push(pageNumber)
        }
        const loaded = []
        for (const pageNumber of pageNumbers) {
          const leaf = await loadMadaniPageLeaf(pageNumber, MUSHAF_LAYOUT_MADANI_V2)
          if (token !== this.loadToken) return
          if (leaf?.page) {
            loaded.push({
              pageNumber,
              page: leaf.page,
              fontFamily: leaf.fontFamily,
              fontUrl: leaf.fontUrl,
            })
          }
        }
        if (token !== this.loadToken) return
        this.leaves = loaded
      } catch {
        if (token === this.loadToken) this.leaves = []
      } finally {
        if (token === this.loadToken) this.loading = false
      }
    },
    onWordSelect(location) {
      const parsed = parseMushafWordLocation(location)
      if (!parsed) return
      if (parsed.surah !== Number(this.surah)) return
      const from = Number(this.ayahFrom)
      const to = Math.max(from, Number(this.ayahTo || from))
      if (parsed.ayah < from || parsed.ayah > to) return
      this.$emit('select-word', {
        surah: parsed.surah,
        ayah: parsed.ayah,
        word_index: parsed.word_index,
        location,
      })
    },
  },
}
</script>