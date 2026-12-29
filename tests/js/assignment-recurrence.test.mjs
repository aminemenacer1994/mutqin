import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  isoWeekday,
  previewOccurrences,
  recurrenceError,
  weekdayFromDueDate,
} from '../../resources/js/scripts/teacher/assignmentRecurrence.js'

assert.equal(isoWeekday('2026-12-28'), 1)
assert.deepEqual(weekdayFromDueDate('2026-12-28'), [1])
assert.equal(recurrenceError({ repeat: 'never', due_at: '2026-12-28' }), '')
assert.equal(recurrenceError({ repeat: 'weekly', due_at: '2026-12-28', repeat_weekdays: [] }), 'weekdays')
assert.equal(recurrenceError({ repeat: 'weekly', due_at: '2026-12-28', repeat_weekdays: [2] }), 'due_weekday')
assert.equal(recurrenceError({ repeat: 'daily', due_at: '2026-12-28', repeat_ends_on: '2026-12-27' }), 'end_before')
assert.deepEqual(
  previewOccurrences({ repeat: 'daily', due_at: '2026-03-07', repeat_ends_on: '' }, 2),
  ['2026-03-07', '2026-03-08'],
)
assert.deepEqual(
  previewOccurrences({ repeat: 'weekly', due_at: '2026-12-28', repeat_weekdays: [1, 3] }, 2),
  ['2026-12-28', '2026-12-30'],
)

const form = readFileSync(new URL('../../resources/js/components/teacher/TeacherTaskSheet.vue', import.meta.url), 'utf8')
assert.match(form, /repeat_label/)
assert.match(form, /teacher-weekday-chip/)
assert.doesNotMatch(form, /recurring-assignments/)

const list = readFileSync(new URL('../../resources/js/components/teacher/TeacherAssignmentsSection.vue', import.meta.url), 'utf8')
assert.doesNotMatch(list, /schedule_manage/)
assert.doesNotMatch(list, /TeacherAssignmentScheduleDialog/)
assert.doesNotMatch(list, /openSchedule/)
assert.doesNotMatch(list, /schedule_stopped_label/)
assert.doesNotMatch(list, /status === 'stopped'/)
assert.match(list, /teacher-homework-desc-row/)
assert.match(list, /scheduleLabel/)

console.log('assignment recurrence ok')
