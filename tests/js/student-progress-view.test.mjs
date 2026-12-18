import assert from 'node:assert/strict'
import fs from 'node:fs'
import test from 'node:test'
import { formatPaddedClock } from '../../resources/js/scripts/audio/recordingPlayback.js'
import {
  STUDENT_PROGRESS_SECTION_IDS,
  buildProgressOverviewGroups,
  calendarDaysBetweenRecordings,
  filterWeakPassagesForDisplay,
  flattenProgressOverviewStats,
  formatRecitationComparisonStamp,
  inclusiveCalendarDays,
  mapRecitationImprovementRows,
  mapWordingPassageRows,
  recitationImprovementDifference,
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
  return Object.entries(params).reduce(
    (text, [name, value]) => text.replaceAll(`{${name}}`, String(value ?? '')),
    key,
  )
}

const en = JSON.parse(fs.readFileSync(new URL('../../resources/js/locales/en.json', import.meta.url), 'utf8'))

function enT(key, params = {}) {
  const template = key.split('.').reduce((node, part) => node?.[part], en)
  const text = typeof template === 'string' ? template : key
  return Object.entries(params).reduce(
    (out, [name, value]) => out.replaceAll(`{${name}}`, String(value ?? '')),
    text,
  )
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

test('recitation improvement difference names the calendar gap', () => {
  assert.equal(
    recitationImprovementDifference(enT, { comparison: 'counts_only', delta: -10, baseline_mistakes: 12, latest_mistakes: 2 }, { calendarDays: 16 }),
    'MashaAllah — 10 fewer mistakes · 16 days.',
  )
  assert.equal(
    recitationImprovementDifference(enT, { comparison: 'full', delta: 0, baseline_mistakes: 1, latest_mistakes: 1 }, { calendarDays: 3 }),
    'Unchanged · 3 days.',
  )
  assert.equal(
    recitationImprovementDifference(enT, { comparison: 'counts_only', delta: 2, baseline_mistakes: 1, latest_mistakes: 3 }, { calendarDays: 0, name: 'Abdullah' }),
    'Abdullah: 2 more mistakes · same day.',
  )
  assert.equal(
    recitationImprovementDifference(enT, { comparison: 'counts_only', delta: -1, baseline_mistakes: 2, latest_mistakes: 1 }, { calendarDays: null }),
    'MashaAllah — 1 fewer mistake.',
  )
})

test('recitation comparison uses real stamps, durations and stays collapsed', () => {
  const rows = mapRecitationImprovementRows(enT, [{
    key: 'mulk',
    label: 'Al-Mulk · 1–10',
    ayah_start: 1,
    ayah_end: 10,
    status: 'comparable',
    baseline_at: '2026-12-01T10:30:00Z',
    latest_at: '2026-12-17T09:15:00Z',
    baseline: {
      at: '2026-12-01T10:30:00Z',
      audio: { available: true, url: '/a', duration_ms: 134000 },
    },
    latest: {
      at: '2026-12-17T09:15:00Z',
      audio: { available: true, url: '/b', duration_ms: 128000 },
      attempt_id: 2,
    },
    wording: {
      comparison: 'full',
      baseline_mistakes: 12,
      latest_mistakes: 2,
      delta: -10,
      corrected: [{ ayah: 1, word_index: 0 }],
    },
  }, {
    key: 'waiting',
    label: 'Al-Fatiha · 1',
    ayah_start: 1,
    ayah_end: 1,
    status: 'awaiting_another',
    baseline: { at: '2026-12-17T09:15:00Z', audio: { available: false } },
    wording: { comparison: 'unavailable', baseline_mistakes: null, latest_mistakes: null, delta: null },
  }], { locale: 'en', timeZone: 'UTC', name: 'Abdullah' })

  assert.equal(rows[0].surahLabel, 'Surah Al-Mulk')
  assert.equal(rows[0].ayahLabel, 'Ayahs 1–10')
  assert.equal(rows[0].statusLabel, 'Improved')
  assert.equal(rows[0].deltaChip, '−10')
  assert.equal(rows[0].periodLabel, '16 days apart')
  assert.equal(rows[0].tone, 'fewer')
  assert.equal(rows[0].baselineAtLabel, '1 Dec 2026, 10:30 AM')
  assert.equal(rows[0].latestAtLabel, '17 Dec 2026, 9:15 AM')
  assert.equal(rows[0].baselineDurationMs, 134000)
  assert.equal(rows[0].latestDurationMs, 128000)
  assert.equal(rows[0].showWordLists, undefined)
  assert.equal(rows[0].baselineMistakes, 12)
  assert.equal(rows[0].latestMistakes, 2)
  assert.equal(rows[0].difference, 'MashaAllah — 10 fewer mistakes · 16 days.')
  assert.equal(rows[1].statusLabel, 'One more reading needed')
  assert.equal(rows[1].statusDetail, 'One more reading needed')
  assert.equal(rows[1].tone, 'waiting')
  assert.equal(rows[1].showLatest, false)
  assert.equal(rows[1].difference, '')
  assert.equal(rows[1].baselineDurationMs, null)
  assert.equal(rows[1].hasAnyAudio, false)
})

test('same-day and missing recordings are not invented', () => {
  assert.equal(calendarDaysBetweenRecordings('2026-12-17T01:00:00Z', '2026-12-17T09:15:00Z', 'UTC'), 0)
  assert.equal(calendarDaysBetweenRecordings('2026-12-01T23:30:00Z', '2026-12-02T00:30:00Z', 'America/Los_Angeles'), 0)
  assert.equal(calendarDaysBetweenRecordings('2026-12-01T23:30:00Z', '2026-12-02T00:30:00Z', 'UTC'), 1)
  assert.equal(calendarDaysBetweenRecordings(null, '2026-12-17T09:15:00Z', 'UTC'), null)
  assert.equal(formatRecitationComparisonStamp(null, 'en', 'UTC'), '')
  assert.equal(formatRecitationComparisonStamp('not-a-date', 'en', 'UTC'), '')
  assert.equal(formatPaddedClock(134), '02:14')
  assert.equal(formatPaddedClock(128), '02:08')
  assert.equal(formatPaddedClock(0), '')
  assert.equal(formatPaddedClock(null), '')

  const rows = mapRecitationImprovementRows(enT, [{
    key: 'thin',
    label: 'Al-Qalam · 1–15',
    ayah_start: 1,
    ayah_end: 15,
    status: 'recordings_only',
    baseline_at: '2026-12-01T10:30:00Z',
    latest_at: '2026-12-17T09:15:00Z',
    baseline: { at: '2026-12-01T10:30:00Z', audio: { available: true, url: '/a', duration_ms: null } },
    latest: { at: '2026-12-17T09:15:00Z', audio: { available: true, url: '/b' }, attempt_id: 9 },
    wording: { comparison: 'unavailable', baseline_mistakes: null, latest_mistakes: null, delta: null },
  }], { locale: 'en', timeZone: 'UTC' })
  assert.equal(rows[0].statusLabel, "Can't compare yet")
  assert.equal(rows[0].statusDetail, 'You can listen. Mistakes aren’t counted yet.')
  assert.equal(rows[0].tone, 'unknown')
  assert.equal(rows[0].showCounts, false)
  assert.equal(rows[0].difference, '')
  assert.equal(rows[0].baselineDurationMs, null)
  assert.equal(rows[0].latestDurationMs, null)
  assert.equal(rows[0].baselineAudio, '/a')
  assert.equal(rows[0].hasAnyAudio, true)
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
  assert.doesNotMatch(customUrl, /window=/)
  assert.doesNotMatch(customUrl, /from=/)
  assert.match(url, /tab=home/)
  assert.doesNotMatch(url, /window=/)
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
