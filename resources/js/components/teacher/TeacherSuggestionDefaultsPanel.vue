<template>
  <section class="card teacher-account teacher-suggestion-prefs" :aria-labelledby="headingId">
    <div class="teacher-account__section-head">
      <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-lightbulb"></i></span>
      <div>
        <h2 :id="headingId">{{ t('teacher.suggestion_prefs_title') }}</h2>
        <p>{{ t('teacher.suggestion_prefs_hint') }}</p>
      </div>
    </div>
    <p v-if="loadError" class="teacher-account__error" role="alert">{{ loadError }}</p>
    <p v-else-if="status" class="teacher-meta" role="status">{{ status }}</p>
    <form class="teacher-suggestion-prefs__form" @submit.prevent="save">
      <label class="form-check form-switch">
        <input v-model="form.enabled" class="form-check-input" type="checkbox" :disabled="busy">
        <span class="form-check-label">{{ t('teacher.suggestion_prefs_enabled') }}</span>
      </label>
      <div class="row g-2">
        <div class="col-6">
          <label class="form-label" :for="`${uid}-mem`">{{ t('teacher.suggestion_prefs_mem_reps') }}</label>
          <input :id="`${uid}-mem`" v-model.number="form.memorisation_repetitions" type="number" min="1" max="20" class="form-control form-control-sm" :disabled="busy">
        </div>
        <div class="col-6">
          <label class="form-label" :for="`${uid}-rev`">{{ t('teacher.suggestion_prefs_rev_reps') }}</label>
          <input :id="`${uid}-rev`" v-model.number="form.revision_repetitions" type="number" min="1" max="20" class="form-control form-control-sm" :disabled="busy">
        </div>
      </div>
      <label class="form-label" :for="`${uid}-pace`">{{ t('teacher.suggestion_prefs_pace') }}</label>
      <select :id="`${uid}-pace`" v-model="form.learning_pace" class="form-select form-select-sm" :disabled="busy">
        <option value="">{{ t('teacher.suggestion_prefs_inherit') }}</option>
        <option value="slow">{{ t('teacher.suggestion_prefs_pace_slow') }}</option>
        <option value="steady">{{ t('teacher.suggestion_prefs_pace_steady') }}</option>
        <option value="fast">{{ t('teacher.suggestion_prefs_pace_fast') }}</option>
      </select>
      <label class="form-label" :for="`${uid}-freq`">{{ t('teacher.suggestion_prefs_revision_freq') }}</label>
      <select :id="`${uid}-freq`" v-model="form.revision_frequency" class="form-select form-select-sm" :disabled="busy">
        <option value="">{{ t('teacher.suggestion_prefs_inherit') }}</option>
        <option value="low">{{ t('teacher.suggestion_prefs_freq_low') }}</option>
        <option value="normal">{{ t('teacher.suggestion_prefs_freq_normal') }}</option>
        <option value="high">{{ t('teacher.suggestion_prefs_freq_high') }}</option>
      </select>
      <label class="form-label" :for="`${uid}-prog`">{{ t('teacher.suggestion_prefs_progression') }}</label>
      <select :id="`${uid}-prog`" v-model="form.surah_progression" class="form-select form-select-sm" :disabled="busy">
        <option value="">{{ t('teacher.suggestion_prefs_inherit') }}</option>
        <option value="learning_plan">{{ t('teacher.suggestion_prefs_progression_plan') }}</option>
        <option value="quran_path">{{ t('teacher.suggestion_prefs_progression_path') }}</option>
      </select>
      <label class="form-check">
        <input v-model="form.adapt_to_performance" class="form-check-input" type="checkbox" :disabled="busy">
        <span class="form-check-label">{{ t('teacher.suggestion_prefs_adapt') }}</span>
      </label>
      <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">{{ busy ? t('teacher.saving') : t('teacher.save') }}</button>
    </form>
  </section>
</template>

<script>
import { teacherErrorMessage } from '../../scripts/teacher/errors'
import { i18nMixin } from '../../mixins/i18nMixin'
import { learningApi } from '../../scripts/api/learning'

const EMPTY = () => ({
  enabled: true,
  memorisation_repetitions: null,
  revision_repetitions: null,
  learning_pace: '',
  revision_frequency: '',
  surah_progression: '',
  adapt_to_performance: true,
})

export default {
  name: 'TeacherSuggestionDefaultsPanel',
  mixins: [i18nMixin],
  data() {
    const uid = Math.random().toString(36).slice(2, 9)
    return {
      uid,
      headingId: `teacher-suggestion-defaults-${uid}`,
      form: EMPTY(),
      busy: false,
      loadError: '',
      status: '',
    }
  },
  mounted() {
    this.load()
  },
  methods: {
    assign(raw) {
      this.form = {
        ...EMPTY(),
        enabled: raw?.enabled !== false,
        memorisation_repetitions: raw?.memorisation_repetitions ?? null,
        revision_repetitions: raw?.revision_repetitions ?? null,
        learning_pace: raw?.learning_pace || '',
        revision_frequency: raw?.revision_frequency || '',
        surah_progression: raw?.surah_progression || '',
        adapt_to_performance: raw?.adapt_to_performance !== false,
      }
    },
    payload() {
      const pick = (value) => (value === '' || value === null ? null : value)
      return {
        enabled: Boolean(this.form.enabled),
        memorisation_repetitions: pick(this.form.memorisation_repetitions),
        revision_repetitions: pick(this.form.revision_repetitions),
        learning_pace: pick(this.form.learning_pace),
        revision_frequency: pick(this.form.revision_frequency),
        surah_progression: pick(this.form.surah_progression),
        adapt_to_performance: this.form.adapt_to_performance === false ? false : true,
      }
    },
    async load() {
      this.loadError = ''
      try {
        const data = await learningApi.getTeacherSuggestionDefaults()
        this.assign(data?.defaults || {})
      } catch (error) {
        this.loadError = teacherErrorMessage(error, this.t.bind(this))
      }
    },
    async save() {
      if (this.busy) return
      this.busy = true
      this.status = ''
      this.loadError = ''
      try {
        const data = await learningApi.updateTeacherSuggestionDefaults(this.payload())
        this.assign(data?.defaults || {})
        this.status = this.t('teacher.suggestion_prefs_saved')
      } catch (error) {
        this.loadError = teacherErrorMessage(error, this.t.bind(this))
      } finally {
        this.busy = false
      }
    },
  },
}
</script>