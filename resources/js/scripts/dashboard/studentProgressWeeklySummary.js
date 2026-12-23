import { progressMetricDisplay } from './studentProgressView.js'
import { formatUnambiguousDate } from '../../utils/appDateTime.js'

function asInt(value) {
  const n = Number(value)
  return Number.isFinite(n) ? Math.round(n) : null
}

export function formatWeeklyPracticeDuration(seconds, t) {
  if (seconds == null || seconds === '') return '—'
  const total = Math.max(0, Math.round(Number(seconds)))
  if (!Number.isFinite(total)) return '—'
  const hours = Math.floor(total / 3600)
  const minutes = Math.floor((total % 3600) / 60)
  if (hours > 0) {
    return t('dashboard.progress_weekly_duration_hm', { hours, minutes })
  }
  if (minutes > 0) {
    return t('dashboard.progress_weekly_duration_m', { minutes })
  }
  return t('dashboard.progress_weekly_duration_s', { seconds: total })
}

export function weeklySummaryDeltaLabel(t, delta, { suffix = '' } = {}) {
  const n = asInt(delta)
  if (n == null || n === 0) return ''
  if (n > 0) return t('dashboard.progress_weekly_delta_up', { n: `${n}${suffix}` })
  return t('dashboard.progress_weekly_delta_down', { n: `${Math.abs(n)}${suffix}` })
}

export function weeklyDurationDeltaLabel(t, seconds) {
  const delta = asInt(seconds)
  if (delta == null || delta === 0) return ''
  const duration = formatWeeklyPracticeDuration(Math.abs(delta), t)
  return t(delta > 0 ? 'dashboard.progress_weekly_delta_up' : 'dashboard.progress_weekly_delta_down', { n: duration })
}

function provenanceBadge(t, provenance) {
  if (provenance === 'teacher_verified') {
    return { key: 'teacher', label: t('dashboard.progress_weekly_badge_teacher') }
  }
  if (provenance === 'automated') {
    return { key: 'ai', label: t('dashboard.progress_weekly_badge_automated') }
  }
  return null
}

/**
 * Compact stat rows for the calendar-week summary card on the progress overview.
 */
export function buildWeeklyLearningSummaryView(t, summary, locale = 'en') {
  if (!summary || typeof summary !== 'object') {
    return { periodLabel: '', rows: [], compareLine: '', noteLine: '', empty: true }
  }

  const period = summary.period || {}
  const from = period.from ? (formatUnambiguousDate(String(period.from), locale) || String(period.from)) : ''
  const to = period.to ? (formatUnambiguousDate(String(period.to), locale) || String(period.to)) : ''
  const periodLabel = from && to
    ? t('dashboard.progress_weekly_period', { from, to })
    : t('dashboard.progress_weekly_period_short')

  const assignments = summary.assignments || {}
  const revision = summary.revision || {}
  const practice = summary.practice || {}
  const attendance = summary.attendance || {}
  const assessments = summary.assessments || {}
  const comparison = summary.comparison || {}

  const rows = [
    {
      key: 'assignments_completed',
      label: t('dashboard.progress_weekly_assignments'),
      value: progressMetricDisplay(assignments.completed),
      hint: Number(assignments.due || 0) > 0
        ? t('dashboard.progress_weekly_assignments_hint', {
          completed: Number(assignments.completed || 0),
          due: Number(assignments.due || 0),
        })
        : t('dashboard.progress_weekly_assignments_none'),
      delta: comparison.comparable ? weeklySummaryDeltaLabel(t, comparison.assignments_completed_delta) : '',
      provenance: 'teacher_verified',
    },
    {
      key: 'revision_sessions',
      label: t('dashboard.progress_weekly_revision'),
      value: progressMetricDisplay(revision.sessions_completed),
      hint: t('dashboard.progress_weekly_revision_hint'),
      delta: comparison.comparable ? weeklySummaryDeltaLabel(t, comparison.revision_sessions_delta) : '',
      provenance: 'automated',
    },
    {
      key: 'practice_duration',
      label: t('dashboard.progress_weekly_practice_time'),
      value: formatWeeklyPracticeDuration(practice.duration_seconds, t),
      hint: practice.duration_seconds == null
        ? t('dashboard.progress_weekly_practice_time_missing')
        : t('dashboard.progress_weekly_practice_time_hint', { n: Number(practice.duration_sessions || 0) }),
      delta: comparison.comparable
        ? weeklyDurationDeltaLabel(t, comparison.practice_duration_delta)
        : '',
      provenance: 'automated',
    },
    {
      key: 'attendance',
      label: t('dashboard.progress_weekly_attendance'),
      value: attendance.missing
        ? '—'
        : (attendance.rate_percent == null
          ? '—'
          : `${Number(attendance.rate_percent)}%`),
      hint: attendance.missing
        ? t('dashboard.progress_weekly_attendance_missing')
        : t('dashboard.progress_weekly_attendance_hint', { n: Number(attendance.total || 0) }),
      delta: comparison.comparable && comparison.attendance_rate_delta != null
        ? weeklySummaryDeltaLabel(t, comparison.attendance_rate_delta, { suffix: '%' })
        : '',
      provenance: 'teacher_verified',
    },
    {
      key: 'ai_checks',
      label: t('dashboard.progress_weekly_ai_checks'),
      value: progressMetricDisplay(practice.ai_checks),
      hint: t('dashboard.progress_weekly_ai_checks_hint'),
      delta: comparison.comparable ? weeklySummaryDeltaLabel(t, comparison.ai_checks_delta) : '',
      provenance: 'automated',
      badge: provenanceBadge(t, 'automated'),
    },
    {
      key: 'teacher_reviews',
      label: t('dashboard.progress_weekly_teacher_reviews'),
      value: progressMetricDisplay(assessments.teacher_tajweed_reviews),
      hint: assessments.teacher_tajweed_average != null
        ? t('dashboard.progress_weekly_teacher_reviews_avg', { avg: assessments.teacher_tajweed_average })
        : t('dashboard.progress_weekly_teacher_reviews_hint'),
      delta: comparison.comparable ? weeklySummaryDeltaLabel(t, comparison.teacher_reviews_delta) : '',
      provenance: 'teacher_verified',
      badge: provenanceBadge(t, 'teacher_verified'),
    },
  ].map((row) => ({
    ...row,
    empty: row.value === '—',
    badge: row.badge || provenanceBadge(t, row.provenance),
  }))

  const compareLine = comparison.comparable
    ? t('dashboard.progress_weekly_compare_on')
    : t('dashboard.progress_weekly_compare_off')

  const noteLine = t('dashboard.progress_weekly_provenance_note')

  return {
    periodLabel,
    rows,
    compareLine,
    noteLine,
    empty: Boolean(summary.is_empty),
  }
}
