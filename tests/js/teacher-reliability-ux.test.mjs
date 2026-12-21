import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (rel) => readFileSync(join(root, rel), 'utf8')

const profile = read('resources/js/components/teacher/TeacherStudentProfileSection.vue')
const dashboard = read('resources/js/views/TeacherDashboard.vue')
const composable = read('resources/js/scripts/composables/useTeacherDashboard.js')
const taskSheet = read('resources/js/components/teacher/TeacherTaskSheet.vue')
const addStudent = read('resources/js/components/teacher/TeacherAddStudent.vue')
const reviewBar = read('resources/js/components/teacher/TeacherReviewActionBar.vue')
const assignments = read('resources/js/components/teacher/TeacherAssignmentsSection.vue')
const profileTasks = read('resources/js/components/teacher/profile/TeacherStudentProfileTasks.vue')
const learnerDashboard = read('resources/js/views/Dashboard.vue')
const en = JSON.parse(read('resources/js/locales/en.json'))

assert.match(profile, /TeacherFeedback/, 'profile load failure uses the existing retry feedback')
assert.match(profile, /@retry="\$emit\('retry'\)"/, 'profile retry is explicit')
assert.match(dashboard, /:error="formError"/, 'profile receives the load error')
assert.match(dashboard, /@retry="retryProfileLoad"/, 'profile retry reloads the same student')
assert.match(composable, /function retryProfileLoad/, 'retry keeps the requested student id')

assert.match(taskSheet, /saving \? t\('teacher.saving_pending'\)/, 'assignment save shows Saving…')
assert.match(taskSheet, /focusFirstInvalid/, 'assignment save focuses the first invalid field')
assert.match(addStudent, /teacher-inline-feedback/, 'add student keeps a plain inline error')
assert.match(addStudent, /nameField/, 'add student can focus the invalid name field')

assert.match(reviewBar, /busy \? t\('teacher.saving_pending'\)/, 'review decisions show Saving… while pending')
assert.match(assignments, /pendingSubmissionFile/, 'homework desk keeps a failed recording for retry')
assert.match(assignments, /t\('teacher.retry'\)/, 'homework desk offers Retry after a recording failure')
assert.match(profileTasks, /pendingSubmissionFile/, 'profile homework keeps a failed recording for retry')

assert.match(learnerDashboard, /learnerFacingError/, 'learner homework errors are sanitized')
assert.doesNotMatch(learnerDashboard, /supportError = error\?\.response\?\.data\?\.message/, 'learner homework does not show raw API messages')
assert.equal(en.teacher.action_failed, "Couldn't save. Try again.")
assert.equal(en.teacher.saving_pending, 'Saving…')

console.log('teacher-reliability-ux.test.mjs: ok')
