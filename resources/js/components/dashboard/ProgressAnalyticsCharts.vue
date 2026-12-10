<template>
  <div class="ip-charts">
    <p v-if="advancedLoading && !advancedView" class="ip-chart-status" role="status">{{ t('common.loading') }}</p>
    <p v-if="advancedError" class="ip-chart-status" role="alert">{{ advancedError }} <button type="button" @click="loadAdvanced">{{ t('dashboard.retry') }}</button></p>
    <div v-if="practiceConfig" class="ip-chart">
      <AnalyticsChart type="bar" :config="practiceConfig" :label="practiceLabel" />
    </div>
    <p v-if="selectedActivity" class="ip-chart-selection" aria-live="polite">
      <strong>{{ selectedActivity.label }}</strong>
      <span>{{ t('dashboard.individual_progress.chart_activity_count', { n: selectedActivity.value }) }}</span>
    </p>

    <div v-if="advanced && advancedView" class="ip-chart-grid">
      <section v-if="advancedView.practiceChart" class="ip-chart-card">
        <h3>{{ t('dashboard.advanced_analytics.chart_practice_title') }}</h3>
        <p>{{ t('dashboard.advanced_analytics.chart_practice_hint') }}</p>
        <div class="ip-chart">
          <AnalyticsChart type="bar" :config="advancedView.practiceChart" :label="t('dashboard.advanced_analytics.chart_practice_title')" />
        </div>
      </section>
      <section v-if="advancedView.sessionMixChart" class="ip-chart-card">
        <h3>{{ t('dashboard.advanced_analytics.chart_mix_title') }}</h3>
        <p>{{ t('dashboard.advanced_analytics.chart_mix_hint') }}</p>
        <div class="ip-chart">
          <AnalyticsChart type="bar" :config="advancedView.sessionMixChart" :label="t('dashboard.advanced_analytics.chart_mix_title')" />
        </div>
      </section>
    </div>
    <details v-if="advanced && advancedView && (advancedView.aiChart || advancedView.breakdownChart || advancedView.surahPerformanceChart || advancedView.weakImprovementChart)" class="ip-chart-more">
      <summary>{{ t('dashboard.individual_progress.chart_more_detail') }} <i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
      <div class="ip-chart-grid">
        <section v-if="advancedView.aiChart" class="ip-chart-card">
          <h3>{{ t('dashboard.advanced_analytics.chart_ai_title') }}</h3>
          <p>{{ t('dashboard.advanced_analytics.chart_ai_hint') }}</p>
          <div class="ip-chart"><AnalyticsChart :config="advancedView.aiChart" :label="t('dashboard.advanced_analytics.chart_ai_title')" /></div>
        </section>
        <section v-if="advancedView.breakdownChart" class="ip-chart-card">
          <h3>{{ t('dashboard.advanced_analytics.chart_breakdown_title') }}</h3>
          <p>{{ t('dashboard.advanced_analytics.chart_breakdown_hint') }}</p>
          <div class="ip-chart"><AnalyticsChart type="doughnut" :config="advancedView.breakdownChart" :label="t('dashboard.advanced_analytics.chart_breakdown_title')" /></div>
        </section>
        <section v-if="advancedView.surahPerformanceChart" class="ip-chart-card">
          <h3>{{ t('dashboard.advanced_analytics.chart_surah_performance_title') }}</h3>
          <p>{{ t('dashboard.advanced_analytics.chart_surah_performance_hint') }}</p>
          <div class="ip-chart"><AnalyticsChart type="bar" :config="advancedView.surahPerformanceChart" :label="t('dashboard.advanced_analytics.chart_surah_performance_title')" /></div>
        </section>
        <section v-if="advancedView.weakImprovementChart" class="ip-chart-card">
          <h3>{{ t('dashboard.advanced_analytics.chart_weak_improvement_title') }}</h3>
          <p>{{ t('dashboard.advanced_analytics.chart_weak_improvement_hint') }}</p>
          <div class="ip-chart"><AnalyticsChart type="bar" :config="advancedView.weakImprovementChart" :label="t('dashboard.advanced_analytics.chart_weak_improvement_title')" /></div>
        </section>
      </div>
    </details>
    <p v-if="advanced && advancedView?.isEmpty && !advancedLoading" class="ip-chart-status">{{ t('dashboard.individual_progress.chart_empty') }}</p>
  </div>
</template>

<script>
import {
  ArcElement,
  BarElement,
  CategoryScale,
  Chart as ChartJS,
  Filler,
  Legend,
  LinearScale,
  LineElement,
  PointElement,
  Tooltip,
} from 'chart.js'
import AnalyticsChart from '../advancedAnalytics/AnalyticsChart.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { learningApi } from '../../scripts/api/learning.js'
import { buildAdvancedAnalyticsView } from '../../scripts/advancedAnalytics/buildReportView.js'
import { cssThemeColor } from '../../scripts/teacher/formatters.js'

ChartJS.register(
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  BarElement,
  ArcElement,
  Filler,
  Tooltip,
  Legend,
)
const animationDuration = () => typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 360
ChartJS.defaults.animation.duration = animationDuration()
ChartJS.defaults.animation.easing = 'easeOutQuart'

export default {
  name: 'ProgressAnalyticsCharts',
  components: { AnalyticsChart },
  mixins: [i18nMixin],
  props: {
    buckets: { type: Array, default: () => [] },
    advanced: { type: Boolean, default: false },
    windowId: { type: String, default: 'month' },
    practiceLabel: { type: String, default: '' },
  },
  data() {
    return {
      report: null,
      advancedError: '',
      advancedLoading: false,
      themeRevision: 0,
      requestId: 0,
      selectedActivityIndex: null,
    }
  },
  computed: {
    practiceConfig() {
      void this.themeRevision
      const rows = Array.isArray(this.buckets) ? this.buckets : []
      if (!rows.length) return null
      const ink = '#4c7b63'
      const text = cssThemeColor('--text-muted', '#68716b')
      return {
        data: {
          labels: rows.map((row) => row.label || row.key),
          datasets: [{
            label: this.practiceLabel || this.t('dashboard.individual_progress.chart_title'),
            data: rows.map((row) => Number(row.value) || 0),
            backgroundColor: rows.map((_row, index) => index === this.selectedActivityIndex ? '#224e39' : ink),
            borderColor: ink,
            borderWidth: 0,
            borderRadius: 6,
            maxBarThickness: 28,
          }],
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          animation: { duration: animationDuration(), easing: 'easeOutQuart' },
          onClick: (_event, elements) => {
            this.selectedActivityIndex = elements.length ? elements[0].index : null
          },
          plugins: { legend: { display: false } },
          scales: {
            x: { ticks: { color: text, maxRotation: 0, autoSkip: true, maxTicksLimit: 6 }, grid: { display: false } },
            y: { beginAtZero: true, ticks: { color: text, precision: 0 }, grid: { color: cssThemeColor('--border', '#e5e3dc') } },
          },
        },
      }
    },
    selectedActivity() {
      const rows = Array.isArray(this.buckets) ? this.buckets : []
      const row = rows[this.selectedActivityIndex]
      return row ? { label: row.label || row.key, value: Number(row.value) || 0 } : null
    },
    advancedView() {
      void this.themeRevision
      if (!this.report) return null
      const view = buildAdvancedAnalyticsView(this.report, this.t.bind(this))
      // A delayed Chart.js resize can run after a tab has destroyed its canvas.
      for (const key of ['practiceChart', 'sessionMixChart', 'aiChart', 'breakdownChart', 'surahPerformanceChart', 'weakImprovementChart']) {
        if (view[key]) view[key].options.resizeDelay = 0
      }
      const tint = (chart, colors) => chart?.data.datasets.forEach((dataset, index) => {
        dataset.backgroundColor = colors[index % colors.length]
        dataset.borderColor = colors[index % colors.length]
      })
      tint(view.practiceChart, ['#507b9b', '#4c7b63'])
      tint(view.sessionMixChart, ['#b7833c', '#4c7b63', '#507b9b'])
      return view
    },
  },
  watch: {
    advanced: { immediate: true, handler() { this.loadAdvanced() } },
    buckets() { this.selectedActivityIndex = null },
    windowId() { this.loadAdvanced() },
  },
  mounted() { window.addEventListener('mutqin:theme-change', this.refreshTheme) },
  beforeUnmount() { this.requestId++; window.removeEventListener('mutqin:theme-change', this.refreshTheme) },
  methods: {
    refreshTheme() { this.themeRevision++ },
    rangeKey() {
      if (this.windowId === 'week') return '7'
      if (this.windowId === 'all') return 'all'
      return '30'
    },
    async loadAdvanced() {
      const requestId = ++this.requestId
      if (!this.advanced) {
        this.report = null
        this.advancedError = ''
        this.advancedLoading = false
        return
      }
      this.advancedError = ''
      this.advancedLoading = true
      try {
        const report = await learningApi.getAdvancedAnalytics({ range: this.rangeKey() })
        if (requestId !== this.requestId) return
        this.report = report
      } catch (_) {
        if (requestId !== this.requestId) return
        this.report = null
        this.advancedError = this.t('dashboard.advanced_analytics.error_load')
      } finally {
        if (requestId === this.requestId) this.advancedLoading = false
      }
    },
  },
}
</script>
