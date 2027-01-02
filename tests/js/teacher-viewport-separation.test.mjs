import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '../..')

function read(rel) {
  return fs.readFileSync(path.join(root, rel), 'utf8')
}

const dash = read('resources/js/views/TeacherDashboard.vue')
const studentDash = read('resources/js/views/Dashboard.vue')
const mobilePolish = read('resources/js/styles/teacher-mobile-polish.css')
const viewport = read('resources/js/scripts/teacher/viewport.js')
const mixin = read('resources/js/mixins/teacherViewportMixin.js')
const css = read('resources/js/views/TeacherDashboard.css')
const evidence = read('resources/js/views/TeacherEvidence.css')

assert.match(viewport, /TEACHER_SHELL_MOBILE_MQ/, 'Shell breakpoint centralised')
assert.match(viewport, /useTeacherViewport/, 'Composable exported')
assert.match(dash, /useTeacherViewport/, 'Dashboard binds viewport')
assert.match(dash, /data-teacher-viewport/, 'Viewport data attribute on shell')
assert.match(dash, /teacher-dashboard--mobile/, 'Mobile shell class')
assert.match(dash, /provide\('teacherIsMobileShell'/, 'Viewport provided to sections')
assert.match(studentDash, /useTeacherViewport/, 'Student dashboard binds viewport')
assert.match(studentDash, /data-workspace-design/, 'Student opts into teacher styling without changing role')
assert.match(studentDash, /data-teacher-viewport/, 'Student shell exposes viewport attribute')
assert.match(studentDash, /teacher-dashboard--mobile/, 'Student mobile shell class')
assert.match(mobilePolish, /\[data-platform-shell="student"\]\[data-teacher-viewport="mobile"\]/, 'Mobile polish applies to student shell')
assert.match(
  mobilePolish,
  /:is\(:is\(\[data-platform-shell="teacher"\], \[data-workspace-design="teacher"\]\)\[data-teacher-viewport="mobile"\], \[data-platform-shell="student"\]\[data-teacher-viewport="mobile"\]\)/,
  'Teacher design opt-in and mobile role shells are grouped',
)
assert.doesNotMatch(
  mobilePolish,
  /(?<!:is\()\[data-platform-shell="teacher"\]\[data-teacher-viewport="mobile"\],\s*\[data-platform-shell="student"\]\[data-teacher-viewport="mobile"\]/,
  'Teacher and student shells must be grouped so descendant rules do not restyle the teacher root',
)
assert.match(mixin, /teacherIsMobileShell/, 'Shared inject mixin')

assert.match(css, /\[data-teacher-viewport="mobile"\].*teacher-hero--mobile/s, 'Mobile hero scoped to mobile viewport')
assert.match(css, /\[data-teacher-viewport="desktop"\].*teacher-hero--desktop/s, 'Desktop hero scoped to desktop viewport')
assert.match(evidence, /teacher-attendance--mobile-shell/, 'Attendance mobile UX isolated from desktop table')

const hero = read('resources/js/components/teacher/TeacherHero.vue')
const nextStep = read('resources/js/components/teacher/TeacherNextStep.vue')
const overview = read('resources/js/components/teacher/TeacherOverviewSection.vue')

assert.match(hero, /teacherViewportMixin/, 'Hero uses viewport mixin')
assert.match(hero, /teacher-hero--mobile/, 'Hero marks mobile layout')
assert.match(nextStep, /teacher-next-step--mobile/, 'Next step has a mobile layout')
assert.doesNotMatch(nextStep, /<ol/, 'Next step is a single action, not a checklist')
assert.match(overview, /TeacherNextStep/, 'Overview shows one next step')
assert.doesNotMatch(overview, /TeacherGettingStarted/, 'Checklist widget is gone')
assert.match(overview, /teacher-overview--mobile/, 'Overview separates mobile/desktop')
assert.doesNotMatch(overview, /teacher-overview-trends/, 'Assignment activity trends removed from overview')
assert.match(css, /teacher-next-step--mobile[\s\S]*flex-direction:\s*column/, 'Mobile next step stacks')
assert.match(css, /teacher-next-step--mobile \.btn[\s\S]*min-height:\s*44px/, 'Mobile next step actions stay tappable')

console.log('teacher-viewport-separation.test.mjs: ok')