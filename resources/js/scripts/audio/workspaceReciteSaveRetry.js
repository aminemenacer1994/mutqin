/**
 * Background persistence for workspace / post-session AI Recite saves.
 * Pure helpers — Memorisation.vue wires timers and API calls.
 */

export const WORKSPACE_RECITE_RETRY_BASE_DELAY_MS = 1000
export const WORKSPACE_RECITE_RETRY_MAX_DELAY_MS = 30_000
export const WORKSPACE_RECITE_RETRY_MAX_ATTEMPTS = 8

/** Exponential backoff: 1s, 2s, 4s, … capped at 30s (attempt counter is 0-based). */
export function computeWorkspaceReciteRetryDelayMs(retryCount = 0) {
  const attempt = Math.max(0, Number(retryCount) || 0)
  const exponent = Math.min(attempt, 5)
  return Math.min(
    WORKSPACE_RECITE_RETRY_MAX_DELAY_MS,
    WORKSPACE_RECITE_RETRY_BASE_DELAY_MS * (2 ** exponent),
  )
}

/**
 * Whether a failed workspace save should keep retrying (network, 5xx, CSRF, throttle).
 * Matches Memorisation.js background-save stop rules.
 */
export function isWorkspaceReciteHttpRetryable(statusOrError) {
  const status = typeof statusOrError === 'object' && statusOrError !== null
    ? Number(statusOrError?.response?.status || 0)
    : Number(statusOrError) || 0
  if (status === 0) return true
  if (status === 419 || status === 429) return true
  if (status >= 500) return true
  if (status >= 400 && status < 500) return false
  return false
}

export function resolveAiReciteAttemptIdFromSubmitData(submitData = null) {
  return Number(
    submitData?.ai_attempt?.id
    || submitData?.ai_attempt?.attempt_id
    || 0,
  )
}

/** Normalise upload API payload — privacy_never is success without a stored URL. */
export function evaluateAiReciteAudioUploadResult(savedAudio) {
  if (!savedAudio || typeof savedAudio !== 'object') {
    return { ok: false, url: '', privacyNever: false }
  }
  if (savedAudio.reason === 'privacy_never') {
    return { ok: true, url: '', privacyNever: true }
  }
  const url = savedAudio.url ? String(savedAudio.url) : ''
  return { ok: url.length > 0, url, privacyNever: false }
}

/**
 * @returns {{ complete: boolean, phase: 'assessment'|'audio'|'audio_missing_attempt'|'done' }}
 */
export function resolveWorkspaceRecitePersistence({
  assessmentPersisted = false,
  attemptId = 0,
  audioBlobSize = 0,
  audioUploadOk = false,
} = {}) {
  if (!assessmentPersisted) {
    return { complete: false, phase: 'assessment' }
  }
  const blobBytes = Math.max(0, Number(audioBlobSize) || 0)
  if (blobBytes <= 0) {
    return { complete: true, phase: 'done' }
  }
  const id = Number(attemptId) || 0
  if (id <= 0) {
    return { complete: false, phase: 'audio_missing_attempt' }
  }
  if (!audioUploadOk) {
    return { complete: false, phase: 'audio' }
  }
  return { complete: true, phase: 'done' }
}

/**
 * When assessment already persisted, retry audio only — avoids duplicate allowance churn.
 */
export function shouldRepostAssessmentOnWorkspaceRetry({
  pinnedAttemptId = 0,
  lastSubmitData = null,
} = {}) {
  const attemptId = Number(pinnedAttemptId) || 0
  if (attemptId <= 0) return true
  const data = lastSubmitData && typeof lastSubmitData === 'object' ? lastSubmitData : null
  return !(data?.assessment || data?.ai_attempt)
}