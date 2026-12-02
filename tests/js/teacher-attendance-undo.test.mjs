import test from 'node:test'
import assert from 'node:assert/strict'
import {
  attendanceStatusForApi,
  attendanceUndoEntryStale,
  attendanceUndoIsStale,
  snapshotAttendanceDay,
} from '../../resources/js/scripts/teacher/attendanceUndo.js'

test('snapshotAttendanceDay captures status and trimmed note', () => {
  const student = {
    id: 4,
    attendance: { '2026-12-01': 'late' },
    notes: { '2026-12-01': '  bus delay  ' },
  }
  assert.deepEqual(snapshotAttendanceDay(student, '2026-12-01'), {
    studentId: 4,
    status: 'late',
    note: 'bus delay',
  })
  assert.deepEqual(snapshotAttendanceDay(student, '2026-12-02'), {
    studentId: 4,
    status: 'unmarked',
    note: '',
  })
})

test('attendanceStatusForApi maps unmarked to clear', () => {
  assert.equal(attendanceStatusForApi('present'), 'present')
  assert.equal(attendanceStatusForApi('unmarked'), 'clear')
})

test('attendanceUndoEntryStale when epoch advanced', () => {
  assert.equal(attendanceUndoEntryStale({ studentId: 1, status: 'present', note: '' }, { 1: 2 }, { 1: 2 }), false)
  assert.equal(attendanceUndoEntryStale({ studentId: 1, status: 'present', note: '' }, { 1: 2 }, { 1: 3 }), true)
})

test('attendanceUndoIsStale respects revision, day, group, and epochs', () => {
  const entries = [{ studentId: 1, status: 'absent', note: '' }]
  const notice = { revision: 3, day: '2026-12-01', groupId: 9, studentEpochs: { 1: 1 } }
  const base = () => attendanceUndoIsStale(notice, 3, '2026-12-01', 9, entries, { 1: 1 })
  assert.equal(base(), false)
  assert.equal(attendanceUndoIsStale(notice, 4, '2026-12-01', 9, entries, { 1: 1 }), true)
  assert.equal(attendanceUndoIsStale(notice, 3, '2026-12-02', 9, entries, { 1: 1 }), true)
  assert.equal(attendanceUndoIsStale(notice, 3, '2026-12-01', 10, entries, { 1: 1 }), true)
  assert.equal(attendanceUndoIsStale(notice, 3, '2026-12-01', 9, entries, { 1: 2 }), true)
})