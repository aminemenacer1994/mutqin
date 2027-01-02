<template>
  <main id="mainContent" class="shell admin-page admin-teacher-beta-page" tabindex="-1">
    <header class="atb-hero">
      <div class="atb-hero__copy">
        <div class="atb-hero__meta">
          <span class="profile-kicker">{{ t('admin.kicker') }}</span>
          <span v-if="windowState" class="atb-pill" :data-tone="windowOpen ? 'open' : 'closed'">
            {{ windowOpen ? t('admin.teacher_beta.status_open') : t('admin.teacher_beta.status_closed') }}
          </span>
          <span v-if="metrics?.days_remaining != null" class="atb-pill" data-tone="quiet">
            {{ t('admin.teacher_beta.days_left', { n: metrics.days_remaining }) }}
          </span>
        </div>
        <h1>{{ t('admin.teacher_beta.analytics_title') }}</h1>
        <p>{{ t('admin.teacher_beta.description') }}</p>
      </div>
      <div class="atb-hero__actions">
        <nav class="atb-tabs" :aria-label="t('admin.teacher_beta.nav_label')">
          <a class="atb-tab" href="/admin/beta-teachers">Beta teachers</a>
          <a class="atb-tab" :href="auth.growth_url">{{ t('admin.teacher_beta.growth') }}</a>
          <a class="atb-tab is-active" :href="auth.page_url" aria-current="page">{{ t('admin.teacher_beta.analytics_title') }}</a>
        </nav>
        <button type="button" class="atb-btn atb-btn--ghost" :disabled="loading || busy" @click="load({ quiet: Boolean(metrics) })">
          {{ refreshing ? t('admin.teacher_beta.refreshing') : t('admin.teacher_beta.refresh') }}
        </button>
      </div>
    </header>

    <div v-if="flash" class="atb-flash" role="status">{{ flash }}</div>
    <div v-if="error && metrics" class="atb-flash atb-flash--error" role="alert">{{ error }}</div>

    <div v-if="loading && !metrics" class="atb-skeleton" aria-hidden="true">
      <div class="atb-metrics">
        <span v-for="index in 4" :key="index"></span>
      </div>
      <span class="atb-skeleton__panel"></span>
      <span class="atb-skeleton__panel atb-skeleton__panel--tall"></span>
    </div>
    <div v-else-if="error && !metrics" class="atb-state atb-state--error" role="alert">
      <p>{{ error }}</p>
      <button type="button" class="atb-btn" @click="load()">{{ t('admin.teacher_beta.retry') }}</button>
    </div>

    <template v-else>
      <section class="atb-range" aria-labelledby="atb-range-title">
        <h2 id="atb-range-title" class="visually-hidden">{{ t('admin.teacher_beta.analytics_title') }}</h2>
        <label class="atb-field">
          <span>{{ t('admin.teacher_beta.date_from') }}</span>
          <input v-model="rangeFrom" type="date" class="atb-input" />
        </label>
        <label class="atb-field">
          <span>{{ t('admin.teacher_beta.date_to') }}</span>
          <input v-model="rangeTo" type="date" class="atb-input" />
        </label>
        <button type="button" class="atb-btn" :disabled="loading || busy" @click="load()">
          {{ t('admin.teacher_beta.apply_range') }}
        </button>
        <p class="atb-range__note">{{ t('admin.teacher_beta.timezone_note') }}</p>
      </section>

      <section v-if="analyticsMetrics" class="atb-metrics" :aria-label="t('admin.teacher_beta.analytics')">
        <article v-for="card in metricCards" :key="card.key" class="atb-metric">
          <span>{{ card.label }}</span>
          <strong>{{ card.value }}</strong>
          <small v-if="card.hint">{{ card.hint }}</small>
        </article>
      </section>

      <section v-if="funnelSteps.length" class="atb-panel" aria-labelledby="atb-funnel-title">
        <header class="atb-panel__head">
          <h2 id="atb-funnel-title">{{ t('admin.teacher_beta.funnel_title') }}</h2>
        </header>
        <ol class="atb-funnel">
          <li v-for="step in funnelSteps" :key="step.key">
            <span>{{ step.label }}</span>
            <strong>{{ step.value }}</strong>
          </li>
        </ol>
      </section>

      <section v-if="retentionCohorts.length" class="atb-panel" aria-labelledby="atb-retention-title">
        <header class="atb-panel__head">
          <h2 id="atb-retention-title">{{ t('admin.teacher_beta.retention_title') }}</h2>
        </header>
        <ul class="atb-rows">
          <li v-for="cohort in retentionCohorts" :key="cohort.week_start">
            <span>{{ t('admin.teacher_beta.retention_week', { date: cohort.week_start }) }}</span>
            <span>{{ t('admin.teacher_beta.retention_day7') }}: {{ retentionLabel(cohort.day7) }}</span>
            <span>{{ t('admin.teacher_beta.retention_day14') }}: {{ retentionLabel(cohort.day14) }}</span>
          </li>
        </ul>
      </section>

      <section v-if="healthRows.length" class="atb-panel" aria-labelledby="atb-health-title">
        <header class="atb-panel__head">
          <h2 id="atb-health-title">{{ t('admin.teacher_beta.health_title') }}</h2>
        </header>
        <ul class="atb-rows">
          <li v-for="row in healthRows" :key="row.key">
            <span>{{ row.label }}</span>
            <strong>{{ row.value }}</strong>
          </li>
        </ul>
      </section>

      <section v-if="limits" class="atb-panel" aria-labelledby="atb-settings-title">
        <header class="atb-panel__head">
          <div>
            <h2 id="atb-settings-title">{{ t('admin.teacher_beta.settings') }}</h2>
            <p>{{ t('admin.teacher_beta.settings_lede') }}</p>
          </div>
        </header>
        <form class="atb-settings" @submit.prevent="saveSettings">
          <label class="atb-field">
            <span>{{ t('admin.teacher_beta.ai_limit') }}</span>
            <input v-model.number="settings.ai_daily_limit" type="number" min="0" max="100" class="atb-input" />
          </label>
          <label class="atb-field">
            <span>{{ t('admin.teacher_beta.starts_at') }}</span>
            <input v-model="settings.starts_at" type="date" class="atb-input" />
          </label>
          <label class="atb-field">
            <span>{{ t('admin.teacher_beta.ends_at') }}</span>
            <input v-model="settings.ends_at" type="date" class="atb-input" :min="settings.starts_at || undefined" />
          </label>
          <div class="atb-settings__toggles">
            <label class="atb-toggle">
              <input v-model="settings.active" type="checkbox" />
              <span>
                <strong>{{ t('admin.teacher_beta.active') }}</strong>
                <small>{{ t('admin.teacher_beta.active_hint') }}</small>
              </span>
            </label>
            <label class="atb-toggle">
              <input v-model="settings.real_student_imports" type="checkbox" />
              <span>
                <strong>{{ t('admin.teacher_beta.real_imports') }}</strong>
                <small>{{ t('admin.teacher_beta.real_imports_hint') }}</small>
              </span>
            </label>
          </div>
          <div class="atb-settings__actions">
            <button type="submit" class="atb-btn" :disabled="busy">
              {{ busy ? t('admin.teacher_beta.saving') : t('admin.teacher_beta.save_settings') }}
            </button>
          </div>
        </form>
      </section>

      <section class="atb-panel" aria-labelledby="atb-roster-title">
        <header class="atb-panel__head atb-panel__head--split">
          <div>
            <h2 id="atb-roster-title">{{ t('admin.teacher_beta.roster') }}</h2>
            <p>{{ rosterSummary }}</p>
          </div>
          <div class="atb-filters">
            <label class="atb-field atb-field--search">
              <span class="visually-hidden">{{ t('admin.teacher_beta.search') }}</span>
              <input
                v-model.trim="query"
                type="search"
                class="atb-input"
                :placeholder="t('admin.teacher_beta.search_placeholder')"
              />
            </label>
            <label class="atb-field">
              <span class="visually-hidden">{{ t('admin.teacher_beta.filter_onboarding') }}</span>
              <select v-model="onboardingFilter" class="atb-input">
                <option value="">{{ t('admin.teacher_beta.all_onboarding') }}</option>
                <option v-for="status in onboardingStatuses" :key="status" :value="status">
                  {{ onboardingLabel(status) }}
                </option>
              </select>
            </label>
          </div>
        </header>

        <div v-if="!teachers.length" class="atb-state">{{ t('admin.teacher_beta.empty') }}</div>
        <div v-else-if="!filteredTeachers.length" class="atb-state">{{ t('admin.teacher_beta.empty_filtered') }}</div>
        <template v-else>
          <div class="atb-table-wrap">
            <table class="atb-table">
              <thead>
                <tr>
                  <th>{{ t('admin.teacher_beta.teacher') }}</th>
                  <th>{{ t('admin.teacher_beta.students') }}</th>
                  <th>{{ t('admin.teacher_beta.ai_today') }}</th>
                  <th>{{ t('admin.teacher_beta.last_active') }}</th>
                  <th>{{ t('admin.teacher_beta.onboarding') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in filteredTeachers" :key="row.id">
                  <td>
                    <div class="atb-person">
                      <span class="atb-avatar" aria-hidden="true">{{ initials(row) }}</span>
                      <span>
                        <strong>{{ row.name || row.email }}</strong>
                        <small>{{ row.email }}</small>
                      </span>
                    </div>
                  </td>
                  <td class="atb-num">{{ row.student_count ?? 0 }}</td>
                  <td>
                    <div class="atb-usage">
                      <span>{{ usageLabel(row) }}</span>
                      <span class="atb-meter" aria-hidden="true">
                        <span :style="{ width: usagePercent(row) }"></span>
                      </span>
                    </div>
                  </td>
                  <td class="atb-muted">{{ lastActiveLabel(row) }}</td>
                  <td>
                    <span class="atb-status" :data-status="onboardingStatus(row)">{{ onboardingLabel(onboardingStatus(row)) }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="atb-cards">
            <article v-for="row in filteredTeachers" :key="`card-${row.id}`" class="atb-card">
              <header>
                <div class="atb-person">
                  <span class="atb-avatar" aria-hidden="true">{{ initials(row) }}</span>
                  <span>
                    <strong>{{ row.name || row.email }}</strong>
                    <small>{{ row.email }}</small>
                  </span>
                </div>
                <span class="atb-status" :data-status="onboardingStatus(row)">{{ onboardingLabel(onboardingStatus(row)) }}</span>
              </header>
              <dl>
                <div>
                  <dt>{{ t('admin.teacher_beta.students') }}</dt>
                  <dd>{{ row.student_count ?? 0 }}</dd>
                </div>
                <div>
                  <dt>{{ t('admin.teacher_beta.ai_today') }}</dt>
                  <dd>{{ usageLabel(row) }}</dd>
                </div>
                <div>
                  <dt>{{ t('admin.teacher_beta.last_active') }}</dt>
                  <dd>{{ lastActiveLabel(row) }}</dd>
                </div>
              </dl>
            </article>
          </div>
        </template>
      </section>
    </template>
  </main>
</template>

<script>
import { i18nMixin } from '../mixins/i18nMixin';
import { formatRelativeTime, unwrapLocale } from '../utils/i18nFormat';

const ONBOARDING_STATUSES = ['completed', 'in_progress', 'pending', 'dismissed'];

export default {
  name: 'AdminTeacherBeta',
  mixins: [i18nMixin],
  props: {
    auth: { type: Object, required: true },
  },
  data() {
    return {
      loading: true,
      refreshing: false,
      busy: false,
      error: '',
      flash: '',
      query: '',
      onboardingFilter: '',
      teachers: [],
      limits: null,
      metrics: null,
      windowState: null,
      analytics: null,
      rangeFrom: '',
      rangeTo: '',
      settings: {
        ai_daily_limit: 5,
        active: true,
        real_student_imports: false,
        starts_at: '',
        ends_at: '',
      },
    };
  },
  computed: {
    windowOpen() {
      return this.windowState?.active !== false && this.settings.active !== false;
    },
    onboardingStatuses() {
      return ONBOARDING_STATUSES;
    },
    analyticsMetrics() {
      return this.analytics?.metrics || null;
    },
    metricCards() {
      const metrics = this.analyticsMetrics || {};
      const cost = metrics.estimated_ai_cost || {};
      const costValue = cost.pricing_status === 'missing' || cost.amount == null
        ? this.t('admin.teacher_beta.cost_missing')
        : `$${Number(cost.amount).toFixed(2)}`;
      return [
        { key: 'invited', label: this.t('admin.teacher_beta.metric_invited'), value: metrics.invited ?? 0 },
        { key: 'activated', label: this.t('admin.teacher_beta.metric_activated'), value: metrics.activated ?? 0 },
        { key: 'active', label: this.t('admin.teacher_beta.metric_active_week'), value: metrics.active_this_week ?? 0 },
        { key: 'cost', label: this.t('admin.teacher_beta.metric_ai_cost'), value: costValue },
      ];
    },
    funnelSteps() {
      const funnel = this.analytics?.funnel || {};
      return [
        { key: 'invited', label: this.t('admin.teacher_beta.funnel_invited'), value: funnel.invited ?? 0 },
        { key: 'registered', label: this.t('admin.teacher_beta.funnel_registered'), value: funnel.registered ?? 0 },
        { key: 'student', label: this.t('admin.teacher_beta.funnel_student'), value: funnel.student_added ?? 0 },
        { key: 'reviewed', label: this.t('admin.teacher_beta.funnel_reviewed'), value: funnel.work_reviewed ?? 0 },
      ];
    },
    retentionCohorts() {
      return this.analytics?.retention?.cohorts || [];
    },
    healthRows() {
      const health = this.analytics?.health || {};
      return [
        { key: 'reviews', label: this.t('admin.teacher_beta.health_reviews'), value: health.reviews ?? 0 },
        { key: 'ai', label: this.t('admin.teacher_beta.health_ai_failures'), value: health.ai_failures ?? 0 },
        { key: 'feedback', label: this.t('admin.teacher_beta.health_open_feedback'), value: health.open_feedback ?? 0 },
        { key: 'backup', label: this.t('admin.teacher_beta.health_backup'), value: this.backupStatusLabel(health.backup?.status) },
      ];
    },
    filteredTeachers() {
      const needle = this.query.toLowerCase();
      return this.teachers.filter((row) => {
        const haystack = `${row.name || ''} ${row.email || ''}`.toLowerCase();
        const matchesQuery = !needle || haystack.includes(needle);
        const matchesStatus = !this.onboardingFilter || this.onboardingStatus(row) === this.onboardingFilter;
        return matchesQuery && matchesStatus;
      });
    },
    rosterSummary() {
      if (!this.teachers.length) return this.t('admin.teacher_beta.empty');
      if (this.filteredTeachers.length === this.teachers.length) {
        return this.t('admin.teacher_beta.roster_count', { count: this.teachers.length });
      }
      return this.t('admin.teacher_beta.roster_filtered', {
        shown: this.filteredTeachers.length,
        total: this.teachers.length,
      });
    },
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
    toDateInput(value) {
      if (!value) return '';
      const date = new Date(value);
      if (Number.isNaN(date.getTime())) return String(value).slice(0, 10);
      const month = String(date.getMonth() + 1).padStart(2, '0');
      const day = String(date.getDate()).padStart(2, '0');
      return `${date.getFullYear()}-${month}-${day}`;
    },
    initials(row) {
      const source = String(row.name || row.email || '?').trim();
      const parts = source.split(/\s+/).filter(Boolean);
      if (parts.length >= 2) return `${parts[0][0]}${parts[1][0]}`.toUpperCase();
      return source.slice(0, 2).toUpperCase();
    },
    onboardingStatus(row) {
      return row.onboarding?.status || row.onboarding_status || 'unknown';
    },
    onboardingLabel(status) {
      const key = `admin.teacher_beta.onboarding_${status}`;
      const translated = this.t(key);
      return translated === key ? this.t('admin.teacher_beta.onboarding_unknown') : translated;
    },
    usageLimit(row) {
      const limit = row.ai_recite_usage?.daily_limit ?? this.limits?.ai_recite_daily_limit;
      return limit == null || limit === '' ? null : Number(limit);
    },
    usageLabel(row) {
      const usage = row.ai_recite_usage;
      if (!usage) return '—';
      const limit = this.usageLimit(row);
      return `${usage.daily_used ?? 0}/${limit ?? '—'}`;
    },
    usagePercent(row) {
      const used = Number(row.ai_recite_usage?.daily_used || 0);
      const limit = this.usageLimit(row) || 0;
      if (!limit) return '0%';
      return `${Math.min(100, Math.round((used / limit) * 100))}%`;
    },
    retentionLabel(window) {
      if (!window) return '—';
      const count = `${window.retained ?? 0}/${window.denominator ?? 0}`;
      return window.complete ? count : `${count} · ${this.t('admin.teacher_beta.retention_incomplete')}`;
    },
    backupStatusLabel(status) {
      const key = {
        ok: 'admin.teacher_beta.backup_ok',
        stale: 'admin.teacher_beta.backup_stale',
        missing: 'admin.teacher_beta.backup_missing',
        not_configured: 'admin.teacher_beta.backup_not_configured',
        archive_present: 'admin.teacher_beta.backup_archive_present',
      }[status];
      return key ? this.t(key) : (status || '—');
    },
    lastActiveLabel(row) {
      if (!row.last_active_at) return this.t('admin.teacher_beta.never_active');
      return formatRelativeTime(row.last_active_at, this.t, unwrapLocale(this.$i18n?.locale))
        || this.t('admin.teacher_beta.never_active');
    },
    applyPayload(data) {
      this.teachers = data.teachers || [];
      this.limits = data.limits || null;
      this.metrics = data.metrics || null;
      this.windowState = data.window || null;
      this.analytics = data.analytics || null;
      if (data.analytics?.from) this.rangeFrom = data.analytics.from;
      if (data.analytics?.to) this.rangeTo = data.analytics.to;
      if (data.limits) {
        this.settings.ai_daily_limit = data.limits.ai_recite_daily_limit;
        this.settings.real_student_imports = Boolean(data.limits.real_student_imports);
      }
      this.settings.active = data.window?.active !== false;
      this.settings.starts_at = this.toDateInput(data.window?.starts_at);
      this.settings.ends_at = this.toDateInput(data.window?.ends_at);
    },
    async load({ quiet = false } = {}) {
      if (quiet) this.refreshing = true;
      else this.loading = true;
      this.error = '';
      try {
        const { data } = await window.axios.get(this.apiBase(), {
          params: {
            from: this.rangeFrom || undefined,
            to: this.rangeTo || undefined,
          },
        });
        this.applyPayload(data);
      } catch {
        this.error = this.t('admin.teacher_beta.load_error');
      } finally {
        this.loading = false;
        this.refreshing = false;
      }
    },
    async saveSettings() {
      this.busy = true;
      this.flash = '';
      this.error = '';
      try {
        await window.axios.put(`${this.apiBase()}/settings`, {
          active: Boolean(this.settings.active),
          real_student_imports: Boolean(this.settings.real_student_imports),
          ai_daily_limit: this.settings.ai_daily_limit,
          starts_at: this.settings.starts_at || null,
          ends_at: this.settings.ends_at || null,
        });
        this.flash = this.t('admin.teacher_beta.saved');
        await this.load({ quiet: true });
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
.admin-teacher-beta-page {
  display: grid;
  gap: 1rem;
  padding-bottom: 2rem;
}

.atb-hero {
  display: flex;
  justify-content: space-between;
  gap: 1.25rem;
  align-items: flex-start;
}

.atb-hero__copy {
  display: grid;
  gap: 0.45rem;
  min-width: 0;
}

.atb-hero__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 0.45rem;
  align-items: center;
}

.atb-hero h1 {
  margin: 0;
  font-size: clamp(1.7rem, 3vw, 2.35rem);
  letter-spacing: -0.04em;
  line-height: 1.08;
}

.atb-hero p {
  margin: 0;
  max-width: 42rem;
  color: var(--text-muted);
  line-height: 1.5;
}

.atb-hero__actions {
  display: grid;
  gap: 0.65rem;
  justify-items: end;
}

.atb-tabs {
  display: inline-flex;
  padding: 0.2rem;
  border: 1px solid var(--border);
  border-radius: 999px;
  background: var(--surface-strong);
}

.atb-tab {
  display: inline-flex;
  align-items: center;
  min-height: 2.2rem;
  padding: 0.35rem 0.9rem;
  border-radius: 999px;
  color: var(--text-muted);
  text-decoration: none;
  font-size: 0.88rem;
  font-weight: 650;
}

.atb-tab.is-active {
  background: var(--accent);
  color: var(--text-on-accent);
}

.atb-pill {
  display: inline-flex;
  align-items: center;
  min-height: 1.5rem;
  padding: 0.15rem 0.55rem;
  border-radius: 999px;
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.02em;
}

.atb-pill[data-tone='open'] {
  background: var(--success-soft);
  color: var(--success-strong);
}

.atb-pill[data-tone='closed'] {
  background: var(--danger-soft);
  color: var(--danger-strong);
}

.atb-pill[data-tone='quiet'] {
  background: var(--surface-soft);
  color: var(--text-muted);
}

.atb-range {
  display: flex;
  flex-wrap: wrap;
  gap: 0.7rem;
  align-items: end;
}

.atb-range__note {
  flex: 1 0 100%;
  margin: 0;
  color: var(--text-muted);
  font-size: 0.85rem;
}

.atb-metrics {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 0.7rem;
}

.atb-funnel {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 0.7rem;
  margin: 0;
  padding: 1rem 1.15rem 1.15rem;
  list-style: none;
}

.atb-funnel li,
.atb-rows li {
  display: grid;
  gap: 0.25rem;
}

.atb-funnel span,
.atb-rows span {
  color: var(--text-muted);
  font-size: 0.8rem;
}

.atb-funnel strong,
.atb-rows strong {
  font-variant-numeric: tabular-nums;
}

.atb-rows {
  display: grid;
  gap: 0.7rem;
  margin: 0;
  padding: 1rem 1.15rem 1.15rem;
  list-style: none;
}

.atb-metric,
.atb-panel,
.atb-state,
.atb-flash,
.atb-skeleton span,
.atb-skeleton__panel {
  background: var(--surface-strong);
  border: 1px solid var(--border);
  border-radius: 16px;
}

.atb-metric {
  display: grid;
  gap: 0.3rem;
  min-width: 0;
  padding: 0.95rem 1rem;
}

.atb-metric span,
.atb-metric small {
  color: var(--text-muted);
  font-size: 0.8rem;
}

.atb-metric strong {
  font-size: 1.55rem;
  letter-spacing: -0.04em;
  font-variant-numeric: tabular-nums;
  line-height: 1.05;
}

.atb-panel {
  overflow: hidden;
}

.atb-panel__head {
  display: grid;
  gap: 0.2rem;
  padding: 1rem 1.15rem 0.85rem;
  border-bottom: 1px solid var(--border);
}

.atb-panel__head--split {
  gap: 0.9rem;
}

.atb-panel__head h2 {
  margin: 0;
  font-size: 1.02rem;
  letter-spacing: -0.02em;
}

.atb-panel__head p {
  margin: 0;
  color: var(--text-muted);
  font-size: 0.88rem;
}

.atb-settings {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.9rem 1rem;
  padding: 1.05rem 1.15rem 1.15rem;
}

.atb-field {
  display: grid;
  gap: 0.35rem;
  min-width: 0;
}

.atb-field > span {
  font-size: 0.78rem;
  font-weight: 650;
  color: var(--text-muted);
}

.atb-input {
  width: 100%;
  min-height: 2.55rem;
  border-radius: 12px;
  border: 1px solid var(--border-strong);
  background: var(--surface);
  color: var(--text);
  padding: 0.5rem 0.75rem;
  font-size: 0.92rem;
}

.atb-input:focus {
  outline: 2px solid color-mix(in srgb, var(--accent) 35%, transparent);
  outline-offset: 1px;
  border-color: var(--accent);
}

.atb-settings__toggles {
  grid-column: 1 / -1;
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.9rem;
}

.atb-toggle {
  display: flex;
  gap: 0.7rem;
  align-items: flex-start;
  min-width: 0;
  padding: 0.75rem 0.85rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--surface-soft);
}

.atb-toggle input {
  margin-top: 0.2rem;
  width: 1.05rem;
  height: 1.05rem;
  accent-color: var(--accent);
}

.atb-toggle span {
  display: grid;
  gap: 0.15rem;
}

.atb-toggle strong {
  font-size: 0.9rem;
}

.atb-toggle small {
  color: var(--text-muted);
  font-size: 0.78rem;
  line-height: 1.35;
}

.atb-settings__actions {
  grid-column: 1 / -1;
  display: flex;
  justify-content: flex-end;
}

.atb-btn {
  min-height: 2.45rem;
  border: 1px solid transparent;
  border-radius: 999px;
  padding: 0.45rem 1.05rem;
  background: var(--accent);
  color: var(--text-on-accent);
  font-size: 0.88rem;
  font-weight: 650;
  cursor: pointer;
}

.atb-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.atb-btn--ghost {
  background: var(--surface-strong);
  border-color: var(--border);
  color: var(--text);
}

.atb-filters {
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(10rem, 0.8fr);
  gap: 0.65rem;
}

.atb-table-wrap {
  overflow-x: auto;
}

.atb-table {
  width: 100%;
  border-collapse: collapse;
}

.atb-table th,
.atb-table td {
  padding: 0.85rem 1.1rem;
  text-align: start;
  vertical-align: middle;
  border-bottom: 1px solid var(--border);
}

.atb-table th {
  color: var(--text-muted);
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  background: var(--surface-soft);
}

.atb-table tbody tr:hover td {
  background: color-mix(in srgb, var(--surface-soft) 70%, transparent);
}

.atb-person {
  display: flex;
  gap: 0.7rem;
  align-items: center;
  min-width: 0;
}

.atb-person span:last-child {
  display: grid;
  min-width: 0;
}

.atb-person strong,
.atb-person small {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.atb-person small,
.atb-muted {
  color: var(--text-muted);
  font-size: 0.82rem;
}

.atb-avatar {
  display: inline-grid;
  place-items: center;
  width: 2.15rem;
  height: 2.15rem;
  border-radius: 999px;
  background: var(--accent-light);
  color: var(--accent-strong);
  font-size: 0.72rem;
  font-weight: 750;
  flex: 0 0 auto;
}

.atb-num {
  font-variant-numeric: tabular-nums;
}

.atb-usage {
  display: grid;
  gap: 0.3rem;
  min-width: 5.5rem;
  font-variant-numeric: tabular-nums;
}

.atb-meter {
  display: block;
  height: 0.35rem;
  overflow: hidden;
  border-radius: 999px;
  background: var(--surface-soft);
}

.atb-meter > span {
  display: block;
  height: 100%;
  background: var(--accent);
}

.atb-status {
  display: inline-flex;
  align-items: center;
  min-height: 1.55rem;
  padding: 0.12rem 0.55rem;
  border-radius: 999px;
  background: var(--surface-soft);
  color: var(--text-muted);
  font-size: 0.75rem;
  font-weight: 700;
}

.atb-status[data-status='completed'] {
  background: var(--success-soft);
  color: var(--success-strong);
}

.atb-status[data-status='in_progress'] {
  background: var(--warning-soft);
  color: var(--warning-strong);
}

.atb-status[data-status='pending'] {
  background: var(--accent-light);
  color: var(--accent-strong);
}

.atb-flash,
.atb-state {
  padding: 0.9rem 1.1rem;
}

.atb-flash {
  color: var(--success-strong);
  background: var(--success-soft);
  border-color: color-mix(in srgb, var(--success) 28%, var(--border));
}

.atb-flash--error,
.atb-state--error {
  color: var(--danger-strong);
  background: var(--danger-soft);
}

.atb-state {
  display: grid;
  gap: 0.75rem;
  justify-items: start;
  color: var(--text-muted);
}

.atb-skeleton {
  display: grid;
  gap: 0.8rem;
}

.atb-skeleton .atb-metrics span,
.atb-skeleton__panel {
  display: block;
  min-height: 5.4rem;
  background: linear-gradient(90deg, var(--surface-soft), var(--surface-strong), var(--surface-soft));
  background-size: 200% 100%;
}

.atb-skeleton__panel--tall {
  min-height: 12rem;
}

.atb-cards {
  display: none;
}

.visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

@media (max-width: 980px) {
  .atb-metrics,
  .atb-funnel {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .atb-settings {
    grid-template-columns: 1fr 1fr;
  }
}

@media (max-width: 760px) {
  .atb-hero,
  .atb-hero__actions,
  .atb-panel__head--split,
  .atb-filters,
  .atb-settings,
  .atb-settings__toggles,
  .atb-range,
  .atb-funnel,
  .atb-rows {
    display: grid;
    grid-template-columns: 1fr;
    justify-items: stretch;
  }

  .atb-hero__actions,
  .atb-tabs {
    width: 100%;
  }

  .atb-tab,
  .atb-btn,
  .atb-settings__actions .atb-btn {
    justify-content: center;
    width: 100%;
    min-height: 44px;
  }

  .atb-table-wrap {
    display: none;
  }

  .atb-cards {
    display: grid;
    gap: 0.7rem;
    padding: 0.9rem;
  }

  .atb-card {
    display: grid;
    gap: 0.75rem;
    padding: 0.9rem;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--surface);
  }

  .atb-card header {
    display: flex;
    justify-content: space-between;
    gap: 0.7rem;
    align-items: flex-start;
  }

  .atb-card dl {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.55rem;
    margin: 0;
  }

  .atb-card dt {
    color: var(--text-muted);
    font-size: 0.72rem;
  }

  .atb-card dd {
    margin: 0.15rem 0 0;
    font-weight: 650;
  }
}
</style>
