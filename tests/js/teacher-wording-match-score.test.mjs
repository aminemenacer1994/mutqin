import assert from 'node:assert/strict'
import { playbackSummary } from '../../resources/js/scripts/teacher/playbackSync.js'
import {
  mergeStoredWordingPercent,
  wordingPercentNeedsMethodNote,
  wordingScoreFromSummaryCounts,
  wordingScoreFromWords,
} from '../../resources/js/scripts/teacher/wordingMatchScore.js'

const words = [
  { ayah: 1, status: 'correct', text: 'a' },
  { ayah: 1, status: 'correct', text: 'b' },
  { ayah: 1, status: 'partial', text: 'c' },
  { ayah: 1, status: 'wrong', text: 'd' },
  { ayah: 1, status: 'pending', text: 'e' },
  { ayah: 1, status: 'extra', text: 'z' },
]

assert.deepEqual(wordingScoreFromWords(words), { matched: 2, evaluated: 4, percent: 50 })

const summary = playbackSummary(words.filter((word) => word.status !== 'pending' && word.status !== 'extra'))
assert.deepEqual(summary.wording, { matched: 2, evaluated: 4, percent: 50 })

const merged = mergeStoredWordingPercent(wordingScoreFromSummaryCounts({ correct: 26, uncertain: 2, flagged: 0, skipped: 1 }), 91)
assert.equal(merged.matched, 26)
assert.equal(merged.evaluated, 29)
assert.equal(merged.percent, 91)
assert.equal(wordingPercentNeedsMethodNote(merged), true)
assert.equal(wordingPercentNeedsMethodNote({ matched: 9, evaluated: 10, percent: 90 }), false)

console.log('teacher-wording-match-score.test.mjs: ok')