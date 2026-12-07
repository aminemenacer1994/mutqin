import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const read = (relativePath) => fs.readFileSync(path.join(root, relativePath), 'utf8')

const dashboard = read('resources/js/views/Dashboard.vue')
const settings = read('resources/js/components/teacher/LearnerSettingsSection.vue')
const learnerSection = read('resources/js/components/teacher/LearnerTeacherSection.vue')
const learnerCss = read('resources/js/views/Dashboard.learner-teacher.css')
const messages = read('resources/js/components/teacher/LearnerStudentMessages.vue')
const en = JSON.parse(read('resources/js/locales/en.json'))

assert.match(dashboard, /LearnerStudentMessages/, 'Messages pane uses the student messaging workspace')
assert.match(dashboard, /studentDirectThreads/, 'Direct teacher threads feed the messages workspace')
assert.match(settings, /dashboard\.jump_profile/, 'Profile page uses the profile title')
assert.match(settings, /btn btn-primary btn-sm/, 'Profile save uses the primary button')

assert.match(learnerSection, /data-testid="learner-submission-modal"/, 'Submission detail uses the shared dialog')
assert.doesNotMatch(learnerSection, /<Teleport to="body">\s*<div v-if="selectedSubmission"/, 'Submission detail no longer uses a manual dialog shell')
assert.match(learnerSection, /openDirectThreadByTeacherId/, 'Teacher message deep links resolve on the learning section')
assert.match(learnerSection, /#footer/, 'Assignment detail modals expose a dialog footer')

assert.match(learnerCss, /teacher-dialog\.learner-assignment-modal/, 'Assignment modal content inherits TeacherDialog')
assert.doesNotMatch(learnerCss, /\.user-dashboard \.dash-student-dialog-root/, 'Legacy student dialog shell overrides are gone')
assert.doesNotMatch(learnerCss, /\.user-dashboard \.learner-playback-shell \{/, 'Playback no longer defines a fixed student shell')

assert.match(messages, /learner-messages-workspace/, 'Student messages workspace markup is present')
assert.ok(en.dashboard?.messages_teachers_title, 'Student messages copy is localised')

console.log('phase-6-student-polish-verify.mjs: ok')