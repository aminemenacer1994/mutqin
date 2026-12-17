/** Teacher judgement on student learning during homework review (not AI-derived). */

export const HOMEWORK_STUDENT_PROGRESS_VALUES = ['improving', 'on_track', 'requires_support']

/** @type {ReadonlyArray<{ value: string, labelKey: string, hintKey: string, icon: string }>} */
export const HOMEWORK_STUDENT_PROGRESS_OPTIONS = [
  { value: 'improving', labelKey: 'teacher.performance_status_improving', hintKey: 'teacher.task_student_progress_improving_hint', icon: 'bi-graph-up-arrow' },
  { value: 'on_track', labelKey: 'teacher.progress_status_consistent', hintKey: 'teacher.task_student_progress_consistent_hint', icon: 'bi-dash-lg' },
  { value: 'requires_support', labelKey: 'teacher.performance_status_support', hintKey: 'teacher.task_student_progress_support_hint', icon: 'bi-heart' },
]

export function labelKeyForHomeworkStudentProgress(status) {
  const match = HOMEWORK_STUDENT_PROGRESS_OPTIONS.find((option) => option.value === status)
  return match?.labelKey || ''
}

/**
 * Mutually exclusive segmented control with clear-on-reselect.
 * @param {string} current
 * @param {string} next
 */
export function toggleHomeworkStudentProgress(current, next) {
  if (current === next) return ''
  return next
}

/** Move within the scale. Empty starts at the end the arrow points toward. Stops at the edges. */
export function moveHomeworkStudentProgress(current, direction) {
  const values = HOMEWORK_STUDENT_PROGRESS_VALUES
  const index = values.indexOf(current)
  if (index < 0) return direction < 0 ? values[values.length - 1] : values[0]
  const next = index + (direction < 0 ? -1 : 1)
  if (next < 0 || next >= values.length) return current
  return values[next]
}