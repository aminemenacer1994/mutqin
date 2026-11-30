import assert from 'node:assert/strict'
import { pluralT } from '../../resources/js/utils/i18nPlural.js'

const t = (key, params = {}) => {
  const map = {
    'teacher.check_count_one': '{n} check',
    'teacher.check_count_other': '{n} checks',
    'teacher.check_count_many': '{n} checks',
    'teacher.session_count_one': '{n} session',
    'teacher.session_count_other': '{n} sessions',
    'teacher.weak_spot_hint_one': 'Flagged in 1 recitation',
    'teacher.weak_spot_hint': 'Flagged in {n} recitations',
  }
  const raw = map[key]
  if (!raw) return key
  return raw.replace(/\{(\w+)\}/g, (_, name) => String(params[name] ?? `{${name}}`))
}

assert.equal(pluralT(t, 'teacher.check_count', 1, { n: 1 }), '1 check')
assert.equal(pluralT(t, 'teacher.check_count', 6, { n: 6 }), '6 checks')
assert.equal(pluralT(t, 'teacher.session_count', 1, { n: 1 }), '1 session')
assert.equal(pluralT(t, 'teacher.session_count', 3, { n: 3 }), '3 sessions')
assert.equal(pluralT(t, 'teacher.weak_spot_hint', 1, { n: 1 }), 'Flagged in 1 recitation')
assert.equal(pluralT(t, 'teacher.weak_spot_hint', 4, { n: 4 }), 'Flagged in 4 recitations')

console.log('i18n-plural-t.test.mjs: ok')