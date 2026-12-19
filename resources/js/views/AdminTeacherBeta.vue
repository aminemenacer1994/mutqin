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
      </div>
      <div class="admin-filter-tabs">
        <a class="billing-secondary-btn" :href="auth.growth_url">Growth</a>
        <a class="billing-secondary-btn is-active" :href="auth.page_url" aria-current="page">Private Beta</a>
      </div>
    </div>

    <section v-if="metrics" class="afb-analytics" aria-label="Private Beta analytics">
      <article class="afb-analytics__card"><span>Teachers</span><strong>{{ metrics.teachers }}</strong></article>
      <article class="afb-analytics__card"><span>Setup completed</span><strong>{{ metrics.onboarding_completed }}</strong><small>{{ percent(metrics.onboarding_completed, metrics.teachers) }} of teachers</small></article>
      <article class="afb-analytics__card"><span>Active in last 7 days</span><strong>{{ metrics.active_teachers_7d ?? 0 }}</strong></article>
      <article class="afb-analytics__card"><span>Students</span><strong>{{ metrics.students }}</strong></article>
      <article class="afb-analytics__card"><span>Assignments</span><strong>{{ metrics.assignments ?? 0 }}</strong></article>
      <article class="afb-analytics__card"><span>Teacher messages</span><strong>{{ metrics.messages ?? 0 }}</strong></article>
      <article class="afb-analytics__card"><span>AI Recite checks today</span><strong>{{ metrics.ai_used_today ?? 0 }}</strong><small>Daily limit: {{ limits?.ai_recite_daily_limit ?? '—' }} per teacher</small></article>
      <article class="afb-analytics__card"><span>Beta days remaining</span><strong>{{ metrics.days_remaining ?? '—' }}</strong></article>
    </section>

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
    };
  },
  mounted() {
    this.load();
  },
  methods: {
    apiBase() {
      return this.auth.api_url || '/api/admin/teacher-beta';
    },
    percent(value, total) {
      const count = Number(total || 0);
      return count ? `${Math.round((Number(value || 0) / count) * 100)}%` : '—';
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
.admin-teacher-beta-page .afb-analytics {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 0.65rem;
  margin: 1rem 0;
}
.admin-teacher-beta-page .afb-analytics__card {
  display: grid;
  gap: 0.35rem;
  min-width: 0;
  padding: 0.9rem 1rem;
  border: 1px solid var(--border);
  border-radius: 12px;
  background: var(--surface-strong);
}
.admin-teacher-beta-page .afb-analytics__card span,
.admin-teacher-beta-page .afb-analytics__card small { color: var(--text-muted); font-size: 0.82rem; }
.admin-teacher-beta-page .afb-analytics__card strong { font-size: 1.5rem; font-variant-numeric: tabular-nums; }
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
  .admin-teacher-beta-page .afb-analytics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
