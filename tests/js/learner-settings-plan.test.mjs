import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const settings = readFileSync(new URL('../../resources/js/components/teacher/LearnerSettingsSection.vue', import.meta.url), 'utf8')
const picker = readFileSync(new URL('../../resources/js/components/account/ProfilePlanPicker.vue', import.meta.url), 'utf8')
JSON.parse(readFileSync(new URL('../../resources/js/locales/en.json', import.meta.url), 'utf8'))

assert.match(settings, /learner-settings__tabs/)
assert.match(settings, /id: 'subscription'/)
assert.match(settings, /id: 'general'/)
assert.match(settings, /id: 'security'/)
assert.match(settings, /ProfilePlanPicker/)
assert.match(settings, /learner-settings__card--profile/)
assert.match(settings, /learner-settings__card--security/)
assert.doesNotMatch(settings, /href="\/profile#subscription"/)
assert.match(picker, /action="\/checkout"/)
assert.match(picker, /action="\/billing\/portal"/)
assert.match(picker, /profile-plan__features/)
assert.doesNotMatch(picker, /comparisonRows\.achievements/)

console.log('learner-settings-plan.test.mjs: ok')
