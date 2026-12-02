import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (rel) => readFileSync(join(root, rel), 'utf8')

const appScss = read('resources/sass/app.scss')
const stability = read('resources/js/styles/mutqin-layout-stability.css')
const activityChart = read('resources/js/components/teacher/TeacherActivityChart.vue')
const barChart = read('resources/js/components/parent/ParentSimpleBarChart.vue')
const picture = read('resources/js/components/shared/InterfacePicture.vue')
const dashboardCss = read('resources/js/views/Dashboard.css')
const homepageCss = read('resources/js/views/Homepage.css')
const avatar = read('resources/js/components/shared/ProfileAvatar.vue')

assert.match(appScss, /mutqin-layout-stability\.css/, 'Global app bundle imports layout stability styles')
assert.match(stability, /\.mutqin-profile-avatar--md/, 'Profile avatars reserve fixed dimensions globally')
assert.match(stability, /--dash-chart-min-h/, 'Chart slots expose shared min-height token')
assert.match(stability, /\.dash-chart__wrap/, 'Chart wrap keeps reserved height')
assert.match(stability, /\.parent-chart/, 'Simple bar charts reserve row height')
assert.match(stability, /@media \(max-width: 767\.98px\)/, 'Mobile-first CLS overrides exist')

assert.match(activityChart, /class="dash-chart__wrap"/, 'Activity chart keeps a single reserved shell')
assert.match(activityChart, /dash-chart__state/, 'Loading/empty states overlay inside the chart shell')
assert.doesNotMatch(activityChart, /v-else class="dash-chart__empty"[\s\S]*?v-else class="dash-chart__wrap"/, 'Chart no longer swaps between unrelated block heights')

assert.match(barChart, /--parent-chart-rows/, 'Parent bar chart passes row count for min-height')
assert.match(picture, /interface-picture/, 'Interface picture marks media roots for stable sizing')
assert.match(dashboardCss, /dash-chart__empty[\s\S]*min-height: var\(--dash-chart-min-h/, 'Dashboard empty chart states match chart height')
assert.match(homepageCss, /Source Serif 4 Fallback/, 'Homepage display stack includes metric-adjusted fallback')
assert.match(avatar, /:width="pixelSize"/, 'Profile avatar forwards explicit dimensions')
assert.match(avatar, /:height="pixelSize"/, 'Profile avatar forwards explicit dimensions')

console.log('mutqin-layout-stability.test.mjs: ok')