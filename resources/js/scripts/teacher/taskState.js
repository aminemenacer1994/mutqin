import {
  calendarPartsForValue,
  calendarPartsInTimeZone,
  compareYmd,
  daysBetweenYmd,
  isPastDueCalendarDay,
  resolveViewerTimeZone,
} from '../../utils/appDateTime.js'
import { assignmentCountsScoredChecks, assignmentProgressLabel, formatTeacherWhen } from './formatters.js'
import { normalizeDueTone, teacherStatusToneFromDisplay as displayStatusTone } from './statusSemantic.js'

export const DUE_SOON_MS = 48 * 60 * 60 * 1000

export const TASK_STATE = {
  NOT_STARTED: 'NOT_STARTED',
  IN_PROGRESS: 'IN_PROGRESS',
  WAITING_REVIEW: 'WAITING_REVIEW',
  NEEDS_CORRECTION: 'NEEDS_CORRECTION',
  DONE: 'DONE',
  OVERDUE: 'OVERDUE',
  CANCELLED: 'CANCELLED',
}

function startOfLocalDay(date) {
  const d = new Date(date)
  d.setHours(0, 0, 0, 0)
  return d
}

function endOfLocalDay(date) {
  const d = new Date(date)
  d.setHours(23, 59, 59, 999)
  return d
}

export function isDuePastEndOfDay(dueAt, timeZone, now = new Date()) {
  if (!dueAt) return false
  if (timeZone) return isPastDueCalendarDay(dueAt, timeZone, now)

  const due = new Date(dueAt)
  if (Number.isNaN(due.getTime())) return false
  return now.getTime() > endOfLocalDay(due).getTime()
}

export function daysUntilDueStartOfDay(dueAt, now = new Date(), timeZone) {
  if (!dueAt) return null
  if (timeZone) {
    const due = calendarPartsForValue(dueAt, timeZone)
    if (!due) return null
    const today = calendarPartsInTimeZone(now, resolveViewerTimeZone(timeZone))
    return daysBetweenYmd(today, due)
  }

  const due = new Date(dueAt)
  if (Number.isNaN(due.getTime())) return null
  const today = startOfLocalDay(now).getTime()
  const dueDay = startOfLocalDay(due).getTime()
  return Math.round((dueDay - today) / 86400000)
}

/**
 * @param {object|null|undefined} row recipient / assignment row from API
 */
export function resolveBaseTaskState(row) {
  const status = row?.status || 'pending'
  const reviewState = row?.review_state

  if (status === 'completed' && (reviewState === 'approved' || !row?.student_submitted_at)) {
    return TASK_STATE.DONE
  }

  if (status === 'awaiting_confirmation' || reviewState === 'submitted') {
    return TASK_STATE.WAITING_REVIEW
  }

  if (reviewState === 'needs_correction') {
    return TASK_STATE.NEEDS_CORRECTION
  }

  if (status === 'cancelled') {
    return TASK_STATE.CANCELLED
  }

  if (status === 'in_progress') {
    return TASK_STATE.IN_PROGRESS
  }

  if (status === 'overdue') {
    return row?.started_at ? TASK_STATE.IN_PROGRESS : TASK_STATE.NOT_STARTED
  }

  if (row?.started_at || status === 'in_progress') {
    return TASK_STATE.IN_PROGRESS
  }

  return TASK_STATE.NOT_STARTED
}

export function isTaskDoneState(state) {
  return state === TASK_STATE.DONE || state === TASK_STATE.CANCELLED
}

export function isOverdueOverlay(row, baseState = resolveBaseTaskState(row), timeZone) {
  if (isTaskDoneState(baseState)) return false
  return isDuePastEndOfDay(row?.assignment?.due_at, timeZone || row?.viewer_timezone)
}

export function resolveDisplayTaskState(row, timeZone) {
  const base = resolveBaseTaskState(row)
  if (isOverdueOverlay(row, base, timeZone)) return TASK_STATE.OVERDUE
  return base
}

export function taskStateSnapshot(row, timeZone) {
  const base = resolveBaseTaskState(row)
  const overdueOverlay = isOverdueOverlay(row, base, timeZone)

  return {
    base,
    display: overdueOverlay ? TASK_STATE.OVERDUE : base,
    overdueOverlay,
  }
}

const TASK_STATE_LABEL_KEYS = {
  [TASK_STATE.NOT_STARTED]: 'teacher.task_state_not_started',
  [TASK_STATE.IN_PROGRESS]: 'teacher.task_state_in_progress',
  [TASK_STATE.WAITING_REVIEW]: 'teacher.task_state_waiting_review',
  [TASK_STATE.NEEDS_CORRECTION]: 'teacher.status_needs_correction',
  [TASK_STATE.DONE]: 'teacher.task_state_done',
  [TASK_STATE.OVERDUE]: 'teacher.task_state_overdue',
  [TASK_STATE.CANCELLED]: 'teacher.task_state_cancelled',
}

export function taskStateLabelKey(displayState) {
  return TASK_STATE_LABEL_KEYS[displayState] || TASK_STATE_LABEL_KEYS[TASK_STATE.NOT_STARTED]
}

const TEACHER_PLAIN_STATUS_LABEL_KEYS = {
  [TASK_STATE.NOT_STARTED]: 'teacher.task_state_todo',
  [TASK_STATE.IN_PROGRESS]: 'teacher.task_state_in_progress',
  [TASK_STATE.WAITING_REVIEW]: 'teacher.task_state_submitted',
  [TASK_STATE.NEEDS_CORRECTION]: 'teacher.task_state_returned',
  [TASK_STATE.DONE]: 'teacher.task_state_completed',
  [TASK_STATE.OVERDUE]: 'teacher.task_state_overdue',
  [TASK_STATE.CANCELLED]: 'teacher.task_state_cancelled',
}

/** Plain labels for teacher assignment lists. Student dashboards keep taskStateLabelKey. */
export function teacherPlainStatusLabelKey(displayState) {
  return TEACHER_PLAIN_STATUS_LABEL_KEYS[displayState] || TEACHER_PLAIN_STATUS_LABEL_KEYS[TASK_STATE.NOT_STARTED]
}

export function taskStateTone(displayState) {
  if (displayState === TASK_STATE.CANCELLED) return 'muted'
  if (displayState === TASK_STATE.DONE) return 'approved'
  if (displayState === TASK_STATE.OVERDUE) return 'overdue'
  if (displayState === TASK_STATE.WAITING_REVIEW) return 'warn'
  if (displayState === TASK_STATE.NEEDS_CORRECTION) return 'correction'
  if (displayState === TASK_STATE.IN_PROGRESS) return 'default'
  return 'default'
}

export function taskStateIcon(displayState) {
  if (displayState === TASK_STATE.CANCELLED) return 'bi-slash-circle'
  if (displayState === TASK_STATE.DONE) return 'bi-check2-circle'
  if (displayState === TASK_STATE.OVERDUE) return 'bi-exclamation-circle'
  if (displayState === TASK_STATE.WAITING_REVIEW) return 'bi-hourglass-split'
  if (displayState === TASK_STATE.NEEDS_CORRECTION) return 'bi-arrow-counterclockwise'
  if (displayState === TASK_STATE.IN_PROGRESS) return 'bi-arrow-repeat'
  return 'bi-circle'
}

/**
 * @param {string|null|undefined} dueAt
 * @param {{ done?: boolean, t?: (key: string, params?: object) => string, formatDate?: (value: string) => string, now?: Date, timeZone?: string }} options
 */
function isDueWithinSoonWindow(dueAt, now = new Date()) {
  const due = new Date(dueAt)
  if (Number.isNaN(due.getTime())) return false
  const delta = due.getTime() - now.getTime()
  return delta > 0 && delta <= DUE_SOON_MS
}

function taskDueLabelTone(dueAt, daysRemaining, now) {
  if (daysRemaining === null || daysRemaining < 0) return 'neutral'
  if (daysRemaining === 0) return 'warn'
  return isDueWithinSoonWindow(dueAt, now) ? 'warn' : 'neutral'
}

export function formatTaskDueUrgency(dueAt, options = {}) {
  const {
    done = false,
    t = (key) => key,
    formatDate = formatTeacherWhen,
    now = new Date(),
    timeZone,
  } = options

  if (done || !dueAt) {
    return { text: '', tone: 'neutral', daysRemaining: null }
  }

  const daysRemaining = daysUntilDueStartOfDay(dueAt, now, timeZone)
  if (daysRemaining === null) {
    return { text: '', tone: 'neutral', daysRemaining: null }
  }

  const tone = taskDueLabelTone(dueAt, daysRemaining, now)

  if (daysRemaining < 0) {
    return { text: t('teacher.task_due_overdue'), tone, daysRemaining }
  }

  if (daysRemaining === 0) {
    return { text: t('teacher.task_due_today'), tone, daysRemaining }
  }

  if (daysRemaining === 1) {
    return { text: t('teacher.task_due_tomorrow'), tone, daysRemaining }
  }

  if (daysRemaining <= 3) {
    return {
      text: t('teacher.task_due_in_days', { n: daysRemaining }),
      tone,
      daysRemaining,
    }
  }

  return {
    text: t('teacher.task_due_on', { date: formatDate(dueAt) }),
    tone,
    daysRemaining,
  }
}

export function dueToneForDisplay(dueAt, options = {}) {
  const urgency = formatTaskDueUrgency(dueAt, options)
  return normalizeDueTone(urgency.tone)
}

/** Teacher list row shape (flat recipient + assignment). */
export function taskStateFromTeacherItem(recipient, assignment) {
  return taskStateSnapshot({
    status: recipient?.status,
    review_state: recipient?.review_state,
    started_at: recipient?.started_at,
    student_submitted_at: recipient?.student_completed_at ?? recipient?.student_submitted_at,
    assignment: { due_at: assignment?.due_at },
  })
}

export function teacherAssignmentsAttentionCount(deskCounts = {}) {
  return Number(deskCounts.outstanding || 0)
}

export function teacherOutstandingFromAssignmentRows(rows = []) {
  let outstanding = 0
  rows.forEach((row) => {
    const assignment = row.assignment || {}
    ;(row.recipients || []).forEach((recipient) => {
      const state = taskStateFromTeacherItem(recipient, assignment).display
      if (state !== TASK_STATE.DONE && state !== TASK_STATE.CANCELLED) outstanding += 1
    })
  })
  return outstanding
}

export function teacherAssignmentsNavCount(deskCounts = {}, rows = [], snapshotReady = false) {
  if (!snapshotReady) return teacherAssignmentsAttentionCount(deskCounts)
  return teacherOutstandingFromAssignmentRows(rows)
}

export function taskStateCardClass(displayState) {
  const map = {
    [TASK_STATE.DONE]: 'is-approved',
    [TASK_STATE.OVERDUE]: 'is-overdue',
    [TASK_STATE.WAITING_REVIEW]: 'is-attention',
    [TASK_STATE.NEEDS_CORRECTION]: 'is-revision',
    [TASK_STATE.IN_PROGRESS]: 'is-info',
    [TASK_STATE.NOT_STARTED]: 'is-default',
  }
  return map[displayState] || 'is-default'
}

export function teacherStatusToneFromDisplay(displayState) {
  if (displayState === TASK_STATE.NEEDS_CORRECTION) return 'revision'
  return displayStatusTone(displayState)
}

/** Teacher assignment list row tone — matches learner correction emphasis. */
export function teacherListStatusTone(row, displayState) {
  if (row?.review_state === 'needs_correction') return 'revision'
  return teacherStatusToneFromDisplay(displayState)
}

/** Mutually exclusive progress. Overdue is never one of these. */
export const TASK_LIFECYCLE = {
  NOT_STARTED: 'not_started',
  IN_PROGRESS: 'in_progress',
  SUBMITTED: 'submitted',
  NEEDS_REVIEW: 'needs_review',
  REVISION_REQUESTED: 'revision_requested',
  COMPLETED: 'completed',
}

const LIFECYCLE_LABEL_KEYS = {
  [TASK_LIFECYCLE.NOT_STARTED]: 'teacher.task_state_not_started',
  [TASK_LIFECYCLE.IN_PROGRESS]: 'teacher.task_state_in_progress',
  [TASK_LIFECYCLE.SUBMITTED]: 'teacher.task_lifecycle_submitted',
  [TASK_LIFECYCLE.NEEDS_REVIEW]: 'teacher.task_lifecycle_needs_review',
  [TASK_LIFECYCLE.REVISION_REQUESTED]: 'teacher.task_lifecycle_revision',
  [TASK_LIFECYCLE.COMPLETED]: 'teacher.task_lifecycle_completed',
}

function hasReviewableEvidence(row) {
  const evidence = row?.evidence || {}
  return Boolean(
    evidence.attempt_id
    || evidence.audio?.available
    || evidence.transcript
    || (Array.isArray(evidence.words) && evidence.words.length)
  )
}

/**
 * One progress state per task. A submission waits for the teacher;
 * it does not complete the task. Revision requested stays with the student.
 */
export function resolveTaskLifecycle(row) {
  const status = row?.status || 'pending'
  const reviewState = row?.review_state

  if (status === 'completed' && (reviewState === 'approved' || !row?.student_submitted_at)) {
    return TASK_LIFECYCLE.COMPLETED
  }

  if (reviewState === 'needs_correction') {
    return TASK_LIFECYCLE.REVISION_REQUESTED
  }

  const handedIn = status === 'awaiting_confirmation'
    || reviewState === 'submitted'
    || Boolean(row?.student_submitted_at)

  if (handedIn) {
    return hasReviewableEvidence(row) ? TASK_LIFECYCLE.NEEDS_REVIEW : TASK_LIFECYCLE.SUBMITTED
  }

  if (row?.started_at || status === 'in_progress') {
    return TASK_LIFECYCLE.IN_PROGRESS
  }

  return TASK_LIFECYCLE.NOT_STARTED
}

export function taskLifecycleLabelKey(lifecycle) {
  return LIFECYCLE_LABEL_KEYS[lifecycle] || LIFECYCLE_LABEL_KEYS[TASK_LIFECYCLE.NOT_STARTED]
}

export function taskLifecycleTone(lifecycle) {
  if (lifecycle === TASK_LIFECYCLE.COMPLETED) return 'good'
  if (lifecycle === TASK_LIFECYCLE.REVISION_REQUESTED) return 'warn'
  if (lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW || lifecycle === TASK_LIFECYCLE.SUBMITTED) return 'warn'
  if (lifecycle === TASK_LIFECYCLE.IN_PROGRESS) return 'muted'
  return 'muted'
}

/** Due-date flag. Completed tasks are never overdue. */
export function taskIsOverdue(row) {
  if (resolveTaskLifecycle(row) === TASK_LIFECYCLE.COMPLETED) return false
  return isDuePastEndOfDay(row?.assignment?.due_at)
}

export function studentTaskMatchesFilter(row, filter) {
  const lifecycle = resolveTaskLifecycle(row)
  if (filter === 'overdue') return taskIsOverdue(row)
  if (filter === 'completed') return lifecycle === TASK_LIFECYCLE.COMPLETED
  if (filter === 'needs_review') return lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW
  if (filter === 'submitted') return lifecycle === TASK_LIFECYCLE.SUBMITTED || lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW
  if (filter === 'todo') {
    return lifecycle === TASK_LIFECYCLE.NOT_STARTED
      || lifecycle === TASK_LIFECYCLE.IN_PROGRESS
      || lifecycle === TASK_LIFECYCLE.REVISION_REQUESTED
  }
  return true
}

/** Progress filters partition every task. Overdue overlaps those sets. */
export function summarizeStudentTaskCounts(rows = []) {
  const counts = {
    all: 0,
    todo: 0,
    submitted: 0,
    needs_review: 0,
    completed: 0,
    overdue: 0,
  }

  for (const row of rows) {
    const lifecycle = resolveTaskLifecycle(row)
    counts.all += 1
    if (lifecycle === TASK_LIFECYCLE.COMPLETED) counts.completed += 1
    else if (lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW) counts.needs_review += 1
    else if (lifecycle === TASK_LIFECYCLE.SUBMITTED) counts.submitted += 1
    else counts.todo += 1
    if (taskIsOverdue(row)) counts.overdue += 1
  }

  return counts
}

function timelineStepState(done, current) {
  if (done) return 'is-done'
  if (current) return 'is-current'
  return 'is-upcoming'
}

/**
 * Teacher-facing assignment modal timeline (assigned → practice → submitted → reviewed).
 * @param {object|null|undefined} row recipient payload from presentRecipient
 * @param {(key: string, params?: object) => string} t
 * @param {(value: string) => string} formatWhen
 */
export function teacherTaskDetailTimeline(row, t, formatWhen) {
  if (!row) return []

  const lifecycle = resolveTaskLifecycle(row)
  const assignment = row.assignment || {}
  const progress = row.progress
  const steps = []

  const assignedAt = assignment.created_at
  steps.push({
    id: 'assigned',
    icon: 'bi-calendar-check',
    label: t('teacher.task_step_assigned'),
    when: assignedAt ? formatWhen(assignedAt) : '',
    iso: assignedAt || '',
    state: timelineStepState(true, false),
  })

  const startedAt = row.started_at
  const startedDone = Boolean(startedAt)
  const startedCurrent = !startedDone && lifecycle === TASK_LIFECYCLE.IN_PROGRESS && !row.student_submitted_at
  steps.push({
    id: 'started',
    icon: 'bi-play-circle',
    label: t('teacher.task_step_started'),
    when: startedAt ? formatWhen(startedAt) : '',
    iso: startedAt || '',
    pending: !startedAt ? t('teacher.task_step_not_yet') : '',
    state: timelineStepState(startedDone, startedCurrent),
  })

  if (progress?.target) {
    const target = Math.max(1, Number(progress.target))
    const raw = Math.max(0, Number(progress.activity_count ?? progress.completed ?? 0))
    const completed = Math.min(target, raw)
    const practiceDone = completed >= target
    const practiceCurrent = !practiceDone && (
      lifecycle === TASK_LIFECYCLE.NOT_STARTED
      || lifecycle === TASK_LIFECYCLE.IN_PROGRESS
      || lifecycle === TASK_LIFECYCLE.REVISION_REQUESTED
    )
    const aiChecks = assignmentCountsScoredChecks(assignment)
    steps.push({
      id: 'practice',
      icon: aiChecks ? 'bi-soundwave' : 'bi-journal-text',
      label: aiChecks ? t('teacher.task_step_ai_checks') : t('teacher.task_step_practice'),
      detail: aiChecks ? '' : assignmentProgressLabel(row, t),
      state: timelineStepState(practiceDone, practiceCurrent),
    })
  }

  const submittedAt = row.student_submitted_at
  const teacherRecordedSubmission = row.submission_provenance === 'teacher_recorded'
  const handedIn = Boolean(submittedAt)
    || lifecycle === TASK_LIFECYCLE.SUBMITTED
    || lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW
    || lifecycle === TASK_LIFECYCLE.COMPLETED
    || lifecycle === TASK_LIFECYCLE.REVISION_REQUESTED
  const submittedCurrent = lifecycle === TASK_LIFECYCLE.SUBMITTED || lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW
  const submittedLabelKey = teacherRecordedSubmission
    ? 'teacher.task_step_submission_recorded_by_teacher'
    : 'teacher.task_step_submitted'
  steps.push({
    id: 'submitted',
    icon: 'bi-inbox',
    label: t(submittedLabelKey),
    when: submittedAt ? formatWhen(submittedAt) : '',
    iso: submittedAt || '',
    pending: handedIn && !submittedAt ? t('teacher.task_step_submitted_no_timestamp') : (!handedIn ? t('teacher.task_step_not_yet') : ''),
    state: timelineStepState(handedIn, submittedCurrent),
  })

  const correctionReviews = (Array.isArray(row.completion_evidence?.reviews) ? row.completion_evidence.reviews : [])
    .filter((item) => item && typeof item === 'object' && ['correction', 'reopened'].includes(item.kind))
  if (correctionReviews.length) {
    correctionReviews.forEach((review, index) => {
      const note = String(review.note || '').trim()
      const current = lifecycle === TASK_LIFECYCLE.REVISION_REQUESTED && index === correctionReviews.length - 1
      if (review.kind === 'reopened' && review.previous_approved_at) {
        steps.push({
          id: `previous-approval-${index}`, icon: 'bi-patch-check', label: t('teacher.task_step_reviewed'),
          when: formatWhen(review.previous_approved_at), iso: review.previous_approved_at, state: 'is-done',
        })
      }
      steps.push({
        id: `revision-${index}`,
        icon: 'bi-arrow-counterclockwise',
        label: t(review.kind === 'reopened' ? 'teacher.task_step_reopened' : 'teacher.task_step_revision'),
        detail: note || t('teacher.task_detail_status_revision'),
        when: review.at ? formatWhen(review.at) : '',
        iso: review.at || '',
        state: current ? 'is-current' : 'is-done',
      })
    })
  } else if (lifecycle === TASK_LIFECYCLE.REVISION_REQUESTED) {
    const note = String(row.completion_evidence?.correction_note || '').trim()
    steps.push({
      id: 'revision',
      icon: 'bi-arrow-counterclockwise',
      label: t('teacher.task_step_revision'),
      detail: note || t('teacher.task_detail_status_revision'),
      state: 'is-current',
    })
  }

  const reviewedAt = row.teacher_approved_at || (lifecycle === TASK_LIFECYCLE.COMPLETED ? row.completed_at : null)
  steps.push({
    id: 'reviewed',
    icon: 'bi-patch-check',
    label: t('teacher.task_step_reviewed'),
    when: reviewedAt ? formatWhen(reviewedAt) : '',
    iso: reviewedAt || '',
    pending: lifecycle !== TASK_LIFECYCLE.COMPLETED ? t('teacher.task_step_not_yet') : '',
    state: timelineStepState(lifecycle === TASK_LIFECYCLE.COMPLETED, false),
  })

  return steps
}

/** Plain-language status for the teacher assignment detail header. */
export function teacherTaskStatusSummary(row, t) {
  if (!row) return ''

  const lifecycle = resolveTaskLifecycle(row)

  if (row.review_state === 'needs_correction' || lifecycle === TASK_LIFECYCLE.REVISION_REQUESTED) {
    const note = String(row.completion_evidence?.correction_note || '').trim()
    return note || t('teacher.task_detail_status_revision')
  }

  if (lifecycle === TASK_LIFECYCLE.SUBMITTED) {
    return ''
  }

  const keyByLifecycle = {
    [TASK_LIFECYCLE.NOT_STARTED]: 'teacher.task_detail_status_not_started',
    [TASK_LIFECYCLE.IN_PROGRESS]: 'teacher.task_detail_status_in_progress',
    [TASK_LIFECYCLE.NEEDS_REVIEW]: 'teacher.task_detail_status_needs_review',
    [TASK_LIFECYCLE.COMPLETED]: 'teacher.task_detail_status_completed',
  }

  return t(keyByLifecycle[lifecycle] || 'teacher.task_detail_status_not_started')
}

/** One-line “what to do next” for teachers. */
export function teacherTaskNextStepHint(row, t) {
  if (!row) return ''
  const lifecycle = resolveTaskLifecycle(row)
  if (row.review_state === 'needs_correction' || lifecycle === TASK_LIFECYCLE.REVISION_REQUESTED) {
    return t('teacher.task_breakdown_next_revision')
  }
  const keyByLifecycle = {
    [TASK_LIFECYCLE.NOT_STARTED]: 'teacher.task_breakdown_next_not_started',
    [TASK_LIFECYCLE.IN_PROGRESS]: 'teacher.task_breakdown_next_in_progress',
    [TASK_LIFECYCLE.SUBMITTED]: 'teacher.task_breakdown_next_submitted',
    [TASK_LIFECYCLE.NEEDS_REVIEW]: 'teacher.task_breakdown_next_needs_review',
    [TASK_LIFECYCLE.COMPLETED]: 'teacher.task_breakdown_next_completed',
  }
  return t(keyByLifecycle[lifecycle] || '')
}

export function teacherTaskProgressPercent(row) {
  const progress = row?.progress
  if (!progress?.target) return null
  const target = Math.max(1, Number(progress.target))
  const raw = Math.max(0, Number(progress.activity_count ?? progress.completed ?? 0))
  const completed = Math.min(target, raw)
  return Math.round((completed / target) * 100)
}
