import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const memorisation = readFileSync(join(root, 'resources/js/views/Memorisation.js'), 'utf8')
const vue = readFileSync(join(root, 'resources/js/views/Memorisation.vue'), 'utf8')
const expected = readFileSync(join(root, 'tests/Fixtures/Billing/Phase6ExpectedAccess.php'), 'utf8')

assert.match(expected, /complete_hide_reveal/)
assert.match(expected, /blur_progressive_hiding/)
assert.match(memorisation, /enforceSubscriptionFeatureLimits/)
assert.match(memorisation, /stripBlur/)
assert.match(memorisation, /stripChaining/)
assert.match(memorisation, /stripAnchor/)
assert.match(vue, /canUsePremiumTechniques/)
assert.match(vue, /blurModeEnabled/)
assert.doesNotMatch(memorisation, /if \(!this\.canUsePremiumTechniques\) \{\s*this\.focusModeEnabled = false/)

console.log('phase6 capability distinction tests passed')
