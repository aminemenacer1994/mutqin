import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'
import test from 'node:test'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')

function read(rel) {
  return readFileSync(join(root, rel), 'utf8')
}

const appToast = await import(pathToFileURL(join(root, 'resources/js/utils/appToast.js')).href)

test('pushAppToast dedupes identical messages within a short window', () => {
  appToast.dismissAppToast()
  const ok = appToast.pushAppToast({ message: 'Saved.', kind: 'success' })
  const dup = appToast.pushAppToast({ message: 'Saved.', kind: 'success' })
  assert.equal(ok, true)
  assert.equal(dup, false)
  assert.equal(appToast.appToastState.current?.message, 'Saved.')
})

test('notifyRequestOutcome skips success when the action failed', () => {
  appToast.dismissAppToast()
  appToast.notifyRequestOutcome({
    ok: false,
    successMessage: 'Saved.',
    errorMessage: 'Could not save.',
  })
  assert.equal(appToast.appToastState.current?.kind, 'error')
  assert.match(appToast.appToastState.current?.message, /Could not save/)
})

test('notifyRequestOutcome uses warning for partial success', () => {
  appToast.dismissAppToast()
  appToast.notifyRequestOutcome({
    ok: true,
    partial: true,
    successMessage: '3 created.',
    errorMessage: '1 failed.',
  })
  assert.equal(appToast.appToastState.current?.kind, 'warning')
  assert.match(appToast.appToastState.current?.message, /3 created/)
})

test('App toast host is mounted globally with accessible roles', () => {
  const host = read('resources/js/components/shared/AppToastHost.vue')
  const layout = read('resources/views/layouts/app.blade.php')
  const css = read('resources/js/styles/app-toast.css')
  const app = read('resources/js/app.js')

  assert.match(host, /name:\s*'AppToastHost'/)
  assert.match(host, /app-toast--\$\{current\.kind\}/)
  assert.match(host, /aria-live/)
  assert.match(layout, /<app-toast-host>/)
  assert.match(css, /--app-toast-inset-bottom/)
  assert.match(css, /safe-area-inset-bottom/)
  assert.match(app, /app-toast-host/)
  assert.match(app, /mutqinPushToast/)
})