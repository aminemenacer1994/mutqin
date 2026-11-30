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
