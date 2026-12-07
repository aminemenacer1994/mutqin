import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const nav = readFileSync(new URL('../../resources/js/scripts/parent/navigation.js', import.meta.url), 'utf8')
const dashboard = readFileSync(new URL('../../resources/js/views/ParentDashboard.vue', import.meta.url), 'utf8')
const progress = readFileSync(new URL('../../resources/js/components/parent/ParentFamilyProgress.vue', import.meta.url), 'utf8')
const childFilter = readFileSync(new URL('../../resources/js/components/parent/ParentChildFilter.vue', import.meta.url), 'utf8')
const messages = readFileSync(new URL('../../resources/js/components/parent/ParentFamilyMessages.vue', import.meta.url), 'utf8')
const overview = readFileSync(new URL('../../resources/js/components/parent/ParentFamilyOverview.vue', import.meta.url), 'utf8')

assert.match(nav, /id: 'overview'/, 'Parent nav includes Home')
assert.match(nav, /id: 'children'/, 'Parent nav includes My Children')
assert.match(nav, /id: 'learning'/, 'Parent nav includes Homework')
assert.doesNotMatch(nav, /id: 'progress'/, 'Parent nav no longer includes Progress')
assert.match(nav, /id: 'messages'/, 'Parent nav includes Messages')
assert.match(nav, /id: 'profile'/, 'Parent nav includes Profile')
assert.match(nav, /parent\.nav_profile/, 'Profile replaces Settings in parent navigation')
assert.match(nav, /view === 'settings'\) return 'profile'|id === 'settings'\) return 'profile'/, 'Settings URLs still open Profile')
assert.doesNotMatch(nav, /id: 'more'[\s\S]*label: 'parent.nav_more'/, 'More hub is not a primary nav destination')

assert.match(nav, /parentNavActiveView/, 'Parent nav active state maps child detail views')
assert.match(nav, /PARENT_CHILD_STORAGE_KEY/, 'Child selection persists across navigation')
assert.match(nav, /parentChildSelectorAllowsAll/, 'Child selector mode adapts by view')

assert.match(dashboard, /ParentChildContextBar/, 'Shell exposes persistent child context')
assert.match(childFilter, /parent-child-select/, 'Child selector is a compact dropdown')
assert.match(childFilter, /ProfileAvatar/, 'Child selector shows avatars')
assert.doesNotMatch(messages, /parent\.child_all/, 'Messages inbox does not duplicate shell child selector')
assert.match(dashboard, /:show-account="false"/, 'Account settings stay in primary nav')
assert.match(dashboard, /readStoredParentChildId/, 'Child selection restores from persistent storage')
assert.match(dashboard, /parentShowsChildSelector/, 'Child selector appears on relevant parent views')

const homeHero = overview.match(/parent-home-hero[\s\S]*?<\/header>/)?.[0] || ''
assert.doesNotMatch(homeHero, /parent-hub-actions/, 'Home hero does not duplicate sidebar destinations')
assert.doesNotMatch(overview, /home_snapshot_title/, 'Home no longer shows Today and this week')
assert.doesNotMatch(overview, /home_attention_title/, 'Home no longer shows Needs your attention')
assert.doesNotMatch(overview, /overview_activity/, 'Home no longer duplicates recent learning')
assert.match(overview, /overview_homework/, 'Home keeps the homework overview')
assert.doesNotMatch(overview, /monitor_attendance/, 'Home no longer shows attendance')
assert.doesNotMatch(overview, /home_recent_homework/, 'Home no longer shows recent homework')
assert.doesNotMatch(overview, /overview_feedback/, 'Home no longer shows teacher feedback')
const homeView = dashboard.match(/view === 'overview'[\s\S]*?v-else-if="view === 'children'/)?.[0] || ''
assert.ok(homeView.length > 0, 'Home view block is present')
assert.doesNotMatch(homeView, /NotificationCentre/, 'Home no longer mounts the notifications inbox')
const messagesView = dashboard.match(/<ParentFamilyMessages[\s\S]*?view === 'messages'[\s\S]*?\/>/)?.[0] || ''
assert.ok(messagesView.length > 0, 'Messages view is present')
assert.doesNotMatch(messagesView, /NotificationCentre/, 'Messages no longer mount the notifications inbox')

assert.match(progress, /progress_section_attendance/, 'Progress surfaces attendance contextually')
assert.match(progress, /progress_summary_title/, 'Progress surfaces overall progress')
assert.match(progress, /progress_section_homework/, 'Progress surfaces homework in period')
assert.match(progress, /progress_week/, 'Progress keeps the weekly and monthly window')
assert.match(progress, /progress_section_achievements/, 'Progress surfaces teacher-approved achievements')
assert.match(progress, /progress_open_report/, 'Progress keeps the report download entry')
assert.doesNotMatch(progress, /progress_current_learning/, 'Progress no longer surfaces current learning')
assert.doesNotMatch(progress, /progress_section_memorisation/, 'Progress no longer surfaces memorisation and revision')
assert.doesNotMatch(progress, /progress_weak/, 'Progress no longer surfaces recurring difficulties')
assert.doesNotMatch(progress, /parent-progress-links/, 'Progress does not repeat bottom quick links')
assert.doesNotMatch(progress, /ParentChildFilter/, 'Progress does not duplicate shell child selector')

assert.match(dashboard, /progressWindow: 'week'/, 'Progress defaults to weekly overview')

console.log('phase1-parent-platform-navigation.test.mjs: ok')