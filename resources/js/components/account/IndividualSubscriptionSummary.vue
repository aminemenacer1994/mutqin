<template>
  <section class="individual-subscription-summary" :aria-label="t('dashboard.individual_profile.payment_history')">
    <h3 class="individual-progress__subhead">{{ t('dashboard.individual_profile.usage') }}</h3>
    <ul v-if="meters.length" class="individual-subscription-summary__meters">
      <li v-for="meter in meters" :key="meter.id">
        <span>{{ meter.label }}</span>
        <strong>{{ meter.value }}</strong>
      </li>
    </ul>

    <h3 class="individual-progress__subhead">{{ t('dashboard.individual_profile.payment_history') }}</h3>
    <p v-if="loaded && !invoices.length" class="teacher-meta">{{ t('dashboard.individual_profile.no_invoices') }}</p>
    <ul v-else class="individual-subscription-summary__invoices">
      <li v-for="(invoice, index) in invoices" :key="`${invoice.date}-${invoice.amount}-${index}`">
        <span>{{ invoice.date }}</span>
        <span>{{ invoice.amount }}</span>
        <span>{{ invoice.status_label }}</span>
        <a v-if="invoice.receipt_url" :href="invoice.receipt_url" target="_blank" rel="noopener noreferrer">{{ t('dashboard.individual_profile.view_receipt') }}</a>
        <a v-if="invoice.invoice_url" :href="invoice.invoice_url" target="_blank" rel="noopener noreferrer">{{ t('dashboard.individual_profile.download_invoice') }}</a>
      </li>
    </ul>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { learningApi } from '../../scripts/api/learning'

export default {
  name: 'IndividualSubscriptionSummary',
  mixins: [i18nMixin],
  data() {
    return {
      allowances: null,
      invoices: [],
      loaded: false,
    }
  },
  computed: {
    meters() {
      const snapshot = this.allowances
      if (!snapshot) return []
      return [
        this.meter('ai', this.t('dashboard.individual_profile.usage_ai'), snapshot.ai_assessment),
        this.meter('find', this.t('dashboard.individual_profile.usage_find'), snapshot.find_ayah),
        this.meter('saved', this.t('dashboard.individual_profile.usage_saved'), snapshot.saved_sessions),
      ].filter(Boolean)
    },
  },
  mounted() {
    this.load()
  },
  methods: {
    meter(id, label, usage) {
      if (!usage || typeof usage !== 'object') return null
      const value = usage.unlimited
        ? this.t('dashboard.individual_profile.unlimited')
        : this.t('dashboard.individual_profile.usage_count', { used: usage.used ?? 0, limit: usage.limit ?? 0 })
      return { id, label, value }
    },
    async load() {
      const [allowances, invoices] = await Promise.all([
        learningApi.fetchFeatureAllowances().catch(() => null),
        learningApi.fetchBillingInvoices().catch(() => []),
      ])
      this.allowances = allowances
      this.invoices = Array.isArray(invoices) ? invoices : []
      this.loaded = true
    },
  },
}
</script>
