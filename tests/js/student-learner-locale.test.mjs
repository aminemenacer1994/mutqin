import assert from 'node:assert/strict'
import { learnerDashboardT, learnerDashboardTp } from '../../resources/js/scripts/teacher/learnerDashboardI18n.js'

const packs = {
  en: { teacher: { learner_my_plan: 'My learning plan', count: '{n} records' } },
  ar: { teacher: { learner_my_plan: 'خطّتي التعليمية', count_one: 'سجلّ واحد', count_other: '{n} سجلّ' } },
}
const composer = { getLocaleMessage: locale => packs[locale] }
assert.equal(learnerDashboardT('ar', composer, 'teacher.learner_my_plan'), packs.ar.teacher.learner_my_plan, 'Vue composer resolves the active learner language')
assert.equal(learnerDashboardT('ar', { global: composer }, 'teacher.learner_my_plan'), packs.ar.teacher.learner_my_plan, 'Application i18n instance resolves the same learner language')
assert.equal(learnerDashboardT('fr', composer, 'teacher.learner_my_plan'), packs.en.teacher.learner_my_plan, 'Unavailable packs fall back to English')
assert.equal(learnerDashboardTp('ar', composer, 'teacher.count', 1), 'سجلّ واحد', 'Arabic plurals use the loaded composer messages')
console.log('student-learner-locale.test.mjs: ok')
