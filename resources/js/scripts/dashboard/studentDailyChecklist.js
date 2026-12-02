import {
  calendarPartsForValue,
  calendarPartsInTimeZone,
  compareYmd,
  isPastDueCalendarDay,
  resolveViewerTimeZone,
} from '../../utils/appDateTime.js'
import { isLearnerTaskApproved, weeklyProgressPercent } from '../teacher/learnerDashboard.js'
import { resolveTaskLifecycle, TASK_LIFECYCLE } from '../teacher/taskState.js'

export const DAILY_CHECKLIST_KIND = Object.freeze({
  ASSIGNMENT: 'assignment',
  PLAN: 'plan',
})

const TERMINAL = new Set([TASK_LIFECYCLE.COMPLETED])

function isCancelled(row) {
  return row?.status === 'cancelled' || row?.review_state === 'cancelled'
}

/** Calendar day match for assignment due date. */
export function assignmentDueOnCalendarDay(row, now = new Date(), timeZone) {
  const dueAt = row?.assignment?.due_at
  if (!dueAt) return false
  const due = calendarPartsForValue(dueAt, timeZone)
  if (!due) return false
  const today = calendarPartsInTimeZone(now, resolveViewerTimeZone(timeZone))
  return compareYmd(due, today) === 0
}

export function assignmentOverdue(row, now = new Date(), timeZone) {
  if (isLearnerTaskApproved(row) || isCancelled(row)) return false
  return isPastDueCalendarDay(row?.assignment?.due_at, timeZone, now)
}

export function assignmentCompletedToday(row, now = new Date(), timeZone) {
  if (!isLearnerTaskApproved(row)) return false
  const stamp = row?.teacher_approved_at || row?.completed_at
  if (!stamp) {
    return assignmentDueOnCalendarDay(row, now, timeZone)
  }
  const completed = calendarPartsForValue(stamp, timeZone)
  if (!completed) return assignmentDueOnCalendarDay(row, now, timeZone)
  const today = calendarPartsInTimeZone(now, resolveViewerTimeZone(timeZone))
  return compareYmd(completed, today) === 0
}

/** Assignment belongs in today's checklist (due today, overdue, or approved today). */
export function assignmentInDailyChecklist(row, now = new Date(), timeZone) {
  if (!row?.id || row?.teacher_access === false) return false
  if (isCancelled(row)) return false
  if (assignmentCompletedToday(row, now, timeZone)) return true
  if (assignmentDueOnCalendarDay(row, now, timeZone)) return true
  if (assignmentOverdue(row, now, timeZone)) return true
  return false
}

export function planItemDueToday(item, now = new Date(), timeZone) {
  const dueOn = item?.due_on
  if (!dueOn) return false
  const due = calendarPartsForValue(dueOn, timeZone)
  if (!due) return false
  const today = calendarPartsInTimeZone(now, resolveViewerTimeZone(timeZone))
  return compareYmd(due, today) === 0
}

/**
 * Plan rows due today that are not already represented by a listed assignment recipient.
 * @param {object|null|undefined} plan
 * @param {Set<number>} recipientIds
 */
export function supplementalPlanItems(plan, recipientIds = new Set(), now = new Date(), timeZone) {
  const items = Array.isArray(plan?.items) ? plan.items : []
  return items.filter((item) => {
    if (!planItemDueToday(item, now, timeZone)) return false
    const recipientId = Number(item?.recipient_id || 0)
    if (recipientId > 0 && recipientIds.has(recipientId)) return false
    if (item?.display_status === 'completed' || item?.display_status === 'skipped') return false
    return true
  })
}

function checklistRank(row, now, timeZone) {
  if (assignmentOverdue(row, now, timeZone)) return 0
  if (row?.review_state === 'needs_correction') return 1
  const lifecycle = resolveTaskLifecycle(row)
  if (lifecycle === TASK_LIFECYCLE.REVISION_REQUESTED) return 1
  if (lifecycle === TASK_LIFECYCLE.SUBMITTED || lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW) return 2
  if (lifecycle === TASK_LIFECYCLE.IN_PROGRESS) return 3
  return 4
}

function sortAssignments(rows, now, timeZone) {
  return [...rows].sort((a, b) => {
    const rank = checklistRank(a, now, timeZone) - checklistRank(b, now, timeZone)
    if (rank !== 0) return rank
    return String(a?.assignment?.due_at || '').localeCompare(String(b?.assignment?.due_at || ''))
      || Number(a.id) - Number(b.id)
  })
}

/**
 * Status markers are derived from task lifecycle — never user-toggleable.
 * @returns {'completed'|'submitted'|'in_progress'|'not_started'|'overdue'}
 */
export function dailyChecklistMarker(row) {
  if (isLearnerTaskApproved(row)) return 'completed'
  const lifecycle = resolveTaskLifecycle(row)
  if (lifecycle === TASK_LIFECYCLE.COMPLETED) return 'completed'
  if (lifecycle === TASK_LIFECYCLE.SUBMITTED || lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW) return 'submitted'
  if (lifecycle === TASK_LIFECYCLE.IN_PROGRESS || lifecycle === TASK_LIFECYCLE.REVISION_REQUESTED) {
    return 'in_progress'
  }
  if (assignmentOverdue(row)) return 'overdue'
  return 'not_started'
}

export function planItemMarker(item) {
  const status = String(item?.display_status || '')
  if (status === 'completed') return 'completed'
  if (status === 'submitted') return 'submitted'
  if (status === 'in_progress') return 'in_progress'
  if (status === 'overdue') return 'overdue'
  return 'not_started'
}

/**
 * @param {Array<object>} assignments
 * @param {object|null} [plan]
 */
export function buildDailyChecklist(assignments, plan = null, now = new Date(), timeZone) {
  const list = Array.isArray(assignments) ? assignments : []
  const scoped = list.filter((row) => assignmentInDailyChecklist(row, now, timeZone))
  const todoAssignments = scoped.filter((row) => !isLearnerTaskApproved(row))
  const completedAssignments = scoped.filter((row) => isLearnerTaskApproved(row))

  const recipientIds = new Set(scoped.map((row) => Number(row.id)))
  const planItems = supplementalPlanItems(plan, recipientIds, now, timeZone)

  const todo = [
    ...sortAssignments(todoAssignments, now, timeZone).map((row) => ({
      kind: DAILY_CHECKLIST_KIND.ASSIGNMENT,
      key: `assignment-${row.id}`,
      row,
      marker: dailyChecklistMarker(row),
    })),
    ...planItems.map((item) => ({
      kind: DAILY_CHECKLIST_KIND.PLAN,
      key: `plan-${item.id}`,
      row: item,
      marker: planItemMarker(item),
    })),
  ]

  const completed = sortAssignments(completedAssignments, now, timeZone)
    .map((row) => ({
      kind: DAILY_CHECKLIST_KIND.ASSIGNMENT,
      key: `assignment-done-${row.id}`,
      row,
      marker: 'completed',
    }))

  const total = todo.length + completed.length
  const done = completed.length

  return {
    todo,
    completed,
    progress: {
      done,
      total,
      percent: weeklyProgressPercent(done, total),
    },
    isEmpty: total === 0,
  }
}

export function dailyChecklistItemComplete(item) {
  if (!item) return false
  if (item.kind === DAILY_CHECKLIST_KIND.PLAN) {
    return String(item.row?.display_status || '') === 'completed'
  }
  return TERMINAL.has(resolveTaskLifecycle(item.row))
    || isLearnerTaskApproved(item.row)
    || item.marker === 'completed'
}