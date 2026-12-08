import { countDisplayTone } from './statusSemantic'

export const LEARNING_STATUS_KEYS = [
  'on_track',
  'improving',
  'requires_support',
  'behind_plan',
  'insufficient_evidence',
]

/** Optional columns. Name, homework, still open, latest submission, follow-up, last seen, and view stay visible. */
export const DEFAULT_PERFORMANCE_COLUMNS = []

export const ALL_PERFORMANCE_COLUMNS = [
  'revision',
  'attendance',
  'mistakes',
  'assessment',
  'status',
]

const STORAGE_KEY = 'mutqin.teacher.students.performanceColumns.v2'
const LEGACY_STORAGE_KEY = 'mutqin.teacher.students.performanceColumns'

export function learningStatusTone(key) {
  switch (key) {
    case 'on_track':
      return 'good'
    case 'improving':
      return 'info'
    case 'requires_support':
      return 'attention'
    case 'behind_plan':
      return 'revision'
    case 'insufficient_evidence':
      return 'muted'
    default:
      return 'muted'
  }
}

export function learningStatusLabel(key, t) {
  const map = {
    on_track: 'teacher.performance_status_on_track',
    improving: 'teacher.performance_status_improving',
    requires_support: 'teacher.performance_status_support',
    behind_plan: 'teacher.performance_status_behind_plan',
    insufficient_evidence: 'teacher.performance_status_insufficient',
  }
  return t(map[key] || 'teacher.performance_status_insufficient')
}

export function lastAssessmentLabel(student, formatWhen, t) {
  const assessment = student?.last_teacher_assessment
  if (!assessment?.assessed_at) return t('teacher.performance_no_assessment')
  const score = assessment.tajweed_score
  const when = formatWhen(assessment.assessed_at)
  if (score == null) return when
  return t('teacher.performance_assessment_score', { score, when })
}

const REMOVED_PERFORMANCE_COLUMNS = new Set(['class', 'tracks', 'homework', 'ai'])

export function loadPerformanceColumns() {
  try {
    if (window.localStorage.getItem(LEGACY_STORAGE_KEY) !== null) {
      window.localStorage.removeItem(LEGACY_STORAGE_KEY)
      window.localStorage.removeItem(STORAGE_KEY)
      savePerformanceColumns([...DEFAULT_PERFORMANCE_COLUMNS])
      return [...DEFAULT_PERFORMANCE_COLUMNS]
    }
    const raw = window.localStorage.getItem(STORAGE_KEY)
    if (!raw) return [...DEFAULT_PERFORMANCE_COLUMNS]
    const parsed = JSON.parse(raw)
    if (!Array.isArray(parsed)) return [...DEFAULT_PERFORMANCE_COLUMNS]
    return ALL_PERFORMANCE_COLUMNS.filter(
      (key) => parsed.includes(key) && !REMOVED_PERFORMANCE_COLUMNS.has(key),
    )
  } catch {
    return [...DEFAULT_PERFORMANCE_COLUMNS]
  }
}

export function savePerformanceColumns(columns) {
  try {
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(columns))
  } catch {
    /* Storage is optional. */
  }
}

export function performanceSummaryCards(summary, t) {
  if (!summary) return []
  return [
    { key: 'total', label: t('teacher.kpi_students'), value: summary.total ?? '—', filter: '', tone: countDisplayTone('muted', summary.total ?? 0) },
    { key: 'on_track', label: t('teacher.performance_status_on_track'), value: summary.on_track ?? 0, filter: 'on_track', tone: countDisplayTone('good', summary.on_track ?? 0) },
    { key: 'improving', label: t('teacher.performance_status_improving'), value: summary.improving ?? 0, filter: 'improving', tone: countDisplayTone('info', summary.improving ?? 0) },
    { key: 'requires_support', label: t('teacher.performance_status_support'), value: summary.requires_support ?? 0, filter: 'requires_support', tone: countDisplayTone('attention', summary.requires_support ?? 0) },
    { key: 'behind_plan', label: t('teacher.performance_status_behind_plan'), value: summary.behind_plan ?? 0, filter: 'behind_plan', tone: countDisplayTone('revision', summary.behind_plan ?? 0) },
    { key: 'insufficient_evidence', label: t('teacher.performance_status_insufficient'), value: summary.insufficient_evidence ?? 0, filter: 'insufficient_evidence', tone: countDisplayTone('muted', summary.insufficient_evidence ?? 0) },
  ]
}
