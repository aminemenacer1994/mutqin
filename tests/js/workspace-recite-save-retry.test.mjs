import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import {
  WORKSPACE_RECITE_RETRY_MAX_ATTEMPTS,
  computeWorkspaceReciteRetryDelayMs,
  evaluateAiReciteAudioUploadResult,
  isWorkspaceReciteHttpRetryable,
  resolveAiReciteAttemptIdFromSubmitData,
  resolveWorkspaceRecitePersistence,
  shouldRepostAssessmentOnWorkspaceRetry,
} from '../../resources/js/scripts/audio/workspaceReciteSaveRetry.js'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const memorisationSource = readFileSync(join(root, 'resources/js/views/Memorisation.js'), 'utf8')
const learningSource = readFileSync(join(root, 'resources/js/scripts/api/learning.js'), 'utf8')

// --- Pure helpers ---
{
  assert.equal(computeWorkspaceReciteRetryDelayMs(0), 1000)
  assert.equal(computeWorkspaceReciteRetryDelayMs(1), 2000)
  assert.equal(computeWorkspaceReciteRetryDelayMs(5), 30_000)
  assert.equal(computeWorkspaceReciteRetryDelayMs(6), 30_000)

  assert.equal(isWorkspaceReciteHttpRetryable(0), true)
  assert.equal(isWorkspaceReciteHttpRetryable(503), true)
  assert.equal(isWorkspaceReciteHttpRetryable(419), true)
  assert.equal(isWorkspaceReciteHttpRetryable(429), true)
  assert.equal(isWorkspaceReciteHttpRetryable(422), false)
  assert.equal(isWorkspaceReciteHttpRetryable({ response: { status: 401 } }), false)

  assert.equal(resolveAiReciteAttemptIdFromSubmitData({ ai_attempt: { id: 42 } }), 42)
  assert.equal(resolveAiReciteAttemptIdFromSubmitData({ ai_attempt: { attempt_id: 7 } }), 7)

  assert.deepEqual(evaluateAiReciteAudioUploadResult(null), { ok: false, url: '', privacyNever: false })
  assert.deepEqual(
    evaluateAiReciteAudioUploadResult({ reason: 'privacy_never' }),
    { ok: true, url: '', privacyNever: true },
  )
  assert.deepEqual(
    evaluateAiReciteAudioUploadResult({ url: '/api/ai-recite-attempts/1/audio' }),
    { ok: true, url: '/api/ai-recite-attempts/1/audio', privacyNever: false },
  )

  assert.deepEqual(
    resolveWorkspaceRecitePersistence({ assessmentPersisted: false }),
    { complete: false, phase: 'assessment' },
  )
  assert.deepEqual(
    resolveWorkspaceRecitePersistence({ assessmentPersisted: true, audioBlobSize: 0 }),
    { complete: true, phase: 'done' },
  )
  assert.deepEqual(
    resolveWorkspaceRecitePersistence({
      assessmentPersisted: true,
      audioBlobSize: 1200,
      attemptId: 0,
    }),
    { complete: false, phase: 'audio_missing_attempt' },
  )
  assert.deepEqual(
    resolveWorkspaceRecitePersistence({
      assessmentPersisted: true,
      audioBlobSize: 1200,
      attemptId: 9,
      audioUploadOk: false,
    }),
    { complete: false, phase: 'audio' },
  )
  assert.deepEqual(
    resolveWorkspaceRecitePersistence({
      assessmentPersisted: true,
      audioBlobSize: 1200,
      attemptId: 9,
      audioUploadOk: true,
    }),
    { complete: true, phase: 'done' },
  )

  assert.equal(shouldRepostAssessmentOnWorkspaceRetry({ pinnedAttemptId: 0 }), true)
  assert.equal(
    shouldRepostAssessmentOnWorkspaceRetry({
      pinnedAttemptId: 5,
      lastSubmitData: { assessment: { id: 1 }, ai_attempt: { id: 5 } },
    }),
    false,
  )
  assert.equal(
    shouldRepostAssessmentOnWorkspaceRetry({ pinnedAttemptId: 5, lastSubmitData: null }),
    true,
  )
}

// --- Memorisation wiring contracts ---
{
  assert.match(memorisationSource, /from '\.\.\/scripts\/audio\/workspaceReciteSaveRetry/)
  assert.match(memorisationSource, /computeWorkspaceReciteRetryDelayMs/)
  assert.match(memorisationSource, /isWorkspaceReciteHttpRetryable/)
  assert.match(memorisationSource, /evaluateAiReciteAudioUploadResult/)
  assert.match(memorisationSource, /shouldRepostAssessmentOnWorkspaceRetry/)
  assert.match(memorisationSource, /_workspaceReciteRetryAttemptId/)
  assert.match(
    memorisationSource,
    /if \(assessmentPersisted && attemptId > 0\)[\s\S]{0,120}_workspaceReciteRetryAttemptId = attemptId/,
    'pins attempt id when assessment saved before audio retry',
  )
  assert.match(
    memorisationSource,
    /shouldRepostAssessmentOnWorkspaceRetry/,
    'background retry can skip duplicate assessment posts',
  )
  assert.doesNotMatch(
    memorisationSource,
    /Math\.min\(30000, 1000 \* \(2 \*\* Math\.min\(attempt, 5\)\)\)/,
    'backoff delay should use shared helper',
  )
  assert.match(
    learningSource,
    /inFlightAiReciteAudioUploads/,
    'concurrent uploads for the same attempt blob are deduped',
  )
}

console.log(`workspace-recite-save-retry.test.mjs: ok (max attempts cap ${WORKSPACE_RECITE_RETRY_MAX_ATTEMPTS})`)