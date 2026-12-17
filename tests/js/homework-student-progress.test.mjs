import assert from 'node:assert/strict'
import test from 'node:test'
import {
  HOMEWORK_STUDENT_PROGRESS_VALUES,
  labelKeyForHomeworkStudentProgress,
  moveHomeworkStudentProgress,
  toggleHomeworkStudentProgress,
} from '../../resources/js/scripts/teacher/homeworkStudentProgress.js'

test('toggleHomeworkStudentProgress clears when the same option is chosen again', () => {
  assert.equal(toggleHomeworkStudentProgress('improving', 'improving'), '')
  assert.equal(toggleHomeworkStudentProgress('', 'on_track'), 'on_track')
  assert.equal(toggleHomeworkStudentProgress('on_track', 'requires_support'), 'requires_support')
})

test('moveHomeworkStudentProgress starts from empty and stops at the edges', () => {
  assert.equal(moveHomeworkStudentProgress('', 1), 'improving')
  assert.equal(moveHomeworkStudentProgress('', -1), 'requires_support')
  assert.equal(moveHomeworkStudentProgress('improving', -1), 'improving')
  assert.equal(moveHomeworkStudentProgress('requires_support', 1), 'requires_support')
  assert.equal(moveHomeworkStudentProgress('improving', 1), 'on_track')
})

test('homework student progress values stay aligned with class performance keys', () => {
  assert.deepEqual(HOMEWORK_STUDENT_PROGRESS_VALUES, ['improving', 'on_track', 'requires_support'])
  assert.equal(labelKeyForHomeworkStudentProgress('on_track'), 'teacher.progress_status_consistent')
})