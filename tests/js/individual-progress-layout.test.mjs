import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  individualDashboardPaneFromLocation,
  individualDashboardUrlForPane,
  individualNavItems,
  normalizeIndividualDashboardPane,
  normalizeStudentDashboardPane,
  studentDashboardPaneFromLocation,
} from '../../resources/js/scripts/dashboard/studentDashboardNavigation.js'

const dashboard = readFileSync(new URL('../../resources/js/views/Dashboard.vue', import.meta.url), 'utf8')
const workspace = readFileSync(new URL('../../resources/js/components/dashboard/ProgressWorkspace.vue', import.meta.url), 'utf8')
const progress = readFileSync(new URL('../../resources/js/components/dashboard/IndividualProgressPage.vue', import.meta.url), 'utf8')

assert.match(dashboard, /v-if="showIndividualProgressPage" v-show="studentPane === 'progress'"/)
assert.match(dashboard, /showIndividualProgressPage\(\)/)
assert.match(dashboard, /id="individual-progress-page"/)
assert.match(dashboard, /data-testid="individual-progress"/)
assert.match(dashboard, /IndividualProgressPage/)
assert.match(dashboard, /openSessionAnalysis\('attempt'/)
assert.match(dashboard, /if \(!this\.studentPlatform\) return/)
assert.match(dashboard, /v-show="studentPane === 'home'"/)
assert.match(dashboard, /v-if="studentPlatform" v-show="studentPane === 'learning'"/)
assert.match(dashboard, /data-testid="student-progress-hub"/)
assert.doesNotMatch(progress, /LearnerTeacherSection|student-progress-hub|openStudentNav|hifz_sabaq|getProgressSnapshot|getAchievements/)
assert.match(progress, /getIndividualProgress/)
assert.match(progress, /ProgressWorkspace/)
assert.doesNotMatch(progress, /IndividualMobileProgress/)
assert.doesNotMatch(progress, /dashboard\.amd\.disclaimer/)
assert.match(workspace, /memorisation\.amd\.disclaimerShort/)
assert.match(workspace, /w\('insights_note'\)/)
assert.match(progress, /download-report/)

for (const id of ['learning', 'recitation', 'insights']) {
  assert.match(workspace, new RegExp(`id: '${id}'`))
}
assert.doesNotMatch(progress, /key: 'overview'/)
assert.match(progress, /overview: 'learning'/)
assert.doesNotMatch(progress, /key: 'achievements'|key: 'analytics'|key: 'memorisation'|key: 'revision'|key: 'ai'|key: 'weak'/)

assert.match(progress, /memorisation: 'learning'/)
assert.match(progress, /revision: 'learning'/)
assert.match(progress, /'ai-recite': 'recitation'/)
assert.match(progress, /'weak-areas': 'recitation'/)
assert.match(progress, /achievements: 'insights'/)
assert.match(progress, /analytics: 'insights'/)
assert.match(dashboard, /achievements: 'insights'/)

assert.deepEqual(individualNavItems().map((item) => item.id), [
  'progress',
  'profile',
])
assert.equal(individualDashboardPaneFromLocation({ hash: '#achievements', search: '' }), 'progress')
assert.equal(normalizeIndividualDashboardPane('progress'), 'progress')
assert.equal(normalizeIndividualDashboardPane('settings'), 'profile')
assert.equal(normalizeIndividualDashboardPane('plan'), 'profile')
assert.equal(normalizeIndividualDashboardPane('downloads'), 'profile')
assert.equal(normalizeIndividualDashboardPane('learning'), 'progress')
for (const oldPane of ['home', 'practice', 'messages', '', 'unknown']) {
  assert.equal(normalizeIndividualDashboardPane(oldPane), 'progress')
  assert.equal(individualDashboardPaneFromLocation({ search: `?tab=${oldPane}` }), 'progress')
}
assert.equal(individualDashboardPaneFromLocation({ search: '' }), 'progress')
assert.match(individualDashboardUrlForPane({ href: 'http://localhost/progress?tab=home' }, 'home'), /tab=progress/)
assert.equal(individualDashboardPaneFromLocation({ search: '?tab=downloads' }), 'profile')
assert.equal(studentDashboardPaneFromLocation({ search: '?tab=progress' }), 'progress')
assert.equal(normalizeStudentDashboardPane('progress'), 'progress')
assert.match(individualDashboardUrlForPane({ href: 'http://localhost/progress?window=week' }, 'subscription'), /tab=profile/)
assert.doesNotMatch(individualDashboardUrlForPane({ href: 'http://localhost/progress?window=week' }, 'home'), /window=/)
assert.match(individualDashboardUrlForPane({ href: 'http://localhost/progress' }, 'progress', { progressWindow: 'week' }), /window=week/)

const settings = readFileSync(new URL('../../resources/js/components/teacher/LearnerSettingsSection.vue', import.meta.url), 'utf8')
assert.match(dashboard, /:logout-url="auth\.logout_url \|\| ''"/)
assert.doesNotMatch(dashboard, /individual-home-start|individual-home-progress|individualHomeStartTools|individualHomeSummary/)
assert.match(dashboard, /v-if="studentPlatform" v-show="studentPane === 'home'"/)
assert.match(settings, /data-testid="individual-profile-mobile"/)
assert.match(settings, /individual-profile-mobile__logout/)
assert.match(workspace, /groupWeakItems/)
assert.match(workspace, /filteredSurahs/)
assert.match(workspace, /progress-back-memorisation/)
assert.match(workspace, /back_to_memorisation/)
assert.match(workspace, /filteredFocus/)
assert.match(workspace, /pw-retention/)
assert.match(workspace, /retention\.streak_days/)
assert.match(workspace, /class="pw-exit"/)
assert.match(workspace, /pw-export/)
assert.doesNotMatch(workspace, /pw-shortcuts|panel=saved|panel=hifz/)
assert.match(progress, /progress_view/)
assert.match(progress, /backMobileView/)
assert.doesNotMatch(workspace, /See plans|upgrade-required|downloadModalOpen/)

console.log('individual-progress-layout.test.mjs: ok')
