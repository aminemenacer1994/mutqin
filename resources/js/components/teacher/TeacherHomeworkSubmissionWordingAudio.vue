<template>
  <section
    v-if="showBlock"
    class="teacher-homework-submission-audio"
    :aria-label="t('teacher.ai_word_match')"
  >
    <TeacherAudioFeedbackPlayer
      v-if="audio"
      :src="audio.url"
      :duration-ms="audio.duration_ms"
      wave
    />
    <div v-if="percent != null" class="teacher-homework-submission-audio__match">
      <span class="teacher-homework-submission-audio__label">{{ t('teacher.ai_word_match') }}</span>
      <strong class="teacher-homework-submission-audio__percent">{{ percent }}%</strong>
    </div>
    <p v-if="notTajweed" class="teacher-homework-submission-audio__note">{{ t('teacher.wording_match_tip') }}</p>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import TeacherAudioFeedbackPlayer from './TeacherAudioFeedbackPlayer.vue'
import { homeworkSubmissionReviewMedia } from '../../scripts/teacher/homeworkSubmissionReview'

export default {
  name: 'TeacherHomeworkSubmissionWordingAudio',
  components: { TeacherAudioFeedbackPlayer },
  mixins: [i18nMixin],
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
    notTajweed() {
      return this.showNote && this.percent != null
    },
  },
}
</script>