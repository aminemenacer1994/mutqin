<template>
  <div v-if="checklist" class="teacher-beta-guide">
    <TeacherDialog
      :open="welcomeOpen"
      size="md"
      :title="welcomeTitle"
      :eyebrow="t('teacher.private_beta_badge')"
      :close-label="t('teacher.beta_tour_close')"
      @close="chooseExplore"
    >
      <p>{{ t('teacher.beta_welcome_body') }}</p>
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="chooseExplore">
          {{ t('teacher.beta_welcome_explore') }}
        </button>
        <button type="button" class="btn btn-primary" :disabled="busy" @click="chooseSetup">
          {{ t('teacher.beta_welcome_setup') }}
        </button>
      </template>
    </TeacherDialog>

    <TeacherDialog
      :open="setupOpen"
      size="md"
      :title="setupTitle"
      :eyebrow="stepLabel"
      :busy="busy"
      :close-label="t('teacher.beta_tour_close')"
      @close="pauseSetup"
    >
      <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
      <p class="teacher-beta-guide__status" role="status" aria-live="polite">{{ statusNote }}</p>

      <form v-if="step === 'preferences'" class="teacher-beta-guide__form" @submit.prevent="savePreferences">
        <p>{{ t('teacher.beta_setup_preferences_body') }}</p>
        <label class="teacher-beta-guide__field">
          <span>{{ t('teacher.beta_setup_context') }}</span>
          <select v-model="form.teaching_context" class="form-select">
            <option value="">{{ t('teacher.beta_setup_skip') }}</option>
            <option v-for="option in contexts" :key="option.id" :value="option.id">{{ t(option.label) }}</option>
          </select>
        </label>
        <label class="teacher-beta-guide__field">
          <span>{{ t('teacher.beta_setup_size') }}</span>
          <select v-model="form.classroom_size" class="form-select">
            <option value="">{{ t('teacher.beta_setup_skip') }}</option>
            <option v-for="option in sizes" :key="option.id" :value="option.id">{{ t(option.label) }}</option>
          </select>
        </label>
        <fieldset class="teacher-beta-guide__field">
          <legend>{{ t('teacher.beta_setup_focus') }}</legend>
          <p class="teacher-beta-guide__hint">{{ t('teacher.beta_setup_focus_note') }}</p>
          <label v-for="option in focuses" :key="option.id" class="teacher-beta-guide__check">
            <input v-model="form.learning_focus" type="checkbox" :value="option.id" />
            <span>{{ t(option.label) }}</span>
          </label>
        </fieldset>
      </form>

      <div v-else-if="step === 'students'" class="teacher-beta-guide__choices">
        <p>{{ t('teacher.beta_setup_students_body') }}</p>
        <p v-if="!realImports" class="teacher-beta-guide__hint">{{ t('teacher.beta_imports_locked') }}</p>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy || !realImports" @click="$emit('import')">
          {{ t('teacher.beta_setup_import') }}
        </button>
        <label class="teacher-beta-guide__field">
          <span>{{ t('teacher.beta_setup_manual') }}</span>
          <textarea v-model="names" class="form-control" rows="3" :placeholder="t('teacher.beta_setup_manual_placeholder')" />
        </label>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy || !names.trim()" @click="saveNames">
          {{ t('teacher.beta_setup_manual_save') }}
        </button>
        <button v-if="!demoConfirm" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="demoConfirm = true">
          {{ t('teacher.beta_setup_demo') }}
        </button>
        <div v-else class="teacher-beta-guide__confirm" role="group" :aria-label="t('teacher.beta_setup_demo')">
          <p>{{ t('teacher.beta_setup_demo_confirm') }}</p>
          <button type="button" class="btn btn-primary" :disabled="busy" @click="createDemo">{{ t('teacher.beta_setup_demo') }}</button>
          <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="demoConfirm = false">{{ t('teacher.beta_tour_close') }}</button>
        </div>
      </div>

      <div v-else class="teacher-beta-guide__choices">
        <p>{{ t('teacher.beta_setup_explore_body') }}</p>
        <p v-if="checklist.demo" class="teacher-beta-guide__hint">{{ t('teacher.beta_setup_demo_labelled') }}</p>
      </div>

      <template #footer>
        <button v-if="step !== 'preferences'" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="back">
          {{ t('teacher.beta_setup_back') }}
        </button>
        <button v-if="step === 'preferences'" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="skipPreferences">
          {{ t('teacher.beta_setup_skip') }}
        </button>
        <button v-if="step === 'students'" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="skipStudents">
          {{ t('teacher.beta_setup_skip') }}
        </button>
        <button v-if="step === 'preferences'" type="button" class="btn btn-primary" :disabled="busy" @click="savePreferences">
          {{ t('teacher.beta_setup_save') }}
        </button>
        <button v-if="step === 'explore'" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="startTour">
          {{ t('teacher.beta_setup_tour') }}
        </button>
        <button v-if="step === 'explore'" type="button" class="btn btn-primary" :disabled="busy" @click="finishSetup">
          {{ t('teacher.beta_setup_finish') }}
        </button>
      </template>
    </TeacherDialog>

    <section v-if="showCard" class="teacher-beta-card" aria-labelledby="teacher-beta-guide-title">
      <header class="teacher-beta-card__head">
        <div class="teacher-beta-card__intro">
          <p class="teacher-beta-card__kicker">{{ t('teacher.private_beta_badge') }}</p>
          <h2 id="teacher-beta-guide-title">{{ welcomeTitle }}</h2>
          <p class="teacher-beta-card__lede">{{ t('teacher.beta_checklist_lede') }}</p>
        </div>
        <p class="teacher-beta-card__count">
          <strong>{{ doneCount }}<span> / {{ totalCount }}</span></strong>
          <span>{{ t('teacher.beta_card_title') }}</span>
        </p>
      </header>
      <div
        class="teacher-beta-card__bar"
        role="progressbar"
        :aria-valuenow="doneCount"
        :aria-valuemin="0"
        :aria-valuemax="totalCount"
        :aria-label="t('teacher.beta_checklist_progress', { done: doneCount, total: totalCount })"
      >
        <span :style="{ width: `${progressPercent}%` }" />
      </div>

      <ol class="teacher-beta-card__steps">
        <li
          v-for="(item, index) in checklist.items"
          :key="item.id"
          :class="{ 'is-done': item.done, 'is-next': item.id === checklist.next?.id }"
        >
          <button type="button" @click="openItem(item)">
            <span class="teacher-beta-card__mark" aria-hidden="true">
              <i v-if="item.done" class="bi bi-check-lg"></i>
              <span v-else>{{ index + 1 }}</span>
            </span>
            <span class="teacher-beta-card__step-copy">{{ t(labelKey(item.id)) }}</span>
            <i class="bi bi-chevron-right" aria-hidden="true"></i>
          </button>
        </li>
      </ol>

      <form class="teacher-beta-card__prefs" @submit.prevent="saveCardPreferences">
        <div class="teacher-beta-card__prefs-head">
          <h3>{{ t('teacher.beta_preferences_title') }}</h3>
          <p>{{ t('teacher.beta_setup_preferences_body') }}</p>
        </div>
        <div class="teacher-beta-card__fields">
          <label>
            <span>{{ t('teacher.beta_setup_context') }}</span>
            <select v-model="form.teaching_context" class="form-select">
              <option value="">{{ t('teacher.beta_setup_skip') }}</option>
              <option v-for="option in contexts" :key="option.id" :value="option.id">{{ t(option.label) }}</option>
            </select>
          </label>
          <label>
            <span>{{ t('teacher.beta_setup_size') }}</span>
            <select v-model="form.classroom_size" class="form-select">
              <option value="">{{ t('teacher.beta_setup_skip') }}</option>
              <option v-for="option in sizes" :key="option.id" :value="option.id">{{ t(option.label) }}</option>
            </select>
          </label>
        </div>
        <fieldset>
          <legend>{{ t('teacher.beta_setup_focus') }}</legend>
          <p class="teacher-beta-card__hint">{{ t('teacher.beta_setup_focus_note') }}</p>
          <div class="teacher-beta-card__focus">
            <label v-for="option in focuses" :key="option.id" class="teacher-beta-card__chip">
              <input v-model="form.learning_focus" type="checkbox" :value="option.id" />
              <span>{{ t(option.label) }}</span>
            </label>
          </div>
        </fieldset>
        <p v-if="error" class="teacher-beta-card__alert" role="alert">{{ error }}</p>
        <p v-else-if="statusNote" class="teacher-beta-card__saved" role="status">{{ statusNote }}</p>
        <div class="teacher-beta-card__actions">
          <button type="submit" class="btn btn-primary" :disabled="busy">{{ t('teacher.beta_preferences_save') }}</button>
          <button type="button" class="btn btn-outline-secondary" @click="$emit('tour')">{{ t('teacher.beta_setup_tour') }}</button>
          <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="dismiss">{{ t('teacher.beta_card_dismiss') }}</button>
          <button v-if="checklist.demo && !demoResetConfirm" type="button" class="btn btn-outline-secondary" @click="demoResetConfirm = true">
            {{ t('teacher.beta_checklist_demo_reset') }}
          </button>
        </div>
        <div v-if="demoResetConfirm" class="teacher-beta-card__confirm" role="group" :aria-label="t('teacher.beta_checklist_demo_reset')">
          <p>{{ t('teacher.beta_card_demo_confirm') }}</p>
          <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="resetDemo">{{ t('teacher.beta_checklist_demo_reset') }}</button>
          <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="demoResetConfirm = false">{{ t('teacher.beta_tour_close') }}</button>
        </div>
      </form>
    </section>

    <button v-else-if="showReopen" type="button" class="btn btn-outline-secondary teacher-beta-guide__reopen" @click="reopen">
      {{ t('teacher.beta_checklist_reopen') }}
    </button>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import TeacherDialog from './TeacherDialog.vue'

const NEXT = {
  student: 'teacher.beta_checklist_student',
  assignment: 'teacher.beta_checklist_assignment',
  assessment: 'teacher.beta_checklist_assessment',
  ai_recite: 'teacher.beta_checklist_ai',
  feedback: 'teacher.beta_checklist_feedback',
}

export default {
  name: 'TeacherBetaGuide',
  components: { TeacherDialog },
  mixins: [i18nMixin],
  props: {
    checklist: { type: Object, default: null },
    teacherName: { type: String, default: '' },
  },
  emits: ['open', 'import', 'tour', 'update'],
  data() {
    const preferences = this.checklist?.preferences || {}
    return {
      busy: false,
      error: '',
      statusNote: '',
      localStep: null,
      welcomeDismissed: false,
      setupPaused: false,
      demoConfirm: false,
      demoResetConfirm: false,
      names: '',
      contexts: [
        { id: 'independent', label: 'teacher.beta_context_independent' },
        { id: 'tutor', label: 'teacher.beta_context_tutor' },
        { id: 'madrassah', label: 'teacher.beta_context_madrassah' },
        { id: 'academy', label: 'teacher.beta_context_academy' },
        { id: 'mosque', label: 'teacher.beta_context_mosque' },
        { id: 'school', label: 'teacher.beta_context_school' },
      ],
      sizes: [
        { id: '1_10', label: 'teacher.beta_size_1_10' },
        { id: '11_30', label: 'teacher.beta_size_11_30' },
        { id: '31_50', label: 'teacher.beta_size_31_50' },
        { id: '50_plus', label: 'teacher.beta_size_50_plus' },
      ],
      focuses: [
        { id: 'hifz', label: 'teacher.beta_focus_hifz' },
        { id: 'nazra', label: 'teacher.beta_focus_nazra' },
        { id: 'tajweed', label: 'teacher.beta_focus_tajweed' },
        { id: 'revision', label: 'teacher.beta_focus_revision' },
      ],
      form: {
        teaching_context: preferences.teaching_context || '',
        classroom_size: preferences.classroom_size || '',
        learning_focus: Array.isArray(preferences.learning_focus) ? [...preferences.learning_focus] : [],
      },
    }
  },
  computed: {
    setup() {
      return this.checklist?.setup || {}
    },
    step() {
      return this.localStep || (this.setup.step === 'done' ? 'explore' : (this.setup.step || 'preferences'))
    },
    realImports() {
      return this.checklist?.real_student_imports !== false
    },
    welcomeOpen() {
      return Boolean(this.setup.welcome) && !this.welcomeDismissed && !this.localStep
    },
    setupOpen() {
      if (this.setupPaused || this.welcomeOpen) return false
      if (this.localStep) return true
      return Boolean(this.setup.resume) && !this.setup.completed
    },
    showCard() {
      if (!this.checklist || this.welcomeOpen || this.setupOpen) return false
      if (this.checklist.dismissed) return false
      return Number(this.checklist.progress?.done || 0) < Number(this.checklist.progress?.total || 0)
    },
    showReopen() {
      if (!this.checklist || this.welcomeOpen || this.setupOpen || this.showCard) return false
      return Boolean(this.checklist.dismissed) || Number(this.checklist.progress?.done || 0) >= Number(this.checklist.progress?.total || 0)
    },
    doneCount() {
      return Number(this.checklist?.progress?.done || 0)
    },
    totalCount() {
      return Number(this.checklist?.progress?.total || 0)
    },
    progressPercent() {
      if (!this.totalCount) return 0
      return Math.round((this.doneCount / this.totalCount) * 100)
    },
    welcomeTitle() {
      const name = (this.teacherName || '').trim()
      return name ? this.t('teacher.beta_welcome_title', { name }) : this.t('teacher.beta_welcome_title_plain')
    },
    setupTitle() {
      if (this.step === 'students') return this.t('teacher.beta_setup_students_title')
      if (this.step === 'explore') return this.t('teacher.beta_setup_explore_title')
      return this.t('teacher.beta_setup_preferences_title')
    },
    stepLabel() {
      const index = this.step === 'students' ? 2 : (this.step === 'explore' ? 3 : 1)
      return this.t('teacher.beta_setup_step', { current: index, total: 3 })
    },
  },
  methods: {
    apply(checklist) {
      if (!checklist) return
      this.$emit('update', checklist)
      this.statusNote = ''
    },
    async post(url, body) {
      this.busy = true
      this.error = ''
      try {
        const { data } = await window.axios.post(url, body || {})
        this.apply(data?.checklist || null)
        return data
      } catch (error) {
        if (error?.response?.status === 401) {
          this.error = this.t('teacher.session_expired')
          return null
        }
        const message = error?.response?.data?.errors
          ? Object.values(error.response.data.errors).flat()[0]
          : ''
        this.error = message || this.t('teacher.action_failed')
        return null
      } finally {
        this.busy = false
      }
    },
    async chooseSetup() {
      this.welcomeDismissed = true
      this.setupPaused = false
      this.localStep = 'preferences'
      const saved = await this.post('/teacher/beta/setup', { action: 'welcome_setup' })
      if (!saved) this.localStep = null
    },
    async chooseExplore() {
      this.welcomeDismissed = true
      this.localStep = null
      await this.post('/teacher/beta/setup', { action: 'welcome_explore' })
    },
    pauseSetup() {
      this.setupPaused = true
      this.localStep = null
    },
    labelKey(id) {
      return NEXT[id] || 'teacher.beta_checklist_student'
    },
    openItem(item) {
      if (item?.id === 'feedback' && typeof window.mutqinOpenFeedback === 'function') {
        window.mutqinOpenFeedback({ type: 'suggestion' })
        return
      }
      this.$emit('open', item?.view || 'overview')
    },
    async saveCardPreferences() {
      const saved = await this.post('/teacher/beta/preferences', {
        teaching_context: this.form.teaching_context || null,
        classroom_size: this.form.classroom_size || null,
        learning_focus: this.form.learning_focus,
        stay: true,
      })
      if (saved) this.statusNote = this.t('teacher.beta_setup_saved')
    },
    async savePreferences() {
      const saved = await this.post('/teacher/beta/preferences', {
        teaching_context: this.form.teaching_context || null,
        classroom_size: this.form.classroom_size || null,
        learning_focus: this.form.learning_focus,
      })
      if (saved) this.localStep = 'students'
    },
    async skipPreferences() {
      const saved = await this.post('/teacher/beta/preferences', { skip: true })
      if (saved) this.localStep = 'students'
    },
    async skipStudents() {
      const saved = await this.post('/teacher/beta/setup', { action: 'skip_students' })
      if (saved) this.localStep = 'explore'
    },
    async saveNames() {
      const saved = await this.post('/teacher/beta/setup', { action: 'names', names: this.names })
      if (saved) {
        this.localStep = 'explore'
        this.statusNote = this.t('teacher.beta_setup_saved')
      }
    },
    async createDemo() {
      const saved = await this.post('/teacher/beta/setup', { action: 'demo' })
      if (saved) {
        this.demoConfirm = false
        this.localStep = 'explore'
        this.statusNote = this.t('teacher.beta_setup_demo_labelled')
      }
    },
    async finishSetup() {
      const saved = await this.post('/teacher/beta/setup', { action: 'explore_finish' })
      if (saved) this.localStep = null
    },
    async startTour() {
      const saved = await this.post('/teacher/beta/setup', { action: 'explore_finish' })
      if (!saved) return
      this.localStep = null
      this.$emit('tour')
    },
    back() {
      this.error = ''
      this.localStep = this.step === 'explore' ? 'students' : 'preferences'
    },
    async dismiss() {
      await this.post('/teacher/beta/setup', { action: 'dismiss' })
    },
    async reopen() {
      this.setupPaused = false
      await this.post('/teacher/beta/setup', { action: 'reopen' })
    },
    async resetDemo() {
      const saved = await this.post('/teacher/beta/demo/reset', {})
      if (saved) this.demoResetConfirm = false
    },
  },
}
</script>

<style scoped>
.teacher-beta-card {
  margin: 0 0 16px;
  border: 1px solid var(--teacher-line, #e7dfd4);
  border-radius: 16px;
  background: var(--teacher-surface, #fff);
  color: var(--teacher-text, #1f1a17);
  overflow: hidden;
}
.teacher-beta-card__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  padding: 18px 20px 12px;
}
.teacher-beta-card__intro { min-width: 0; }
.teacher-beta-card__kicker {
  margin: 0 0 4px;
  color: var(--teacher-accent-ink, #6f4a2e);
  font-size: 11px;
  font-weight: 650;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}
.teacher-beta-card h2 {
  margin: 0;
  font-size: 20px;
  font-weight: 650;
  line-height: 1.25;
}
.teacher-beta-card__lede,
.teacher-beta-card__hint,
.teacher-beta-guide__status { margin: 6px 0 0; color: var(--teacher-text-soft, #6d6258); font-size: 14px; line-height: 1.45; }
.teacher-beta-card__count {
  display: grid;
  justify-items: end;
  gap: 2px;
  margin: 0;
  min-width: 6.5rem;
  text-align: end;
}
.teacher-beta-card__count strong {
  font-size: 22px;
  font-weight: 650;
  font-variant-numeric: tabular-nums;
  line-height: 1.1;
}
.teacher-beta-card__count strong span,
.teacher-beta-card__count > span { color: var(--teacher-text-soft, #6d6258); font-size: 12px; font-weight: 550; }
.teacher-beta-card__bar {
  height: 6px;
  margin: 0 20px 12px;
  border-radius: 999px;
  background: color-mix(in srgb, var(--teacher-line, #e7dfd4) 80%, var(--teacher-surface, #fff));
  overflow: hidden;
}
.teacher-beta-card__bar span {
  display: block;
  height: 100%;
  background: var(--teacher-accent-ink, var(--accent, #6f4a2e));
}
.teacher-beta-card__steps {
  list-style: none;
  margin: 0;
  padding: 0 12px 4px;
  display: grid;
  gap: 4px;
}
.teacher-beta-card__steps button {
  display: grid;
  grid-template-columns: 28px minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-height: 44px;
  padding: 8px 10px;
  border: 1px solid transparent;
  border-radius: 12px;
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
}
.teacher-beta-card__steps button:hover,
.teacher-beta-card__steps button:focus-visible {
  background: var(--teacher-surface-hover, #f6f1ea);
}
.teacher-beta-card__steps li.is-next button {
  border-color: var(--teacher-line, #e7dfd4);
  background: var(--teacher-surface-soft, #fbf8f4);
}
.teacher-beta-card__steps li.is-done .teacher-beta-card__step-copy { color: var(--teacher-text-soft, #6d6258); }
.teacher-beta-card__mark {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border-radius: 999px;
  background: var(--teacher-accent-soft, #f3e6d8);
  color: var(--teacher-accent-ink, #6f4a2e);
  font-size: 12px;
  font-weight: 650;
}
.teacher-beta-card__steps li.is-done .teacher-beta-card__mark {
  background: color-mix(in srgb, var(--teacher-accent-ink, #6f4a2e) 16%, var(--teacher-surface, #fff));
}
.teacher-beta-card__step-copy { min-width: 0; font-size: 14px; font-weight: 550; line-height: 1.35; }
.teacher-beta-card__steps .bi-chevron-right { color: var(--teacher-text-soft, #6d6258); font-size: 14px; }
.teacher-beta-card__prefs {
  display: grid;
  gap: 12px;
  margin: 8px 12px 12px;
  padding: 14px;
  border: 1px solid var(--teacher-line, #e7dfd4);
  border-radius: 14px;
  background: color-mix(in srgb, var(--teacher-surface-soft, #fbf8f4) 70%, var(--teacher-surface, #fff));
}
.teacher-beta-card__prefs-head h3 { margin: 0; font-size: 15px; font-weight: 650; }
.teacher-beta-card__prefs-head p,
.teacher-beta-card__hint { margin: 4px 0 0; }
.teacher-beta-card__fields {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}
.teacher-beta-card__fields label,
.teacher-beta-card fieldset { display: grid; gap: 6px; margin: 0; min-width: 0; }
.teacher-beta-card__fields span,
.teacher-beta-card legend { font-size: 13px; font-weight: 650; }
.teacher-beta-card__focus { display: flex; flex-wrap: wrap; gap: 8px; }
.teacher-beta-card__chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 40px;
  padding: 0 12px;
  border: 1px solid var(--teacher-line, #e7dfd4);
  border-radius: 999px;
  background: var(--teacher-surface, #fff);
  font-size: 13px;
}
.teacher-beta-card__chip:has(input:checked) {
  border-color: var(--teacher-accent-ink, #6f4a2e);
  background: var(--teacher-accent-soft, #f3e6d8);
}
.teacher-beta-card__chip input { margin: 0; }
.teacher-beta-card__actions,
.teacher-beta-card__confirm,
.teacher-beta-guide__choices,
.teacher-beta-guide__form { display: flex; flex-wrap: wrap; gap: 8px; }
.teacher-beta-card__confirm {
  align-items: center;
  padding: 10px 12px;
  border-radius: 12px;
  background: var(--teacher-surface, #fff);
}
.teacher-beta-card__confirm p { margin: 0; flex: 1 1 16rem; font-size: 13px; }
.teacher-beta-card__alert,
.teacher-beta-card__saved { margin: 0; font-size: 13px; }
.teacher-beta-card__alert { color: var(--teacher-danger, #9b3b2f); }
.teacher-beta-card__saved { color: var(--teacher-accent-ink, #6f4a2e); }
.teacher-beta-guide__field,
.teacher-beta-guide__check { display: grid; gap: 0.25rem; }
.teacher-beta-guide__check { grid-template-columns: 1.25rem 1fr; align-items: center; min-height: 44px; }
.teacher-beta-guide__field select,
.teacher-beta-guide__field textarea,
.teacher-beta-card .btn,
.teacher-beta-guide .btn { min-height: 44px; }
.teacher-beta-guide__reopen { margin: 0 0 1rem; }
@media (max-width: 720px) {
  .teacher-beta-card__head,
  .teacher-beta-card__fields { display: grid; }
  .teacher-beta-card__count { justify-items: start; text-align: start; }
  .teacher-beta-card__actions,
  .teacher-beta-card__confirm { display: grid; }
  .teacher-beta-card__actions .btn,
  .teacher-beta-card__confirm .btn { width: 100%; }
}
</style>
