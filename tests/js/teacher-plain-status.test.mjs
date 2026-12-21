import assert from 'node:assert/strict'
import { TASK_STATE, teacherPlainStatusLabelKey, taskStateLabelKey } from '../../resources/js/scripts/teacher/taskState.js'
import { assignmentHeadline } from '../../resources/js/scripts/teacher/formatters.js'

assert.equal(teacherPlainStatusLabelKey(TASK_STATE.NOT_STARTED), 'teacher.task_state_todo')
assert.equal(teacherPlainStatusLabelKey(TASK_STATE.WAITING_REVIEW), 'teacher.task_state_submitted')
assert.equal(teacherPlainStatusLabelKey(TASK_STATE.NEEDS_CORRECTION), 'teacher.task_state_returned')
assert.equal(teacherPlainStatusLabelKey(TASK_STATE.DONE), 'teacher.task_state_completed')
assert.equal(taskStateLabelKey(TASK_STATE.WAITING_REVIEW), 'teacher.task_state_waiting_review')

assert.equal(
  assignmentHeadline({ title: 'Al-Fatiha 1–7' }, 'Al-Fatihah 1–7'),
  'Al-Fatiha 1–7',
)
assert.equal(
  assignmentHeadline({ title: 'Week 1 homework' }, 'Al-Fatihah 1–7'),
  'Week 1 homework · Al-Fatihah 1–7',
)
