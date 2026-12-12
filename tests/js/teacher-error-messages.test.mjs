import assert from 'node:assert/strict'
import test from 'node:test'
import { teacherErrorMessage } from '../../resources/js/scripts/teacher/errors.js'

const t = key => key
const failure = (status, data) => ({ response: { status, data } })

test('expired sessions and denied permissions have different messages', () => {
  assert.equal(teacherErrorMessage(failure(401), t), 'teacher.session_expired')
  assert.equal(teacherErrorMessage(failure(403), t), 'teacher.access_forbidden')
})

test('technical server errors are not exposed in teacher messages', () => {
  assert.equal(teacherErrorMessage(failure(500, { message: 'SQLSTATE database password' }), t), 'teacher.action_failed')
  assert.equal(teacherErrorMessage(failure(503, { message: 'Traceback /internal/file.php' }), t, { purpose: 'load' }), 'teacher.load_failed')
  assert.equal(teacherErrorMessage(failure(419, { message: 'CSRF token mismatch.' }), t), 'teacher.action_failed')
})

test('useful validation is retained while technical validation payloads are sanitized', () => {
  assert.equal(teacherErrorMessage(failure(422, { errors: { name: ['Please enter a name.'] } }), t), 'Please enter a name.')
  assert.equal(teacherErrorMessage(failure(422, { message: 'Choose a student first.' }), t), 'Choose a student first.')
  assert.equal(teacherErrorMessage(failure(422, { errors: { name: ['SQLSTATE exception'] } }), t), 'teacher.action_failed')
})
