/** Spec categories — manual teacher assessment only (no AI Tajweed scores). */
export const MUSHAF_ANNOTATION_CATEGORIES = [
  ['missing_word', 'teacher.mushaf_category_missing_word'],
  ['substituted_word', 'teacher.mushaf_category_substituted_word'],
  ['extra_word', 'teacher.mushaf_category_extra_word'],
  ['repeated_word', 'teacher.mushaf_category_repeated_word'],
  ['ayah_transition', 'teacher.mushaf_category_ayah_transition'],
  ['memorisation', 'teacher.mushaf_category_memorisation'],
  ['hesitation', 'teacher.mushaf_category_hesitation'],
  ['tajweed', 'teacher.mushaf_category_tajweed'],
  ['makharij', 'teacher.mushaf_category_makharij'],
  ['pronunciation', 'teacher.mushaf_category_pronunciation'],
  ['fluency', 'teacher.mushaf_category_fluency'],
  ['other', 'teacher.mushaf_category_other'],
]

/** Hidden on learner homework / feedback surfaces (teacher-only Tajweed marks). */
export const MUSHAF_STUDENT_HIDDEN_CATEGORIES = new Set(['tajweed'])

export function isStudentVisibleMushafAnnotation(row) {
  return !MUSHAF_STUDENT_HIDDEN_CATEGORIES.has(resolveMushafAnnotationCategory(row))
}

export const MUSHAF_ANNOTATION_SEVERITIES = [
  ['minor', 'teacher.mushaf_severity_minor'],
  ['moderate', 'teacher.mushaf_severity_moderate'],
  ['major', 'teacher.mushaf_severity_major'],
]

/** Legacy focus → spec category when category is absent. */
export function resolveMushafAnnotationCategory(row) {
  const explicit = String(row?.category || '').trim()
  if (explicit) return explicit
  const focus = String(row?.focus || '').trim()
  if (focus === 'memorisation') return 'memorisation'
  if (focus === 'pronunciation') return 'pronunciation'
  if (['makharij', 'sifaat'].includes(focus)) return 'makharij'
  if (['madd', 'ghunnah', 'noon_meem', 'qalqalah', 'waqf'].includes(focus)) return 'tajweed'
  return row?.finding === 'difficulty' ? 'memorisation' : 'other'
}

export function mushafAnnotationOverlayClass(category, source = 'teacher') {
  const slug = String(category || 'other').replace(/[^a-z_]/g, '') || 'other'
  const origin = source === 'ai_word_match' ? 'is-ai' : 'is-teacher'
  return `mushaf-annotation-overlay mushaf-annotation--${slug} ${origin}`
}