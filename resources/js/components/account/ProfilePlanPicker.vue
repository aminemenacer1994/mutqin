<template>
  <div class="profile-plan" :aria-busy="loading ? 'true' : 'false'">
    <p v-if="loading" class="profile-plan__note" role="status">{{ t('dashboard.individual_profile.billing_loading') }}</p>
    <p v-else-if="error" class="profile-plan__note" role="alert">
      {{ t('dashboard.individual_profile.billing_error') }}
      <button type="button" class="btn btn-outline-secondary btn-sm" @click="load">{{ t('common.retry') }}</button>
    </p>
    <template v-else-if="summary">
      <div class="profile-plan__current">
        <div class="profile-plan__current-copy">
          <span>{{ t('dashboard.individual_profile.current_plan') }}</span>
          <strong>{{ summary.purchased_plan_label }}</strong>
          <p v-if="summary.effective_plan !== summary.purchased_plan" class="profile-plan__note">
            {{ t('dashboard.individual_profile.effective_access', { plan: summary.effective_plan_label, source: summary.access_source_label }) }}
          </p>
          <p v-if="showStatusNote" class="profile-plan__note">{{ summary.status_label }}</p>
          <p v-if="summary.price_label" class="profile-plan__note">
            {{ summary.price_label }}<template v-if="summary.interval_label"> · {{ summary.interval_label }}</template>
          </p>
          <p v-else-if="!showStatusNote" class="profile-plan__note">{{ t('dashboard.individual_profile.free_forever') }}</p>
          <p v-if="showRenewalNote" class="profile-plan__note">{{ summary.renewal_label }}</p>
        </div>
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
        <a
          v-if="refundEligible"
          class="btn btn-outline-secondary"
          href="/billing/refund"
        >{{ t('dashboard.individual_profile.refund_request') }}</a>
      </div>

      <section v-if="unpaidInvoices.length" class="profile-plan__history profile-plan__history--unpaid" :aria-label="t('dashboard.individual_profile.outstanding_invoices')">
        <h3>{{ t('dashboard.individual_profile.outstanding_invoices') }}</h3>
        <p class="profile-plan__note">{{ t('dashboard.individual_profile.outstanding_invoices_hint') }}</p>
        <ul class="profile-plan__invoices">
          <li v-for="invoice in unpaidInvoices" :key="invoice.id || `${invoice.date}-${invoice.amount}`">
            <span>{{ invoice.date }}</span>
            <strong>{{ invoice.amount }}</strong>
            <span>{{ invoice.status_label }}</span>
            <a v-if="invoice.pay_url" :href="invoice.pay_url" target="_blank" rel="noopener noreferrer">{{ t('dashboard.individual_profile.pay_invoice') }}</a>
          </li>
        </ul>
      </section>

      <section class="profile-plan__history" :aria-label="t('dashboard.individual_profile.payment_history')">
        <h3>{{ t('dashboard.individual_profile.payment_history') }}</h3>
        <p v-if="!paidInvoices.length" class="profile-plan__note">{{ t('dashboard.individual_profile.no_invoices') }}</p>
        <ul v-else class="profile-plan__invoices">
          <li v-for="invoice in paidInvoices" :key="invoice.id || `${invoice.date}-${invoice.amount}`">
            <span>{{ invoice.date }}</span>
            <strong>{{ invoice.amount }}</strong>
            <span>{{ invoice.status_label }}</span>
            <a v-if="invoice.receipt_url" :href="invoice.receipt_url" target="_blank" rel="noopener noreferrer">{{ t('dashboard.individual_profile.view_receipt') }}</a>
            <a v-if="invoice.invoice_url" :href="invoice.invoice_url" target="_blank" rel="noopener noreferrer">{{ t('dashboard.individual_profile.download_invoice') }}</a>
          </li>
        </ul>
      </section>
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
      invoices: [],
      refund: null,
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
    refundEligible() {
      return this.refund?.eligible === true || this.summary?.refund?.eligible === true
    },
    showStatusNote() {
      const status = this.summary?.status_label
      const plan = this.summary?.purchased_plan_label
      return Boolean(status) && status !== plan
    },
    showRenewalNote() {
      const renewal = this.summary?.renewal_label
      if (!renewal) return false
      if (renewal === this.summary?.status_label) return false
      if (renewal === this.summary?.price_label) return false
      if (renewal === this.t('dashboard.individual_profile.free_forever')) return false
      return true
    },
    unpaidInvoices() {
      return this.invoices.filter((invoice) => invoice.status === 'open' || invoice.pay_url)
    },
    paidInvoices() {
      return this.invoices.filter((invoice) => invoice.status !== 'open' && !invoice.pay_url)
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
        const [summary, history] = await Promise.all([
          learningApi.fetchBillingSummary(),
          learningApi.fetchBillingHistory().catch(() => ({ invoices: [], refund: null })),
        ])
        this.summary = summary
        this.invoices = Array.isArray(history?.invoices) ? history.invoices : []
        this.refund = history?.refund || summary?.refund || null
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
