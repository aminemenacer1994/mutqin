import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const dashboard = readFileSync(new URL('../../resources/js/views/Dashboard.vue', import.meta.url), 'utf8')
const progressView = readFileSync(new URL('../../resources/js/scripts/dashboard/studentProgressView.js', import.meta.url), 'utf8')
for (const id of [
  'progress-recitation',
  'progress-feedback',
  'progress-assignments',
]) {
  assert.match(dashboard, new RegExp(`id="${id}"`), `progress page includes ${id}`)
}

assert.doesNotMatch(dashboard, /id="(?:dash-progress|progress-memorisation|progress-improve)"/, 'Only the requested sections are rendered')

assert.doesNotMatch(dashboard, /id: 'achievements'/)
assert.doesNotMatch(dashboard, /progress_section_achievements/)

assert.match(dashboard, /data-testid="student-progress-hub"/)
assert.match(dashboard, /student-progress__chrome/)
assert.match(dashboard, /student-progress__unified/)
assert.match(dashboard, /student-progress__zone--assignments/)
assert.match(dashboard, /role="tablist"/)
assert.match(dashboard, /progressShowsPeriodFilter/)
assert.match(dashboard, /v-if="progressShowsPeriodFilter"/)
assert.match(dashboard, /progressWindowFromSearch/)
assert.match(dashboard, /data-testid="review-focus-workspace"/)
assert.match(dashboard, /id="ai-recite-results"/)
assert.match(progressView, /progress_memorised_lifetime/)
assert.match(dashboard, /canUseAdvancedAnalytics/)
assert.doesNotMatch(dashboard, /word_match_percent/)

console.log('student-progress-sections.test.mjs: ok')