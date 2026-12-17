import { mergeStoredWordingPercent, wordingScoreFromWords } from './wordingMatchScore.js'

export function submissionAudioFromEvidence(evidence) {
  const audio = evidence?.audio
  if (!audio?.available || !audio?.url) return null
  return audio
}

export function submissionWordingScore(evidence, lastAttempt = null) {
  const words = evidence?.words
  const stored = lastAttempt?.accuracy_percent

  if (Array.isArray(words) && words.length) {
    const fromCounts = wordingScoreFromWords(words)
    if (!fromCounts.evaluated) {
      if (typeof stored === 'number') {
        return { matched: null, evaluated: null, percent: Math.max(0, Math.min(100, Math.round(stored))) }
      }
      return null
    }
    return mergeStoredWordingPercent(fromCounts, stored)
  }

  if (typeof stored === 'number') {
    return { matched: null, evaluated: null, percent: Math.max(0, Math.min(100, Math.round(stored))) }
  }

  return null
}

/** Latest student recording + AI wording match for homework review modals. */
export function homeworkSubmissionReviewMedia(source = {}) {
  const evidence = source.evidence ?? null
  const lastAttempt = source.last_attempt ?? null
  const audio = submissionAudioFromEvidence(evidence)
  const score = submissionWordingScore(evidence, lastAttempt)
  if (!audio && score?.percent == null) return null
  return { audio, score }
}