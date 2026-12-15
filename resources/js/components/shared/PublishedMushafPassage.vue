<template>
  <section v-if="shown" class="teacher-homework-detail__instructions published-mushaf-passage" :class="`is-${part}`">
    <template v-if="part !== 'notes'">
      <h3 v-if="part === 'all'">{{ title }}</h3>
      <div v-if="explainColours" class="published-mushaf-colour-guide">
        <p class="published-mushaf-colour-guide__help">{{ t('parent.ayah_colour_help') }}</p>
        <ul class="published-mushaf-colour-codes" :aria-label="t('parent.ayah_colour_help')">
          <li
            v-for="code in wordColourGuide"
            :key="code.key"
            class="published-mushaf-colour-codes__item"
            :class="`is-${code.key}`"
          >
            <span class="published-mushaf-colour-codes__swatch" aria-hidden="true"></span>
            <span>{{ code.label }}</span>
          </li>
        </ul>
      </div>
      <TeacherMushafMarkingWorkspace
        v-if="hasRange"
        class="published-mushaf-passage__page"
        interaction-mode="reading"
        page-layout-mode="one"
        :surah="surah"
        :ayah-from="ayahFrom"
        :ayah-to="ayahTo"
        :annotation-overlays="overlays"
        :max-word-size="explainColours ? 26 : 0"
      />
      <ul
        v-if="!explainColours && colourCodes.length"
        class="published-mushaf-colour-codes"
        :aria-label="t('teacher.mushaf_legend_title')"
      >
        <li
          v-for="code in colourCodes"
          :key="code.key"
          class="published-mushaf-colour-codes__item"
          :class="`is-${code.key}`"
        >
          <span class="published-mushaf-colour-codes__swatch" aria-hidden="true"></span>
          <span>{{ code.label }}</span>
        </li>
      </ul>
    </template>
    <ul v-if="part !== 'page' && rows.length" class="parent-homework-mushaf-list">
      <li
        v-for="row in rows"
        :key="row.id"
        class="parent-homework-note"
        :class="{ 'is-open': openId === row.id }"
      >
        <button
          type="button"
          class="parent-homework-note__hit"
          :aria-expanded="openId === row.id ? 'true' : 'false'"
          @click="toggle(row.id)"
        >
          <span class="parent-homework-note__top">
            <span>{{ cardPlace(row) }}</span>
            <span class="parent-homework-note__pill">{{ categoryLabel(row) }}</span>
          </span>
          <span v-if="row.letter_text" class="parent-homework-note__glyph" dir="rtl" lang="ar">{{ row.letter_text }}</span>
        </button>
        <div v-if="openId === row.id" class="parent-homework-note__body">
          <p v-if="row.guidance" dir="auto">{{ row.guidance }}</p>
          <TeacherAudioFeedbackPlayer
            v-if="row.audio?.available && row.audio?.url"
            :src="row.audio.url"
            :duration-ms="row.audio.duration_ms"
            compact
            :play-label="playLabel || t('parent.homework_mushaf_play')"
            :pause-label="t('teacher.pause_recording')"
          />
        </div>
      </li>
    </ul>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { parentColourTone, reviewWordCategory } from '../../scripts/parent/familyLearning'
import { buildMushafAnnotationOverlayMap } from '../../scripts/teacher/mushafAnnotationOverlays'
import {
  isStudentVisibleMushafAnnotation,
  resolveMushafAnnotationCategory,
} from '../../scripts/teacher/mushafAnnotationCategories'
import TeacherAudioFeedbackPlayer from '../teacher/TeacherAudioFeedbackPlayer.vue'
import TeacherMushafMarkingWorkspace from '../teacher/TeacherMushafMarkingWorkspace.vue'

export default {
  name: 'PublishedMushafPassage',
  components: { TeacherAudioFeedbackPlayer, TeacherMushafMarkingWorkspace },
  mixins: [i18nMixin],
  props: {
    annotations: { type: Array, default: () => [] },
    surah: { type: Number, default: 0 },
    ayahFrom: { type: Number, default: 0 },
    ayahTo: { type: Number, default: 0 },
    title: { type: String, required: true },
    hint: { type: String, default: '' },
    playLabel: { type: String, default: '' },
    part: { type: String, default: 'all' },
    reviewWords: { type: Array, default: () => [] },
    explainColours: { type: Boolean, default: false },
  },
  data() {
    return { openId: null }
  },
  computed: {
    rows() {
      return this.annotations.filter((row) => (
        row
        && row.is_published !== false
        && !row.is_draft
        && isStudentVisibleMushafAnnotation(row)
      ))
    },
    hasRange() {
      return this.surah > 0 && this.ayahFrom > 0
    },
    shown() {
      if (this.part === 'page') return this.hasRange
      if (this.part === 'notes') return this.rows.length > 0
      return this.rows.length > 0
    },
    overlays() {
      const map = buildMushafAnnotationOverlayMap({
        surah: this.surah,
        manualAnnotations: this.rows,
        publishedOnly: true,
        includeAiFlags: false,
      })
      const surah = Number(this.surah)
      for (const word of this.reviewWords) {
        const ayah = Number(word?.ayah || word?.ayah_number || 0)
        const index = Number(word?.word_index ?? word?.ayah_word_index)
        if (!Number.isInteger(surah) || surah < 1 || ayah < 1 || !Number.isInteger(index) || index < 0) continue
        const key = `${surah}:${ayah}:${index + 1}`
        if (map[key]?.source === 'teacher') continue
        const category = reviewWordCategory(word)
        if (!category) continue
        map[key] = { category, source: 'ai_word_match', tentative: false }
      }
      if (!this.explainColours) return map
      for (const key of Object.keys(map)) {
        const tone = parentColourTone(map[key]?.category)
        if (!tone) continue
        map[key] = { ...map[key], category: tone, tentative: false }
      }
      return map
    },
    wordColourGuide() {
      return [
        { key: 'matched', label: this.t('parent.ayah_colour_green') },
        { key: 'uncertain', label: this.t('parent.ayah_colour_yellow') },
        { key: 'flagged', label: this.t('parent.ayah_colour_red') },
        { key: 'missing', label: this.t('parent.ayah_colour_grey') },
      ]
    },
    colourCodes() {
      if (this.part === 'notes') return []
      const seen = new Set()
      const codes = []
      const push = (category) => {
        const key = String(category || '').replace(/[^a-z_]/g, '') || 'other'
        if (!key || seen.has(key)) return
        seen.add(key)
        const labelKey = `teacher.mushaf_category_${key}`
        const label = this.t(labelKey)
        codes.push({
          key,
          label: label && label !== labelKey ? label : key.replace(/_/g, ' '),
        })
      }
      for (const row of this.rows) push(resolveMushafAnnotationCategory(row))
      for (const overlay of Object.values(this.overlays || {})) {
        if (overlay?.category) push(overlay.category)
      }
      return codes
    },
  },
  watch: {
    annotations() {
      this.openId = null
    },
  },
  methods: {
    categoryLabel(row) {
      const key = row?.category ? `teacher.mushaf_category_${row.category}` : ''
      const label = key ? this.t(key) : ''
      return label && label !== key ? label : (row?.category || '—')
    },
    cardPlace(row) {
      const ayah = Number(row?.ayah || 0)
      const word = row?.word_index
      if (ayah && word !== null && word !== undefined && word !== '') {
        return this.t('parent.homework_mushaf_word', { ayah, word: Number(word) + 1 })
      }
      return this.placeLabel(row)
    },
    placeLabel(row) {
      const ayah = Number(row?.ayah || 0)
      const word = row?.word_index
      if (ayah && word !== null && word !== undefined && word !== '' && row?.letter_text) {
        return this.t('parent.homework_mushaf_letter', { ayah, word: Number(word) + 1, letter: row.letter_text })
      }
      if (ayah && word !== null && word !== undefined && word !== '') {
        return this.t('parent.homework_mushaf_word', { ayah, word: Number(word) + 1 })
      }
      if (ayah) return this.t('parent.homework_mushaf_ayah', { ayah })
      return this.t('parent.homework_mushaf_passage')
    },
    toggle(id) {
      this.openId = this.openId === id ? null : id
    },
  },
}
</script>
