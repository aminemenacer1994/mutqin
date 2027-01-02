import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
const source = readFileSync(new URL('../../resources/js/scripts/teacher/activity.js', import.meta.url), 'utf8')
const flush = () => new Promise(resolve => setImmediate(resolve))
function harness() {
  let time = 1000000; let enabled = true; let failure = false; let response = true
  const calls = []; const listeners = {}
  const document = { visibilityState: 'visible', readyState: 'complete', prerendering: false, querySelector: selector => selector.includes('csrf') ? { content: 'csrf' } : enabled ? {} : null, addEventListener: (event, fn) => { listeners[event] = fn } }
  const window = { addEventListener: (event, fn) => { listeners[event] = fn } }
  const fetch = async (url, options) => { calls.push({ url, options }); if (failure) throw new Error('offline'); return { ok: response } }
  const api = new Function('document', 'window', 'fetch', 'Date', source.replaceAll('export ', '') + '\nreturn { recordTeacherActivity, installTeacherActivity }')(document, window, fetch, { now: () => time })
  return { api, document, calls, listeners, advance: () => { time += 300000 }, disable: () => { enabled = false }, fail: () => { failure = true }, recover: () => { failure = false }, unauthorized: () => { response = false } }
}
{
  const h = harness(); h.api.installTeacherActivity(); await flush()
  assert.equal(h.calls.length, 1)
  assert.deepEqual(JSON.parse(h.calls[0].options.body), { event: 'navigation' })
  assert.equal(h.calls[0].options.headers['X-CSRF-TOKEN'], 'csrf')
  assert.equal(h.listeners.visibilitychange, undefined, 'idle tab activation never records engagement')
  assert.equal(h.listeners.scroll, undefined)
  await h.api.recordTeacherActivity('interaction'); assert.equal(h.calls.length, 1)
  h.advance(); await h.api.recordTeacherActivity('interaction'); assert.equal(h.calls.length, 2)
  h.advance(); h.listeners.pageshow({ persisted: true }); await flush(); assert.equal(h.calls.length, 3)
}
{
  const h = harness(); h.document.visibilityState = 'hidden'; h.api.installTeacherActivity(); await flush(); assert.equal(h.calls.length, 0)
  h.document.visibilityState = 'visible'; await flush(); assert.equal(h.calls.length, 0, 'no visibility heartbeat')
  h.document.prerendering = true; await h.api.recordTeacherActivity(); assert.equal(h.calls.length, 0)
  h.document.prerendering = false; h.disable(); await h.api.recordTeacherActivity(); assert.equal(h.calls.length, 0, 'admin, preview and other pages have no eligible marker')
}
{
  const h = harness(); await Promise.all([h.api.recordTeacherActivity(), h.api.recordTeacherActivity(), h.api.recordTeacherActivity()]); assert.equal(h.calls.length, 1, 'in-flight calls do not reset the lock')
  h.advance(); h.fail(); await assert.doesNotReject(h.api.recordTeacherActivity()); h.recover(); await h.api.recordTeacherActivity(); assert.equal(h.calls.length, 3, 'a later real action retries after failure')
}
// Exercise the real API methods: only fulfilled, explicitly instrumented teacher
// actions signal activity. Polling reads and rejected actions never do.
{
  const signals = []; let reject = false
  const request = async () => { if (reject) throw new Error('403'); return { data: { ok: true } } }
  const transport = { post: request, put: request, get: request, interceptors: { request: { use() {} }, response: { use() {} } } }
  let apiSource = readFileSync(new URL('../../resources/js/scripts/api/learning.js', import.meta.url), 'utf8').replace(/^import .*\n/gm, '').replace('export default learningApi', '').replaceAll('export ', '')
  const api = new Function('axios', 'recordTeacherActivity', 'attachHttpErrorTracking', 'markTeacherSessionExpiredUi', 'attachNetworkFailureEmitter', apiSource + '\nreturn learningApi')({ create: () => transport }, event => signals.push(event), () => {}, () => {}, () => {})
  await api.createTeacherAssignment({ student_id: 1 })
  await api.approveTeacherAssignmentRecipient(1)
  assert.deepEqual(signals, ['interaction', 'interaction'])
  reject = true
  await assert.rejects(api.createTeacherAssignment({ student_id: 1 }))
  await assert.rejects(api.approveTeacherAssignmentRecipient(1))
  assert.equal(signals.length, 2)
  reject = false
  await api.getTeacherAttendance()
  assert.equal(signals.length, 2, 'background reads do not signal activity')
}
console.log('PASS: foreground navigation, persistent-session interactions, hidden/prerender/admin exclusions, idle/poll exclusions, throttling, in-flight lock, failures and successful versus rejected teaching actions')
