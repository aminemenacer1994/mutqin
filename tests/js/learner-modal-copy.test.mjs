import assert from 'node:assert/strict'
import {
  learnerAssignmentProgressLabel,
  learnerSubmissionAttemptsSummary,
  learnerAttemptsFactLabel,
} from '../../resources/js/scripts/dashboard/learnerModalCopy.js'

const t = (key, params) => {
  if (key === 'dashboard.learning_progress_word_checks_one') return `${params.completed} of ${params.target} wording check`
  if (key === 'dashboard.learning_progress_practice_sessions_one') return `${params.completed} of ${params.target} practice session`
  if (key === 'dashboard.learning_progress_practice_sessions_other') return `${params.completed} of ${params.target} practice sessions`
  if (key === 'dashboard.learning_count_word_checks_other') return `${params.n} wording checks`
  if (key === 'dashboard.learning_submission_once') return 'sent once'
  if (key === 'dashboard.learning_submission_attempts_joined') return `${params.checks}, ${params.submissions}`
  if (key === 'dashboard.learning_fact_word_checks') return 'Word checks'
  if (key === 'dashboard.learning_fact_practice_sessions') return 'Practice sessions'
  return key
}

assert.equal(
  learnerAssignmentProgressLabel({ assignment: { kind: 'ai_recite' }, progress: { target: 3, activity_count: 1, completed: 1 } }, t),
  '1 of 3 wording check',
)
assert.equal(
  learnerAssignmentProgressLabel({ assignment: { kind: 'homework' }, progress: { target: 2, completed: 0 } }, t),
  '0 of 2 practice sessions',
)
assert.equal(
  learnerSubmissionAttemptsSummary({ kind: 'ai_recite', attempt_count: 2, submission_count: 1 }, t),
  '2 wording checks, sent once',
)
assert.equal(
  learnerAttemptsFactLabel({ assignment: { kind: 'ai_recite' } }, t),
  'Word checks',
)
assert.doesNotMatch(
  learnerSubmissionAttemptsSummary({ kind: 'ai_recite', attempt_count: 1, submission_count: 1 }, t),
  /·/,
)

console.log('learner-modal-copy.test.mjs: ok')