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
const progress = readFileSync(new URL('../../resources/js/components/dashboard/IndividualProgressPage.vue', import.meta.url), 'utf8')

assert.match(dashboard, /v-if="!studentPlatform" v-show="studentPane === 'progress'"/)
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
assert.match(progress, /WorkspaceFilterTabs/)
assert.doesNotMatch(progress, /dashboard\.amd\.disclaimer/)
assert.match(progress, /memorisation\.amd\.disclaimerShort/)
assert.match(progress, /dashboard\.activity_word_match_not_tajweed/)
assert.match(progress, /download-report/)

for (const id of ['learning', 'recitation', 'insights']) {
  assert.match(progress, new RegExp(`key: '${id}'`))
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
assert.equal(studentDashboardPaneFromLocation({ search: '?tab=progress' }), 'home')
assert.equal(normalizeStudentDashboardPane('progress'), 'home')
assert.match(individualDashboardUrlForPane({ href: 'http://localhost/progress?window=week' }, 'subscription'), /tab=profile/)
assert.doesNotMatch(individualDashboardUrlForPane({ href: 'http://localhost/progress?window=week' }, 'home'), /window=/)
assert.match(individualDashboardUrlForPane({ href: 'http://localhost/progress' }, 'progress', { progressWindow: 'week' }), /window=week/)

const settings = readFileSync(new URL('../../resources/js/components/teacher/LearnerSettingsSection.vue', import.meta.url), 'utf8')
const mobile = readFileSync(new URL('../../resources/js/components/dashboard/IndividualMobileProgress.vue', import.meta.url), 'utf8')
assert.match(dashboard, /studentPlatform \? \(auth\.logout_url/)
assert.doesNotMatch(dashboard, /individual-home-start|individual-home-progress|individualHomeStartTools|individualHomeSummary/)
assert.match(dashboard, /v-if="studentPlatform" v-show="studentPane === 'home'"/)
assert.match(mobile, /data-testid="individual-progress-mobile-hub"/)
assert.match(mobile, /mobile_my_learning/)
assert.match(mobile, /analytics_basic/)
assert.match(mobile, /analytics_advanced/)
assert.match(mobile, /advanced_locked_body/)
assert.match(mobile, /mutqin:upgrade-required|\$emit\('upgrade'\)/)
assert.doesNotMatch(mobile, /tajweed accuracy/i)
assert.match(settings, /data-testid="individual-profile-mobile"/)
assert.match(settings, /individual-profile-mobile__logout/)
assert.match(progress, /groupWeakItems/)
assert.match(progress, /IndividualMobileProgress/)

console.log('individual-progress-layout.test.mjs: ok')
