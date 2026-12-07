import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  individualDashboardPaneFromLocation,
  individualDashboardUrlForPane,
  individualNavItems,
  normalizeIndividualDashboardPane,
} from '../../resources/js/scripts/dashboard/studentDashboardNavigation.js'

const dashboard = readFileSync(new URL('../../resources/js/views/Dashboard.vue', import.meta.url), 'utf8')

assert.equal(dashboard.includes('data-testid="individual-progress"'), false)
assert.match(dashboard, /is-individual-experience/)
assert.match(dashboard, /buildIndividualNavItems/)
assert.match(dashboard, /:focus="learnerSettingsFocus"/)
assert.match(dashboard, /v-show="studentPane === 'home'"/)
assert.match(dashboard, /v-if="studentPlatform" v-show="studentPane === 'learning'"/)

assert.deepEqual(individualNavItems().map((item) => item.id), [
  'home',
  'profile',
  'subscription',
  'downloads',
  'preferences',
])
assert.equal(normalizeIndividualDashboardPane('settings'), 'profile')
assert.equal(normalizeIndividualDashboardPane('plan'), 'subscription')
assert.equal(normalizeIndividualDashboardPane('learning'), 'home')
assert.equal(individualDashboardPaneFromLocation({ search: '?tab=downloads' }), 'downloads')
assert.match(individualDashboardUrlForPane({ href: 'http://localhost/progress?window=week' }, 'subscription'), /tab=subscription/)
assert.doesNotMatch(individualDashboardUrlForPane({ href: 'http://localhost/progress?window=week' }, 'home'), /window=/)

console.log('individual-progress-layout.test.mjs: ok')
