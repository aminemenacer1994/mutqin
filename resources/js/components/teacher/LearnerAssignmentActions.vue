<template>
  <div class="learner-teacher__task-row__cta-group teacher-task-row__controls">
    <component
      :is="primary?.href ? 'a' : 'button'"
      v-if="primary"
      :href="primary.href || undefined"
      :type="primary.href ? undefined : 'button'"
      class="student-action learner-teacher__task-row__cta-primary teacher-task-row__review"
      :class="iconOnly ? 'teacher-row-action-icon' : 'btn btn-sm btn-primary'"
      :disabled="primary.href ? undefined : busy"
      :aria-disabled="busy ? 'true' : undefined"
      :aria-busy="busy"
      :aria-label="primary.label"
      :title="primary.label"
      @click="runPrimary"
    >
      <i class="bi" :class="primary.icon || 'bi-play-fill'" aria-hidden="true"></i>
      <span v-if="!iconOnly" class="student-action__label">{{ primary.label }}</span>
    </component>
    <a v-if="listenHref" :href="listenHref" class="student-action teacher-task-row__view" :class="iconOnly ? 'teacher-row-action-icon' : 'btn btn-sm btn-outline-secondary'" :aria-label="t('teacher.assignment_listen_repeat')" :title="t('teacher.assignment_listen_repeat')">
      <i class="bi bi-headphones" aria-hidden="true"></i><span v-if="!iconOnly" class="student-action__label">{{ t('teacher.assignment_listen_repeat') }}</span>
    </a>
    <button v-if="showDetails && (iconOnly || !primary)" type="button" class="student-action learner-teacher__task-row__cta-details teacher-task-row__view" :class="iconOnly ? 'teacher-row-action-icon' : 'btn btn-sm btn-outline-secondary'" :aria-label="t('teacher.learner_assignments_details')" :title="t('teacher.learner_assignments_details')" @click="$emit('details')">
      <i class="bi bi-file-earmark-text" aria-hidden="true"></i><span v-if="!iconOnly" class="student-action__label">{{ t('teacher.learner_assignments_details') }}</span>
    </button>
  </div>
</template>
<script>
import { i18nMixin } from '../../mixins/i18nMixin'
export default {
  name: 'LearnerAssignmentActions',
  mixins: [i18nMixin],
  props: { primary: { type: Object, default: null }, busy: Boolean, listenHref: { type: String, default: '' }, showDetails: Boolean, iconOnly: Boolean },
  emits: ['primary', 'details'],
  methods: {
    runPrimary(event) {
      if (this.busy) { event.preventDefault(); return }
      if (!this.primary?.href) this.$emit('primary')
    },
  },
}
</script>
