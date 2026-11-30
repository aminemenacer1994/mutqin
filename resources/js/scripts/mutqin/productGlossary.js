/**
 * Canonical Mutqin product vocabulary (English keys in `glossary.*` locales).
 * Assignment, Recitation, Review, Plan, Wording match, New / Recent / Old.
 */
export const PRODUCT_GLOSSARY = Object.freeze({
  assignment: 'glossary.assignment',
  recitation: 'glossary.recitation',
  review: 'glossary.review',
  plan: 'glossary.plan',
  wording_match: 'glossary.wording_match',
  stage_new: 'glossary.stage_new',
  stage_recent: 'glossary.stage_recent',
  stage_old: 'glossary.stage_old',
})

/** @type {Readonly<Record<'sabaq'|'sabqi'|'manzil', keyof typeof PRODUCT_GLOSSARY>>} */
export const HIFZ_CATEGORY_TO_STAGE_KEY = Object.freeze({
  sabaq: 'stage_new',
  sabqi: 'stage_recent',
  manzil: 'stage_old',
})

/** @type {Readonly<Record<'new'|'recent'|'older', keyof typeof PRODUCT_GLOSSARY>>} */
export const HIFZ_STAGE_ALIAS_TO_KEY = Object.freeze({
  new: 'stage_new',
  recent: 'stage_recent',
  older: 'stage_old',
})

export function productGlossaryKey(term) {
  return PRODUCT_GLOSSARY[term] || term
}

export function productTerm(t, term) {
  const key = PRODUCT_GLOSSARY[term]
  return key ? t(key) : String(term ?? '')
}

export function hifzStageTerm(t, hifzCategory) {
  const term = HIFZ_CATEGORY_TO_STAGE_KEY[hifzCategory]
  return term ? productTerm(t, term) : ''
}