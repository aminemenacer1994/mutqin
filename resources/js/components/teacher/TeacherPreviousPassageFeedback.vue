<template>
  <component
    :is="collapsed ? 'details' : 'section'"
    v-if="visible"
    class="teacher-previous-feedback"
    :class="{ 'is-collapsed': collapsed, 'is-student': studentFacing }"
  >
    <summary v-if="collapsed">{{ heading }}</summary>
    <h3 v-else>{{ heading }}</h3>
    <p v-if="metaLine" class="teacher-previous-feedback__meta">{{ metaLine }}</p>
    <p v-if="body">{{ body }}</p>
    <TeacherAudioFeedbackPlayer
      v-if="audio"
      :src="audio.url"
      :duration-ms="audio.duration_ms"
      compact
      :play-label="studentFacing ? t('teacher.voice_note') : ''"
      :pause-label="studentFacing ? t('teacher.pause_recording') : ''"
    />
  </component>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import TeacherAudioFeedbackPlayer from './TeacherAudioFeedbackPlayer.vue'

export default {
  name: 'TeacherPreviousPassageFeedback',
  components: { TeacherAudioFeedbackPlayer },
  mixins: [i18nMixin],
  props: {
    feedback: { type: Object, default: null },
    heading: { type: String, default: '' },
    when: { type: String, default: '' },
    collapsed: { type: Boolean, default: true },
    studentFacing: { type: Boolean, default: false },
  },
  computed: {
    body() {
      return String(this.feedback?.body || '').trim()
    },
    audio() {
      const audio = this.feedback?.audio
      return audio?.available && audio?.url ? audio : null
    },
    visible() {
      return Boolean(this.body || this.audio)
    },
    metaLine() {
      const teacher = String(this.feedback?.teacher_name || '').trim()
      return [teacher, this.when].filter(Boolean).join(' · ')
    },
  },
}
</script>

<style scoped>
.teacher-previous-feedback {
  display: grid;
  gap: 8px;
}
.teacher-previous-feedback.is-collapsed {
  padding: 0;
}
.teacher-previous-feedback > summary {
  cursor: pointer;
  color: var(--teacher-text-soft, #8a7563);
  font-size: 12px;
  font-weight: 650;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  list-style: none;
}
.teacher-previous-feedback > summary::-webkit-details-marker {
  display: none;
}
.teacher-previous-feedback > summary::after {
  content: '';
  display: inline-block;
  width: 0.4em;
  height: 0.4em;
  margin-inline-start: 0.45em;
  border-inline-end: 1.5px solid currentColor;
  border-bottom: 1.5px solid currentColor;
  transform: rotate(45deg) translateY(-1px);
  vertical-align: middle;
}
.teacher-previous-feedback.is-collapsed[open] > summary::after {
  transform: rotate(225deg) translateY(-1px);
}
.teacher-previous-feedback > h3 {
  margin: 0;
}
.teacher-previous-feedback.is-student > h3 {
  font-size: 0.8125rem;
  font-weight: 600;
  letter-spacing: 0;
  text-transform: none;
  color: var(--teacher-text-soft, #8a7563);
}
.teacher-previous-feedback__meta {
  margin: 0;
  color: var(--teacher-text-soft, #8a7563);
  font-size: 0.8125rem;
}
.teacher-previous-feedback > p {
  margin: 0;
}
</style>
