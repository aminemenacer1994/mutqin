import assert from 'node:assert/strict'
import fs from 'node:fs'
import {
  STUDENT_DASHBOARD_PANES,
  normalizeStudentDashboardPane,
  studentDashboardHistoryState,
  studentDashboardPaneFromHistory,
  studentDashboardPaneFromLocation,
  studentDashboardReturnHref,
  studentDashboardUrlForPane,
  studentNavItems,
  studentMobilePrimaryNav,
  studentMobileMoreNav,
  studentLearningSectionFromLocation,
} from '../../resources/js/scripts/dashboard/studentDashboardNavigation.js'
import { buildCheckAgainHref, buildReviewHref } from '../../resources/js/scripts/dashboard/progressView.js'

assert.deepEqual(STUDENT_DASHBOARD_PANES, ['home', 'learning', 'progress', 'messages', 'settings'])
const nav = studentNavItems({ learning: true, messaging: true })
assert.deepEqual(nav.map((item) => item.id), ['home', 'learning', 'progress', 'messages'])
assert.deepEqual(
  studentNavItems({ learning: false, messaging: false }).map((item) => item.id),
  ['home', 'learning', 'progress'],
)
assert.deepEqual(studentNavItems({ messaging: false }).map((item) => item.id), ['home', 'learning', 'progress'])
assert.ok(nav.every((item) => item.label.startsWith('dashboard.jump_') && item.icon.startsWith('bi ')))
assert.equal(nav.find((item) => item.id === 'practice'), undefined)
assert.equal(nav.find((item) => item.id === 'activity'), undefined)

const mobilePrimary = studentMobilePrimaryNav({ learning: true, messaging: true })
assert.deepEqual(mobilePrimary.map((item) => item.id), ['home', 'learning', 'progress', 'messages'])
assert.deepEqual(studentMobilePrimaryNav({ messaging: false }).map((item) => item.id), ['home', 'learning', 'progress'])

const mobileMore = studentMobileMoreNav({ messaging: true, teacherSection: true, savedSessionsHref: '/memorisation?panel=saved' })
assert.deepEqual(mobileMore.map((item) => item.id), ['teachers', 'saved', 'settings', 'help'])
assert.equal(mobileMore.find((item) => item.id === 'settings')?.label, 'dashboard.jump_profile')
assert.equal(mobileMore.find((item) => item.id === 'saved')?.href, '/memorisation?panel=saved')
assert.equal(mobileMore.find((item) => item.id === 'help')?.href, '/guides')

assert.equal(normalizeStudentDashboardPane('my-learning'), 'learning')
assert.equal(normalizeStudentDashboardPane('unknown'), 'home')
assert.equal(normalizeStudentDashboardPane('practice'), 'home')
assert.equal(normalizeStudentDashboardPane('activity'), 'learning')
assert.equal(normalizeStudentDashboardPane('profile'), 'settings')
assert.equal(normalizeStudentDashboardPane('progress'), 'progress')
assert.equal(normalizeStudentDashboardPane('messages'), 'messages')
assert.equal(normalizeStudentDashboardPane('settings'), 'settings')
assert.equal(studentDashboardPaneFromLocation({ search: '?source=teacher&tab=activity', hash: '' }), 'learning')
assert.equal(studentDashboardPaneFromLocation({ search: '', hash: '#ai-recite-results' }), 'home')
assert.equal(studentDashboardPaneFromLocation({ search: '?tab=activity', hash: '#achievements' }), 'home')
assert.equal(studentDashboardPaneFromLocation({ search: '', hash: '#achievements' }), 'home')
assert.equal(studentDashboardPaneFromLocation({ search: '?tab=progress', hash: '' }), 'progress')
assert.equal(studentDashboardPaneFromHistory({ studentDashboardPane: 'learning' }, { search: '?tab=home' }), 'learning')

const nextUrl = studentDashboardUrlForPane({ href: 'https://mutqin.test/progress?source=teacher&group=8#ai-recite-results' }, 'home', { clearContextHash: true })
assert.equal(nextUrl, '/progress?source=teacher&group=8&tab=home', 'tab navigation preserves existing route parameters')
const historyUrl = studentDashboardUrlForPane({ href: 'https://mutqin.test/dashboard?tab=activity&view=history' }, 'learning', { learningSection: 'history' })
assert.equal(historyUrl, '/dashboard?tab=learning')
assert.equal(studentDashboardReturnHref('/dashboard?source=assignment', 'learning'), '/dashboard?source=assignment&tab=learning')
assert.deepEqual(studentDashboardHistoryState({ existing: 1 }, 'progress', 320), {
  existing: 1,
  studentDashboardPane: 'progress',
  studentDashboardScrollY: 320,
})

const review = new URL(buildReviewHref('/memorisation?ignored=1', {
  surah_number: 1,
  ayah_number: 2,
  ayah_end: 3,
  settings: { reciter: 'ar.alafasy', speed: 0.75, repetitions: 3, layout: 'mushaf' },
}), 'https://mutqin.test')
assert.equal(review.searchParams.get('surah'), '1')
assert.equal(review.searchParams.get('from'), '2')
assert.equal(review.searchParams.get('to'), '3')
assert.equal(review.searchParams.get('return_tab'), 'progress')
assert.equal(review.searchParams.get('reciter'), 'ar.alafasy')
assert.equal(review.searchParams.get('speed'), '0.75')
assert.equal(review.searchParams.get('repetitions'), '3')
assert.equal(review.searchParams.get('view'), 'mushaf')

const checkAgain = new URL(buildCheckAgainHref('/memorisation', { surah_number: 2, ayah_start: 5, ayah_end: 7 }), 'https://mutqin.test')
assert.equal(checkAgain.searchParams.get('return_tab'), 'progress')

const dashboard = fs.readFileSync(new URL('../../resources/js/views/Dashboard.vue', import.meta.url), 'utf8')
const teacherSection = fs.readFileSync(new URL('../../resources/js/components/teacher/LearnerTeacherSection.vue', import.meta.url), 'utf8')
const memorisation = fs.readFileSync(new URL('../../resources/js/views/Memorisation.js', import.meta.url), 'utf8')
const assignmentService = fs.readFileSync(new URL('../../app/Services/Teacher/TeacherAssignmentService.php', import.meta.url), 'utf8')

assert.match(dashboard, /data-platform-shell="student"/)
assert.match(dashboard, /variant="desktop"/)
assert.match(dashboard, /variant="mobile"/)
assert.match(dashboard, /:admin-items="studentMobileMoreNav"/)
assert.match(dashboard, /admin-label-key="teacher\.nav_more"/)
assert.match(dashboard, /settings-label-key="dashboard.jump_profile"/)
assert.match(dashboard, /:items="studentNavItems"/)
assert.match(dashboard, /:items="studentMobilePrimaryNav"/)
assert.match(dashboard, /:show-account="false"/)
assert.match(dashboard, /studentPane === 'messages'/)
assert.match(dashboard, /studentPane === 'settings'/)
assert.doesNotMatch(dashboard, /studentPane === 'practice'/)
assert.doesNotMatch(dashboard, /id="dash-practice"/)
assert.doesNotMatch(dashboard, /learning_tab_history/)
assert.equal(studentLearningSectionFromLocation({ search: '?tab=activity' }), 'homework')
assert.equal(studentLearningSectionFromLocation({ search: '?tab=learning&view=history' }), 'homework')
assert.equal(studentLearningSectionFromLocation({ search: '?tab=learning' }), 'homework')
assert.match(dashboard, /teacher-dashboard__shell/)
assert.doesNotMatch(dashboard, /<nav class="teacher-nav dash-jump"/)
const teacherNav = fs.readFileSync(new URL('../../resources/js/components/teacher/TeacherNav.vue', import.meta.url), 'utf8')
assert.match(teacherNav, /showAccount: \{ type: Boolean, default: true \}/)
assert.match(fs.readFileSync(new URL('../../resources/js/views/TeacherDashboard.vue', import.meta.url), 'utf8'), /:show-account="false"/, 'teacher account lives in admin nav')
assert.match(fs.readFileSync(new URL('../../resources/js/views/ParentDashboard.vue', import.meta.url), 'utf8'), /show-account="false"/, 'parent keeps account out of primary nav')
assert.match(dashboard, /window\.addEventListener\('popstate'/)
assert.match(dashboard, /window\.history\.scrollRestoration = 'manual'/)
assert.match(dashboard, /if \(next === previous\)/, 'reselecting a tab must not reset it')
assert.match(dashboard, /paneScrollPositions/)
assert.match(dashboard, /closeNavigationOverlays/)
assert.match(dashboard, /openStudentNav\(id\)[\s\S]*id === 'teachers'/)
assert.doesNotMatch(dashboard.match(/openDashPane\(item\)[\s\S]*?\n    \},/)?.[0] || '', /scrollIntoView/)
assert.match(teacherSection, /item\?\.related_assignment\?\.recipient_id/)
assert.match(teacherSection, /item\?\.related_assignment\?\.id/)
assert.match(teacherSection, /closeNavigationOverlays\(\)/)
assert.match(memorisation, /studentDashboardReturnHref/)
assert.match(memorisation, /return_tab/)
assert.match(assignmentService, /'return_tab' => 'learning'/)

console.log('student-dashboard-navigation.test.mjs: ok')