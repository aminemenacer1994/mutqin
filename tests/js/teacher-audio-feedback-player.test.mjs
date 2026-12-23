import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const playerSource = readFileSync(
  join(root, 'resources/js/components/teacher/TeacherAudioFeedbackPlayer.vue'),
  'utf8',
)
const learnerTrack = readFileSync(
  join(root, 'resources/js/components/shared/LearnerAttemptPlaybackTrack.vue'),
  'utf8',
)

assert.match(playerSource, /retryLoad/, 'teacher playback exposes manual stream retry')
assert.match(playerSource, /bindAudioSource/, 'uses shared object-URL lifecycle helpers')
assert.match(playerSource, /type="range"/, 'seek scrubber for recorded feedback')
assert.match(learnerTrack, /retry/i, 'learner attempt track retries failed audio loads')

console.log('teacher-audio-feedback-player.test.mjs: ok')