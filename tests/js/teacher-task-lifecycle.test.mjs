import assert from 'node:assert/strict'
import {
  TASK_STATE,
  TASK_LIFECYCLE,
  resolveBaseTaskState,
  resolveTaskLifecycle,
  studentTaskMatchesFilter,
  summarizeStudentTaskCounts,
  taskIsOverdue,
  teacherTaskDetailTimeline,
  teacherTaskProgressPercent,
  teacherTaskStatusSummary,
} from '../../resources/js/scripts/teacher/taskState.js'

const yesterday = new Date(Date.now() - 2 * 86400000).toISOString()
const nextWeek = new Date(Date.now() + 7 * 86400000).toISOString()

const notStarted = { status: 'pending', assignment: { due_at: nextWeek } }
const overdueOpen = { status: 'pending', assignment: { due_at: yesterday } }
const inProgress = { status: 'in_progress', started_at: yesterday, assignment: { due_at: nextWeek } }
const submitted = { status: 'awaiting_confirmation', student_submitted_at: yesterday, review_state: 'submitted', assignment: { due_at: yesterday } }
const needsReview = {
  ...submitted,
  evidence: { attempt_id: 9, audio: { available: true, url: '/audio' } },
}
const revision = { status: 'in_progress', review_state: 'needs_correction', student_submitted_at: yesterday, started_at: yesterday, assignment: { due_at: yesterday } }
const completedLate = { status: 'completed', review_state: 'approved', student_submitted_at: yesterday, assignment: { due_at: yesterday } }

assert.equal(resolveTaskLifecycle(notStarted), TASK_LIFECYCLE.NOT_STARTED)
assert.equal(resolveTaskLifecycle(overdueOpen), TASK_LIFECYCLE.NOT_STARTED)
assert.equal(taskIsOverdue(overdueOpen), true)
assert.equal(resolveTaskLifecycle(inProgress), TASK_LIFECYCLE.IN_PROGRESS)
assert.equal(resolveTaskLifecycle(submitted), TASK_LIFECYCLE.SUBMITTED)
assert.equal(resolveTaskLifecycle(needsReview), TASK_LIFECYCLE.NEEDS_REVIEW)
assert.equal(resolveTaskLifecycle(revision), TASK_LIFECYCLE.REVISION_REQUESTED)
assert.equal(resolveBaseTaskState(revision), TASK_STATE.NEEDS_CORRECTION)
assert.equal(resolveTaskLifecycle(completedLate), TASK_LIFECYCLE.COMPLETED)
assert.equal(taskIsOverdue(completedLate), false)
assert.equal(studentTaskMatchesFilter(needsReview, 'needs_review'), true)
assert.equal(studentTaskMatchesFilter(needsReview, 'submitted'), true)
assert.equal(studentTaskMatchesFilter(needsReview, 'overdue'), true)

const counts = summarizeStudentTaskCounts([notStarted, overdueOpen, inProgress, submitted, needsReview, revision, completedLate])
assert.equal(counts.all, 7)
assert.equal(counts.todo + counts.submitted + counts.needs_review + counts.completed, counts.all)
assert.equal(counts.needs_review, 1)
assert.equal(counts.submitted, 1)
assert.equal(counts.completed, 1)
assert.equal(counts.overdue, 4)

const t = (key) => key
const formatWhen = (value) => String(value).slice(0, 10)

assert.equal(teacherTaskProgressPercent({ progress: { target: 2, completed: 1 } }), 50)
assert.equal(teacherTaskStatusSummary(submitted, t), '')
assert.equal(teacherTaskStatusSummary(needsReview, t), 'teacher.task_detail_status_needs_review')
assert.equal(
  teacherTaskDetailTimeline({
    ...inProgress,
    assignment: { created_at: '2026-01-01T12:00:00Z', due_at: nextWeek, kind: 'practice' },
    progress: { target: 2, completed: 1 },
  }, t, formatWhen).some((step) => step.id === 'practice' && step.state === 'is-current'),
  true,
)
assert.equal(
  teacherTaskDetailTimeline(completedLate, t, formatWhen).find((step) => step.id === 'reviewed')?.state,
  'is-done',
)

const preservedRevision = teacherTaskDetailTimeline({
  status: 'awaiting_confirmation',
  review_state: 'submitted',
  student_submitted_at: '2026-02-02T12:00:00Z',
  assignment: { created_at: '2026-01-01T12:00:00Z', due_at: nextWeek },
  completion_evidence: {
    reviews: [
      { kind: 'correction', note: 'Repeat ayah 3', at: '2026-02-01T12:00:00Z' },
      { kind: 'approved', note: null, at: '2026-02-03T12:00:00Z' },
    ],
  },
}, t, formatWhen)
const revisionStep = preservedRevision.find((step) => step.id === 'revision-0')
assert.equal(revisionStep?.detail, 'Repeat ayah 3')
assert.equal(revisionStep?.state, 'is-done')
assert.equal(revisionStep?.when, '2026-02-01')


const reopenedTimeline = teacherTaskDetailTimeline({
  status: 'in_progress', review_state: 'needs_correction', student_submitted_at: '2026-02-01T12:00:00Z',
  assignment: {}, completion_evidence: { reviews: [{
    kind: 'reopened', note: 'Another practice', at: '2026-02-04T12:00:00Z',
    previous_approved_at: '2026-02-03T12:00:00Z',
  }] },
}, t, formatWhen)
assert.equal(reopenedTimeline.find(step => step.id === 'previous-approval-0')?.when, '2026-02-03')
assert.equal(reopenedTimeline.find(step => step.id === 'revision-0')?.label, t('teacher.task_step_reopened'))
assert.equal(reopenedTimeline.find(step => step.id === 'revision-0')?.state, 'is-current')

const teacherRecorded = teacherTaskDetailTimeline({
  status: 'awaiting_confirmation',
  student_submitted_at: '2026-03-01T12:00:00Z',
  submission_provenance: 'teacher_recorded',
  assignment: { created_at: '2026-03-01T10:00:00Z', due_at: nextWeek, kind: 'practice' },
  progress: { target: 3, activity_count: 0, completed: 0 },
}, t, formatWhen)
const startedStep = teacherRecorded.find((step) => step.id === 'started')
const practiceStep = teacherRecorded.find((step) => step.id === 'practice')
const submittedStep = teacherRecorded.find((step) => step.id === 'submitted')
assert.equal(startedStep?.state, 'is-upcoming')
assert.equal(practiceStep?.state, 'is-upcoming')
assert.equal(practiceStep?.state !== 'is-done', true)
assert.equal(submittedStep?.label, 'teacher.task_step_submission_recorded_by_teacher')

console.log('teacher-task-lifecycle.test.mjs: ok')
