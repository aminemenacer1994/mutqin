import { resolveDisplayTaskState, TASK_STATE } from '../teacher/taskState.js'

/** Canonical homework indicators shown to learners and guardians. */
export const HOMEWORK_INDICATOR = Object.freeze({
  NOT_STARTED: 'not_started',
  IN_PROGRESS: 'in_progress',
  SUBMITTED: 'submitted',
  REVIEWED: 'reviewed',
  OVERDUE: 'overdue',
})

const DISPLAY_STATUS_MAP = {
  pending: HOMEWORK_INDICATOR.NOT_STARTED,
  in_progress: HOMEWORK_INDICATOR.IN_PROGRESS,
  awaiting_confirmation: HOMEWORK_INDICATOR.SUBMITTED,
  completed: HOMEWORK_INDICATOR.REVIEWED,
  overdue: HOMEWORK_INDICATOR.OVERDUE,
  needs_correction: HOMEWORK_INDICATOR.IN_PROGRESS,
  cancelled: HOMEWORK_INDICATOR.NOT_STARTED,
  reassigned: HOMEWORK_INDICATOR.NOT_STARTED,
}

const TASK_STATE_MAP = {
  [TASK_STATE.NOT_STARTED]: HOMEWORK_INDICATOR.NOT_STARTED,
  [TASK_STATE.IN_PROGRESS]: HOMEWORK_INDICATOR.IN_PROGRESS,
  [TASK_STATE.WAITING_REVIEW]: HOMEWORK_INDICATOR.SUBMITTED,
  [TASK_STATE.NEEDS_CORRECTION]: HOMEWORK_INDICATOR.IN_PROGRESS,
  [TASK_STATE.DONE]: HOMEWORK_INDICATOR.REVIEWED,
  [TASK_STATE.OVERDUE]: HOMEWORK_INDICATOR.OVERDUE,
  [TASK_STATE.CANCELLED]: HOMEWORK_INDICATOR.NOT_STARTED,
}

export function homeworkIndicatorFromDisplayStatus(status) {
  const key = String(status || '').trim()
  if (Object.values(HOMEWORK_INDICATOR).includes(key)) return key
  return DISPLAY_STATUS_MAP[key] || HOMEWORK_INDICATOR.NOT_STARTED
}

export function homeworkIndicatorFromTaskState(state) {
  return TASK_STATE_MAP[state] || HOMEWORK_INDICATOR.NOT_STARTED
}

/**
 * Map assignment recipient / homework row to a canonical indicator.
 * @param {object|null|undefined} row
 */
export function resolveHomeworkIndicator(row) {
  if (!row) return HOMEWORK_INDICATOR.NOT_STARTED
  if (row.display_status) {
    return homeworkIndicatorFromDisplayStatus(row.display_status)
  }
  if (row.status || row.review_state || row.assignment) {
    return homeworkIndicatorFromTaskState(resolveDisplayTaskState(row))
  }
  return HOMEWORK_INDICATOR.NOT_STARTED
}

export function homeworkStatusLabelKey(indicator) {
  const id = homeworkIndicatorFromDisplayStatus(indicator)
  return `learning.homework_status_${id}`
}

/** Parent shell badge modifier (parent-status is-*). */
export function homeworkParentStatusClass(indicator) {
  const id = homeworkIndicatorFromDisplayStatus(indicator)
  const map = {
    [HOMEWORK_INDICATOR.NOT_STARTED]: 'is-quiet',
    [HOMEWORK_INDICATOR.IN_PROGRESS]: 'is-wait',
    [HOMEWORK_INDICATOR.SUBMITTED]: 'is-submitted',
    [HOMEWORK_INDICATOR.REVIEWED]: 'is-ok',
    [HOMEWORK_INDICATOR.OVERDUE]: 'is-late',
  }
  return map[id] || 'is-quiet'
}

/** Learner workspace pill modifier (learner-home__status is-*). */
export function homeworkLearnerStatusClass(indicator) {
  const id = homeworkIndicatorFromDisplayStatus(indicator)
  const map = {
    [HOMEWORK_INDICATOR.NOT_STARTED]: 'default',
    [HOMEWORK_INDICATOR.IN_PROGRESS]: 'active',
    [HOMEWORK_INDICATOR.SUBMITTED]: 'submitted',
    [HOMEWORK_INDICATOR.REVIEWED]: 'completed',
    [HOMEWORK_INDICATOR.OVERDUE]: 'overdue',
  }
  return map[id] || 'default'
}

/** teacher-badge--* tone for parent detail chrome */
export function homeworkStatusBadgeTone(indicator) {
  const id = homeworkIndicatorFromDisplayStatus(indicator)
  const map = {
    [HOMEWORK_INDICATOR.NOT_STARTED]: 'muted',
    [HOMEWORK_INDICATOR.IN_PROGRESS]: 'muted',
    [HOMEWORK_INDICATOR.SUBMITTED]: 'info',
    [HOMEWORK_INDICATOR.REVIEWED]: 'good',
    [HOMEWORK_INDICATOR.OVERDUE]: 'danger',
  }
  return map[id] || 'muted'
}

export function homeworkStatusIcon(indicator) {
  const id = homeworkIndicatorFromDisplayStatus(indicator)
  const map = {
    [HOMEWORK_INDICATOR.NOT_STARTED]: 'bi bi-circle',
    [HOMEWORK_INDICATOR.IN_PROGRESS]: 'bi bi-pencil',
    [HOMEWORK_INDICATOR.SUBMITTED]: 'bi bi-hourglass-split',
    [HOMEWORK_INDICATOR.REVIEWED]: 'bi bi-check-circle',
    [HOMEWORK_INDICATOR.OVERDUE]: 'bi bi-exclamation-circle',
  }
  return map[id] || 'bi bi-circle'
}