<template>
  <div class="profile-plan" :aria-busy="loading ? 'true' : 'false'">
    <p v-if="loading" class="profile-plan__note" role="status">{{ t('dashboard.individual_profile.billing_loading') }}</p>
    <p v-else-if="error" class="profile-plan__note" role="alert">
      {{ t('dashboard.individual_profile.billing_error') }}
      <button type="button" class="btn btn-outline-secondary btn-sm" @click="load">{{ t('common.retry') }}</button>
    </p>
    <template v-else-if="summary">
      <div class="profile-plan__current">
        <span>{{ t('dashboard.individual_profile.plan_billing') }}</span>
        <strong>{{ summary.purchased_plan_label }}</strong>
        <p v-if="summary.effective_plan !== summary.purchased_plan" class="profile-plan__note">
          {{ t('dashboard.individual_profile.effective_access', { plan: summary.effective_plan_label, source: summary.access_source_label }) }}
        </p>
        <p class="profile-plan__note">{{ summary.access_source_label }} · {{ summary.status_label }}</p>
        <p v-if="summary.price_label" class="profile-plan__note">
          {{ summary.price_label }}<template v-if="summary.interval_label"> · {{ summary.interval_label }}</template>
        </p>
        <p v-if="summary.renewal_label" class="profile-plan__note">{{ summary.renewal_label }}</p>
      </div>

      <ul class="profile-plan__usage">
        <li v-for="meter in meters" :key="meter.id">
          <span>{{ meter.label }}</span>
          <strong>{{ meter.value }}</strong>
        </li>
      </ul>

      <p v-if="summary.needs_reconcile" class="profile-plan__note" role="status">{{ t('dashboard.individual_profile.billing_retry') }}</p>

      <div class="profile-plan__actions">
        <a
          v-if="summary.primary_action?.method === 'get' && summary.primary_action.href"
          class="btn btn-primary"
          :href="summary.primary_action.href"
        >{{ summary.primary_action.label }}</a>
        <form
          v-else-if="summary.primary_action?.method === 'post'"
          method="POST"
          :action="summary.primary_action.href"
          @submit="onSubmit"
        >
          <input type="hidden" name="_token" :value="token">
          <button type="submit" class="btn btn-primary" :disabled="busy">
            {{ busy ? t('pricingPage.submitting') : summary.primary_action.label }}
          </button>
        </form>
      </div>
    </template>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { learningApi } from '../../scripts/api/learning'

export default {
  name: 'ProfilePlanPicker',
  mixins: [i18nMixin],
  props: {
    csrfToken: { type: String, default: '' },
  },
  data() {
    return {
      summary: null,
      loading: true,
      error: false,
      busy: false,
    }
  },
  computed: {
    token() {
      if (this.csrfToken) return this.csrfToken
      if (typeof document === 'undefined') return ''
      return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
    },
    meters() {
      const usage = this.summary?.usage || {}
      return [
        this.meter('ai', this.t('dashboard.individual_profile.usage_ai'), usage.ai_assessment),
        this.meter('find', this.t('dashboard.individual_profile.usage_find'), usage.find_ayah),
        this.meter('saved', this.t('dashboard.individual_profile.usage_saved'), usage.saved_sessions),
      ].filter(Boolean)
    },
  },
  mounted() {
    this.load()
    window.addEventListener('mutqin:entitlements-refreshed', this.load)
  },
  beforeUnmount() {
    window.removeEventListener('mutqin:entitlements-refreshed', this.load)
  },
  methods: {
    meter(id, label, usage) {
      if (!usage || typeof usage !== 'object' || usage.loading) {
        return { id, label, value: this.t('dashboard.individual_profile.billing_loading') }
      }
      if (usage.unlimited) {
        return { id, label, value: this.t('dashboard.individual_profile.unlimited') }
      }
      const used = usage.used
      const limit = usage.limit
      if (used == null || limit == null) {
        return { id, label, value: this.t('dashboard.individual_profile.billing_loading') }
      }
      let value = usage.capacity
        ? this.t('dashboard.individual_profile.session_capacity', { used, limit })
        : this.t('dashboard.individual_profile.usage_count', { used, limit })
      if (!usage.capacity && usage.resets_at) {
        const when = new Date(usage.resets_at)
        if (!Number.isNaN(when.getTime())) {
          value += ` · ${this.t('dashboard.individual_profile.resets_at', { when: when.toLocaleString() })}`
        }
      }
      return { id, label, value }
    },
    async load() {
      if (!this.summary) this.loading = true
      this.error = false
      try {
        this.summary = await learningApi.fetchBillingSummary()
      } catch {
        this.summary = null
        this.error = true
      } finally {
        this.loading = false
      }
    },
    onSubmit(event) {
      if (this.busy) {
        event.preventDefault()
        return
      }
      this.busy = true
    },
  },
}
</script>
