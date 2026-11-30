import assert from 'node:assert/strict'
import { DUE_SOON_MS, formatTaskDueUrgency } from '../../resources/js/scripts/teacher/taskState.js'

const now = new Date('2026-03-10T12:00:00Z')

const within48h = formatTaskDueUrgency(new Date(now.getTime() + 36 * 3600000).toISOString(), { now })
assert.equal(within48h.tone, 'warn')

const after48h = formatTaskDueUrgency(new Date(now.getTime() + 72 * 3600000).toISOString(), { now })
assert.equal(after48h.tone, 'neutral')

const overdue = formatTaskDueUrgency(new Date('2026-03-08T12:00:00Z').toISOString(), { now })
assert.equal(overdue.tone, 'neutral')

assert.equal(DUE_SOON_MS, 48 * 60 * 60 * 1000)

console.log('task-due-urgency.test.mjs: ok')