<template>
  <section
    class="teacher-homework-progress"
    :class="{ 'is-compact': compact, 'is-saved': readOnly, 'is-collapsed': collapsed }"
    :aria-labelledby="titleId"
  >
    <div class="teacher-homework-progress__head">
      <div class="teacher-homework-progress__titles">
        <h3 :id="titleId" class="teacher-homework-progress__title">{{ t('teacher.task_student_progress_question') }}</h3>
        <p v-if="!readOnly" class="teacher-homework-progress__hint">{{ t('teacher.task_student_progress_hint') }}</p>
      </div>
      <button
        v-if="showCollapsible"
        type="button"
        class="teacher-homework-progress__toggle"
        :aria-expanded="open ? 'true' : 'false'"
        :aria-controls="bodyId"
        @click.stop.prevent="toggle"
      >
        <span v-if="!open && selected" class="teacher-homework-progress__collapsed-pick">{{ choiceLabel(selected) }}</span>
        <i class="bi" :class="open ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i>
        <span class="visually-hidden">{{ open ? collapseLabel : expandLabel }}</span>
      </button>
    </div>

    <div v-if="panelOpen" :id="bodyId" class="teacher-homework-progress__body">
      <div
        class="teacher-homework-progress__choices"
        role="radiogroup"
        :aria-labelledby="titleId"
      >
        <button
          v-for="(option, index) in options"
          :key="option.value"
          :ref="(el) => setChoiceRef(el, index)"
          type="button"
          class="teacher-homework-progress__choice"
          :class="[`is-${option.value}`, { 'is-active': modelValue === option.value }]"
          role="radio"
          :aria-checked="modelValue === option.value ? 'true' : 'false'"
          :disabled="disabled || readOnly"
          :tabindex="tabIndex(option)"
          @click.stop="onChoose(option.value)"
          @keydown="onKeydown($event, index)"
        >
          <i :class="`bi ${option.icon}`" aria-hidden="true"></i>
          <span>{{ choiceLabel(option) }}</span>
        </button>
      </div>
    </div>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import {
  HOMEWORK_STUDENT_PROGRESS_OPTIONS,
  moveHomeworkStudentProgress,
  toggleHomeworkStudentProgress,
} from '../../scripts/teacher/homeworkStudentProgress'

const CHOICE_LABELS = {
  improving: 'teacher.performance_status_improving',
  on_track: 'teacher.task_student_progress_consistent',
  requires_support: 'teacher.performance_status_support',
}

let fieldUid = 0

export default {
  name: 'TeacherHomeworkStudentProgressField',
  mixins: [i18nMixin],
  props: {
    modelValue: { type: String, default: '' },
    previousStatus: { type: String, default: '' },
    savedWhen: { type: String, default: '' },
    readOnly: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
    collapsible: { type: Boolean, default: true },
  },
  emits: ['update:modelValue', 'picked'],
  data() {
    fieldUid += 1
    return {
      titleId: `teacher-homework-progress-${fieldUid}`,
      bodyId: `teacher-homework-progress-body-${fieldUid}`,
      choiceEls: [],
      open: true,
    }
  },
  computed: {
    options() {
      return HOMEWORK_STUDENT_PROGRESS_OPTIONS
    },
    selected() {
      return this.options.find((option) => option.value === this.modelValue) || null
    },
    showCollapsible() {
      return this.collapsible && !this.readOnly && !this.compact
    },
    panelOpen() {
      return !this.showCollapsible || this.open
    },
    collapsed() {
      return this.showCollapsible && !this.open
    },
    collapseLabel() {
      return this.t('teacher.playback_section_collapse')
    },
    expandLabel() {
      return this.t('teacher.playback_section_expand')
    },
  },
  methods: {
    choiceLabel(option) {
      return this.t(CHOICE_LABELS[option.value] || option.labelKey)
    },
    toggle() {
      this.open = !this.open
    },
    setChoiceRef(el, index) {
      this.choiceEls[index] = el
    },
    tabIndex(option) {
      if (this.disabled || this.readOnly) return -1
      if (!this.modelValue) return option.value === this.options[0].value ? 0 : -1
      return this.modelValue === option.value ? 0 : -1
    },
    onChoose(value) {
      if (this.disabled || this.readOnly) return
      const next = toggleHomeworkStudentProgress(this.modelValue, value)
      this.$emit('update:modelValue', next)
      if (next) this.$emit('picked', next)
    },
    onKeydown(event, index) {
      if (this.disabled || this.readOnly) return
      if (event.key === ' ' || event.key === 'Enter') {
        event.preventDefault()
        this.onChoose(this.options[index].value)
        return
      }
      const forward = event.key === 'ArrowRight' || event.key === 'ArrowDown'
      const backward = event.key === 'ArrowLeft' || event.key === 'ArrowUp'
      if (!forward && !backward) return
      event.preventDefault()
      const next = moveHomeworkStudentProgress(this.modelValue, forward ? 1 : -1)
      this.$emit('update:modelValue', next)
      const nextIndex = this.options.findIndex((option) => option.value === next)
      this.$nextTick(() => this.choiceEls[nextIndex]?.focus())
    },
  },
}
</script>
