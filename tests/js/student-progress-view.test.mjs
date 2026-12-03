import assert from 'node:assert/strict'
import test from 'node:test'
import {
  STUDENT_PROGRESS_SECTION_IDS,
  buildProgressOverviewGroups,
  filterWeakPassagesForDisplay,
  flattenProgressOverviewStats,
  inclusiveCalendarDays,
  mapWordingPassageRows,
  progressMetricDisplay,
  progressOverviewLeadLine,
  wordingTrendSummary,
} from '../../resources/js/scripts/dashboard/studentProgressView.js'
import {
  buildWeeklyLearningSummaryView,
  formatWeeklyPracticeDuration,
  weeklyDurationDeltaLabel,
} from '../../resources/js/scripts/dashboard/studentProgressWeeklySummary.js'
import { progressWindowFromSearch, studentDashboardUrlForPane } from '../../resources/js/scripts/dashboard/studentDashboardNavigation.js'

const t = (key, params = {}) => {
  if (key === 'dashboard.progress_recitation_wording_summary') {
    return `${params.n} passages ${params.direction}`
  }
  if (key === 'dashboard.progress_recitation_wording_raw') return `${params.n} raw`
  if (key === 'dashboard.progress_recitation_wording_empty') return 'empty'
  if (key === 'dashboard.progress_wording_improving') return 'improving'
  if (key === 'dashboard.progress_period_heading') return `last ${params.days} days`
  if (key === 'dashboard.progress_wording_sample') return `${params.n} checks`
  if (key === 'dashboard.progress_overview_lead_quiet') return 'quiet'
  return key
}

test('progress metric display separates missing values from real zero', () => {
  assert.equal(progressMetricDisplay(3), '3')
  assert.equal(progressMetricDisplay(null), '—')
  assert.equal(progressMetricDisplay(undefined), '—')
  assert.equal(progressMetricDisplay(0), '0')
})

test('overview groups separate lifetime memorised from period checks', () => {
  const groups = buildProgressOverviewGroups(t, {
    memorised: { value: 12, period_days: null },
    revised: { value: 4, period_days: 7 },
    recited: { value: 2, period_days: 7 },
    ai_checks: { value: 40, period_value: 5, period_days: null },
  }, { periodDays: 7 })
  assert.equal(groups.lifetime[0].value, '12')
  assert.equal(groups.period.find((row) => row.key === 'ai_checks').value, '5')
  assert.equal(groups.period.find((row) => row.key === 'revised').value, '4')
})

test('wording summary skips steady judgement for a single passage', () => {
  const raw = wordingTrendSummary(t, { comparable_passages: 1, direction: 'steady' })
  assert.match(raw, /1 raw/)
  const trend = wordingTrendSummary(t, { comparable_passages: 2, direction: 'improving' })
  assert.match(trend, /improving/)
})

test('overview stat cards use compact values and lifetime scope', () => {
  const groups = buildProgressOverviewGroups(t, {
    memorised: { value: 5, period_days: null },
    revised: { value: 0, period_days: 7 },
    recited: { value: 2, period_days: 7 },
    ai_checks: { value: 0, period_value: 0 },
  }, { periodDays: 7 })
  const cards = flattenProgressOverviewStats(groups)
  assert.equal(cards.find((row) => row.metricKey === 'memorised').scope, 'lifetime')
  assert.equal(cards.find((row) => row.metricKey === 'revised').value, '0')
})

test('wording rows expose sample size instead of raw strings only', () => {
  const rows = mapWordingPassageRows(t, [{
    label: 'Al-Fatiha · 1',
    first: 82,
    latest: 90,
    checks: 3,
    direction: 'up',
    latest_at: '2026-01-01T00:00:00Z',
  }])
  assert.match(rows[0].sampleLabel, /3/)
  assert.equal(rows[0].directionClass, 'is-improving')
})

test('weekly summary keeps ai and teacher metrics separate', () => {
  const view = buildWeeklyLearningSummaryView(t, {
    is_empty: false,
    period: { from: '2026-11-24', to: '2026-11-30' },
    assignments: { due: 2, completed: 1 },
    revision: { sessions_completed: 2 },
    practice: { duration_seconds: 3600, duration_sessions: 2, ai_checks: 3, provenance: 'automated' },
    attendance: { rate_percent: 80, total: 4, missing: false },
    assessments: {
      teacher_tajweed_reviews: 1,
      teacher_tajweed_average: 7,
      teacher_provenance: 'teacher_verified',
      ai_provenance: 'automated',
    },
    comparison: { comparable: true, assignments_completed_delta: 1, ai_checks_delta: 2 },
  })
  const aiRow = view.rows.find((row) => row.key === 'ai_checks')
  const teacherRow = view.rows.find((row) => row.key === 'teacher_reviews')
  assert.equal(aiRow.badge.key, 'ai')
  assert.equal(teacherRow.badge.key, 'teacher')
  assert.match(view.compareLine, /compare/i)
})

test('weekly practice duration distinguishes missing from recorded zero', () => {
  assert.equal(formatWeeklyPracticeDuration(null, t), '—')
  assert.equal(formatWeeklyPracticeDuration(0, t), 'dashboard.progress_weekly_duration_s')
  assert.equal(formatWeeklyPracticeDuration(-10, t), 'dashboard.progress_weekly_duration_s')
})

test('weekly summary keeps genuine zeroes and formats duration comparisons', () => {
  const translate = (key, params = {}) => `${key}:${params.n ?? params.hours ?? params.seconds ?? params.minutes ?? ''}`
  const view = buildWeeklyLearningSummaryView(translate, {
    assignments: { due: 1, completed: 0 },
    revision: { sessions_completed: 0 },
    practice: { duration_seconds: 0, duration_sessions: 1, ai_checks: 0 },
    attendance: { missing: true },
    assessments: { teacher_tajweed_reviews: 0 },
    comparison: { comparable: true, practice_duration_delta: -600 },
  })
  assert.equal(view.rows.find(row => row.key === 'ai_checks').value, '0')
  assert.equal(view.rows.find(row => row.key === 'assignments_completed').value, '0')
  assert.match(view.rows.find(row => row.key === 'practice_duration').delta, /10/)
  assert.doesNotMatch(view.rows.find(row => row.key === 'practice_duration').delta, /600/)
  assert.match(weeklyDurationDeltaLabel(translate, 3600), /1/)
})

test('calendar date counts stay integral across clock changes', () => {
  assert.equal(inclusiveCalendarDays('2026-03-28', '2026-03-30'), 3)
  assert.equal(inclusiveCalendarDays('2026-10-24', '2026-10-26'), 3)
  assert.equal(inclusiveCalendarDays('2026-02-30', '2026-03-01'), null)
})

test('overview lead stays quiet without activity', () => {
  const line = progressOverviewLeadLine(t, {
    revised: { value: 0, period_days: 7 },
    recited: { value: 0, period_days: 7 },
    ai_checks: { period_value: 0 },
  }, { periodDays: 7 })
  assert.match(line, /quiet|dashboard.progress_overview_lead_quiet/)
})

test('weak passages respect minimum evidence', () => {
  const rows = filterWeakPassagesForDisplay([
    { id: 1, count: 1 },
    { id: 2, count: 2 },
  ])
  assert.equal(rows.length, 1)
  assert.equal(rows[0].id, 2)
})

test('progress window persists in dashboard url', () => {
  assert.equal(progressWindowFromSearch('?tab=progress&window=week'), 'week')
  assert.equal(progressWindowFromSearch('?tab=progress&window=custom'), 'custom')
  const url = studentDashboardUrlForPane({ href: 'http://localhost/progress' }, 'progress', { progressWindow: 'month' })
  const customUrl = studentDashboardUrlForPane(
    { href: 'http://localhost/progress' },
    'progress',
    { progressWindow: 'custom', progressFrom: '2026-11-01', progressTo: '2026-11-15' },
  )
  assert.match(customUrl, /window=custom/)
  assert.match(customUrl, /from=2026-11-01/)
  assert.match(url, /tab=progress/)
  assert.match(url, /window=month/)
  assert.doesNotMatch(studentDashboardUrlForPane({ href: 'http://localhost/progress?window=week' }, 'home'), /window=/)
})

assert.deepEqual(STUDENT_PROGRESS_SECTION_IDS, [
  'dash-progress',
  'progress-memorisation',
  'progress-recitation',
  'progress-feedback',
  'achievements',
])

console.log('student-progress-view.test.mjs: ok')
