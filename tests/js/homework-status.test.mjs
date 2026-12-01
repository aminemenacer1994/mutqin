import assert from 'node:assert/strict'
import test from 'node:test'

import {
  HOMEWORK_INDICATOR,
  homeworkIndicatorFromDisplayStatus,
  homeworkIndicatorFromTaskState,
  homeworkLearnerStatusClass,
  homeworkParentStatusClass,
  homeworkStatusLabelKey,
  resolveHomeworkIndicator,
} from '../../resources/js/scripts/learning/homeworkStatus.js'
import { TASK_STATE } from '../../resources/js/scripts/teacher/taskState.js'

test('maps display lifecycle to canonical indicators', () => {
  assert.equal(homeworkIndicatorFromDisplayStatus('pending'), HOMEWORK_INDICATOR.NOT_STARTED)
  assert.equal(homeworkIndicatorFromDisplayStatus('in_progress'), HOMEWORK_INDICATOR.IN_PROGRESS)
  assert.equal(homeworkIndicatorFromDisplayStatus('awaiting_confirmation'), HOMEWORK_INDICATOR.SUBMITTED)
  assert.equal(homeworkIndicatorFromDisplayStatus('completed'), HOMEWORK_INDICATOR.REVIEWED)
  assert.equal(homeworkIndicatorFromDisplayStatus('overdue'), HOMEWORK_INDICATOR.OVERDUE)
  assert.equal(homeworkIndicatorFromDisplayStatus('needs_correction'), HOMEWORK_INDICATOR.IN_PROGRESS)
})

test('submitted is distinct from reviewed', () => {
  assert.notEqual(
    homeworkIndicatorFromDisplayStatus('awaiting_confirmation'),
    homeworkIndicatorFromDisplayStatus('completed'),
  )
  assert.equal(homeworkStatusLabelKey(HOMEWORK_INDICATOR.SUBMITTED), 'learning.homework_status_submitted')
  assert.equal(homeworkStatusLabelKey(HOMEWORK_INDICATOR.REVIEWED), 'learning.homework_status_reviewed')
})

test('resolveHomeworkIndicator prefers display_status', () => {
  assert.equal(
    resolveHomeworkIndicator({ display_status: 'awaiting_confirmation', status: 'in_progress' }),
    HOMEWORK_INDICATOR.SUBMITTED,
  )
})

test('resolves student task states', () => {
  assert.equal(homeworkIndicatorFromTaskState(TASK_STATE.WAITING_REVIEW), HOMEWORK_INDICATOR.SUBMITTED)
  assert.equal(homeworkIndicatorFromTaskState(TASK_STATE.DONE), HOMEWORK_INDICATOR.REVIEWED)
})

test('parent and learner status classes align on tone', () => {
  assert.equal(homeworkParentStatusClass(HOMEWORK_INDICATOR.SUBMITTED), 'is-submitted')
  assert.equal(homeworkParentStatusClass(HOMEWORK_INDICATOR.REVIEWED), 'is-ok')
  assert.equal(homeworkLearnerStatusClass(HOMEWORK_INDICATOR.SUBMITTED), 'submitted')
  assert.equal(homeworkLearnerStatusClass(HOMEWORK_INDICATOR.REVIEWED), 'completed')
})