import { pluralT } from '../../utils/i18nPlural.js'
import { assignmentCountsScoredChecks, assignmentCountLabel } from '../teacher/formatters.js'

function pt(t, key, count, params, locale = 'en') {
  return pluralT(t, key, count, params, locale)
}

/** Student-facing progress counter (no "AI" wording). */
export function learnerAssignmentProgressLabel(item, t, locale = 'en') {
  const progress = item?.progress
  if (!progress) return ''
  const target = Math.max(1, Number(progress?.target || 1))
  const raw = Math.max(0, Number(progress?.activity_count ?? progress?.completed ?? 0))
  const completed = Math.min(target, raw)

  if (assignmentCountsScoredChecks(item?.assignment)) {
    return pt(t, 'dashboard.learning_progress_word_checks', completed, { completed, target }, locale)
  }

  return pt(t, 'dashboard.learning_progress_practice_sessions', completed, { completed, target }, locale)
}

/** Single activity count line for history and compact UI. */
export function learnerAssignmentActivityCount(assignment, count, t, locale = 'en') {
  const n = Math.max(0, Number(count) || 0)
  if (assignmentCountsScoredChecks(assignment)) {
    return pt(t, 'dashboard.learning_count_word_checks', n, { n }, locale)
  }
  return pt(t, 'dashboard.learning_count_practice_sessions', n, { n }, locale)
}

/** Submission drawer: checks + submissions without middle-dot separators. */
export function learnerSubmissionAttemptsSummary(item, t, locale = 'en') {
  const assignment = { kind: item?.kind }
  const checks = learnerAssignmentActivityCount(assignment, Number(item?.attempt_count || 0), t, locale)
  const submissionCount = Math.max(0, Number(item?.submission_count || 0))
  const submissions = submissionCount === 1
    ? t('dashboard.learning_submission_once')
    : pt(t, 'dashboard.learning_submission_times', submissionCount, { n: submissionCount }, locale)
  return t('dashboard.learning_submission_attempts_joined', { checks, submissions })
}

/** Label for the attempts fact row (student dashboard). */
export function learnerAttemptsFactLabel(item, t) {
  return assignmentCountsScoredChecks(item?.assignment)
    ? t('dashboard.learning_fact_word_checks')
    : t('dashboard.learning_fact_practice_sessions')
}

/** Legacy helper — still used when mirroring teacher count formatter in non-modal list rows. */
export function learnerTaskAttemptCountLabel(row, t, locale) {
  const n = Number(row?.progress?.activity_count ?? row?.progress?.completed ?? 0)
  if (!n) return ''
  return learnerAssignmentActivityCount(row?.assignment, n, t, locale)
}