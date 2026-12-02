import assert from 'node:assert/strict'
import fs from 'node:fs'
import {
  assignmentInDailyChecklist,
  buildDailyChecklist,
  dailyChecklistItemComplete,
  dailyChecklistMarker,
} from '../../resources/js/scripts/dashboard/studentDailyChecklist.js'

const now = new Date('2026-03-15T12:00:00Z')

const dueTodayPending = {
  id: 1,
  status: 'pending',
  assignment: { due_at: '2026-03-15' },
}
const overdueOpen = {
  id: 2,
  status: 'overdue',
  assignment: { due_at: '2026-03-10' },
}
const submittedToday = {
  id: 3,
  status: 'awaiting_confirmation',
  review_state: 'submitted',
  student_submitted_at: '2026-03-15T08:00:00Z',
  assignment: { due_at: '2026-03-15' },
}
const approvedToday = {
  id: 4,
  status: 'completed',
  review_state: 'approved',
  teacher_approved_at: '2026-03-15T09:00:00Z',
  assignment: { due_at: '2026-03-15' },
}
const tomorrow = {
  id: 5,
  status: 'pending',
  assignment: { due_at: '2026-03-16' },
}
const cancelled = {
  id: 6,
  status: 'cancelled',
  assignment: { due_at: '2026-03-15' },
}

const assignments = [dueTodayPending, overdueOpen, submittedToday, approvedToday, tomorrow, cancelled]

assert.equal(assignmentInDailyChecklist(tomorrow, now), false)
assert.equal(assignmentInDailyChecklist(cancelled, now), false)
assert.equal(dailyChecklistMarker(submittedToday), 'submitted')
assert.equal(dailyChecklistMarker(approvedToday), 'completed')
assert.equal(dailyChecklistMarker(overdueOpen), 'overdue')
assert.equal(dailyChecklistItemComplete({ marker: 'completed', row: approvedToday, kind: 'assignment' }), true)
assert.equal(dailyChecklistItemComplete({ marker: 'submitted', row: submittedToday, kind: 'assignment' }), false)

const plan = {
  items: [
    { id: 9, due_on: '2026-03-15', display_status: 'upcoming', label: 'Plan item', recipient_id: null },
    { id: 10, due_on: '2026-03-15', display_status: 'in_progress', label: 'Linked', recipient_id: 1 },
  ],
}

const checklist = buildDailyChecklist(assignments, plan, now)
assert.equal(checklist.progress.total, 5)
assert.equal(checklist.progress.done, 1)
assert.equal(checklist.progress.percent, 20)
assert.equal(checklist.todo.length, 4)
assert.equal(checklist.completed.length, 1)
assert.ok(checklist.todo.some((item) => item.key === 'plan-9'))
assert.ok(!checklist.todo.some((item) => item.key === 'plan-10'))
assert.equal(checklist.todo[0].row.id, 2)

const dashboard = fs.readFileSync(new URL('../../resources/js/views/Dashboard.vue', import.meta.url), 'utf8')
assert.match(dashboard, /LearnerDailyChecklist/)
assert.match(dashboard, /student-daily-checklist/)
assert.doesNotMatch(
  fs.readFileSync(new URL('../../resources/js/components/dashboard/LearnerDailyChecklist.vue', import.meta.url), 'utf8'),
  /type="checkbox"/,
)

console.log('student-daily-checklist.test.mjs: ok')