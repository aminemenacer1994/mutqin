<template>
  <main id="mainContent" class="shell admin-page admin-teacher-beta-page" tabindex="-1">
    <div class="admin-page-head">
      <div>
        <span class="profile-kicker">{{ t('admin.kicker') }}</span>
        <h1>{{ t('admin.teacher_beta.title') }}</h1>
        <p>{{ t('admin.teacher_beta.description') }}</p>
        <p v-if="limits" class="afb-metrics-inline">
          {{ t('admin.teacher_beta.slots', { remaining: limits.remaining_slots, max: limits.effective_cap || limits.max_teachers }) }}
          · {{ limits.ai_recite_daily_limit }} AI Recite / teacher / day
        </p>
        <p v-if="metrics" class="afb-metrics-inline">
          {{ metrics.invited }} invited · {{ metrics.accepted }} accepted · {{ metrics.onboarding_completed }} finished setup ·
          {{ metrics.active_teachers }} active · {{ metrics.students }} students · {{ metrics.feedback }} feedback
          <template v-if="metrics.days_remaining !== null"> · {{ metrics.days_remaining }} days left</template>
        </p>
      </div>
      <div class="admin-filter-tabs">
        <a class="billing-secondary-btn" :href="auth.dashboard_url">{{ t('admin.dashboard') }}</a>
        <a class="billing-secondary-btn" :href="auth.feedback_url">{{ t('admin.feedback.title') }}</a>
      </div>
    </div>

    <section class="afb-toolbar">
      <label class="afb-field">
        <span>{{ t('admin.teacher_beta.email') }}</span>
        <input v-model="invite.email" type="email" class="afb-input" autocomplete="off" />
      </label>
      <label class="afb-field">
        <span>{{ t('admin.teacher_beta.name') }}</span>
        <input v-model="invite.name" type="text" class="afb-input" autocomplete="off" />
      </label>
      <label class="afb-field">
        <span>{{ t('admin.teacher_beta.bulk') }}</span>
        <textarea v-model="bulkEmails" class="afb-input" rows="3" :placeholder="t('admin.teacher_beta.bulk_hint')"></textarea>
      </label>
      <div class="afb-toolbar__actions">
        <button type="button" class="afb-btn afb-btn--primary" :disabled="busy" @click="sendInvite">
          {{ t('admin.teacher_beta.invite') }}
        </button>
        <button type="button" class="afb-btn" :disabled="busy" @click="sendBulk">
          {{ t('admin.teacher_beta.bulk') }}
        </button>
      </div>
    </section>

    <section v-if="limits" class="afb-toolbar">
      <label class="afb-field">
        <span>{{ t('admin.teacher_beta.max_teachers') }}</span>
        <input v-model.number="settings.max_teachers" type="number" min="1" class="afb-input" />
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

    <section v-if="groups.length" class="afb-toolbar">
      <div v-for="group in groups" :key="group.id" class="afb-field">
        <span>{{ group.name }}<template v-if="group.current"> · current</template></span>
        <input v-model.number="group.participant_limit" type="number" min="1" class="afb-input" />
        <button type="button" class="afb-btn" :disabled="busy" @click="saveGroup(group)">Save limit</button>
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
              <th>{{ t('admin.teacher_beta.group') }}</th>
              <th>{{ t('admin.teacher_beta.status') }}</th>
              <th>{{ t('admin.teacher_beta.students') }}</th>
              <th>{{ t('admin.teacher_beta.ai_today') }}</th>
              <th>{{ t('admin.teacher_beta.onboarding') }}</th>
              <th>{{ t('admin.teacher_beta.actions') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in invitations" :key="row.id">
              <td>
                <strong>{{ row.name || row.email }}</strong>
                <div class="text-muted small">{{ row.email }}</div>
              </td>
              <td>{{ row.group?.name || '—' }}</td>
              <td>{{ row.status }}</td>
              <td>{{ row.student_count ?? 0 }}</td>
              <td>
                <span v-if="row.ai_recite_usage">
                  {{ row.ai_recite_usage.daily_used }}/{{ row.ai_recite_usage.daily_limit ?? '—' }}
                </span>
                <span v-else>—</span>
              </td>
              <td>{{ row.onboarding?.status || '—' }}</td>
              <td class="afb-table__actions">
                <button
                  v-if="row.status === 'active' || row.status === 'pending'"
                  type="button"
                  class="afb-btn afb-btn--ghost"
                  @click="suspend(row.email)"
                >
                  {{ t('admin.teacher_beta.suspend') }}
                </button>
                <button
                  v-if="row.status === 'suspended'"
                  type="button"
                  class="afb-btn afb-btn--ghost"
                  @click="reactivate(row.email)"
                >
                  {{ t('admin.teacher_beta.reactivate') }}
                </button>
                <button
                  v-if="row.status === 'invited'"
                  type="button"
                  class="afb-btn afb-btn--ghost"
                  @click="resend(row.email)"
                >
                  {{ t('admin.teacher_beta.resend') }}
                </button>
                <button
                  v-if="row.status !== 'revoked'"
                  type="button"
                  class="afb-btn afb-btn--ghost"
                  @click="revoke(row.email)"
                >
                  {{ t('admin.teacher_beta.revoke') }}
                </button>
              </td>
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
      invitations: [],
      limits: null,
      metrics: null,
      groups: [],
      bulkEmails: '',
      settings: { max_teachers: 50, ai_daily_limit: 5, active: true, real_student_imports: false },
      invite: { email: '', name: '' },
    };
  },
  mounted() {
    this.load();
  },
  methods: {
    apiBase() {
      return this.auth.api_url || '/api/admin/teacher-beta';
    },
    async load() {
      this.loading = true;
      this.error = '';
      try {
        const { data } = await window.axios.get(this.apiBase());
        this.invitations = data.invitations || [];
        this.limits = data.limits || null;
        this.metrics = data.metrics || null;
        this.groups = data.groups || [];
        if (data.limits) {
          this.settings.max_teachers = data.limits.max_teachers;
          this.settings.ai_daily_limit = data.limits.ai_recite_daily_limit;
          this.settings.real_student_imports = Boolean(data.limits.real_student_imports);
          this.settings.active = data.window?.active !== false;
        }
      } catch {
        this.error = this.t('admin.teacher_beta.load_error');
      } finally {
        this.loading = false;
      }
    },
    async sendInvite() {
      this.busy = true;
      this.flash = '';
      try {
        const { data } = await window.axios.post(`${this.apiBase()}/invitations`, {
          email: this.invite.email,
          name: this.invite.name || null,
        });
        if (data.password) {
          this.flash = `${this.t('admin.teacher_beta.invite_result', { password: data.password })} ${
            data.invite_url ? this.t('admin.teacher_beta.invite_link', { url: data.invite_url }) : ''
          }`;
        }
        this.invite = { email: '', name: '' };
        await this.load();
      } catch (error) {
        this.error = error?.response?.data?.message || this.t('admin.teacher_beta.load_error');
      } finally {
        this.busy = false;
      }
    },
    async postAction(path, email) {
      this.busy = true;
      this.flash = '';
      try {
        await window.axios.post(`${this.apiBase()}/invitations/${path}`, { email });
        await this.load();
      } finally {
        this.busy = false;
      }
    },
    async sendBulk() {
      this.busy = true;
      this.flash = '';
      try {
        const { data } = await window.axios.post(`${this.apiBase()}/invitations/bulk`, {
          emails: this.bulkEmails,
        });
        const sent = (data.results || []).filter((row) => row.ok).length;
        this.flash = `${sent} invitation${sent === 1 ? '' : 's'} sent.`;
        this.bulkEmails = '';
        await this.load();
      } catch (error) {
        this.error = error?.response?.data?.message || this.t('admin.teacher_beta.load_error');
      } finally {
        this.busy = false;
      }
    },
    async saveGroup(group) {
      this.busy = true;
      try {
        await window.axios.put(`${this.apiBase()}/groups/${group.id}`, {
          name: group.name,
          participant_limit: group.participant_limit,
          starts_at: group.starts_at,
          ends_at: group.ends_at,
        });
        await this.load();
      } catch (error) {
        this.error = error?.response?.data?.message || this.t('admin.teacher_beta.load_error');
      } finally {
        this.busy = false;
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
    resend(email) {
      return this.postAction('resend', email);
    },
    suspend(email) {
      return this.postAction('suspend', email);
    },
    reactivate(email) {
      return this.postAction('reactivate', email);
    },
    revoke(email) {
      return this.postAction('revoke', email);
    },
  },
};
</script>

<style scoped>
.admin-teacher-beta-page .afb-table__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
</style>