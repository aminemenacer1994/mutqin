import { parentColourTone, reviewWordCategory } from './familyLearning.js'
import { buildMushafAnnotationOverlayMap } from '../teacher/mushafAnnotationOverlays.js'
import { isStudentVisibleMushafAnnotation } from '../teacher/mushafAnnotationCategories.js'

function readCount(value) {
  const number = Number(value)
  return Number.isFinite(number) && number > 0 ? Math.floor(number) : 0
}

/** Word-check counts for the parent playback sidebar. */
export function parentAssessmentSummary(assessment) {
  const counts = { correct: 0, uncertain: 0, flagged: 0, skipped: 0 }
  const colorCounts = assessment?.color_counts
  if (colorCounts && typeof colorCounts === 'object') {
    counts.correct = readCount(colorCounts.green)
    counts.uncertain = readCount(colorCounts.amber) + readCount(colorCounts.yellow) + readCount(colorCounts.gray) + readCount(colorCounts.grey)
    counts.flagged = readCount(colorCounts.red)
    counts.skipped = readCount(colorCounts.black)
  } else {
    const words = Array.isArray(assessment?.words) ? assessment.words : []
    for (const word of words) {
      const category = reviewWordCategory(word)
      if (category === 'matched') counts.correct += 1
      else if (category === 'uncertain') counts.uncertain += 1
      else if (category === 'missing') counts.skipped += 1
      else if (category === 'flagged') counts.flagged += 1
    }
  }
  const score = assessment?.word_match_percent
  return {
    counts,
    score: score === null || score === undefined || score === '' ? null : Number(score),
  }
}

export function parentAttentionWords(assessment) {
  const words = Array.isArray(assessment?.words) ? assessment.words : []
  return words
    .map((word, index) => {
      const category = reviewWordCategory(word)
      if (!['flagged', 'uncertain', 'missing'].includes(category)) return null
      const ayah = Number(word?.ayah || word?.ayah_number || 0)
      const wordIndex = Number(word?.word_index ?? word?.ayah_word_index)
      return {
        key: `${ayah}:${wordIndex}:${index}`,
        ayah: ayah > 0 ? ayah : null,
        wordIndex: Number.isInteger(wordIndex) ? wordIndex : null,
        category,
      }
    })
    .filter(Boolean)
}

export function parentPublishedAnnotationRows(annotations = []) {
  return annotations.filter((row) => (
    row
    && row.is_published !== false
    && !row.is_draft
    && isStudentVisibleMushafAnnotation(row)
  ))
}

export function parentMushafOverlays({ surah, annotations = [], reviewWords = [] }) {
  const rows = parentPublishedAnnotationRows(annotations)
  const map = buildMushafAnnotationOverlayMap({
    surah,
    manualAnnotations: rows,
    publishedOnly: true,
    includeAiFlags: false,
  })
  const surahNumber = Number(surah)
  for (const word of reviewWords) {
    const ayah = Number(word?.ayah || word?.ayah_number || 0)
    const index = Number(word?.word_index ?? word?.ayah_word_index)
    if (!Number.isInteger(surahNumber) || surahNumber < 1 || ayah < 1 || !Number.isInteger(index) || index < 0) continue
    const key = `${surahNumber}:${ayah}:${index + 1}`
    if (map[key]?.source === 'teacher') continue
    const tone = parentColourTone(reviewWordCategory(word))
    if (!tone) continue
    map[key] = { category: tone, source: 'ai_word_match', tentative: false }
  }
  return map
}

export function parentHomeworkStudioRows(rows = []) {
  return rows.filter((row) => {
    const surah = Number(row?.assignment?.surah_number || 0)
    const from = Number(row?.assignment?.ayah_start || 0)
    return surah > 0 && from > 0
  })
}