import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'

const source = readFileSync(new URL('../../resources/js/components/teacher/TeacherAddStudent.vue', import.meta.url), 'utf8')
const script = source.split('<script>')[1].split('</script>')[0].replace(/^import .*$/gm, '').replace('export default', 'return')

for (const practice of [false, true]) test(`student save sends ${practice ? 'no email' : 'the typed email'} through the student endpoint`, async () => {
  const calls = []
  let finished = false
  const api = {
    async createTeacherStudent(payload) {
      calls.push(payload)
      return { created: true, student: { id: 4, name: payload.name } }
    },
  }
  const options = new Function(
    'TeacherDialog',
    'i18nMixin',
    'teacherViewportMixin',
    'createClientMessageId',
    'learningApi',
    'teacherErrorMessage',
    'pushAppToast',
    script,
  )({}, {}, {}, () => 'request-1', api, (error) => error.message, () => {})
  const context = {
    ...options.methods,
    name: 'Amina',
    email: 'amina@school.test',
    teacherId: 3,
    practiceEmails: practice,
    resolvedGroupId: 9,
    busy: false,
    batch: null,
    requestId: '',
    mobileShell: !practice,
    t: (key) => key,
    finish() { finished = true },
  }
  await options.methods.save.call(context)
  assert.equal(context.error, '')
  assert.equal(context.busy, false)
  assert.equal(finished, true)
  assert.equal(calls.length, 1)
  assert.equal(calls[0].name, 'Amina')
  assert.equal(calls[0].groupId, 9)
  assert.equal(calls[0].requestId, 'request-1')
  assert.equal(calls[0].email, practice ? '' : 'amina@school.test')
  context.busy = true
  await options.methods.save.call(context)
  assert.equal(calls.length, 1, 'A second click while saving cannot create another student')
})
