import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import {
  isMobileRefreshBlocked,
  mobileRefreshGuardIds,
  setMobileRefreshGuard,
} from '../../resources/js/scripts/mobile/mobileRefreshGuards.js'
import {
  captureMobileScrollSnapshot,
  restoreMobileScrollSnapshot,
} from '../../resources/js/scripts/mobile/mobileScrollSnapshot.js'
import {
  isRootAtTop,
  nativeDocumentRefreshReliable,
  resolveMobilePtrRoot,
  scrollTopForRoot,
} from '../../resources/js/scripts/mobile/mobilePullRefresh.js'
import {
  registerMobileRefreshHandler,
  runMobileRefreshHandler,
} from '../../resources/js/scripts/mobile/mobileRefreshHub.js'

setMobileRefreshGuard('test-a', true)
assert.equal(isMobileRefreshBlocked(), true)
assert.deepEqual(mobileRefreshGuardIds(), ['test-a'])
setMobileRefreshGuard('test-a', false)
assert.equal(isMobileRefreshBlocked(), false)

const snapshot = captureMobileScrollSnapshot()
assert.equal(typeof snapshot.windowY, 'number')
assert.equal(typeof snapshot.panes, 'object')
restoreMobileScrollSnapshot(snapshot)

assert.equal(isRootAtTop({ scrollTop: 0 }), true)
assert.equal(isRootAtTop({ scrollTop: 18 }), false)
assert.equal(scrollTopForRoot(null), 0)

assert.equal(typeof resolveMobilePtrRoot, 'function')

let calls = 0
const unregister = registerMobileRefreshHandler('teacher-attendance', () => {
  calls += 1
})
await runMobileRefreshHandler('teacher-attendance')
assert.equal(calls, 1)
unregister()
await runMobileRefreshHandler('teacher-attendance')
assert.equal(calls, 1)

assert.equal(typeof nativeDocumentRefreshReliable(), 'boolean')

const pullRefreshSrc = fs.readFileSync(
  path.join(path.dirname(fileURLToPath(import.meta.url)), '../../resources/js/scripts/mobile/mobilePullRefresh.js'),
  'utf8',
)
assert.doesNotMatch(pullRefreshSrc, /useNative = nativeDocumentRefreshReliable\(\)/)
assert.match(pullRefreshSrc, /useNative = nativeDocumentRefreshReliable,/)
assert.doesNotMatch(pullRefreshSrc, /shouldPreferCustomPtr\([^)]*useNative\(\)/)

console.log('mobile workspace refresh passed')