import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'

const assignmentDesk = readFileSync(new URL('../../resources/js/components/teacher/TeacherAssignmentsSection.vue', import.meta.url), 'utf8')
const profileTasks = readFileSync(new URL('../../resources/js/components/teacher/profile/TeacherStudentProfileTasks.vue', import.meta.url), 'utf8')
const conversation = readFileSync(new URL('../../resources/js/components/teacher/TeacherTaskConversation.vue', import.meta.url), 'utf8')

function sliceBetween(source, startMarker, endMarker) {
  const start = source.indexOf(startMarker)
  const end = source.indexOf(endMarker, start + startMarker.length)
  assert.ok(start >= 0 && end > start, `Missing markers ${startMarker} … ${endMarker}`)
  return source.slice(start, end)
}

test('completed homework detail is read-only on the assignment desk', () => {
  const done = sliceBetween(assignmentDesk, 'v-else-if="detailPhase === \'done\'"', '</template>')
  assert.equal(done.includes('TeacherAudioFeedbackComposer'), false)
  assert.equal(done.includes('textarea'), false)
  assert.equal(done.includes('Mark complete'), false)
  assert.match(assignmentDesk, /detailPhase !== 'done'/)
})

test('completed homework detail is read-only on the student profile', () => {
  const composer = assignmentComposerGuard(profileTasks)
  assert.match(composer, /detailPhase === 'submitted'/)
  assert.match(profileTasks, /detailPhase === 'done' && savedStudentProgress/)
  assert.match(profileTasks, /read-only/)
  assert.equal(/v-if="detailPhase === 'done'"[\s\S]{0,500}textarea/.test(profileTasks), false)
  assert.match(profileTasks, /:compose="false"/)
})

test('teacher notes are interpolated as text', () => {
  assert.match(conversation, /\{\{ teacherNote \}\}/)
  assert.equal(conversation.includes('v-html'), false)
})

function assignmentComposerGuard(source) {
  const match = source.match(/TeacherAudioFeedbackComposer[\s\S]{0,180}/)
  assert.ok(match, 'Profile tasks are missing the feedback composer')
  return match[0]
}
