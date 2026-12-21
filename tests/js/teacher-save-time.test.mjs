import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (rel) => readFileSync(join(root, rel), 'utf8')

const sheet = read('resources/js/components/teacher/TeacherTaskSheet.vue')
const assignments = read('resources/js/components/teacher/TeacherAssignmentsSection.vue')
const reviewBar = read('resources/js/components/teacher/TeacherReviewActionBar.vue')
const dashboard = read('resources/js/scripts/composables/useTeacherDashboard.js')
const en = JSON.parse(read('resources/js/locales/en.json'))

assert.match(sheet, /teacher-bulk-picker/, 'assignment form reuses bulk student selection')
assert.match(sheet, /teacher\.task_bulk_selected/, 'bulk control shows how many students are selected')
assert.match(sheet, /teacher\.assign_action/, 'assignment form uses one Assign action')
assert.match(sheet, /student_ids/, 'assignment form keeps the existing student_ids field')
assert.equal(en.teacher.assign_action, 'Assign')
assert.equal(en.teacher.task_bulk_selected, '{n} students selected')
assert.equal(en.teacher.review_caught_up, 'All caught up')

assert.match(dashboard, /assignment\.value = defaultAssignmentForm\(surahs\.value\)/, 'successful assign does not carry the previous passage forward')
assert.doesNotMatch(dashboard, /surah_number: assignment\.value\.surah_number/, 'successful assign resets contextual defaults')

assert.match(reviewBar, /teacher\.task_complete_and_next/, 'review modal keeps Complete & next')
assert.match(reviewBar, /teacher\.task_mark_complete/, 'review modal keeps Mark complete')
assert.match(reviewBar, /teacher\.task_request_revision/, 'review modal keeps Request another attempt')
assert.match(assignments, /reviewCaughtUp/, 'finishing the queue returns to the list')
assert.match(assignments, /skipIneligibleReview/, 'stale review items are skipped')
assert.match(assignments, /if \(!sent\) return/, 'failed feedback save does not advance the queue')

console.log('teacher-save-time.test.mjs: ok')
