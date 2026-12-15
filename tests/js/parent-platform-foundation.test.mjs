import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import {
  PARENT_MOBILE_NAV,
  parentMobileNavActiveView,
} from '../../resources/js/scripts/parent/navigation.js'
import { leaveForPlatform } from '../../resources/js/scripts/platform/roleSession.js'

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '../..')

function read(rel) {
  return fs.readFileSync(path.join(root, rel), 'utf8')
}

const dashboard = read('resources/js/views/ParentDashboard.vue')
const css = read('resources/js/styles/parent-workspace.css')
const layout = read('resources/views/layouts/app.blade.php')

assert.deepEqual(PARENT_MOBILE_NAV.map((item) => item.id), ['children', 'learning', 'messages', 'profile'])
assert.equal(PARENT_MOBILE_NAV[3].label, 'parent.nav_profile')
assert.equal(parentMobileNavActiveView('learning'), 'learning')
assert.equal(parentMobileNavActiveView('child-messages'), 'messages')
assert.equal(parentMobileNavActiveView('settings'), 'profile')
assert.equal(parentMobileNavActiveView('profile'), 'profile')
assert.equal(parentMobileNavActiveView('progress'), 'children')

assert.match(dashboard, /PARENT_MOBILE_NAV/, 'phone bar uses the parent destinations')
assert.match(dashboard, /class="container user-dashboard__shell/, 'parent page uses a centered container')
assert.doesNotMatch(dashboard, /container-fluid user-dashboard__shell/)
assert.match(dashboard, /data-parent-nav/, 'tablet sidebar can collapse')
assert.match(dashboard, /X-Mutqin-Platform'\] = 'parent'/, 'parent requests name their role')
assert.doesNotMatch(dashboard, /admin-items/, 'parent phone bar does not reuse the teacher more menu')

assert.match(css, /max-width:\s*min\(1360px/, 'parent shell uses a page container width')
assert.match(css, /min-width:\s*768px\) and \(max-width:\s*1199\.98px/, 'tablet keeps a sidebar')
assert.match(css, /data-keyboard="open"/, 'keyboard can dismiss the phone bar')
assert.match(css, /safe-area-inset-left/, 'parent shell respects device safe areas')
assert.match(css, /minmax\(min\(100%, 140px\), 1fr\)/, 'narrow grids shrink instead of overflowing')

assert.match(layout, /\$onParentWorkspace \|\| request\(\)->routeIs\('teacher\.dashboard'/, 'every parent route loads the workspace stylesheet')

function memorySession(initial = {}) {
  const data = { ...initial }
  return {
    get length() { return Object.keys(data).length },
    key(index) { return Object.keys(data)[index] ?? null },
    getItem(key) { return Object.prototype.hasOwnProperty.call(data, key) ? data[key] : null },
    setItem(key, value) { data[key] = String(value) },
    removeItem(key) { delete data[key] },
    data,
  }
}

const session = memorySession({
  'mutqin-teacher-task-draft:9': 'draft',
  'mutqin.activeSession.v1.4': 'practice',
  'mutqin.parent.session.note': 'family',
  'mutqin.activePlatform': 'teacher',
})
const result = leaveForPlatform('parent', { sessionStorage: session })
assert.equal(result.cleared, 2)
assert.equal(session.getItem('mutqin-teacher-task-draft:9'), null)
assert.equal(session.getItem('mutqin.activeSession.v1.4'), null)
assert.equal(session.getItem('mutqin.parent.session.note'), 'family')
assert.equal(session.getItem('mutqin.activePlatform'), 'parent')

console.log('parent-platform-foundation.test.mjs: ok')
