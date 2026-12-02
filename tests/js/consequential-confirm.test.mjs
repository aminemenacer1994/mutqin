/**
 * Consequential confirms: shared teacher dialog, assignment removal, archive, recording deletes.
 */
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (rel) => readFileSync(join(root, rel), 'utf8')

const shared = read('resources/js/components/shared/TeacherConsequentialConfirm.vue')
const profile = read('resources/js/components/teacher/TeacherStudentProfileSection.vue')
const assignments = read('resources/js/components/teacher/TeacherAssignmentsSection.vue')
const memorisationVue = read('resources/js/views/Memorisation.vue')
const memorisationJs = read('resources/js/views/Memorisation.js')
const en = JSON.parse(read('resources/js/locales/en.json'))

assert.match(shared, /TeacherDialog/, 'shared confirm reuses workspace dialog shell')
assert.match(shared, /btn-outline-secondary/, 'cancel uses secondary outline control')
assert.match(shared, /:aria-busy="busy/, 'confirm exposes busy state')
assert.match(shared, /if \(this\.busy\) return/, 'confirm blocks while busy')

assert.match(profile, /TeacherConsequentialConfirm/, 'student archive uses shared confirm')
assert.doesNotMatch(profile, /restoreConfirm/, 'archived restore skips confirm dialog')
assert.doesNotMatch(profile, /reviewConfirm/, 'mark reviewed confirm removed')

assert.match(assignments, /TeacherConsequentialConfirm/, 'assignment removal uses shared confirm')
assert.match(assignments, /removePending/, 'assignment removal waits for save')
assert.match(assignments, /task_remove_title/, 'assignment confirm has explicit title copy')

assert.equal(en.teacher.task_remove_title, 'Remove assignment?')
assert.match(en.teacher.task_remove_activity, /stay on the student profile/)

assert.match(memorisationJs, /confirmModalBusy/, 'recording/session confirms block double submit')
assert.match(memorisationJs, /if \(this\.confirmModalBusy\) return/, 'confirm modal guards re-entry')
assert.match(memorisationVue, /:disabled="confirmModalBusy"/, 'confirm controls disable while busy')
assert.match(memorisationJs, /delete-recording/, 'recording deletion stays on confirm modal rail')

console.log('consequential-confirm.test.mjs: ok')