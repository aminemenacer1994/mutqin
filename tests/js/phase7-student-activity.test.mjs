import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const dashboard = readFileSync(new URL('../../resources/js/views/Dashboard.vue', import.meta.url), 'utf8')
const studentExperience = readFileSync(new URL('../../resources/js/views/Dashboard.student.css', import.meta.url), 'utf8')
const filters = readFileSync(new URL('../../resources/js/components/dashboard/StudentActivityFilters.vue', import.meta.url), 'utf8')

assert.match(dashboard, /student-activity__toolbar/, 'History uses the shared toolbar layout')
assert.match(dashboard, /student-activity__tabs/, 'History keeps one inline type selector')
assert.doesNotMatch(dashboard, /student-activity__open/, 'History does not open a filter modal')
assert.match(dashboard, /activity_filter_notes/, 'Notes category uses the canonical label')
assert.match(dashboard, /TeacherPagination/, 'History stays paginated')
assert.match(dashboard, /activityOutcome\(item\)/, 'Rows surface stored outcomes')
assert.doesNotMatch(dashboard, /setLearningSection\('history'\)/, 'History is not a My Learning tab')
assert.match(filters, /dash-filter-field/, 'Advanced filters use shared field primitives')
assert.match(studentExperience, /student-activity__toolbar/, 'Student experience CSS targets the toolbar primitive')
assert.doesNotMatch(studentExperience, /student-activity__filters/, 'Obsolete activity filter class hooks were removed')

console.log('phase7-student-activity.test.mjs: ok')