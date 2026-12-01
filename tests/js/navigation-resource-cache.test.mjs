import assert from 'node:assert/strict'
import {
  createResourceCache,
  DEFAULT_NAV_RESOURCE_TTL_MS,
} from '../../resources/js/scripts/navigation/resourceCache.js'

const cache = createResourceCache(100)
cache.write('demo', { ok: true })
assert.equal(cache.read('demo')?.ok, true)
assert.equal(cache.fresh('demo'), true)

cache.invalidate('students:')
cache.touch('students:{"a":1}')
assert.equal(cache.fresh('students:{"a":1}'), true)
assert.match(cache.studentsKey({ q: 'x' }), /^students:/)

import { readFileSync } from 'node:fs'

const teacherComposable = readFileSync(
  new URL('../../resources/js/scripts/composables/useTeacherDashboard.js', import.meta.url),
  'utf8',
)
assert.match(teacherComposable, /attention_preview/, 'Teacher overview uses embedded attention preview')
assert.match(teacherComposable, /navCache/, 'Teacher shell uses navigation resource cache')

const parentSource = readFileSync(
  new URL('../../resources/js/views/ParentDashboard.vue', import.meta.url),
  'utf8',
)
assert.match(parentSource, /Promise\.all/, 'Parent homework view loads children in parallel')
assert.match(parentSource, /detailNavCache/, 'Parent shell caches detail payloads')

console.log('navigation-resource-cache.test.mjs: ok')