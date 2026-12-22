import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import {
  buildStudentNameCollisionKeys,
  createStudentRosterNameContext,
  isStudentNameAmbiguous,
  maskStudentEmail,
  studentDisambiguationHint,
  studentRosterDisplayName,
} from '../../resources/js/scripts/teacher/studentDirectory.js'

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '../..')

const aminaOne = {
  id: 11,
  name: 'Amina Yusuf',
  email: 'amina.one@example.test',
  groups: [{ id: 1, name: 'Hifz A' }],
}
const aminaTwo = {
  id: 12,
  name: 'Amina Yusuf',
  email: 'amina.two@example.test',
  groups: [{ id: 2, name: 'Hifz B' }],
}
const sara = { id: 3, name: 'Sara Khan', email: 'sara@example.test' }

const colliding = buildStudentNameCollisionKeys([aminaOne, aminaTwo, sara])
assert.equal(colliding.size, 1)
assert.ok(colliding.has('amina yusuf'))
assert.ok(isStudentNameAmbiguous(aminaOne, colliding))
assert.ok(!isStudentNameAmbiguous(sara, colliding))

assert.equal(maskStudentEmail('amina.one@example.test'), 'a***@example.test')
assert.equal(studentDisambiguationHint(aminaOne), 'Hifz A')
assert.equal(studentRosterDisplayName(aminaTwo, colliding), 'Amina Yusuf · Hifz B')
assert.equal(studentRosterDisplayName(sara, colliding), 'Sara Khan')

const ctx = createStudentRosterNameContext([aminaOne, aminaTwo])
assert.equal(ctx.displayName(aminaOne), 'Amina Yusuf · Hifz A')
assert.match(ctx.subtitle(aminaTwo), /Hifz B/)

const dash = fs.readFileSync(path.join(root, 'resources/js/scripts/composables/useTeacherDashboard.js'), 'utf8')
assert.match(dash, /params\.set\('student', String\(profile\.value\.student\.id\)\)/, 'profile routing uses student id')

const messages = fs.readFileSync(path.join(root, 'resources/js/components/teacher/TeacherMessagesSection.vue'), 'utf8')
assert.match(messages, /Number\(row\.id\) === Number\(this\.activeStudentId\)/, 'message thread selection is id-based')
assert.match(messages, /rosterDisplayName/, 'messages list disambiguates duplicate names')

console.log('teacher-student-name-disambiguation.test.mjs ok')