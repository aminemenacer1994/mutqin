<template>
  <div class="hifz-examination workspace-shell" data-examination-ui="v1">
    <header class="hifz-examination__header">
      <p class="hifz-examination__badge">{{ t('teacher.activity_hifz_examination') }}</p>
      <h1 class="hifz-examination__title">{{ t('memorisation.examination.heading') }}</h1>
      <p v-if="error" class="hifz-examination__alert" role="alert">{{ error }}</p>
      <p v-else-if="loading" class="hifz-examination__status" role="status">{{ t('memorisation.examination.loading') }}</p>
    </header>

    <section v-if="examination && !loading" class="hifz-examination__body">
      <p class="hifz-examination__progress">{{ t('memorisation.examination.progress', { done: examination.completed_question_count, total: examination.question_count }) }}</p>
      <article v-for="question in examination.questions" :key="question.id" class="hifz-examination__question">
        <header class="hifz-examination__question-head">
          <strong>{{ t('memorisation.examination.question', { n: question.position }) }}</strong>
          <span class="hifz-examination__mode">{{ t(`teacher.examination_mode_${question.mode}`) }}</span>
        </header>
        <div class="hifz-examination__question-body">
          <p>{{ t('memorisation.examination.passage', { surah: question.surah, from: question.ayah, to: question.end_ayah }) }}</p>
          <div v-if="showsPromptMushaf(question)" class="hifz-examination__mushaf">
            <p class="hifz-examination__hint">{{ t('memorisation.examination.mushaf_prompt') }}</p>
            <TeacherMushafMarkingWorkspace
              interaction-mode="reading"
              page-layout-mode="one"
              :surah="Number(question.surah)"
              :ayah-from="Number(question.ayah)"
              :ayah-to="Number(question.end_ayah || question.ayah)"
            />
          </div>
          <p v-if="question.answered_at" class="hifz-examination__answered">{{ t('memorisation.examination.answered') }}</p>
          <button
            v-else
            type="button"
            class="btn btn-primary"
            :disabled="saving"
            @click="markAnswered(question)"
          >
            {{ t('memorisation.examination.mark_done') }}
          </button>
        </div>
      </article>
      <div class="hifz-examination__footer">
        <a v-if="dashboardUrl" class="btn btn-outline-secondary" :href="dashboardUrl">{{ t('memorisation.examination.back') }}</a>
        <button type="button" class="btn btn-primary" :disabled="saving || !canSubmit" @click="submitExamination">
          {{ t('memorisation.examination.submit') }}
        </button>
      </div>
    </section>
  </div>
</template>

<script>
import { i18nMixin } from '../mixins/i18nMixin'
import TeacherMushafMarkingWorkspace from '../components/teacher/TeacherMushafMarkingWorkspace.vue'

export default {
  name: 'HifzExamination',
  components: { TeacherMushafMarkingWorkspace },
  mixins: [i18nMixin],
  props: {
    auth: { type: Object, default: () => ({}) },
  },
  data() {
    return {
      loading: true,
      saving: false,
      error: '',
      examination: null,
      recipientId: null,
    }
  },
  computed: {
    dashboardUrl() {
      return this.auth?.dashboard_url || '/dashboard'
    },
    canSubmit() {
      if (!this.examination) return false
      return Number(this.examination.completed_question_count) >= Number(this.examination.question_count)
    },
  },
  mounted() {
    const params = new URLSearchParams(window.location.search)
    this.recipientId = params.get('assignment_recipient')
    if (!this.recipientId) {
      this.error = this.t('memorisation.examination.missing_recipient')
      this.loading = false
      return
    }
    this.loadExamination()
  },
  methods: {
    showsPromptMushaf(question) {
      if (!question || question.mode === 'mushaf_hide') return false
      const surah = Number(question.surah)
      const ayah = Number(question.ayah)
      return Number.isInteger(surah) && surah >= 1 && Number.isInteger(ayah) && ayah >= 1
    },
    async loadExamination() {
      this.loading = true
      this.error = ''
      try {
        const response = await window.axios.get(`/api/me/assignments/${this.recipientId}/examination`)
        this.examination = response.data?.examination || null
      } catch (err) {
        this.error = err?.response?.data?.message || this.t('memorisation.examination.load_error')
      } finally {
        this.loading = false
      }
    },
    async markAnswered(question) {
      this.saving = true
      try {
        const response = await window.axios.post(`/api/me/examination/questions/${question.id}/answer`, {
          completed: true,
          fluency: 'sound',
        })
        const updated = response.data?.question
        if (updated && this.examination?.questions) {
          this.examination.questions = this.examination.questions.map((row) => (row.id === updated.id ? updated : row))
          this.examination.completed_question_count = this.examination.questions.filter((row) => row.answered_at).length
        }
      } catch (err) {
        this.error = err?.response?.data?.message || this.t('memorisation.examination.save_error')
      } finally {
        this.saving = false
      }
    },
    async submitExamination() {
      this.saving = true
      try {
        const response = await window.axios.post(`/api/me/assignments/${this.recipientId}/examination/submit`)
        this.examination = response.data?.examination || this.examination
      } catch (err) {
        this.error = err?.response?.data?.message || this.t('memorisation.examination.submit_error')
      } finally {
        this.saving = false
      }
    },
  },
}
</script>

<style scoped>
.hifz-examination {
  width: min(100%, 52rem);
  margin: 0 auto;
  padding: clamp(1rem, 3vw, 1.75rem) clamp(0.9rem, 3vw, 1.5rem) 2.5rem;
  color: var(--text);
  font-family: var(--font-ui);
}
.hifz-examination__header {
  display: grid;
  gap: 0.45rem;
  margin-bottom: 1.25rem;
}
.hifz-examination__badge {
  margin: 0;
  color: var(--text-muted);
  font-size: 0.75rem;
  font-weight: 650;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}
.hifz-examination__title {
  margin: 0;
  font-size: clamp(1.45rem, 3vw, 1.9rem);
  line-height: 1.2;
}
.hifz-examination__alert,
.hifz-examination__status,
.hifz-examination__progress,
.hifz-examination__hint {
  margin: 0;
  color: var(--text-muted);
}
.hifz-examination__alert {
  padding: 0.75rem 0.9rem;
  border: 1px solid color-mix(in srgb, var(--danger) 35%, var(--border));
  border-radius: 12px;
  background: var(--danger-soft);
  color: var(--danger-strong, var(--danger));
}
.hifz-examination__body {
  display: grid;
  gap: 0.9rem;
}
.hifz-examination__question {
  border: 1px solid var(--border);
  border-radius: 16px;
  background: var(--surface);
  overflow: hidden;
}
.hifz-examination__question-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.75rem;
  padding: 0.85rem 1rem;
  border-bottom: 1px solid var(--border);
  background: var(--surface-soft);
}
.hifz-examination__mode {
  padding: 0.2rem 0.55rem;
  border-radius: 999px;
  background: var(--accent-light);
  color: var(--accent);
  font-size: 0.75rem;
  font-weight: 650;
}
.hifz-examination__question-body {
  display: grid;
  gap: 0.75rem;
  padding: 1rem;
}
.hifz-examination__answered {
  margin: 0;
  color: var(--success);
  font-weight: 650;
}
.hifz-examination__footer {
  display: flex;
  flex-wrap: wrap;
  gap: 0.65rem;
  margin-top: 0.35rem;
}
.hifz-examination__footer .btn {
  min-height: 44px;
}
@media (max-width: 575.98px) {
  .hifz-examination__footer .btn {
    flex: 1 1 100%;
  }
}
</style>