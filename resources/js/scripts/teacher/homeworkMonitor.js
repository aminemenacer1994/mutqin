export function monitorRatio(monitoring) {
  const assigned = monitoring?.tasks?.assigned
  if (assigned == null) return null
  return {
    completed: Number(monitoring.tasks.completed || 0),
    assigned: Number(assigned),
  }
}

export function monitorOutstanding(monitoring) {
  const tasks = monitoring?.tasks
  if (!tasks) return { outstanding: null, overdue: null, carried: null }
  return {
    outstanding: Number(tasks.outstanding || 0),
    overdue: Number(tasks.overdue || 0),
    carried: Number(tasks.carried_overdue || 0),
  }
}

export function metricScopeText(t, scope) {
  if (scope === 'all') return t('teacher.metric_scope_all')
  if (scope === 'month') return t('teacher.monitor_month')
  return t('teacher.monitor_week')
}

export function withMetricScope(label, scopeText) {
  const text = String(label || '')
  const scope = String(scopeText || '').trim()
  if (!scope || text.toLowerCase().includes(scope.toLowerCase())) return text
  return `${text} · ${scope}`
}

function homeworkProgressCounts(monitoring) {
  const ratio = monitorRatio(monitoring)
  const counts = monitorOutstanding(monitoring)
  const completed = Number(ratio?.completed || 0)
  const assigned = Number(ratio?.assigned || 0)
  const open = counts.outstanding == null ? Math.max(0, assigned - completed) : Number(counts.outstanding)
  return { completed, assigned, open }
}

/** Scoped line for lists: "This week: 1 of 4 done · 3 open". */
export function studentHomeworkHeaderLine(t, monitoring, period = 'week') {
  const { completed, assigned, open } = homeworkProgressCounts(monitoring)
  return t('teacher.monitor_header_line', {
    scope: metricScopeText(t, period === 'month' ? 'month' : 'week'),
    completed,
    assigned,
    open,
  })
}

/** Progress counts without the period label (pair with a period toggle). */
export function studentHomeworkProgressLine(t, monitoring) {
  const { completed, assigned, open } = homeworkProgressCounts(monitoring)
  return t('teacher.monitor_progress_line', { completed, assigned, open })
}

export function monitorAttendanceKey(monitoring) {
  const attendance = monitoring?.attendance
  if (!attendance || attendance.latest_status == null) return 'unmarked'
  const status = String(attendance.latest_status)
  if (['present', 'absent', 'late', 'excused'].includes(status)) return status
  return 'unmarked'
}

export function monitorSubmission(monitoring) {
  const latest = monitoring?.latest_submission
  if (!latest?.at) return null
  return {
    at: latest.at,
    status: latest.display_status || '',
    evidence: latest.evidence || '',
    label: latest.label || '',
  }
}

export function monitorReasonCodes(monitoring) {
  const reasons = monitoring?.attention?.reasons
  return Array.isArray(reasons) ? reasons.map((reason) => reason.code).filter(Boolean) : []
}

export function revisionConsistencyLabel(monitoring) {
  const rate = monitoring?.revision_consistency
  return typeof rate === 'number' ? rate : null
}
