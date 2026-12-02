/** @typedef {{ studentId: number, status: string, note: string }} AttendanceUndoEntry */

export const ATTENDANCE_UNDO_NOTICE_MS = 8000

/**
 * @param {import('vue').ComponentPublicInstance & { attendance?: Record<string, string>, notes?: Record<string, string> }} student
 * @param {string} day
 * @returns {AttendanceUndoEntry}
 */
export function snapshotAttendanceDay(student, day) {
  const status = student.attendance?.[day] || 'unmarked'
  const note = String(student.notes?.[day] || '').trim()
  return {
    studentId: Number(student.id),
    status,
    note,
  }
}

/**
 * @param {string} status
 * @returns {string}
 */
export function attendanceStatusForApi(status) {
  return status === 'unmarked' ? 'clear' : status
}

/**
 * @param {AttendanceUndoEntry} entry
 * @param {Record<number, number>} epochs
 * @param {Record<number, number>} currentEpochs
 * @returns {boolean}
 */
export function attendanceUndoEntryStale(entry, epochs, currentEpochs) {
  const saved = epochs[entry.studentId]
  const current = currentEpochs[entry.studentId] || 0
  return saved !== current
}

/**
 * @param {{ revision: number, day: string, groupId: number | string | null, studentEpochs: Record<number, number> }} notice
 * @param {number} activeRevision
 * @param {string} focusDay
 * @param {number | string | null} groupId
 * @param {AttendanceUndoEntry[]} entries
 * @param {Record<number, number>} currentEpochs
 * @returns {boolean}
 */
export function attendanceUndoIsStale(notice, activeRevision, focusDay, groupId, entries, currentEpochs) {
  if (!notice) return true
  if (notice.revision !== activeRevision) return true
  if (notice.day !== focusDay) return true
  if (String(notice.groupId) !== String(groupId)) return true
  return entries.some((entry) => attendanceUndoEntryStale(entry, notice.studentEpochs, currentEpochs))
}