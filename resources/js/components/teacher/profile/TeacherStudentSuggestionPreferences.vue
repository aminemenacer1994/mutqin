<template>
  <section class="teacher-profile-sheet teacher-suggestion-prefs" :aria-labelledby="headingId">
    <header class="teacher-suggestion-prefs__head">
      <h3 :id="headingId">{{ t('teacher.suggestion_student_prefs_title') }}</h3>
    </header>
    <form class="teacher-suggestion-prefs__form" @submit.prevent="save">
      <p v-if="error" class="teacher-account__error" role="alert">{{ error }}</p>
      <p v-else-if="status" class="teacher-suggestion-prefs__status" role="status">{{ status }}</p>
      <div class="teacher-suggestion-prefs__row">
        <label class="form-check form-switch teacher-suggestion-prefs__switch">
          <input v-model="form.enabled" class="form-check-input" type="checkbox" role="switch" :disabled="busy">
          <span class="form-check-label">{{ t('teacher.suggestion_prefs_enabled_student') }}</span>
        </label>
        <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">{{ busy ? t('teacher.suggestion_prefs_saving') : t('teacher.save') }}</button>
      </div>
      <details class="teacher-suggestion-prefs__more" :open="repsOpen" @toggle="repsOpen = $event.target.open">
        <summary>{{ t('teacher.suggestion_prefs_more') }}</summary>
        <div class="teacher-suggestion-prefs__fields">
          <label :for="`${uid}-mem`">
            <span>{{ t('teacher.suggestion_prefs_mem_reps') }}</span>
            <input :id="`${uid}-mem`" v-model.number="form.memorisation_repetitions" type="number" min="1" max="20" class="form-control" :disabled="busy" :placeholder="placeholder('memorisation_repetitions')">
          </label>
          <label :for="`${uid}-rev`">
            <span>{{ t('teacher.suggestion_prefs_rev_reps') }}</span>
            <input :id="`${uid}-rev`" v-model.number="form.revision_repetitions" type="number" min="1" max="20" class="form-control" :disabled="busy" :placeholder="placeholder('revision_repetitions')">
          </label>
        </div>
        <p class="teacher-suggestion-prefs__hint">{{ t('teacher.suggestion_prefs_blank') }}</p>
      </details>
    </form>
  </section>
</template>

<script>
import { teacherErrorMessage } from '../../../scripts/teacher/errors'
import { i18nMixin } from '../../../mixins/i18nMixin'
import { learningApi } from '../../../scripts/api/learning'

export default {
  name: 'TeacherStudentSuggestionPreferences',
  mixins: [i18nMixin],
  props: {
    studentId: { type: Number, required: true },
  },
  data() {
    const uid = Math.random().toString(36).slice(2, 9)
    return {
      uid,
      headingId: `teacher-student-suggestion-prefs-${uid}`,
      busy: false,
      error: '',
      status: '',
      repsOpen: false,
      defaults: {},
      form: {
        enabled: true,
        memorisation_repetitions: null,
        revision_repetitions: null,
      },
    }
  },
  watch: {
    studentId: {
      immediate: true,
      handler() {
        this.load()
      },
    },
  },
  methods: {
    placeholder(key) {
      const value = this.defaults?.[key]
      return value == null ? '' : String(value)
    },
    async load() {
      if (!this.studentId) return
      this.error = ''
      try {
        const data = await learningApi.getStudentSuggestionPreferences(this.studentId)
        this.defaults = data?.defaults || {}
        const overrides = data?.overrides || {}
        const effective = data?.effective || {}
        this.form = {
          enabled: effective.enabled !== false,
          memorisation_repetitions: overrides.memorisation_repetitions ?? null,
          revision_repetitions: overrides.revision_repetitions ?? null,
        }
        this.repsOpen = overrides.memorisation_repetitions != null || overrides.revision_repetitions != null
      } catch (error) {
        this.error = teacherErrorMessage(error, this.t.bind(this))
      }
    },
    async save() {
      if (this.busy || !this.studentId) return
      this.busy = true
      this.error = ''
      this.status = ''
      const payload = {
        enabled: Boolean(this.form.enabled),
        memorisation_repetitions: this.form.memorisation_repetitions || null,
        revision_repetitions: this.form.revision_repetitions || null,
      }
      try {
        await learningApi.updateStudentSuggestionPreferences(this.studentId, payload)
        this.status = this.t('teacher.suggestion_prefs_saved')
        await this.load()
      } catch (error) {
        this.error = teacherErrorMessage(error, this.t.bind(this))
      } finally {
        this.busy = false
      }
    },
  },
}
</script>