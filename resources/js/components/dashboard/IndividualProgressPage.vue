<template>
  <ProgressWorkspace
    :payload="payload" :tab="tab" :window-id="windowId" :loading="loading" :error="error"
    :download-busy="downloadBusy" :download-error="downloadError"
    :private-beta-url="privateBetaUrl" :can-view-private-beta="canViewPrivateBeta"
    @set-tab="setTab" @set-window="setWindow" @retry="load" @download="openDownloadReport"
    @open-attempt="$emit('open-attempt', $event)"
    @open-assessment="$emit('open-assessment', $event)"
  />
</template>
<script>
import ProgressWorkspace from './ProgressWorkspace.vue'
import { learningApi } from '../../scripts/api/learning.js'
import { i18nMixin } from '../../mixins/i18nMixin'
import { canExportAdvancedReports } from '../../utils/billing.js'

export default {
  name: 'IndividualProgressPage',
  components: { ProgressWorkspace },
  mixins: [i18nMixin],
  props: { pricingUrl: { type: String, default: '' }, privateBetaUrl: { type: String, default: '/admin/teacher-beta' }, canViewPrivateBeta: Boolean, refreshToken: { type: Number, default: 0 }, initialTab: { type: String, default: 'learning' } },
  emits: ['open-attempt', 'open-assessment', 'download-report'],
  data() { return { tab: 'learning', windowId: 'month', payload: null, loading: false, error: false, requestId: 0, downloadBusy: false, downloadError: '', downloadDraft: { type: 'advanced_analytics', range: 'all', format: 'pdf' } } },
  watch: {
    refreshToken() { this.load() },
    initialTab(value) { this.tab = this.normalizeTab(value) },
  },
  mounted() {
    this.releaseDocumentScroll()
    this.readLocation()
    this.load()
    window.addEventListener('popstate', this.onHistoryChange)
  },
  beforeUnmount() { this.requestId++; window.removeEventListener('popstate', this.onHistoryChange) },
  methods: {
    releaseDocumentScroll() {
      if (typeof document === 'undefined') return
      document.body.style.removeProperty('overflow')
      document.body.style.removeProperty('overflow-y')
      document.documentElement.style.removeProperty('overflow')
      document.documentElement.style.removeProperty('overflow-y')
      document.body.classList.remove('modal-open', 'tools-panel-open', 'ask-mutqin-open')
    },
    normalizeTab(value) {
      const map = { overview: 'learning', memorisation: 'learning', revision: 'learning', learning: 'learning', ai: 'recitation', 'ai-recite': 'recitation', weak: 'recitation', 'weak-areas': 'recitation', recitation: 'recitation', analytics: 'insights', achievements: 'insights', insights: 'insights' }
      return map[value] || 'learning'
    },
    readLocation() {
      const query = new URLSearchParams(window.location.search)
      this.tab = this.normalizeTab(query.get('progress_view') || this.initialTab)
      this.windowId = ['week', 'month', 'all'].includes(query.get('window')) ? query.get('window') : 'month'
    },
    onHistoryChange() { const previous = this.windowId; this.readLocation(); if (previous !== this.windowId) this.load() },
    writeLocation() {
      const url = new URL(window.location.href)
      url.searchParams.set('tab', 'progress')
      url.searchParams.set('progress_view', this.tab)
      url.searchParams.set('window', this.windowId)
      window.history.pushState({ ...(window.history.state || {}), studentDashboardPane: 'progress' }, '', `${url.pathname}${url.search}${url.hash}`)
    },
    setTab(value) { if (this.tab === value) return; this.tab = this.normalizeTab(value); this.writeLocation() },
    backMobileView() {
      this.setTab('learning')
      window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
    },
    setWindow(value) { if (!['week', 'month', 'all'].includes(value) || value === this.windowId) return; this.windowId = value; this.writeLocation(); this.load() },
    async load() {
      const id = ++this.requestId
      this.loading = true
      this.error = false
      try { const data = await learningApi.getIndividualProgress(this.windowId); if (id === this.requestId) this.payload = data }
      catch (_) { if (id === this.requestId) this.error = true }
      finally { if (id === this.requestId) this.loading = false }
    },
    openDownloadReport(preset = null) {
      const requested = preset && typeof preset === 'object' ? preset : {}
      this.downloadDraft = {
        type: canExportAdvancedReports() ? 'advanced_analytics' : 'basic_analytics',
        range: requested.range || 'all',
        format: 'pdf',
      }
      this.downloadError = ''
      this.$emit('download-report')
      this.downloadReport()
    },
    analyticsRangeKey(range) {
      if (range === 'week') return '7'
      if (range === 'all') return 'all'
      return '30'
    },
    async downloadAdvancedPdfWithCharts() {
      try {
        const report = await learningApi.getAdvancedAnalytics({
          range: this.analyticsRangeKey(this.downloadDraft.range),
        })
        if (!report) return false
        const { buildAdvancedAnalyticsView } = await import('../../scripts/advancedAnalytics/buildReportView.js')
        const { exportAdvancedAnalyticsPdf } = await import('../../scripts/advancedAnalytics/exportPdf.js')
        const view = buildAdvancedAnalyticsView(report, this.t.bind(this), { forPrint: true })
        if (!view || view.isEmpty) return false
        await exportAdvancedAnalyticsPdf(view, this.t.bind(this))
        return true
      } catch (_) {
        return false
      }
    },
    async downloadReport() {
      if (this.downloadBusy) return
      this.downloadError = ''
      this.downloadBusy = true
      try {
        if (this.downloadDraft.type === 'advanced_analytics' && this.downloadDraft.format === 'pdf') {
          const charted = await this.downloadAdvancedPdfWithCharts()
          if (charted) {
            return
          }
        }
        const response = await learningApi.exportIndividualReport({ ...this.downloadDraft })
        const blob = await this.normalizeExportBlob(response)
        const disposition = String(response?.headers?.['content-disposition'] || '')
        const matched = disposition.match(/filename=\"?([^\";]+)\"?/i)
        const extension = this.downloadDraft.format === 'csv' ? 'csv' : 'pdf'
        const filename = matched?.[1] || `mutqin-report.${extension}`
        const url = URL.createObjectURL(blob)
        const link = document.createElement('a')
        link.href = url
        link.download = filename
        link.rel = 'noopener'
        document.body.appendChild(link)
        link.click()
        link.remove()
        window.setTimeout(() => URL.revokeObjectURL(url), 1000)
      } catch (error) {
        const status = Number(error?.response?.status || 0)
        this.downloadError = status === 403
          ? this.t('dashboard.individual_progress.download_report_locked')
          : this.t('dashboard.individual_progress.download_report_error')
        if (status === 403 && typeof window !== 'undefined') {
          window.dispatchEvent(new CustomEvent('mutqin:upgrade-required', {
            detail: { feature: 'report_export', minTier: 'premium' },
          }))
        }
      } finally {
        this.downloadBusy = false
      }
    },
    async normalizeExportBlob(response) {
      const blob = response?.data instanceof Blob ? response.data : new Blob([response?.data || ''])
      const headerType = String(response?.headers?.['content-type'] || '').toLowerCase()
      const blobType = String(blob.type || '').toLowerCase()
      const type = blobType || headerType
      if (type.includes('json') || (type.includes('text/') && !type.includes('csv'))) {
        let message = ''
        try {
          const body = JSON.parse(await blob.text())
          message = String(body?.message || body?.error || '')
        } catch (_) {
          message = ''
        }
        const error = new Error(message || 'export_failed')
        error.response = response
        throw error
      }
      if (blob.size < 32) {
        const error = new Error('export_empty')
        error.response = response
        throw error
      }
      return blob
    },
  },
}
</script>
