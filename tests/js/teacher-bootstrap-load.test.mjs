import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const source = readFileSync(new URL('../../resources/js/scripts/composables/useTeacherDashboard.js', import.meta.url), 'utf8')

assert.match(source, /function bootstrapLoadsForView/, 'bootstrap work is scoped to the active view')
assert.match(source, /currentView === 'assignments'[\s\S]*loadAssignments\(\)[\s\S]*loadAssignmentRoster\(\)/, 'Assignments opens with homework and roster together')
const assignmentsBootstrap = source.match(/else if \(currentView === 'assignments'\) \{[\s\S]*?\n    \}/)
assert.ok(assignmentsBootstrap, 'assignments bootstrap branch exists')
assert.doesNotMatch(assignmentsBootstrap[0], /loadStudents/, 'Assignments startup skips a duplicate paginated student list fetch')
assert.match(source, /Promise\.all\([\s\S]*page: index \+ 2/, 'Roster pages after the first load in parallel')

console.log('teacher bootstrap load ok')