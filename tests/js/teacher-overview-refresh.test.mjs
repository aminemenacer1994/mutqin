import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import vm from 'node:vm'

const source = readFileSync(new URL('../../resources/js/scripts/composables/useTeacherDashboard.js', import.meta.url), 'utf8')
const loader = source.slice(source.indexOf('  function loadOverview('), source.indexOf('  function setDays('))

function dashboard() {
  let resolve, reject, calls = 0
  const response = new Promise((yes, no) => { resolve = yes; reject = no })
  const state = Object.fromEntries(Object.entries({ sessionExpired: false, overview: null, overviewRefreshing: false, loading: true, error: false, overviewError: '', failureKind: '', chartDays: 30 }).map(([key, value]) => [key, { value }]))
  const context = vm.createContext({
    ...state, overviewRequestId: 0, overviewPromise: null, teacherUserId: { value: 1 }, view: { value: 'overview' },
    navCache: { touch() {} }, pushAppToast() {},
    learningApi: { getTeacherOverview: () => { calls++; return response } },
    loadAttentionPreview: async () => {}, classifyRequestFailure: () => 'network',
    teacherErrorMessage: () => 'Could not load', markTeacherSessionExpiredUi() {}, t: key => key,
  })
  vm.runInContext(`${loader}\nthis.load = loadOverview`, context)
  return { ...state, load: context.load, resolve, reject, calls: () => calls }
}

test('poll ticks cannot supersede an unfinished initial overview request', async () => {
  const d = dashboard()
  const first = d.load()
  void d.load({ quiet: true })
  void d.load({ quiet: true })
  assert.equal(d.calls(), 1)
  d.resolve({ teacher: { name: 'Amina' } })
  await first
  assert.equal(d.overview.value.teacher.name, 'Amina')
  assert.equal(d.loading.value, false)
})

test('background refresh keeps existing data and does not overlap', async () => {
  const d = dashboard()
  d.overview.value = { teacher: { name: 'Amina' } }
  d.loading.value = false
  const refresh = d.load({ quiet: true })
  void d.load({ quiet: true })
  assert.equal(d.calls(), 1)
  assert.equal(d.loading.value, false)
  d.reject({ response: { status: 503 } })
  await refresh
  assert.equal(d.overview.value.teacher.name, 'Amina')
  assert.equal(d.error.value, false)
})

test('expired authentication settles loading and prevents subsequent polling', async () => {
  const d = dashboard()
  const first = d.load()
  d.reject({ response: { status: 401 } })
  await first
  assert.equal(d.loading.value, false)
  assert.equal(d.sessionExpired.value, true)
  void d.load({ quiet: true })
  assert.equal(d.calls(), 1)
})


test('foreground navigation and refresh share an unfinished overview request', async () => {
  const d = dashboard()
  const first = d.load()
  const second = d.load()
  assert.equal(first, second)
  assert.equal(d.calls(), 1)
  d.resolve({ teacher: { name: 'Amina' } })
  await Promise.all([first, second])
  assert.equal(d.overviewRefreshing.value, false)
})


test('a late successful response cannot reopen an expired workspace', async () => {
  const d = dashboard()
  const request = d.load()
  d.sessionExpired.value = true
  d.resolve({ teacher: { name: 'Amina' } })
  await request
  assert.equal(d.sessionExpired.value, true)
  assert.equal(d.overview.value, null)
})
