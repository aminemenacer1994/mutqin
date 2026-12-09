<template>
  <div class="ip-charts">
    <div v-if="practiceConfig" class="ip-chart" role="img" :aria-label="practiceLabel">
      <AnalyticsChart type="bar" :config="practiceConfig" :label="practiceLabel" />
    </div>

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
      <section v-if="advancedView.aiChart" class="ip-chart-card">
        <h3>{{ t('dashboard.advanced_analytics.chart_ai_title') }}</h3>
        <p>{{ t('dashboard.advanced_analytics.chart_ai_hint') }}</p>
        <div class="ip-chart">
          <AnalyticsChart :config="advancedView.aiChart" :label="t('dashboard.advanced_analytics.chart_ai_title')" />
        </div>
      </section>
      <section v-if="advancedView.breakdownChart" class="ip-chart-card">
        <h3>{{ t('dashboard.advanced_analytics.chart_breakdown_title') }}</h3>
        <p>{{ t('dashboard.advanced_analytics.chart_breakdown_hint') }}</p>
        <div class="ip-chart">
          <AnalyticsChart type="doughnut" :config="advancedView.breakdownChart" :label="t('dashboard.advanced_analytics.chart_breakdown_title')" />
        </div>
      </section>
    </div>
    <p v-else-if="advanced && advancedError" class="individual-progress__note">{{ advancedError }}</p>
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
      requestId: 0,
    }
  },
  computed: {
    practiceConfig() {
      const rows = Array.isArray(this.buckets) ? this.buckets : []
      if (!rows.length) return null
      const ink = '#8b5e3c'
      return {
        data: {
          labels: rows.map((row) => row.label || row.key),
          datasets: [{
            label: this.practiceLabel || this.t('dashboard.individual_progress.chart_title'),
            data: rows.map((row) => Number(row.value) || 0),
            backgroundColor: 'rgba(139, 94, 60, 0.78)',
            borderColor: ink,
            borderWidth: 0,
            borderRadius: 6,
            maxBarThickness: 28,
          }],
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          animation: false,
          plugins: { legend: { display: false } },
          scales: {
            x: { ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 6 }, grid: { display: false } },
            y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(120, 100, 70, 0.16)' } },
          },
        },
      }
    },
    advancedView() {
      if (!this.report) return null
      return buildAdvancedAnalyticsView(this.report, this.t.bind(this))
    },
  },
  watch: {
    advanced: { immediate: true, handler() { this.loadAdvanced() } },
    windowId() { this.loadAdvanced() },
  },
  methods: {
    rangeKey() {
      if (this.windowId === 'week') return '7'
      if (this.windowId === 'all') return 'all'
      return '30'
    },
    async loadAdvanced() {
      if (!this.advanced) {
        this.report = null
        this.advancedError = ''
        return
      }
      const requestId = ++this.requestId
      this.advancedError = ''
      try {
        const report = await learningApi.getAdvancedAnalytics({ range: this.rangeKey() })
        if (requestId !== this.requestId) return
        this.report = report
      } catch (_) {
        if (requestId !== this.requestId) return
        this.report = null
        this.advancedError = this.t('dashboard.advanced_analytics.error_load')
      }
    },
  },
}
</script>
