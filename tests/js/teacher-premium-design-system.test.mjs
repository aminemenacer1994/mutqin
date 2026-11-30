import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const read = (rel) => readFileSync(new URL(rel, import.meta.url), 'utf8')

const css = read('../../resources/js/views/TeacherDashboard.css')
const tokens = read('../../resources/js/views/Dashboard.student-tokens.css')
const messages = read('../../resources/js/components/teacher/TeacherMessagesSection.vue')
const assignments = read('../../resources/js/components/teacher/TeacherAssignmentsSection.vue')
const plans = read('../../resources/js/components/teacher/TeacherPlansView.vue')
const students = read('../../resources/js/components/teacher/TeacherStudentsSection.vue')
const dialog = read('../../resources/js/components/teacher/TeacherDialog.vue')
const dashModal = read('../../resources/js/components/dashboard/DashModalRoot.vue')
const en = read('../../resources/js/locales/en.json')

for (const token of [
  '--teacher-radius: var(--radius-card)',
  '--teacher-radius-sm: var(--radius-control)',
  '--teacher-icon-size',
  '--teacher-positive:',
  '--teacher-warning:',
  '--teacher-danger:',
]) {
  assert.match(css, new RegExp(token.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')), `Teacher tokens include ${token}`)
}

assert.doesNotMatch(css, /0 14px 32px color-mix\(in srgb, #3a2a1c/, 'Heavy legacy card shadows removed')
assert.match(css, /--teacher-text-faint: color-mix\(in srgb, var\(--text\) 80%/, 'Tertiary meta ink meets AA contrast headroom')
assert.doesNotMatch(css, /#6d645b/, 'Hardcoded muted meta fallbacks removed')
assert.match(
  css,
  /teacher-plan-card__meta[^}]+color: var\(--teacher-muted\)/,
  'Plan meta uses theme-muted token',
)
assert.doesNotMatch(
  css,
  /::before[^}]+color: var\(--teacher-text-faint\)/,
  'Meta separators use readable soft ink',
)
assert.match(css, /\.teacher-dialog \.modal-footer \{[^}]*position: sticky/, 'Modal footer stays visible while content scrolls')
assert.match(css, /\.teacher-dialog\.teacher-task-dialog\.modal/, 'Complex task workflow uses full-screen mobile shell')
assert.match(css, /vertical-align: middle/, 'Table cells align consistently')

assert.match(tokens, /--dash-ds-surface: var\(--teacher-surface\)/, 'Student shell inherits teacher surfaces')

assert.match(messages, /return studentInitial\(name\)/, 'Messages avatars pass a name string to studentInitial')
assert.doesNotMatch(assignments, /import-students/, 'Student import action removed from assignments view')
assert.match(assignments, /teacher-plan-menu__list--portal.*teacher-plan-menu__list--task/, 'Assignment row menus render in a body portal')
assert.match(assignments, /is-menu-open.*isTaskMenuOpen\(item, 'table'\)/, 'Open assignment menus raise the table row stacking context')
assert.doesNotMatch(plans, /import-students/, 'Student import action removed from plans view')
assert.match(students, /filter_any_activity/, 'Activity filter uses contextual empty label')
assert.match(students, /filter_any_status/, 'Status filter uses contextual empty label')

const locale = JSON.parse(en)
assert.equal(locale.teacher.filter_any_activity, 'All activities')
assert.equal(locale.teacher.filter_any_status, 'All statuses')

assert.match(dialog, /confirmDiscard/, 'Workspace dialogs guard unsaved changes')
assert.match(dialog, /handleModalKeydown/, 'Workspace dialogs trap focus')
assert.match(dashModal, /handleModalKeydown/, 'Shared dashboard modals trap focus')
assert.match(dashModal, /setModalScrollLock/, 'Shared dashboard modals lock background scroll')

console.log('teacher-premium-design-system.test.mjs: ok')