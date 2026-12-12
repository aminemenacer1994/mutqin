<template>
  <article v-if="summary" class="teacher-suggestion" :class="{ 'teacher-suggestion--priority': prominent }" role="region" :aria-label="t('teacher.suggestion_title')">
    <header class="teacher-suggestion__head">
      <p class="teacher-suggestion__kicker">{{ t('teacher.suggestion_optional') }}</p>
      <h3 class="teacher-suggestion__title">{{ passage }}</h3>
    </header>
    <dl class="teacher-suggestion__facts">
      <div>
        <dt>{{ t('teacher.hifz_task_type') }}</dt>
        <dd>{{ learningType }}</dd>
      </div>
      <div>
        <dt>{{ t('teacher.suggestion_repetitions') }}</dt>
        <dd>{{ summary.repetitions }}</dd>
      </div>
      <div v-if="deadline">
        <dt>{{ t('teacher.due_date') }}</dt>
        <dd>{{ deadline }}</dd>
      </div>
    </dl>
    <p v-if="summary.reason" class="teacher-suggestion__reason">{{ summary.reason }}</p>
    <TeacherFeedback :message="error" />
    <div class="teacher-suggestion__actions">
      <button type="button" class="btn btn-primary btn-sm" :disabled="busy" @click="$emit('use', suggestion)">{{ t('teacher.suggestion_use') }}</button>
      <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="busy" @click="$emit('edit', suggestion)">{{ t('teacher.suggestion_edit') }}</button>
      <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="busy" @click="$emit('dismiss', suggestion)">{{ t('teacher.suggestion_dismiss') }}</button>
    </div>
    <p class="teacher-suggestion__hint">{{ t('teacher.suggestion_confirm_hint') }}</p>
  </article>
</template>

<script>
import TeacherFeedback from './TeacherFeedback.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { describeSuggestion } from '../../scripts/teacher/assignmentSuggestion'
import { ayahRangeLabel } from '../../scripts/teacher/formatters'
import { assignmentDisplayLabel } from '../../scripts/teacher/taskTypes'
import { formatLearnerDisplayDate } from '../../utils/learnerDisplayDate'

export default {
  components: { TeacherFeedback },
  name: 'TeacherAssignmentSuggestion',
  mixins: [i18nMixin],
  props: {
    suggestion: { type: Object, default: null },
    busy: { type: Boolean, default: false },
    error: { type: String, default: '' },
    prominent: { type: Boolean, default: false },
  },
  emits: ['use', 'edit', 'dismiss'],
  computed: {
    summary() {
      return describeSuggestion(this.suggestion)
    },
    passage() {
      if (this.summary?.passage) return this.summary.passage
      return ayahRangeLabel(
        this.suggestion?.surah_name,
        this.suggestion?.ayah_start,
        this.suggestion?.ayah_end,
        this.t.bind(this),
      )
    },
    learningType() {
      return assignmentDisplayLabel(this.suggestion, this.t.bind(this))
    },
    deadline() {
      if (!this.summary?.deadline) return ''
      return formatLearnerDisplayDate(this.summary.deadline, this.t.bind(this), this.formatterLocale)
    },
  },
}
</script>
