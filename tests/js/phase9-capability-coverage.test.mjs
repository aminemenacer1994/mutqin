import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const expected = readFileSync(join(root, 'tests/Fixtures/Billing/Phase9ExpectedAccess.php'), 'utf8')
const memorisation = readFileSync(join(root, 'resources/js/views/Memorisation.js'), 'utf8')
const vue = readFileSync(join(root, 'resources/js/views/Memorisation.vue'), 'utf8')
const dashboard = readFileSync(join(root, 'resources/js/views/Dashboard.vue'), 'utf8')
const filters = readFileSync(join(root, 'resources/js/components/dashboard/StudentActivityFilters.vue'), 'utf8')
const progress = readFileSync(join(root, 'resources/js/components/dashboard/ProgressWorkspace.vue'), 'utf8')

assert.match(expected, /complete_hide_reveal/)
assert.match(expected, /blur_progressive_hiding/)
assert.match(expected, /memory_word_cues/)
assert.match(expected, /join_ayahs/)
assert.match(expected, /assessment_history_filters/)
assert.match(expected, /playback_speed/)
assert.match(memorisation, /enforceSubscriptionFeatureLimits/)
assert.match(memorisation, /stripBlur/)
assert.match(memorisation, /stripChaining/)
assert.match(memorisation, /stripAnchor/)
assert.doesNotMatch(memorisation, /if \(!this\.canUsePremiumTechniques\) \{\s*this\.focusModeEnabled = false/)
assert.match(vue, /playbackSpeedSliderValue/)
assert.match(vue, /reciterId/)
assert.match(dashboard, /StudentActivityFilters/)
assert.match(dashboard, /activitySurah/)
assert.match(filters, /activity_filter_surah/)
assert.match(filters, /activity_from/)
assert.match(filters, /activity_to/)
assert.match(progress, /getAssessmentHistory/)
assert.match(progress, /historySurah/)
assert.match(progress, /historyFrom/)
assert.match(progress, /historyTo/)
assert.match(dashboard, /open-assessment/)

console.log('phase9 capability coverage tests passed')
