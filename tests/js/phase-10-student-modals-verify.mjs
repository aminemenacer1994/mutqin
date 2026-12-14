import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const read = (relativePath) => fs.readFileSync(path.join(root, relativePath), 'utf8')

const learnerSection = read('resources/js/components/teacher/LearnerTeacherSection.vue')
const playbackModal = read('resources/js/components/shared/LearnerAttemptPlaybackModal.vue')
const reciteModal = read('resources/js/components/teacher/TeacherReciteEvidenceModal.vue')
const attemptCard = read('resources/js/components/dashboard/DashAiReciteAttemptCard.vue')
const taskThread = read('resources/js/components/teacher/LearnerTaskThreadPanel.vue')
const dashboard = read('resources/js/views/Dashboard.vue')
const settings = read('resources/js/components/teacher/LearnerSettingsSection.vue')

assert.match(learnerSection, /student-platform-modal/, 'Assignment dialogs use the shared student modal shell')
assert.match(learnerSection, /StudentModalStatusHero/, 'Assignment detail uses the status hero')
assert.match(learnerSection, /data-testid="learner-assignment-detail-modal"/, 'Assignment detail uses the shared dialog')
assert.match(learnerSection, /data-testid="learner-submission-modal"/, 'Submission detail uses the shared dialog')
assert.match(learnerSection, /data-testid="learner-results-modal"/, 'Results detail uses the shared dialog')
assert.doesNotMatch(learnerSection, /shell="student"/, 'Recitation evidence no longer uses a student shell alias')
assert.doesNotMatch(learnerSection, /class="user-dashboard/, 'Live student dialogs no longer carry the user-dashboard shell alias')
assert.doesNotMatch(learnerSection, /learner-feedback-list-modal/, 'Legacy feedback modal class names were removed')
assert.doesNotMatch(learnerSection, /DashModalRoot/, 'Student assignment dialogs no longer use DashModalRoot')
assert.match(learnerSection, /learning_practise_again/, 'Submission modal exposes practise again')
assert.match(learnerSection, /btn btn-primary/, 'Assignment footers use teacher primary buttons')

assert.match(playbackModal, /TeacherDialog/, 'Playback modal uses the shared dialog')
assert.match(playbackModal, /data-testid="learner-playback-modal"/, 'Playback modal keeps its test id')
assert.doesNotMatch(playbackModal, /class="learner-playback-shell"/, 'Playback no longer mounts a parallel fixed shell class')
assert.doesNotMatch(playbackModal, /DashModalRoot/, 'Playback modal no longer uses DashModalRoot')
assert.match(playbackModal, /btn btn-outline-secondary btn-sm/, 'Playback controls use teacher outline buttons')

assert.match(reciteModal, /TeacherDialog/, 'Recitation evidence uses the shared dialog')
assert.doesNotMatch(reciteModal, /DashModalRoot/, 'Student recitation evidence no longer uses a separate shell')

assert.match(attemptCard, /TeacherDialog/, 'Wording-check results use the shared dialog')
assert.doesNotMatch(attemptCard, /DashModalRoot/, 'Wording-check results no longer use DashModalRoot')
assert.match(attemptCard, /#footer[\s\S]*btn btn-primary/, 'Wording-check footer uses teacher primary buttons')

assert.match(taskThread, /TeacherDialog/, 'Assignment conversation uses the shared dialog')
assert.doesNotMatch(taskThread, /class="user-dashboard learner-task-thread-modal"/, 'Conversation modal drops the student shell alias')

assert.match(dashboard, /TeacherDialog[\s\S]*learner-self-assessment/, 'Self-assessment uses the shared dialog')
assert.match(dashboard, /#footer/, 'Self-assessment keeps its actions in the dialog footer')
assert.match(dashboard, /learner-utility-drawer student-platform-modal/, 'Utility drawer uses the shared student modal shell')
assert.doesNotMatch(dashboard, /dash-drawer-root user-dashboard teacher-dialog/, 'Utility drawer no longer uses a hand-rolled shell')

assert.match(settings, /dashboard\.jump_profile/, 'Profile page uses the profile title')
assert.match(settings, /btn btn-primary btn-sm/, 'Profile save uses the primary button')

console.log('phase-10-student-modals-verify.mjs: ok')
