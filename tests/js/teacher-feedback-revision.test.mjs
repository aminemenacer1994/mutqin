import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (rel) => readFileSync(join(root, rel), 'utf8')

const assignments = read('resources/js/components/teacher/TeacherAssignmentsSection.vue')
const profile = read('resources/js/components/teacher/profile/TeacherStudentProfileTasks.vue')
const learner = read('resources/js/components/teacher/LearnerTeacherSection.vue')
const composer = read('resources/js/components/teacher/TeacherAudioFeedbackComposer.vue')
const previous = read('resources/js/components/teacher/TeacherPreviousPassageFeedback.vue')
const en = JSON.parse(read('resources/js/locales/en.json'))

assert.equal(en.teacher.task_feedback_placeholder, 'What went well? What should they practise next?')
assert.equal(en.teacher.playback_previous_passage_feedback, 'Previous feedback')
assert.equal(en.teacher.task_feedback_label, 'Feedback')
assert.match(composer, /teacher\.task_feedback_placeholder/)
assert.match(previous, /collapsed \? 'details' : 'section'/)
assert.match(previous, /teacher_name/)
assert.match(previous, /teacher-previous-feedback__note/)
assert.match(previous, /teacher-previous-feedback__preview/)
assert.match(assignments, /TeacherPreviousPassageFeedback/)
assert.match(profile, /TeacherPreviousPassageFeedback/)
assert.match(learner, /dashboard\.submission_feedback/)
assert.match(learner, /latestTeacherFeedback/)
assert.match(learner, /selectedSubmission\.teacher_feedback\.created_at/)
assert.match(assignments, /composer\.send\(\{ notify: false \}\)/, 'request another attempt saves the current feedback first')
assert.match(profile, /composer\.send\(\{ notify: false \}\)/, 'profile revision request saves the current feedback first')
assert.match(learner, /practise_correction|resubmit_correction/)
assert.doesNotMatch(learner, /assignment-recipients\.approve/)

console.log('teacher-feedback-revision.test.mjs: ok')
