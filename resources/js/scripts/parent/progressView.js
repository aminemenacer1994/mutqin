import { filterWeakPassagesForDisplay } from '../dashboard/studentProgressView.js'
import { metricScopeText, withMetricScope } from '../teacher/homeworkMonitor.js'
import { homeworkIndicatorFromDisplayStatus, homeworkStatusLabelKey } from '../learning/homeworkStatus.js'

const TREND_MIN_BUCKETS = 2
const EMPTY_METRIC = '—'

export const PARENT_PROGRESS_ACTIVITIES = ['nazra', 'hifz', 'tajweed', 'revision']

function rangeLabel(range) {
  if (!range?.surah_name) return ''
  const end = range.ayah_end !== range.ayah_start ? `–${range.ayah_end}` : ''
  return `${range.surah_name} · ${range.ayah_start}${end}`
}

export function bucketLine(bucket) {
  const items = bucket?.items || []
  if (!items.length) return ''
  return items.map((range) => rangeLabel(range)).filter(Boolean).join(', ')
}

export function showAssignmentTrends(trends) {
  const rows = Array.isArray(trends) ? trends.filter((row) => Number(row?.due || 0) > 0) : []
  return rows.length >= TREND_MIN_BUCKETS
}

export function showWordingTrend(wording) {
  if (!wording) return false
  const passages = Number(wording.comparable_passages || 0)
  const direction = String(wording.direction || 'insufficient')
  return passages >= 2 && direction !== 'insufficient'
}

export function wordingDirectionKey(direction) {
  const key = `parent.wording_${direction}`
  const known = new Set(['insufficient', 'improving', 'slipping', 'mixed', 'steady'])
  return known.has(direction) ? key : 'parent.wording_insufficient'
}

export function progressSummaryLine(t, payload, window) {
  const count = Number(payload?.practice_volume?.ayah_rows || 0)
  const when = t(window === 'week' ? 'parent.progress_when_week' : 'parent.progress_when_month')
  if (!count) return t('parent.progress_quiet')
  if (count === 1) return t('parent.progress_simple_one', { when })
  return t('parent.progress_simple', { count, when })
}

export function lifetimeMetricRows(t, payload) {
  const coverage = payload?.coverage || {}
  const validated = payload?.validated_memorisation || {}
  const rows = [
    {
      key: 'memorised',
      label: withMetricScope(t('parent.kpi_memorised'), metricScopeText(t, 'all')),
      value: coverage.memorised_ayahs ?? 0,
      hint: coverage.coverage_percent
        ? t('parent.progress_coverage', { n: coverage.coverage_percent })
        : '',
    },
    {
      key: 'learning',
      label: withMetricScope(t('parent.progress_current_learning'), metricScopeText(t, 'all')),
      value: coverage.learning_ayahs ?? 0,
      hint: bucketLine(coverage.new_memorisation) || t('parent.learning_empty'),
    },
    {
      key: 'revision',
      label: withMetricScope(t('parent.progress_revision'), metricScopeText(t, 'all')),
      value: coverage.reviewing_ayahs ?? 0,
      hint: bucketLine(coverage.recent_revision) || bucketLine(coverage.older_revision) || t('parent.progress_none_yet'),
    },
  ]
  if (validated.validated_ayahs) {
    rows.push({
      key: 'validated',
      label: withMetricScope(t('parent.kpi_validated'), metricScopeText(t, 'all')),
      value: validated.validated_ayahs,
      hint: bucketLine(validated.ranges) || '',
    })
  }
  return rows
}

function homeworkPeriodMetric(t, assignments) {
  const due = Number(assignments.due || 0)
  const completed = Number(assignments.completed || 0)
  if (due === 0) {
    return {
      value: EMPTY_METRIC,
      hint: t('parent.progress_trends_empty'),
      empty: true,
    }
  }
  const value = assignments.completion_percent != null
    ? t('parent.progress_assignments_rate', { n: assignments.completion_percent })
    : t('parent.progress_assignments_due_completed', { due, completed })
  const hint = assignments.missed
    ? t('parent.progress_assignments_missed_count', { n: assignments.missed })
    : ''
  return { value, hint, empty: false }
}

export function periodMetricRows(t, payload, window) {
  const practice = payload?.practice_volume || {}
  const assignments = payload?.assignment_completion || {}
  const when = t(window === 'week' ? 'parent.progress_when_week' : 'parent.progress_when_month')
  const scope = metricScopeText(t, window === 'week' ? 'week' : 'month')
  const rows = [
    {
      key: 'practice',
      label: withMetricScope(t('parent.kpi_practice'), scope),
      value: practice.ayah_rows ?? 0,
      hint: t('parent.progress_practice_hint', { when }),
      empty: false,
    },
  ]
  if (assignments.due !== undefined) {
    const homework = homeworkPeriodMetric(t, assignments)
    rows.push({
      key: 'assignments',
      label: withMetricScope(t('parent.progress_assignments'), scope),
      ...homework,
    })
  }
  return rows
}

/** Period-only overview cards (no lifetime memorisation totals). */
export function progressSummaryCards(t, payload, window) {
  const practice = payload?.practice_volume || {}
  const assignments = payload?.assignment_completion || {}
  const when = t(window === 'week' ? 'parent.progress_when_week' : 'parent.progress_when_month')
  const scope = metricScopeText(t, window === 'week' ? 'week' : 'month')
  const homework = homeworkPeriodMetric(t, assignments)
  return [
    {
      key: 'practice',
      label: withMetricScope(t('parent.kpi_practice'), scope),
      value: practice.ayah_rows ?? 0,
      hint: t('parent.progress_practice_hint', { when }),
      icon: 'bi bi-activity',
      empty: false,
    },
    {
      key: 'assignments',
      label: withMetricScope(t('parent.progress_assignments'), scope),
      value: homework.value,
      hint: homework.hint || t('parent.progress_period_scope', { when }),
      icon: 'bi bi-journal-check',
      empty: homework.empty,
    },
  ]
}

export function teacherReviewedAssessments(assessments, limit = 3) {
  return (Array.isArray(assessments) ? assessments : [])
    .filter((row) => row && typeof row === 'object' && Object.keys(row).length > 0)
    .filter(
      (row) =>
        row.source === 'teacher_reviewed'
        && (row.teacher_note || row.word_match_percent != null || row.teacher_score != null),
    )
    .sort((a, b) => {
      const aTime = Date.parse(a.reviewed_at || a.created_at || a.at || '') || 0
      const bTime = Date.parse(b.reviewed_at || b.created_at || b.at || '') || 0
      if (aTime !== bTime) return bTime - aTime
      return Number(b.attempt_id || 0) - Number(a.attempt_id || 0)
    })
    .slice(0, limit)
}

export function parentWeakPassages(passages) {
  return filterWeakPassagesForDisplay(passages)
}

export function filterProgressHomeworkItems(items, activity = null) {
  const rows = Array.isArray(items) ? items : []
  if (!activity) return rows
  return rows.filter((row) => String(row?.activity || '') === activity)
}

export function progressHomeworkDueState(item, now = Date.now()) {
  if (!item || item.status === 'completed') return 'completed'
  const due = item.due_at ? Date.parse(item.due_at) : NaN
  if (Number.isFinite(due) && due < now) return 'overdue'
  if (item.status === 'awaiting_confirmation') return 'awaiting_confirmation'
  if (item.status === 'in_progress') return 'in_progress'
  return 'pending'
}

export function progressHomeworkStatusKey(state) {
  return homeworkStatusLabelKey(homeworkIndicatorFromDisplayStatus(state))
}