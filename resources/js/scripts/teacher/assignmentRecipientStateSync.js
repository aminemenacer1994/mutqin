import {
  taskStateFromTeacherItem,
  taskStateIcon,
  teacherListStatusTone,
} from './taskState.js'

/**
 * Merge a durable API recipient onto local state. Server payload wins;
 * nested assignment is kept when the response omits it.
 */
export function mergeTeacherAssignmentRecipient(existing, incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return existing && typeof existing === 'object' ? existing : null
  }
  const base = existing && typeof existing === 'object' ? existing : {}
  const assignment = incoming.assignment ?? base.assignment
  return assignment === base.assignment
    ? { ...base, ...incoming }
    : { ...base, ...incoming, assignment }
}

export function findRecipientIndex(recipients, recipientId) {
  const id = Number(recipientId)
  if (!id || !Array.isArray(recipients)) return -1
  return recipients.findIndex((row) => Number(row?.id) === id)
}

/** @returns {boolean} whether a row was updated */
export function patchRecipientInAssignmentRows(rows, recipientId, incoming) {
  if (!Array.isArray(rows) || !incoming) return false
  let patched = false
  for (const row of rows) {
    const recipients = row?.recipients
    const index = findRecipientIndex(recipients, recipientId)
    if (index < 0) continue
    recipients[index] = mergeTeacherAssignmentRecipient(recipients[index], incoming)
    patched = true
    break
  }
  return patched
}

/** Profile tasks payload uses a flat assignments list of recipients. */
export function patchRecipientInProfileAssignments(assignments, recipientId, incoming) {
  if (!Array.isArray(assignments) || !incoming) return false
  const index = findRecipientIndex(assignments, recipientId)
  if (index < 0) return false
  assignments[index] = mergeTeacherAssignmentRecipient(assignments[index], incoming)
  return true
}

/**
 * Apply list + modal fields for the homework board after return/reopen/approve.
 * Also patches the backing recipient on the assignment row when present.
 */
export function applyHomeworkBoardRecipient(item, recipient, helpers = {}) {
  if (!item || !recipient) return item
  const merged = mergeTeacherAssignmentRecipient(item.recipientPayload, recipient)
  const row = item.sourceRow
  if (row?.recipients) {
    const index = findRecipientIndex(row.recipients, merged.id)
    if (index >= 0) {
      row.recipients[index] = mergeTeacherAssignmentRecipient(row.recipients[index], recipient)
    }
  }
  item.recipientPayload = merged
  const assignment = item.assignment || merged.assignment || {}
  const snapshot = taskStateFromTeacherItem(merged, assignment)
  const displayState = snapshot.display
  item.status = merged.status
  item.taskStateBase = snapshot.base
  item.taskStateDisplay = displayState
  if (typeof helpers.statusLabel === 'function') {
    item.statusLabel = helpers.statusLabel(merged, snapshot)
  }
  if (typeof helpers.statusState === 'function') {
    const state = helpers.statusState(merged, snapshot)
    item.statusTone = teacherListStatusTone(merged, state)
    item.statusIcon = `bi ${taskStateIcon(state)}`
  }
  return item
}