<template>
  <component
    :is="collapsed ? 'details' : 'section'"
    v-if="visible"
    class="teacher-previous-feedback"
    :class="{ 'is-collapsed': collapsed, 'is-student': studentFacing }"
  >
    <summary v-if="collapsed">
      <span class="teacher-previous-feedback__heading">{{ heading }}</span>
      <span v-if="preview" class="teacher-previous-feedback__preview">{{ preview }}</span>
    </summary>
    <header v-else class="teacher-previous-feedback__head">
      <h3>{{ heading }}</h3>
      <p v-if="metaLine" class="teacher-previous-feedback__meta">{{ metaLine }}</p>
    </header>
    <div class="teacher-previous-feedback__body">
      <p v-if="collapsed && metaLine" class="teacher-previous-feedback__meta">{{ metaLine }}</p>
      <p v-if="body" class="teacher-previous-feedback__note">{{ body }}</p>
      <TeacherAudioFeedbackPlayer
        v-if="audio"
        :src="audio.url"
        :duration-ms="audio.duration_ms"
        compact
        :play-label="studentFacing ? t('teacher.voice_note') : ''"
        :pause-label="studentFacing ? t('teacher.pause_recording') : ''"
      />
    </div>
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
    preview() {
      if (this.body) return this.body
      return this.audio ? this.t('teacher.voice_note') : ''
    },
  },
}
</script>

<style scoped>
.teacher-previous-feedback {
  display: grid;
  gap: 10px;
  min-width: 0;
  padding: 14px 16px;
  border: 1px solid var(--teacher-line);
  border-radius: 12px;
  background: color-mix(in srgb, var(--teacher-surface-soft) 72%, var(--teacher-surface));
}
.teacher-previous-feedback.is-collapsed {
  padding: 12px 16px;
}
.teacher-previous-feedback.is-student {
  padding: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
}
.teacher-previous-feedback > summary {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 4px 12px;
  align-items: start;
  cursor: pointer;
  list-style: none;
}
.teacher-previous-feedback > summary::-webkit-details-marker {
  display: none;
}
.teacher-previous-feedback > summary::after {
  content: '';
  grid-column: 2;
  grid-row: 1;
  width: 0.45em;
  height: 0.45em;
  margin-top: 0.4em;
  border-inline-end: 1.5px solid currentColor;
  border-bottom: 1.5px solid currentColor;
  color: var(--teacher-text-soft, var(--text-muted, currentColor));
  transform: rotate(45deg);
}
.teacher-previous-feedback.is-collapsed[open] > summary::after {
  margin-top: 0.55em;
  transform: rotate(225deg);
}
.teacher-previous-feedback.is-collapsed[open] .teacher-previous-feedback__preview {
  display: none;
}
.teacher-previous-feedback__heading,
.teacher-previous-feedback > header h3,
.teacher-previous-feedback > h3 {
  margin: 0;
  color: var(--teacher-text);
  font-size: 0.9375rem;
  font-weight: 650;
  letter-spacing: 0;
  text-transform: none;
}
.teacher-previous-feedback.is-student > header h3,
.teacher-previous-feedback.is-student > h3 {
  font-size: 0.8125rem;
  font-weight: 600;
  color: var(--teacher-text-soft, var(--text-muted, currentColor));
}
.teacher-previous-feedback__preview {
  grid-column: 1;
  overflow: hidden;
  color: var(--teacher-text-soft, var(--text-muted, currentColor));
  font-size: 0.8125rem;
  line-height: 1.4;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.teacher-previous-feedback__head,
.teacher-previous-feedback__body {
  display: grid;
  gap: 8px;
  min-width: 0;
}
.teacher-previous-feedback__meta {
  margin: 0;
  color: var(--teacher-text-soft, var(--text-muted, currentColor));
  font-size: 0.8125rem;
}
html[data-theme="dark"] .teacher-previous-feedback:not(.is-student) {
  border-color: var(--teacher-line, color-mix(in srgb, var(--text, #e7f2ec) 18%, transparent));
  background: color-mix(in srgb, var(--teacher-surface-soft, var(--surface, #1c4538)) 78%, var(--teacher-surface, var(--surface-2, #1c4538)));
}
html[data-theme="dark"] .teacher-previous-feedback__heading,
html[data-theme="dark"] .teacher-previous-feedback > header h3,
html[data-theme="dark"] .teacher-previous-feedback > h3,
html[data-theme="dark"] .teacher-previous-feedback__note {
  color: var(--teacher-text, var(--text, #e7f2ec));
}
html[data-theme="dark"] .teacher-previous-feedback__preview,
html[data-theme="dark"] .teacher-previous-feedback__meta,
html[data-theme="dark"] .teacher-previous-feedback > summary::after {
  color: var(--teacher-text-soft, var(--text-muted, #b7c9c0));
}
.teacher-previous-feedback__note {
  margin: 0;
  color: var(--teacher-text);
  font-size: 0.9375rem;
  line-height: 1.5;
  white-space: pre-wrap;
}
.teacher-previous-feedback.is-student .teacher-previous-feedback__note {
  font-size: 0.9375rem;
}
</style>
