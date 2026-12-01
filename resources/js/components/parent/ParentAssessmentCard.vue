<template>
  <article :id="assessmentElementId" class="parent-assessment">
    <div class="parent-assessment__head">
      <span class="teacher-pill" :class="assessment.source === 'teacher_reviewed' ? 'is-score' : 'is-partial'">{{ sourceLabel }}</span>
      <strong v-if="score !== null" class="teacher-playback__score">{{ score }}%</strong>
    </div>
    <p class="teacher-playback__hint">{{ t('parent.word_match_disclaimer') }}</p>

    <dl v-if="tiles.length" class="teacher-playback__summary-counts parent-assessment__tiles">
      <div
        v-for="tile in tiles"
        :key="tile.id"
        :class="[tile.tone, { 'is-active': focus === tile.id }]"
      >
        <dt>{{ tile.label }}</dt>
        <dd>{{ tile.value }}</dd>
        <button
          type="button"
          class="teacher-playback__count-hit"
          :aria-pressed="focus === tile.id ? 'true' : 'false'"
          :aria-label="tile.label"
          @click="toggle(tile.id)"
        ></button>
      </div>
    </dl>

    <div v-if="focus === 'note' && assessment.teacher_note" class="parent-assessment__panel">
      <p dir="auto">{{ assessment.teacher_note }}</p>
    </div>

    <ul v-if="focus === 'comments' && feedbackSegments.length" class="parent-assessment__segments">
      <li v-for="(segment, index) in feedbackSegments" :key="segment.id || index">
        <details :open="index === 0">
          <summary>{{ segmentLabel(segment, index) }}</summary>
          <p v-if="segment.body" dir="auto">{{ segment.body }}</p>
          <TeacherAudioFeedbackPlayer
            v-if="segment.audio?.available && segment.audio?.url"
            :src="segment.audio.url"
            :duration-ms="segment.audio.duration_ms"
            compact
          />
        </details>
      </li>
    </ul>

    <div v-if="focus === 'recording' && assessment.has_recording && assessment.recording_url" class="parent-assessment__panel">
      <audio
        class="w-100"
        controls
        :src="assessment.recording_url"
        preload="none"
      >
        {{ t('parent.recording_label') }}
      </audio>
    </div>
  </article>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import TeacherAudioFeedbackPlayer from '../teacher/TeacherAudioFeedbackPlayer.vue'

export default {
  name: 'ParentAssessmentCard',
  components: { TeacherAudioFeedbackPlayer },
  mixins: [i18nMixin],
  props: {
    assessment: { type: Object, required: true },
  },
  data() {
    return { focus: null }
  },
  watch: {
    assessment() {
      this.focus = null
    },
  },
  computed: {
    assessmentElementId() {
      const id = Number(this.assessment?.attempt_id || 0)
      return id > 0 ? `parent-assessment-${id}` : undefined
    },
    feedbackSegments() {
      return Array.isArray(this.assessment.feedback_segments) ? this.assessment.feedback_segments : []
    },
    score() {
      const value = this.assessment.word_match_percent
      return value === null || value === undefined || value === '' ? null : value
    },
    sourceLabel() {
      return this.assessment.source === 'teacher_reviewed'
        ? this.t('parent.assessment_teacher_reviewed')
        : this.t('parent.assessment_ai_prediction')
    },
    tiles() {
      const tiles = []
      if (this.assessment.teacher_note) {
        tiles.push({ id: 'note', label: this.t('parent.teacher_feedback'), value: '1', tone: 'is-correct' })
      }
      if (this.feedbackSegments.length) {
        tiles.push({
          id: 'comments',
          label: this.t('teacher.playback_review_summary_title'),
          value: String(this.feedbackSegments.length),
          tone: '',
        })
      }
      if (this.assessment.has_recording && this.assessment.recording_url) {
        tiles.push({ id: 'recording', label: this.t('parent.recording_label'), value: '1', tone: 'is-uncertain' })
      }
      return tiles
    },
  },
  methods: {
    toggle(id) {
      this.focus = this.focus === id ? null : id
    },
    segmentLabel(segment, index) {
      const body = String(segment?.body || '').trim()
      if (body) return body.length > 72 ? `${body.slice(0, 72)}…` : body
      if (segment?.audio?.available) return this.t('parent.recording_label')
      return String(index + 1)
    },
  },
}
</script>
