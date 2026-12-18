import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'

const source = readFileSync(new URL('../../resources/js/components/teacher/TeacherAddStudent.vue', import.meta.url), 'utf8')
const script = source.split('<script>')[1].split('</script>')[0].replace(/^import .*$/gm, '').replace('export default', 'return')

for (const practice of [false, true]) test(`mobile student save resolves ${practice ? 'practice' : 'provided'} email through the existing import service`, async () => {
  let csv, finished = false
  const calls = []
  const api = {
    async createTeacherStudentImport(group, { files }) { calls.push(['create', group]); csv = await files[0].text(); return { id: 7, status: 'uploaded' } },
    async processTeacherStudentImport(id) { calls.push(['process', id]); return { id, status: 'ready' } },
    async getTeacherStudentImport(id) { calls.push(['get', id]); return { id, status: 'ready', rows: [{ status: 'valid' }] } },
    async commitTeacherStudentImport(id, options) { calls.push(['commit', id, options]); return { status: 'completed', rows_imported: 1 } },
  }
  const options = new Function('TeacherDialog', 'i18nMixin', 'teacherViewportMixin', 'learningApi', 'teacherErrorMessage', 'pushAppToast', script)({}, {}, {}, api, e => e.message, () => {})
  const context = {
    ...options.methods,
    name: 'Amina, أمينة', email: 'amina@school.test', teacherId: 3, practiceEmails: practice,
    resolvedGroupId: 9, busy: false, batch: null, mobileShell: true,
    t: key => key, finish() { finished = true },
  }
  await options.methods.save.call(context)
  assert.equal(context.error, '')
  assert.equal(context.busy, false)
  assert.equal(finished, true)
  assert.match(csv, /"Amina, أمينة"/)
  assert.ok(practice ? /@students\.beta\.mutqin\.test/.test(csv) : csv.includes('"amina@school.test"'))
  assert.deepEqual(calls, [['create', 9], ['process', 7], ['get', 7], ['commit', 7, { runAsync: false }]])
  context.busy = true
  await options.methods.save.call(context)
  assert.equal(calls.length, 4, 'A second click cannot create another import')
})
