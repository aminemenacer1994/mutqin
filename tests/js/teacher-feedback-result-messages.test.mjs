import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import {
  teacherFeedbackSentKey,
  teacherHomeworkOperationKey,
} from '../../resources/js/scripts/teacher/feedbackResultMessages.js'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (rel) => readFileSync(join(root, rel), 'utf8')
const en = JSON.parse(read('resources/js/locales/en.json'))
const composer = read('resources/js/components/teacher/TeacherAudioFeedbackComposer.vue')
const profileTasks = read('resources/js/components/teacher/profile/TeacherStudentProfileTasks.vue')
const assignments = read('resources/js/components/teacher/TeacherAssignmentsSection.vue')

assert.equal(teacherFeedbackSentKey(null, { text: 'Good effort', hadRecording: false }), 'feedback_sent')
assert.equal(teacherFeedbackSentKey(null, { text: '', hadRecording: true }), 'voice_feedback_sent')
assert.equal(teacherFeedbackSentKey(null, { text: 'Nice', hadRecording: true }), 'feedback_sent')
assert.equal(
  teacherFeedbackSentKey({ body: '', audio: { available: true }, feedback_type: 'voice_feedback' }),
  'voice_feedback_sent',
)
assert.equal(
  teacherFeedbackSentKey({ body: 'Written', audio: { available: true }, feedback_type: 'voice_feedback' }),
  'feedback_sent',
)

assert.equal(teacherHomeworkOperationKey('return'), 'task_revision_notice')
assert.equal(teacherHomeworkOperationKey('complete'), 'task_completed_notice')
assert.equal(teacherHomeworkOperationKey('reopen'), 'reopen_homework_saved')

assert.equal(en.teacher.feedback_sent, 'Feedback sent.')
assert.equal(en.teacher.voice_feedback_sent, 'Voice feedback sent.')
assert.equal(en.teacher.task_revision_notice, 'Another attempt requested.')
assert.equal(en.teacher.task_completed_notice, 'Homework completed.')
assert.equal(en.teacher.reopen_homework_saved, 'Homework reopened.')
assert.equal(en.teacher.task_draft_saved, 'Draft saved')

assert.match(composer, /teacherFeedbackSentKey/)
assert.match(composer, /notify\s*=\s*true/)
assert.match(profileTasks, /send\(\{\s*notify:\s*false\s*\}\)/)
assert.match(profileTasks, /teacherHomeworkOperationKey\('complete'\)/)
assert.match(profileTasks, /teacherHomeworkOperationKey\('return'\)/)
assert.match(assignments, /send\(\{\s*notify:\s*false\s*\}\)/)

console.log('teacher-feedback-result-messages.test.mjs: ok')