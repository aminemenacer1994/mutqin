import assert from 'node:assert/strict'
import test from 'node:test'
import { monitorAttendanceKey, monitorOutstanding, monitorRatio, monitorSubmission, revisionConsistencyLabel } from '../../resources/js/scripts/teacher/homeworkMonitor.js'

test('homework ratio stays empty when no tasks were counted', () => {
  assert.equal(monitorRatio(null), null)
  assert.deepEqual(monitorRatio({ tasks: { assigned: 2, completed: 1 } }), { completed: 1, assigned: 2 })
})

test('missing attendance is unmarked and a missing revision rate stays null', () => {
  assert.equal(monitorAttendanceKey({ attendance: { latest_status: null } }), 'unmarked')
  assert.equal(monitorAttendanceKey({ attendance: { latest_status: 'absent' } }), 'absent')
  assert.equal(revisionConsistencyLabel({ revision_consistency: null }), null)
  assert.equal(revisionConsistencyLabel({ revision_consistency: 50 }), 50)
})

test('outstanding and submission read the derived snapshot', () => {
  const monitoring = {
    tasks: { outstanding: 1, overdue: 1, carried_overdue: 2 },
    latest_submission: { at: '2026-11-28T09:00:00Z', display_status: 'awaiting_confirmation', evidence: 'self_reported', label: 'Al-Fatihah 1' },
  }
  assert.deepEqual(monitorOutstanding(monitoring), { outstanding: 1, overdue: 1, carried: 2 })
  assert.equal(monitorSubmission(monitoring).evidence, 'self_reported')
})
