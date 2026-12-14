<template>
  <section v-if="shown" class="teacher-homework-detail__instructions published-mushaf-passage" :class="`is-${part}`">
    <template v-if="part !== 'notes'">
      <h3 v-if="part === 'all'">{{ title }}</h3>
      <p v-if="part === 'all' && hint" class="teacher-homework-detail__note">{{ hint }}</p>
      <TeacherMushafMarkingWorkspace
        v-if="hasRange"
        class="published-mushaf-passage__page"
        interaction-mode="reading"
        page-layout-mode="one"
        :surah="surah"
        :ayah-from="ayahFrom"
        :ayah-to="ayahTo"
        :annotation-overlays="overlays"
      />
      <p v-if="part === 'all'" class="teacher-homework-detail__note">{{ t('teacher.mushaf_legend_teacher_short') }}</p>
    </template>
    <p v-if="part === 'notes' && hint" class="teacher-homework-detail__note">{{ hint }}</p>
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
          <p v-if="help(row)" class="teacher-playback__hint">{{ help(row) }}</p>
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
import { mushafCategoryHelp, reviewWordCategory } from '../../scripts/parent/familyLearning'
import { buildMushafAnnotationOverlayMap } from '../../scripts/teacher/mushafAnnotationOverlays'
import { isStudentVisibleMushafAnnotation } from '../../scripts/teacher/mushafAnnotationCategories'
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
      return map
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
    help(row) {
      return mushafCategoryHelp(this.t, row?.category)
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
