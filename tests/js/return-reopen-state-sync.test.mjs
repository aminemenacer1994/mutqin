/**
 * Return/reopen durable success must reconcile homework lists without reload.
 */
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  TASK_STATE,
  resolveTaskLifecycle,
  TASK_LIFECYCLE,
  summarizeStudentTaskCounts,
  studentTaskMatchesFilter,
} from '../../resources/js/scripts/teacher/taskState.js'
import {
  applyHomeworkBoardRecipient,
  mergeTeacherAssignmentRecipient,
  patchRecipientInAssignmentRows,
  patchRecipientInProfileAssignments,
} from '../../resources/js/scripts/teacher/assignmentRecipientStateSync.js'

const assignment = {
  id: 12,
  surah_name: 'Al-Ikhlas',
  ayah_start: 1,
  ayah_end: 4,
  due_at: '2026-03-01T00:00:00Z',
}

const submittedRecipient = {
  id: 44,
  student_id: 7,
  status: 'awaiting_confirmation',
  review_state: 'submitted',
  student_submitted_at: '2026-02-01T12:00:00Z',
  assignment,
  progress: { activity_count: 3, target: 3, completed: 3 },
}

const returnedRecipient = {
  ...submittedRecipient,
  status: 'in_progress',
  review_state: 'needs_correction',
  completed_at: null,
  progress: { activity_count: 0, target: 3, completed: 0, lifetime_activity_count: 3 },
  completion_evidence: {
    correction_requested_at: '2026-02-02T09:00:00Z',
    reviews: [{ kind: 'correction', at: '2026-02-02T09:00:00Z' }],
  },
}

const completedRecipient = {
  ...submittedRecipient,
  status: 'completed',
  review_state: 'approved',
  completed_at: '2026-02-03T10:00:00Z',
}

const reopenedRecipient = {
  ...completedRecipient,
  status: 'in_progress',
  review_state: 'needs_correction',
  completed_at: null,
  progress: { activity_count: 0, target: 3, completed: 0, lifetime_activity_count: 5 },
  completion_evidence: {
    correction_requested_at: '2026-02-04T12:00:00Z',
    reviews: [{ kind: 'reopened', at: '2026-02-04T12:00:00Z', previous_approved_at: completedRecipient.completed_at }],
  },
}

{
  const merged = mergeTeacherAssignmentRecipient(submittedRecipient, { review_state: 'needs_correction', status: 'in_progress' })
  assert.equal(merged.assignment.surah_name, 'Al-Ikhlas')
  assert.equal(merged.review_state, 'needs_correction')
}

{
  const rows = [{ assignment, recipients: [submittedRecipient] }]
  assert.equal(patchRecipientInAssignmentRows(rows, 44, returnedRecipient), true)
  assert.equal(rows[0].recipients[0].review_state, 'needs_correction')
  assert.equal(resolveTaskLifecycle(rows[0].recipients[0]), TASK_LIFECYCLE.REVISION_REQUESTED)
}

{
  const profileAssignments = [submittedRecipient]
  patchRecipientInProfileAssignments(profileAssignments, 44, returnedRecipient)
  assert.equal(summarizeStudentTaskCounts(profileAssignments).submitted, 0)
  assert.equal(studentTaskMatchesFilter(profileAssignments[0], 'submitted'), false)
  assert.equal(studentTaskMatchesFilter(profileAssignments[0], 'todo'), true)
}

{
  const sourceRow = { assignment, recipients: [submittedRecipient] }
  const boardItem = {
    key: '12-44',
    assignment,
    sourceRow,
    recipientId: 44,
    recipientPayload: submittedRecipient,
    taskStateBase: TASK_STATE.WAITING_REVIEW,
    taskStateDisplay: TASK_STATE.WAITING_REVIEW,
  }
  applyHomeworkBoardRecipient(boardItem, returnedRecipient, {
    statusLabel: () => 'Returned',
    statusState: () => 'revision',
  })
  assert.equal(boardItem.taskStateBase, TASK_STATE.NEEDS_CORRECTION)
  assert.equal(sourceRow.recipients[0].review_state, 'needs_correction')
  assert.equal(boardItem.statusLabel, 'Returned')
}

{
  const rows = [{ assignment, recipients: [completedRecipient] }]
  patchRecipientInAssignmentRows(rows, 44, reopenedRecipient)
  assert.equal(rows[0].recipients[0].completed_at, null)
  assert.equal(resolveTaskLifecycle(rows[0].recipients[0]), TASK_LIFECYCLE.REVISION_REQUESTED)
  assert.equal(rows[0].recipients[0].completion_evidence.reviews[0].kind, 'reopened')
}

const assignmentsSection = readFileSync(
  new URL('../../resources/js/components/teacher/TeacherAssignmentsSection.vue', import.meta.url),
  'utf8',
)
assert.match(assignmentsSection, /applyHomeworkBoardRecipient/)
assert.match(assignmentsSection, /onHomeworkReopened\(recipient\)/)
assert.match(assignmentsSection, /reconcileAssignmentRecipient/)

const profileTasks = readFileSync(
  new URL('../../resources/js/components/teacher/profile/TeacherStudentProfileTasks.vue', import.meta.url),
  'utf8',
)
assert.match(profileTasks, /reconcileAssignmentRecipient/)
assert.match(profileTasks, /onHomeworkReopened\(recipient\)/)

const reopen = readFileSync(
  new URL('../../resources/js/components/teacher/TeacherReopenHomework.vue', import.meta.url),
  'utf8',
)
assert.match(reopen, /this\.requestId !== requestId/)

const dashboard = readFileSync(
  new URL('../../resources/js/scripts/composables/useTeacherDashboard.js', import.meta.url),
  'utf8',
)
assert.match(dashboard, /function reconcileAssignmentRecipient/)

console.log('return-reopen-state-sync.test.mjs: ok')