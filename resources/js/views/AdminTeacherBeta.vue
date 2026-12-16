<template>
  <main id="mainContent" class="shell admin-page admin-teacher-beta-page" tabindex="-1">
    <div class="admin-page-head">
      <div>
        <span class="profile-kicker">{{ t('admin.kicker') }}</span>
        <h1>{{ t('admin.teacher_beta.title') }}</h1>
        <p>{{ t('admin.teacher_beta.description') }}</p>
        <p v-if="limits" class="afb-metrics-inline">
          {{ limits.ai_recite_daily_limit }} AI Recite / teacher / day · {{ limits.max_teachers }} teacher limit
        </p>
        <p v-if="metrics" class="afb-metrics-inline">
          {{ metrics.teachers }} teachers · {{ metrics.onboarding_completed }} finished setup ·
          {{ metrics.students }} students · {{ metrics.assignments ?? 0 }} assignments ·
          {{ metrics.messages ?? 0 }} messages · {{ metrics.feedback }} feedback
          <template v-if="metrics.days_remaining !== null"> · {{ metrics.days_remaining }} days left</template>
        </p>
      </div>
      <div class="admin-filter-tabs">
        <a class="billing-secondary-btn" :href="auth.dashboard_url">{{ t('admin.dashboard') }}</a>
        <a class="billing-secondary-btn" :href="auth.feedback_url">{{ t('admin.feedback.title') }}</a>
      </div>
    </div>

    <section v-if="limits" class="afb-toolbar">
      <label class="afb-field">
        <span>{{ t('admin.teacher_beta.max_teachers') }}</span>
        <input v-model.number="settings.max_teachers" type="number" min="1" max="500" class="afb-input" />
      </label>
      <label class="afb-field">
        <span>{{ t('admin.teacher_beta.ai_limit') }}</span>
        <input v-model.number="settings.ai_daily_limit" type="number" min="0" class="afb-input" />
      </label>
      <label class="afb-field">
        <input v-model="settings.active" type="checkbox" />
        <span>{{ t('admin.teacher_beta.active') }}</span>
      </label>
      <label class="afb-field">
        <input v-model="settings.real_student_imports" type="checkbox" />
        <span>{{ t('admin.teacher_beta.real_imports') }}</span>
      </label>
      <div class="afb-toolbar__actions">
        <button type="button" class="afb-btn" :disabled="busy" @click="saveSettings">
          {{ t('admin.teacher_beta.save_settings') }}
        </button>
      </div>
    </section>

    <div v-if="flash" class="afb-flash" role="status">{{ flash }}</div>
    <div v-if="loading" class="afb-state" role="status">{{ t('admin.teacher_beta.loading') }}</div>
    <div v-else-if="error" class="afb-state afb-state--error" role="alert">{{ error }}</div>

    <section v-else class="afb-panel">
      <div class="afb-table-wrap">
        <table class="afb-table">
          <thead>
            <tr>
              <th>{{ t('admin.teacher_beta.email') }}</th>
              <th>{{ t('admin.teacher_beta.students') }}</th>
              <th>{{ t('admin.teacher_beta.ai_today') }}</th>
              <th>{{ t('admin.teacher_beta.onboarding') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!teachers.length">
              <td colspan="4">{{ t('admin.teacher_beta.empty') }}</td>
            </tr>
            <tr v-for="row in teachers" :key="row.id">
              <td>
                <strong>{{ row.name || row.email }}</strong>
                <div class="text-muted small">{{ row.email }}</div>
              </td>
              <td>{{ row.student_count ?? 0 }}</td>
              <td>
                <span v-if="row.ai_recite_usage">
                  {{ row.ai_recite_usage.daily_used }}/{{ row.ai_recite_usage.daily_limit ?? '—' }}
                </span>
                <span v-else>—</span>
              </td>
              <td>{{ row.onboarding?.status || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </main>
</template>

<script>
import { i18nMixin } from '../mixins/i18nMixin';
import {
  FEEDBACK_LIVE_POLL_MS,
  FEEDBACK_SUBMITTED_EVENT,
  fetchFeedbackSync,
} from '../scripts/admin/feedbackLiveSync';

export default {
  name: 'AdminTeacherBeta',
  mixins: [i18nMixin],
  props: {
    auth: { type: Object, required: true },
  },
  data() {
    return {
      loading: true,
      busy: false,
      error: '',
      flash: '',
      teachers: [],
      limits: null,
      metrics: null,
      settings: { ai_daily_limit: 5, active: true, real_student_imports: false, max_teachers: 50 },
      feedbackSyncCursor: 0,
      feedbackSyncTimer: null,
    };
  },
  mounted() {
    this.load().then(() => this.startFeedbackMetricSync());
    this.onFeedbackSubmitted = () => this.pollFeedbackMetricSync();
    this.onFeedbackVisibility = () => {
      if (document.visibilityState === 'visible') this.pollFeedbackMetricSync();
    };
  },
  beforeUnmount() {
    this.stopFeedbackMetricSync();
  },
  methods: {
    startFeedbackMetricSync() {
      this.stopFeedbackMetricSync();
      if (typeof document === 'undefined') return;
      document.addEventListener('visibilitychange', this.onFeedbackVisibility);
      window.addEventListener(FEEDBACK_SUBMITTED_EVENT, this.onFeedbackSubmitted);
      this.feedbackSyncTimer = window.setInterval(() => this.pollFeedbackMetricSync(), FEEDBACK_LIVE_POLL_MS);
    },
    stopFeedbackMetricSync() {
      if (this.feedbackSyncTimer) {
        window.clearInterval(this.feedbackSyncTimer);
        this.feedbackSyncTimer = null;
      }
      if (typeof document !== 'undefined') {
        document.removeEventListener('visibilitychange', this.onFeedbackVisibility);
      }
      if (typeof window !== 'undefined') {
        window.removeEventListener(FEEDBACK_SUBMITTED_EVENT, this.onFeedbackSubmitted);
      }
    },
    async pollFeedbackMetricSync() {
      if (typeof document !== 'undefined' && document.visibilityState === 'hidden') return;
      try {
        const data = await fetchFeedbackSync(this.feedbackSyncCursor);
        if (!data) return;
        if (typeof data.latest_id === 'number') {
          this.feedbackSyncCursor = Math.max(this.feedbackSyncCursor, data.latest_id);
        }
        if (this.metrics && typeof data.total === 'number') {
          this.metrics = { ...this.metrics, feedback: data.total };
        }
      } catch (_) {
        /* ignore */
      }
    },
    apiBase() {
      return this.auth.api_url || '/api/admin/teacher-beta';
    },
    async load() {
      this.loading = true;
      this.error = '';
      try {
        const { data } = await window.axios.get(this.apiBase());
        this.teachers = data.teachers || [];
        this.limits = data.limits || null;
        this.metrics = data.metrics || null;
        if (data.limits) {
          this.settings.ai_daily_limit = data.limits.ai_recite_daily_limit;
          this.settings.max_teachers = data.limits.max_teachers || 50;
          this.settings.real_student_imports = Boolean(data.limits.real_student_imports);
          this.settings.active = data.window?.active !== false;
        }
      } catch {
        this.error = this.t('admin.teacher_beta.load_error');
      } finally {
        this.loading = false;
      }
    },
    async saveSettings() {
      this.busy = true;
      try {
        await window.axios.put(`${this.apiBase()}/settings`, this.settings);
        await this.load();
      } catch (error) {
        this.error = error?.response?.data?.message || this.t('admin.teacher_beta.load_error');
      } finally {
        this.busy = false;
      }
    },
  },
};
</script>

<style scoped>
.admin-teacher-beta-page .afb-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}
.admin-teacher-beta-page .afb-table {
  min-width: 36rem;
}
@media (max-width: 720px) {
  .admin-teacher-beta-page .admin-page-head,
  .admin-teacher-beta-page .admin-filter-tabs,
  .admin-teacher-beta-page .afb-toolbar {
    display: grid;
    gap: 0.75rem;
  }
  .admin-teacher-beta-page .afb-toolbar__actions .afb-btn {
    width: 100%;
    min-height: 44px;
  }
}
</style>
