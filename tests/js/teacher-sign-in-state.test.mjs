import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'

test('teacher sign-in state uses vue-i18n keys that exist in locale files', () => {
  const source = readFileSync(new URL('../../resources/js/components/teacher/TeacherSignInState.vue', import.meta.url), 'utf8')
  assert.match(source, /\$t\('common\.login'\)/)
  assert.doesNotMatch(source, /\$t\('ui\.login'\)/)
  const en = JSON.parse(readFileSync(new URL('../../resources/js/locales/en.json', import.meta.url), 'utf8'))
  assert.equal(en.common.login, 'Login')
  assert.ok(en.teacher.session_expired_title)
  assert.ok(en.teacher.session_expired)
})