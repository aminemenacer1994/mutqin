import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import {
  PARENT_MOBILE_NAV,
  normalizeParentView,
  parentMobileNavActiveView,
  parentNavActiveView,
} from '../../resources/js/scripts/parent/navigation.js'
import { sortLearningRows } from '../../resources/js/scripts/parent/familyLearning.js'

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '../..')

function read(rel) {
  return fs.readFileSync(path.join(root, rel), 'utf8')
}

const dashboard = read('resources/js/views/ParentDashboard.vue')
const overview = read('resources/js/components/parent/ParentFamilyOverview.vue')
const progress = read('resources/js/components/parent/ParentFamilyProgress.vue')
const messages = read('resources/js/components/parent/ParentFamilyMessages.vue')
const css = read('resources/js/styles/parent-workspace.css')
const layout = read('resources/views/layouts/app.blade.php')
const teacher = read('resources/js/views/TeacherDashboard.vue')
const student = read('resources/js/views/Dashboard.vue')

assert.deepEqual(PARENT_MOBILE_NAV.map((item) => item.id), ['children', 'learning', 'messages', 'profile'])
assert.equal(normalizeParentView('settings'), 'profile')
assert.equal(normalizeParentView('profile'), 'profile')
assert.equal(normalizeParentView('progress'), 'children')
assert.equal(normalizeParentView('overview'), 'children')
assert.equal(normalizeParentView('reports'), 'children')
assert.equal(parentNavActiveView('settings'), 'profile')
assert.equal(parentNavActiveView('reports'), 'children')
assert.equal(parentMobileNavActiveView('profile'), 'profile')
assert.equal(parentMobileNavActiveView('learning'), 'learning')
assert.equal(parentMobileNavActiveView('reports'), 'children')

assert.doesNotMatch(overview, /home_snapshot_title|home_attention_title/)
assert.doesNotMatch(progress, /progress_current_learning|progress_section_memorisation|progress_weak/)
assert.doesNotMatch(dashboard, /NotificationCentre/)
assert.doesNotMatch(messages, /messages_unread_filter/)
assert.match(messages, /parent-messages-inbox/)
assert.match(messages, /GuardianConversation/)
assert.match(layout, /parent\.profile/)
assert.match(css, /overflow-x:\s*clip/)
assert.match(css, /parent-home-summary/)
assert.match(css, /data-keyboard="open"/)
assert.match(css, /\[dir="rtl"\]/)
assert.match(css, /min-height:\s*44px/)

assert.doesNotMatch(teacher, /ParentFamilyOverview|ParentFamilyMessages/)
assert.doesNotMatch(student, /ParentFamilyOverview|data-platform-shell="parent"/)

const newest = sortLearningRows([
  { id: 1, assignment: { due_at: '2026-05-01T00:00:00Z' } },
  { id: 2, assignment: { due_at: '2026-07-01T00:00:00Z' } },
])
assert.deepEqual(newest.map((row) => row.id), [2, 1])

console.log('parent-group4-regression.test.mjs: ok')
