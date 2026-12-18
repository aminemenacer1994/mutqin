import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '../..')

function read(rel) {
  return fs.readFileSync(path.join(root, rel), 'utf8')
}

const css = read('resources/js/views/TeacherDashboard.css')
const parent = read('resources/js/views/ParentDashboard.vue')
const parentBlade = read('resources/views/parent/dashboard.blade.php')
const apiRoutes = read('routes/api.php')
const nav = read('resources/js/components/teacher/TeacherNav.vue')
const layout = read('resources/views/layouts/app.blade.php')
const widgets = read('resources/js/components/widgets/WidgetsShortcutsSettings.vue')

const mobilePass = css.slice(css.indexOf('/* Final mobile pass'))
assert.ok(mobilePass.startsWith('/* Final mobile pass'), 'teacher mobile pass exists')
assert.match(
  mobilePass,
  /:is\(\[data-platform-shell="teacher"\], \[data-platform-shell="student"\]\) \.teacher-page-header/,
  'teacher mobile headers stay on teacher and student shells',
)
assert.doesNotMatch(
  mobilePass.slice(0, mobilePass.indexOf('/* Homework workspace')),
  /\.teacher-dashboard \.teacher-page-header/,
  'parent shell does not inherit the teacher mobile header override',
)

assert.match(parent, /storage-key="mutqin\.parent\.moreNavExpanded"/, 'parent nav storage is namespaced')
assert.match(parent, /neutral-counts/, 'parent nav does not use teacher count copy')
assert.match(parent, /data-platform-shell="parent"/, 'parent shell marker stays')
assert.match(parentBlade, /data-platform-shell="parent"/, 'parent shell marker is present before Vue mounts')
assert.match(apiRoutes, /Route::get\('\/task-messages\/\{note\}\/audio'/, 'voice notes keep a shared playback route')
assert.doesNotMatch(
  apiRoutes.slice(apiRoutes.indexOf("Route::middleware('learner.teacher.section')"), apiRoutes.indexOf("Route::middleware(['learner.teacher.section', 'learner.learning.network']")),
  /task-messages\/\{note\}\/audio/,
  'voice-note playback is not limited to the student role',
)
assert.match(nav, /mutqin\.teacher\.adminNavExpanded/, 'teacher nav keeps its own storage key')
assert.match(layout, /parent-page/, 'parent document is not marked as the teacher page')
assert.match(layout, /! \$onParentWorkspace/, 'parent workspace hides the teacher navigation link')
assert.match(widgets, /platform: role/, 'widget preview asks for the open role only')

console.log('platform-isolation.test.mjs: ok')
