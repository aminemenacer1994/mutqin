import { normaliseTeacherWordStatus } from './wordReviewClass.js'
import { studioWordStatusKey } from './teacherStudioState.js'

/** Words the checker scored (excludes extras and pending / grey unassessed reference words). */
export function isEvaluatedTeacherWord(word) {
  const type = String(word?.type || '').toUpperCase()
  if (type === 'DELETION') return true
  if (type === 'INSERTION' || String(word?.status || '').toLowerCase() === 'extra') return false
  return studioWordStatusKey(word?.status) !== 'teacher.playback_word_unassessed'
}

/**
 * Wording match % = matched ÷ evaluated reference words (× 100, rounded).
 * Denominator is matched + uncertain + incorrect + omitted/skipped — not extras or unassessed.
 */
export function wordingScoreFromWords(words = []) {
  let matched = 0
  let evaluated = 0
  for (const word of words || []) {
    if (!isEvaluatedTeacherWord(word)) continue
    evaluated += 1
    if (normaliseTeacherWordStatus(word) === 'correct') matched += 1
  }
  return buildWordingScore({ matched, evaluated })
}

/** Map playback summary buckets to the same evaluated-word denominator. */
export function wordingScoreFromSummaryCounts(counts = {}) {
  const matched = Number(counts.correct) || 0
  const evaluated = matched
    + (Number(counts.uncertain) || 0)
    + (Number(counts.flagged) || 0)
    + (Number(counts.skipped) || 0)
  return buildWordingScore({ matched, evaluated })
}

function buildWordingScore({ matched, evaluated }) {
  const percent = evaluated > 0
    ? Math.max(0, Math.min(100, Math.round((matched / evaluated) * 100)))
    : null
  return { matched, evaluated, percent }
}

/**
 * Prefer the stored attempt % when present; keep matched/evaluated from word evidence.
 *
 * @param {{ matched: number, evaluated: number, percent: number|null }} fromCounts
 * @param {number|null|undefined} storedPercent
 */
export function mergeStoredWordingPercent(fromCounts, storedPercent) {
  const stored = Number(storedPercent)
  const score = { ...fromCounts }
  if (Number.isFinite(stored) && stored >= 0) {
    score.percent = Math.max(0, Math.min(100, Math.round(stored)))
  }
  return score
}

export function simpleWordingPercent(matched, evaluated) {
  const m = Number(matched)
  const e = Number(evaluated)
  if (!Number.isFinite(m) || !Number.isFinite(e) || e <= 0) return null
  return Math.max(0, Math.min(100, Math.round((m / e) * 100)))
}

/** True when the scored % differs from matched ÷ evaluated (weighted / order rules). */
export function wordingPercentNeedsMethodNote(score) {
  if (!score || !Number.isFinite(Number(score.evaluated)) || score.evaluated <= 0) return false
  if (score.percent == null || !Number.isFinite(Number(score.percent))) return false
  const simple = simpleWordingPercent(score.matched, score.evaluated)
  return simple != null && simple !== Math.round(Number(score.percent))
}