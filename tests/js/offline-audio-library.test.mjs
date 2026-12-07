import assert from 'node:assert/strict'
import test from 'node:test'
import {
  formatBytes,
  globalAyahNumber,
  isLicensedReciter,
  packId,
  playbackFromSnapshot,
  surahAyahCount,
} from '../../resources/js/scripts/audio/offlineAudioLibrary.js'

test('offline audio entitlement follows the plan and the grace window', () => {
  const now = Date.parse('2026-12-07T12:00:00Z')
  assert.deepEqual(playbackFromSnapshot({
    features: { offline_audio: true },
    offline_audio_grace_days: 7,
  }, now), {
    download: true,
    playback: true,
    graceUntil: null,
    graceDays: 7,
  })

  const grace = playbackFromSnapshot({
    features: { offline_audio: false },
    offline_audio_grace_until: '2026-12-10T12:00:00Z',
    offline_audio_grace_days: 7,
  }, now)
  assert.equal(grace.download, false)
  assert.equal(grace.playback, true)
  assert.equal(grace.graceUntil, '2026-12-10T12:00:00Z')

  const expired = playbackFromSnapshot({
    features: { offline_audio: false },
    offline_audio_grace_until: '2026-12-01T12:00:00Z',
  }, now)
  assert.equal(expired.download, false)
  assert.equal(expired.playback, false)
  assert.equal(expired.graceUntil, null)
})

test('surah downloads stay on licensed reciters and known ayah counts', () => {
  assert.equal(isLicensedReciter('ar.alafasy'), true)
  assert.equal(isLicensedReciter('https://evil.example'), false)
  assert.equal(surahAyahCount(1), 7)
  assert.equal(surahAyahCount(2), 286)
  assert.equal(globalAyahNumber(1, 1), 1)
  assert.equal(globalAyahNumber(2, 1), 8)
  assert.equal(globalAyahNumber(1, 8), 0)
  assert.equal(packId('ar.alafasy', 2), 'ar.alafasy:2')
  assert.equal(formatBytes(1536), '1.5 KB')
})
