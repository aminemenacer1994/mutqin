<template>
  <main id="mainContent" class="shell admin-page admin-teacher-beta-page" tabindex="-1">
    <div class="admin-page-head">
      <div>
        <span class="profile-kicker">{{ t('admin.kicker') }}</span>
        <h1>{{ t('admin.teacher_beta.title') }}</h1>
        <p>{{ t('admin.teacher_beta.description') }}</p>
        <p v-if="limits" class="afb-metrics-inline">
          {{ t('admin.teacher_beta.slots', { remaining: limits.remaining_slots, max: limits.max_teachers }) }}
          · {{ limits.ai_recite_daily_limit }} AI Recite / teacher / day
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
      <div class="afb-toolbar__actions">
        <button type="button" class="afb-btn afb-btn--primary" :disabled="busy" @click="sendInvite">
          {{ t('admin.teacher_beta.invite') }}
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
              <th>{{ t('admin.teacher_beta.status') }}</th>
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
              <td>{{ row.status }}</td>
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