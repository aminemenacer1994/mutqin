<template>
  <section v-if="checklist" class="teacher-beta-checklist" aria-labelledby="teacher-beta-checklist-title">
    <template v-if="collapsed">
      <button type="button" class="teacher-beta-checklist__reopen" @click="collapsed = false">
        {{ t('teacher.beta_checklist_reopen') }}
      </button>
    </template>
    <template v-else>
      <p class="teacher-beta-checklist__kicker">{{ t('teacher.private_beta_badge') }}</p>
      <h2 id="teacher-beta-checklist-title">{{ welcome }}</h2>
      <p>{{ t('teacher.beta_checklist_lede') }}</p>
      <p class="teacher-beta-checklist__progress">
        {{ t('teacher.beta_checklist_progress', { done: checklist.progress.done, total: checklist.progress.total }) }}
      </p>
      <ol>
        <li v-for="item in checklist.items" :key="item.id" :class="{ 'is-done': item.done }">
          <button type="button" @click="openItem(item)">
            <span aria-hidden="true">{{ item.done ? '✓' : '○' }}</span>
            {{ t(labelKey(item.id)) }}
          </button>
        </li>
      </ol>
      <div class="teacher-beta-checklist__actions">
        <button v-if="checklist.demo" type="button" @click="resetDemo">{{ t('teacher.beta_checklist_demo_reset') }}</button>
        <button type="button" @click="dismiss">{{ t('teacher.beta_checklist_dismiss') }}</button>
      </div>
      <form class="teacher-beta-checklist__prefs" @submit.prevent="savePreferences">
        <h3>{{ t('teacher.beta_preferences_title') }}</h3>
        <select v-model="form.teaching_context">
          <option value="independent">Independent teacher</option>
          <option value="tutor">Private tutor</option>
          <option value="madrassah">Madrassah</option>
          <option value="academy">Qur'an academy</option>
          <option value="mosque">Mosque</option>
          <option value="school">School or institution</option>
        </select>
        <select v-model="form.classroom_size">
          <option value="1_10">1–10</option>
          <option value="11_30">11–30</option>
          <option value="31_50">31–50</option>
          <option value="50_plus">50+</option>
        </select>
        <label v-for="focus in focuses" :key="focus" class="teacher-beta-checklist__focus">
          <input v-model="form.learning_focus" type="checkbox" :value="focus" />
          <span>{{ focus }}</span>
        </label>
        <button type="submit">{{ t('teacher.beta_preferences_save') }}</button>
      </form>
    </template>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'

const LABELS = {
  student: 'teacher.beta_checklist_student',
  assignment: 'teacher.beta_checklist_assignment',
  assessment: 'teacher.beta_checklist_assessment',
  ai_recite: 'teacher.beta_checklist_ai',
  feedback: 'teacher.beta_checklist_feedback',
}

export default {
  name: 'TeacherBetaChecklist',
  mixins: [i18nMixin],
  props: {
    checklist: { type: Object, default: null },
    teacherName: { type: String, default: '' },
    forceOpen: { type: Boolean, default: false },
  },
  emits: ['open'],
  data() {
    return {
      focuses: ['hifz', 'nazra', 'tajweed', 'revision'],
      collapsed: Boolean(this.checklist?.dismissed) && !this.forceOpen,
      form: {
        teaching_context: this.checklist?.preferences?.teaching_context || 'independent',
        classroom_size: this.checklist?.preferences?.classroom_size || '1_10',
        learning_focus: this.checklist?.preferences?.learning_focus || [],
      },
    }
  },
  computed: {
    welcome() {
      const name = (this.teacherName || '').trim()
      return name !== ''
        ? this.t('teacher.beta_checklist_welcome', { name })
        : this.t('teacher.beta_checklist_lede')
    },
  },
  methods: {
    labelKey(id) {
      return LABELS[id] || 'teacher.beta_checklist_student'
    },
    openItem(item) {
      if (item.id === 'feedback' && typeof window.mutqinOpenFeedback === 'function') {
        window.mutqinOpenFeedback({ type: 'suggestion' })
        return
      }
      this.$emit('open', item.view || 'overview')
    },
    post(url, body) {
      return window.axios.post(url, body || {})
    },
    async dismiss() {
      await this.post('/teacher/beta/checklist/dismiss')
      this.collapsed = true
    },
    async resetDemo() {
      await this.post('/teacher/beta/demo/reset')
      window.location.reload()
    },
    async savePreferences() {
      await this.post('/teacher/beta/preferences', {
        teaching_context: this.form.teaching_context,
        classroom_size: this.form.classroom_size,
        learning_focus: this.form.learning_focus,
      })
    },
  },
}
</script>

<style scoped>
.teacher-beta-checklist {
  margin: 0 0 1.25rem;
  padding: 1rem 1.1rem;
  border-radius: 16px;
  border: 1px solid color-mix(in srgb, var(--accent, #8b5e3c) 28%, var(--border, #e7dfd4));
  background: color-mix(in srgb, var(--accent, #8b5e3c) 8%, var(--surface, #fffdfb));
  color: var(--text, #1f1a17);
}
.teacher-beta-checklist__kicker {
  margin: 0 0 0.35rem;
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}
.teacher-beta-checklist h2,
.teacher-beta-checklist p { margin: 0 0 0.45rem; }
.teacher-beta-checklist ol { margin: 0.4rem 0 0.8rem; padding: 0; list-style: none; display: grid; gap: 0.35rem; }
.teacher-beta-checklist li button,
.teacher-beta-checklist__actions button,
.teacher-beta-checklist__reopen,
.teacher-beta-checklist__prefs button {
  min-height: 44px;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
}
.teacher-beta-checklist li.is-done button { color: var(--muted, #6d6258); text-decoration: line-through; }
.teacher-beta-checklist__actions { display: flex; flex-wrap: wrap; gap: 0.75rem; }
.teacher-beta-checklist__prefs { display: grid; gap: 0.45rem; margin-top: 0.8rem; }
.teacher-beta-checklist__prefs select {
  min-height: 44px;
  border-radius: 10px;
  border: 1px solid var(--border, #e7dfd4);
  background: var(--surface, #fff);
  color: inherit;
}
.teacher-beta-checklist button:focus-visible,
.teacher-beta-checklist select:focus-visible {
  outline: 2px solid var(--accent-strong, #6f4a2e);
  outline-offset: 2px;
}
</style>
