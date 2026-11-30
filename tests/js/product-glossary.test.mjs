import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  HIFZ_CATEGORY_TO_STAGE_KEY,
  PRODUCT_GLOSSARY,
  hifzStageTerm,
  productGlossaryKey,
  productTerm,
} from '../../resources/js/scripts/mutqin/productGlossary.js'

const en = JSON.parse(readFileSync(new URL('../../resources/js/locales/en.json', import.meta.url), 'utf8'))

const t = (key) => {
  const [group, name] = String(key).split('.')
  return en[group]?.[name] ?? key
}

assert.equal(Object.keys(PRODUCT_GLOSSARY).length, 8)
assert.equal(HIFZ_CATEGORY_TO_STAGE_KEY.sabaq, 'stage_new')
assert.equal(HIFZ_CATEGORY_TO_STAGE_KEY.manzil, 'stage_old')
assert.equal(productGlossaryKey('wording_match'), 'glossary.wording_match')
assert.equal(productTerm(t, 'wording_match'), 'Wording match')
assert.equal(productTerm(t, 'plan'), 'Plan')
assert.equal(hifzStageTerm(t, 'sabqi'), 'Recent')
assert.equal(hifzStageTerm(t, 'unknown'), '')

assert.equal(en.glossary.assignment, 'Assignment')
assert.equal(en.glossary.recitation, 'Recitation')
assert.equal(en.glossary.review, 'Review')
assert.equal(en.glossary.plan, 'Plan')
assert.equal(en.glossary.wording_match, 'Wording match')
assert.equal(en.glossary.stage_old, 'Old')
assert.equal(en.dashboard.student_stage_older, en.glossary.stage_old)

assert.equal(en.dashboard.ai_recite.wording_match, en.glossary.wording_match)

console.log('product-glossary.test.mjs: ok')