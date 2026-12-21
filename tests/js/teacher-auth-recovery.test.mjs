import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import vm from 'node:vm'
import test from 'node:test'

async function client(file) {
  const handlers = { request: [], response: [] }
  const events = []
  let redirected = 0
  let refreshed = 0
  let readCalls = 0
  let resolveRead
  const readResult = new Promise(resolve => { resolveRead = resolve })
  const document = { cookie: 'XSRF-TOKEN=fresh-cookie', head: { querySelector: () => ({ content: 'stale-meta' }) } }
  const http = {
    defaults: { headers: { common: {} } },
    interceptors: {
      request: { use: fn => handlers.request.push(fn) },
      response: { use: (ok, fail) => handlers.response.push(fail) },
    },
    request: config => config,
    get: () => { readCalls++; return readResult },
  }
  const axios = { create: () => http, get: async () => { refreshed++; document.cookie = 'XSRF-TOKEN=rotated-cookie' } }
  const context = vm.createContext({ document, window: { location: { pathname: '/teacher', replace: () => redirected++ }, dispatchEvent: event => events.push(event.type) }, CustomEvent: class { constructor(type) { this.type = type } }, setTimeout, clearTimeout, URLSearchParams })
  const module = new vm.SourceTextModule(readFileSync(new URL(`../../resources/js/scripts/${file}`, import.meta.url), 'utf8'), { context })
  await module.link(specifier => new vm.SyntheticModule(
    specifier === 'axios' ? ['default'] : specifier.includes('errorTracking') ? ['attachHttpErrorTracking'] : specifier.includes('sessionExpiredUi') ? ['markTeacherSessionExpiredUi'] : ['attachNetworkFailureEmitter'],
    function () {
      if (specifier === 'axios') this.setExport('default', axios)
      else if (specifier.includes('errorTracking')) this.setExport('attachHttpErrorTracking', () => {})
      else if (specifier.includes('sessionExpiredUi')) this.setExport('markTeacherSessionExpiredUi', () => {})
      else this.setExport('attachNetworkFailureEmitter', () => {})
    }, { context },
  ))
  await module.evaluate()
  return { readCalls: () => readCalls, resolveRead, module: module.namespace, handlers, document, events, redirected: () => redirected, refreshed: () => refreshed }
}

test('fresh cookie takes precedence over stale meta and caller headers; meta remains a fallback', async () => {
  const c = await client('http/csrf.js')
  const headers = c.module.buildCsrfHeaders({ 'X-CSRF-TOKEN': 'old' })
  assert.equal(headers['X-CSRF-TOKEN'], undefined)
  assert.equal(headers['X-XSRF-TOKEN'], 'fresh-cookie')
  c.document.cookie = ''
  assert.equal(c.module.buildCsrfHeaders()['X-CSRF-TOKEN'], 'stale-meta')
})

test('CSRF retry refreshes once and rebuilds headers, without retrying indefinitely', async () => {
  const c = await client('http/csrf.js')
  let attempts = 0
  const result = await c.module.withCsrfRetry(async () => {
    if (++attempts === 1) throw { response: { status: 419 } }
    return c.module.buildCsrfHeaders()['X-XSRF-TOKEN']
  })
  assert.equal(result, 'rotated-cookie')
  assert.equal(c.refreshed(), 1)
  attempts = 0
  await assert.rejects(c.module.withCsrfRetry(async () => { attempts++; throw { response: { status: 419 } } }))
  assert.equal(attempts, 2)
})

test('teacher API uses current cookie and session expiry signals once without navigating', async () => {
  const c = await client('api/learning.js')
  const request = await c.handlers.request[0]({ method: 'patch', headers: { 'X-CSRF-TOKEN': 'old' } })
  assert.equal(request.headers['X-CSRF-TOKEN'], undefined)
  assert.equal(request.headers['X-XSRF-TOKEN'], 'fresh-cookie')
  for (let i = 0; i < 3; i++) {
    await assert.rejects(c.handlers.response[0]({ response: { status: 401 }, config: {} }))
  }
  assert.equal(c.redirected(), 0)
  assert.deepEqual(c.events, ['mutqin:teacher-session-expired'])
})


test('expired teachers cannot issue further protected API calls', async () => {
  const c = await client('api/learning.js')
  await assert.rejects(c.handlers.response[0]({ response: { status: 401 }, config: {} }))
  await assert.rejects(c.handlers.request[0]({ method: 'get', url: '/teacher/students' }), error => error.response.status === 401)
  assert.deepEqual(c.events, ['mutqin:teacher-session-expired'])
})

test('permission failures neither expire the session nor block later requests', async () => {
  const c = await client('api/learning.js')
  await assert.rejects(c.handlers.response[0]({ response: { status: 403 }, config: {} }))
  await c.handlers.request[0]({ method: 'get', url: '/teacher/overview' })
  assert.deepEqual(c.events, [])
})


test('concurrent identical teacher reads share one request without caching settled data', async () => {
  const c = await client('api/learning.js')
  const first = c.module.learningApi.getTeacherStudents({ page: 1, per_page: 50 })
  const second = c.module.learningApi.getTeacherStudents({ per_page: 50, page: 1 })
  assert.equal(c.readCalls(), 1)
  c.resolveRead({ data: { data: [{ id: 7 }] } })
  assert.deepEqual(await first, await second)
  await c.module.learningApi.getTeacherStudents({ page: 1, per_page: 50 })
  assert.equal(c.readCalls(), 2, 'Later reads still consult the authenticated server')
})
