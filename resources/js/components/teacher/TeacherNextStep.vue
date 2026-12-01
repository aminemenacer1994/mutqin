<template>
  <section
    v-if="step"
    class="teacher-next-step"
    :class="mobileShell ? 'teacher-next-step--mobile' : 'teacher-next-step--desktop'"
    data-teacher-next-step
    :aria-label="title"
  >
    <div class="teacher-next-step__copy">
      <p v-if="environmentLabel" class="teacher-next-step__kicker">{{ environmentLabel }}</p>
      <strong>{{ title }}</strong>
      <p>{{ hint }}</p>
    </div>
    <div class="teacher-next-step__actions">
      <button type="button" class="btn btn-primary btn-sm" @click="runPrimary">{{ primaryLabel }}</button>
      <button v-if="secondaryLabel" type="button" class="btn btn-outline-secondary btn-sm" @click="runSecondary">{{ secondaryLabel }}</button>
      <button type="button" class="btn btn-link btn-sm" @click="$emit('dismiss')">{{ t('teacher.next_step_dismiss') }}</button>
    </div>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'

const ENVIRONMENTS = {
  independent: 'teacher.next_step_environment_independent',
  academy: 'teacher.next_step_environment_academy',
  masjid: 'teacher.next_step_environment_masjid',
  starting: 'teacher.next_step_environment_starting',
}

export default {
  name: 'TeacherNextStep',
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    guidance: { type: Object, default: null },
  },
  emits: ['add-student', 'setup-student', 'create-lesson', 'invite', 'review', 'dismiss'],
  computed: {
    step() {
      return typeof this.guidance?.step === 'string' ? this.guidance.step : ''
    },
    environmentLabel() {
      const key = ENVIRONMENTS[this.guidance?.environment]
      return key ? this.t(key) : ''
    },
    title() {
      return this.t(this.copy.title)
    },
    hint() {
      if (this.step === 'add_student') {
        const size = this.guidance?.classroom_size
        if (size === '11_30' || size === '31_plus') return this.t('teacher.next_step_add_hint_large')
        if (size === '1_10') return this.t('teacher.next_step_add_hint_small')
        if (size === 'none') return this.t('teacher.next_step_add_hint_none')
      }
      return this.t(this.copy.hint)
    },
    primaryLabel() {
      if (this.step === 'add_student') {
        const size = this.guidance?.classroom_size
        if (size === '11_30' || size === '31_plus') return this.t('teacher.next_step_add_action_import')
      }
      return this.t(this.copy.primary)
    },
    secondaryLabel() {
      return this.copy.secondary ? this.t(this.copy.secondary) : ''
    },
    copy() {
      const steps = {
        add_student: {
          title: 'teacher.next_step_add_title',
          hint: 'teacher.next_step_add_hint',
          primary: 'teacher.next_step_add_action',
        },
        setup_student: {
          title: 'teacher.next_step_setup_title',
          hint: 'teacher.next_step_setup_hint',
          primary: 'teacher.next_step_setup_student',
          secondary: 'teacher.next_step_setup_lesson',
        },
        invite_students: {
          title: 'teacher.next_step_invite_title',
          hint: 'teacher.next_step_invite_hint',
          primary: 'teacher.next_step_invite_action',
        },
        review_recitation: {
          title: 'teacher.next_step_review_title',
          hint: 'teacher.next_step_review_hint',
          primary: 'teacher.next_step_review_action',
        },
      }
      return steps[this.step] || steps.add_student
    },
  },
  methods: {
    runPrimary() {
      const studentId = Number(this.guidance?.student_id) || null
      if (this.step === 'add_student') this.$emit('add-student')
      else if (this.step === 'setup_student') this.$emit('setup-student', studentId)
      else if (this.step === 'invite_students') this.$emit('invite', studentId)
      else if (this.step === 'review_recitation') {
        this.$emit('review', { studentId, attemptId: Number(this.guidance?.attempt_id) || null })
      }
    },
    runSecondary() {
      if (this.step === 'setup_student') this.$emit('create-lesson', Number(this.guidance?.student_id) || null)
    },
  },
}
</script>
