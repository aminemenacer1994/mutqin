import { withMetricScope } from '../teacher/homeworkMonitor.js'

/** Encouraging copy: personal improvement, not class rank. */
export function performanceMetricDisplay(value, { percent = false } = {}) {
  if (value == null || value === '') return '—'
  const n = Number(value)
  if (!Number.isFinite(n)) return '—'
  if (percent) return `${n}%`
  return String(n)
}

export function performanceComparisonLine(t, comparison) {
  if (!comparison?.comparable) return t('dashboard.progress_performance_compare_quiet')
  const direction = String(comparison.direction || 'steady')
  if (direction === 'improving') {
    return t('dashboard.progress_performance_compare_improving')
  }
  if (direction === 'needs_attention') {
    return t('dashboard.progress_performance_compare_focus')
  }
  return t('dashboard.progress_performance_compare_steady')
}

export function buildPerformanceOverviewCards(t, performance, scopeLabel = '') {
  const overview = performance?.overview || {}
  const missing = overview.missing_data || {}
  const scope = (label) => withMetricScope(label, scopeLabel)
  const cards = [
    {
      key: 'wording',
      label: scope(t('dashboard.progress_performance_wording')),
      value: missing.wording ? '—' : performanceMetricDisplay(overview.ai_word_match_average, { percent: true }),
      hint: t('dashboard.progress_practice_note'),
      icon: 'bi bi-stars',
      provenance: 'automated',
      empty: missing.wording,
    },
    {
      key: 'teacher',
      label: scope(t('dashboard.progress_performance_teacher')),
      value: missing.teacher_tajweed ? '—' : performanceMetricDisplay(overview.teacher_tajweed_average),
      hint: t('dashboard.progress_teacher_tajweed_note'),
      icon: 'bi bi-chat-square-quote',
      provenance: 'teacher_verified',
      empty: missing.teacher_tajweed,
    },
    {
      key: 'homework',
      label: scope(t('dashboard.progress_performance_homework')),
      value: performanceMetricDisplay(overview.homework_completion_percent, { percent: true }),
      hint: overview.homework_completion_percent == null
        ? t('dashboard.progress_performance_homework_empty')
        : t('dashboard.progress_assignments_rate', { n: overview.homework_completion_percent }),
      icon: 'bi bi-journal-check',
      provenance: 'teacher_verified',
      empty: overview.homework_completion_percent == null,
    },
    {
      key: 'revision',
      label: scope(t('dashboard.progress_performance_revision')),
      value: performanceMetricDisplay(overview.revision_consistency, { percent: true }),
      hint: t('dashboard.progress_performance_revision_hint'),
      icon: 'bi bi-arrow-repeat',
      provenance: 'automated',
      empty: overview.revision_consistency == null,
    },
    {
      key: 'attendance',
      label: scope(t('dashboard.progress_performance_attendance')),
      value: missing.attendance ? '—' : performanceMetricDisplay(overview.attendance_rate_percent, { percent: true }),
      hint: t('dashboard.progress_performance_attendance_hint'),
      icon: 'bi bi-calendar-check',
      provenance: 'teacher_verified',
      empty: missing.attendance,
    },
  ]

  return cards
}

export function buildTrackRows(t, tracks, scopeLabel = '') {
  const keys = ['sabaq', 'sabqi', 'manzil']
  const labels = {
    sabaq: t('teacher.hifz_sabaq'),
    sabqi: t('teacher.hifz_sabqi'),
    manzil: t('teacher.hifz_manzil'),
  }
  return keys.map((key) => {
    const block = tracks?.[key] || {}
    const assigned = Number(block.assigned || 0)
    const completed = Number(block.completed || 0)
    return {
      key,
      label: withMetricScope(labels[key], scopeLabel),
      value: assigned > 0 ? `${completed}/${assigned}` : '—',
      percent: block.completion_percent,
      empty: assigned === 0,
    }
  })
}

export function buildRecallLine(t, recall) {
  const assisted = Number(recall?.assisted_checks || 0)
  const independent = Number(recall?.independent_checks || 0)
  if (!assisted && !independent) return ''
  const assistedLabel = assisted === 1
    ? t('dashboard.progress_performance_recall_assisted_one')
    : t('dashboard.progress_performance_recall_assisted', { n: assisted })
  const independentLabel = independent === 1
    ? t('dashboard.progress_performance_recall_independent_one')
    : t('dashboard.progress_performance_recall_independent', { n: independent })
  return t('dashboard.progress_performance_recall', {
    assisted,
    independent,
    assistedLabel,
    independentLabel,
  })
}

export function mapActionableLinks(t, links = []) {
  const labels = {
    mushaf_marks: t('dashboard.progress_action_mushaf'),
    teacher_voice: t('dashboard.progress_action_voice'),
    my_mistakes: t('dashboard.progress_action_mistakes'),
    smart_revision: t('dashboard.progress_action_revision'),
    progressive_hiding: t('dashboard.progress_action_hiding'),
    ai_recite: t('dashboard.progress_action_recite'),
  }
  return (Array.isArray(links) ? links : []).map((row) => ({
    ...row,
    label: labels[row.key] || row.key,
  }))
}

export function compactTrendBars(chart) {
  const points = Array.isArray(chart?.points) ? chart.points : []
  if (!points.length) return []
  const max = Math.max(1, ...points.map((p) => Number(p.sessions || 0)))
  return points.map((point) => ({
    key: point.date,
    label: point.date,
    value: Number(point.sessions || 0),
    display: String(point.sessions || 0),
    tone: Number(point.sessions || 0) > 0 ? 'ok' : 'neutral',
  }))
}

export function performanceDeltaLabel(t, current, prior, { suffix = '%' } = {}) {
  if (current == null || prior == null) return ''
  const delta = Math.round((Number(current) - Number(prior)) * 10) / 10
  if (!delta) return t('dashboard.progress_performance_delta_steady')
  if (delta > 0) return t('dashboard.progress_performance_delta_up', { n: `${delta}${suffix}` })
  return t('dashboard.progress_performance_delta_down', { n: `${Math.abs(delta)}${suffix}` })
}

export function defaultProgressCustomRange() {
  const to = new Date()
  const from = new Date()
  from.setDate(from.getDate() - 29)
  const fmt = (date) => {
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const day = String(date.getDate()).padStart(2, '0')
    return `${date.getFullYear()}-${month}-${day}`
  }
  return { from: fmt(from), to: fmt(to) }
}

export function buildLearningTargetRows(targets = {}) {
  const rows = []
  const revision = Array.isArray(targets.revision_recommendations) ? targets.revision_recommendations : []
  revision.forEach((item, index) => {
    const label = typeof item === 'string' ? item : (item?.label || item?.title || item?.range || '')
    if (label) rows.push({ key: `revision-${index}`, label, kind: 'revision' })
  })
  const plans = Array.isArray(targets.learning_plans) ? targets.learning_plans : []
  plans.forEach((plan) => {
    const planTitle = plan?.title || ''
    const items = Array.isArray(plan?.items) ? plan.items : []
    if (!items.length && planTitle) {
      rows.push({ key: `plan-${plan.id || planTitle}`, label: planTitle, kind: 'plan' })
      return
    }
    items.forEach((item) => {
      const label = String(item?.label || item?.activity || planTitle || '').trim()
      if (label) {
        rows.push({
          key: `plan-item-${item?.id || label}`,
          label,
          kind: 'plan',
          plan: planTitle,
        })
      }
    })
  })
  return rows.slice(0, 8)
}

export function buildNeedsPracticeRows(needs = []) {
  return (Array.isArray(needs) ? needs : []).slice(0, 8).map((row, index) => ({
    key: `${row?.kind || 'practice'}-${index}`,
    label: row?.label || '',
    kind: row?.kind || 'weak_passage',
    evidence: row?.evidence || '',
  }))
}

export function buildAssessmentProvenanceLine(t, assessments) {
  if (!assessments || typeof assessments !== 'object') return ''
  const teacher = assessments.teacher_verified || {}
  const count = Number(teacher.count || 0)
  const avg = teacher.average_tajweed
  if (!count) return t('dashboard.progress_performance_assessments_ai_only')
  if (avg == null) return t('dashboard.progress_performance_assessments_teacher_count', { count })
  return t('dashboard.progress_performance_assessments_split', { count, avg })
}

export function buildSupplementaryMetricsLine(t, coaching, hiding) {
  const parts = []
  const makharij = Number(coaching?.makharij_mark_count || 0)
  const tajweed = Number(coaching?.tajweed_mark_count || 0)
  const hidingCount = Number(hiding?.assignments_with_hiding || 0)
  if (makharij || tajweed) {
    parts.push(t('dashboard.progress_performance_coaching_marks', { makharij, tajweed }))
  }
  if (hidingCount > 0) {
    parts.push(t('dashboard.progress_performance_hiding_usage', { n: hidingCount }))
  }
  return parts.filter(Boolean).join(' · ')
}

export function needsPracticeKindLabel(t, kind) {
  if (kind === 'recurring_mistake') return t('dashboard.progress_performance_needs_mistake')
  return t('dashboard.progress_performance_needs_weak')
}