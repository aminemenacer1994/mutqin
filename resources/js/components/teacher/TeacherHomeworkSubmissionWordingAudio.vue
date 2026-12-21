<template>
  <section
    v-if="showBlock"
    class="teacher-homework-submission-audio"
    :class="{ 'is-score-only': !audio && percent != null, [`is-${scoreTone}`]: percent != null }"
    :aria-label="t(mobileShell ? 'teacher.mobile_word_check' : 'teacher.ai_word_match')"
  >
    <TeacherAudioFeedbackPlayer
      v-if="audio"
      :src="audio.url"
      :duration-ms="audio.duration_ms"
      wave
    />
    <div v-if="percent != null" class="teacher-homework-submission-audio__match">
      <div class="teacher-homework-submission-audio__copy">
        <span class="teacher-homework-submission-audio__label">{{ t(mobileShell ? 'teacher.mobile_word_check' : 'teacher.ai_word_match') }}</span>
        <p class="teacher-homework-submission-audio__action">{{ actionLabel }}</p>
      </div>
      <strong class="teacher-homework-submission-audio__percent">{{ percent }}%</strong>
      <div
        class="teacher-homework-submission-audio__bar"
        role="progressbar"
        :aria-valuenow="percent"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="actionLabel"
      >
        <span :style="{ '--wording-fill': `${percent}%` }"></span>
      </div>
    </div>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import TeacherAudioFeedbackPlayer from './TeacherAudioFeedbackPlayer.vue'
import { homeworkSubmissionReviewMedia } from '../../scripts/teacher/homeworkSubmissionReview'

export default {
  name: 'TeacherHomeworkSubmissionWordingAudio',
  components: { TeacherAudioFeedbackPlayer },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    evidence: { type: Object, default: null },
    lastAttempt: { type: Object, default: null },
    showNote: { type: Boolean, default: false },
  },
  computed: {
    media() {
      return homeworkSubmissionReviewMedia({
        evidence: this.evidence,
        last_attempt: this.lastAttempt,
      })
    },
    audio() {
      return this.media?.audio || null
    },
    percent() {
      const value = this.media?.score?.percent
      return typeof value === 'number' ? value : null
    },
    showBlock() {
      return Boolean(this.audio || this.percent != null)
    },
    scoreTone() {
      if (this.percent == null) return 'muted'
      if (this.percent >= 85) return 'good'
      if (this.percent >= 65) return 'mid'
      return 'low'
    },
    actionLabel() {
      if (this.percent == null) return ''
      if (this.percent >= 85) return this.t('teacher.wording_match_action_high', { n: this.percent })
      if (this.percent >= 65) return this.t('teacher.wording_match_action_mid', { n: this.percent })
      return this.t('teacher.wording_match_action_low', { n: this.percent })
    },
  },
}
</script>
