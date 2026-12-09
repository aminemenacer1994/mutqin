import test from 'node:test'
import assert from 'node:assert/strict'
import { pathToFileURL, fileURLToPath } from 'node:url'
import path from 'node:path'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')

async function loadModule(relPath) {
  const absolute = path.join(root, relPath)
  return import(pathToFileURL(absolute).href)
}

const { toQueryParams, formatPeriodLabel, defaultRangeParams } = await loadModule(
  'resources/js/scripts/advancedAnalytics/dateRange.js',
)
const { resolveInsights } = await loadModule(
  'resources/js/scripts/advancedAnalytics/insightsCopy.js',
)
const { buildAdvancedAnalyticsView } = await loadModule(
  'resources/js/scripts/advancedAnalytics/buildReportView.js',
)

test('default range is last 30 days', () => {
  assert.deepEqual(defaultRangeParams(), { range: '30', from: '', to: '' })
})

test('custom range query params', () => {
  assert.deepEqual(
    toQueryParams({ range: 'custom', from: '2026-01-01', to: '2026-01-15' }),
    { range: 'custom', from: '2026-01-01', to: '2026-01-15' },
  )
})

test('period label uses i18n key', () => {
  const label = formatPeriodLabel(
    { preset: '30', from: '2026-01-01', to: '2026-01-30', label_days: 30 },
    (key, params) => `${key}:${params.days}`,
  )
  assert.equal(label, 'dashboard.advanced_analytics.period_days:30')
})

test('insights resolve known keys only', () => {
  const t = (key, params = {}) => {
    if (key.includes('insight_ai_improved')) return `improved ${params.points}`
    return key
  }
  const rows = resolveInsights([
    { key: 'ai_accuracy_improved', params: { points: 8 }, tone: 'trend' },
    { key: 'unknown_thing', params: {}, tone: 'trend' },
  ], t)
  assert.equal(rows.length, 1)
  assert.equal(rows[0].text, 'improved 8')
})

test('advanced report view builds real surah, consistency and repeat-ayah charts', () => {
  const t = (key) => key
  const view = buildAdvancedAnalyticsView({
    period: { preset: '30', from: '2026-11-10', to: '2026-12-09', label_days: 30 },
    overview: { ai_checks: 3, practice_days: 2, ai_accuracy: 82, practice_time_seconds: 120, ayahs_practised: 2, revision_sessions: 1 },
    series: {
      practice_activity: [{ key: '2026-12-09', label: '9 Dec', sessions: 1, revision_sessions: 1, ai_checks: 3, duration_seconds: 120 }],
      ai_performance: [{ date: '2026-12-09', accuracy: 82, checks: 3 }],
      surah_performance: [{ surah_number: 112, surah_name: 'Al-Ikhlas', average_match: 82, assessments: 3 }],
      practice_consistency: [
        { date: '2026-12-08', activity: 0, sessions: 0, checks: 0 },
        { date: '2026-12-09', activity: 2, sessions: 1, checks: 1 },
      ],
      weak_ayah_improvement: [{ key: '112:1', surah_number: 112, surah_name: 'Al-Ikhlas', ayah_number: 1, attempts: 2, first_match: 74, latest_match: 82, direction: 'improving' }],
    },
    attention_ayahs: [],
    insights: [],
  }, t)

  assert.equal(view.surahPerformanceChart.options.indexAxis, 'y')
  assert.equal(view.surahPerformanceChart.data.datasets[0].data[0], 82)
  assert.equal(view.surahPerformanceChart.data.datasets[0].assessments[0], 3)
  assert.equal(view.weakImprovementChart.data.datasets[1].data[0], 82)
  assert.equal(view.practiceConsistency[1].intensity, 4)
  assert.equal(view.cards.length, 4)
  assert.equal(view.cards.find((card) => card.key === 'ai_checks').value, '3')
  assert.equal(view.practiceChart.type, undefined)
  assert.deepEqual(view.practiceChart.data.datasets.map((dataset) => dataset.data[0]), [3, 1])
})

test('repeated-ayah chart stays absent when the API has no comparable attempts', () => {
  const view = buildAdvancedAnalyticsView({ series: { weak_ayah_improvement: [] } }, (key) => key)
  assert.equal(view.weakImprovementChart, null)
})
