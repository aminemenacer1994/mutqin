/**
 * Regression: AI memorisation "Words shown" hide mask must never flash full text
 * across idle → start → listening → stop → processing → result handoff.
 */
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import {
  DIFFICULTY_PERCENTS,
  DEFAULT_DIFFICULTY_PERCENT,
  selectHiddenWordIndexes,
  buildHiddenWordSeed,
  hidePercentForStartingVisibility,
  normaliseDifficultyPercent,
} from '../../resources/js/scripts/memorisationDetection/hiddenWords.js'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const memorisationJs = readFileSync(join(root, 'resources/js/views/Memorisation.js'), 'utf8')
const modalVue = readFileSync(join(root, 'resources/js/components/AiMemorisationDetectionModal.vue'), 'utf8')
const amdCss = readFileSync(join(root, 'resources/js/views/Memorisation.amd.css'), 'utf8')

function extractMethod(source, name) {
  const re = new RegExp(`${name}\\([^)]*\\)\\s*\\{[\\s\\S]*?\\n    \\},`)
  return source.match(re)?.[0] || ''
}

// Hide-percent options include every product choice (incl. 100% hide / 0% shown).
{
  assert.deepEqual([...DIFFICULTY_PERCENTS], [10, 25, 50, 75, 100])
  assert.equal(DEFAULT_DIFFICULTY_PERCENT, 100)
  for (const pct of DIFFICULTY_PERCENTS) {
    assert.equal(normaliseDifficultyPercent(pct), pct)
  }
  assert.equal(normaliseDifficultyPercent(0), 100, '0% shown maps to 100% hidden')
}

// Mask selection stays stable for each percentage across identical seeds.
{
  const wordCount = 40
  for (const difficulty of DIFFICULTY_PERCENTS) {
    const seed = buildHiddenWordSeed({
      sessionId: 'test',
      surahNumber: 1,
      startAyah: 1,
      endAyah: 7,
      difficulty,
      attempt: 0,
    })
    const a = selectHiddenWordIndexes(wordCount, difficulty, seed)
    const b = selectHiddenWordIndexes(wordCount, difficulty, seed)
    assert.deepEqual(a, b, `mask must be deterministic for hide ${difficulty}%`)
    if (difficulty === 100) {
      assert.equal(a.length, wordCount, '100% hide must mask every word')
    } else {
      assert.ok(a.length > 0, `hide ${difficulty}% must hide at least one word`)
      assert.ok(a.length < wordCount || difficulty >= 100)
    }
  }
}

// Builder must not gate masking on the live/recording flag.
{
  const fn = extractMethod(memorisationJs, 'buildAmdMushafHtml')
  assert.match(fn, /const maskOn = !this\.amdPeekActive\b/, 'maskOn must ignore live stage')
  assert.match(
    fn,
    /const hideAllWords = normaliseDifficultyPercent\(this\.amdDifficultyPercent\) === 100/,
    '0% shown must force an all-word mask even if cached indexes are stale',
  )
  assert.match(fn, /const isHiddenTarget = hideAllWords \|\| hiddenSet\.has\(globalIndex\)/)
  assert.doesNotMatch(
    fn,
    /maskOn = !this\.amdPeekActive && live/,
    'mask must not drop when live=false (stop/processing flash)',
  )
  assert.match(
    fn,
    /resolveAmdWordVisual\(statusEntry, true\)/,
    'mask attempt check must use live semantics so pending→omitted cannot unmask',
  )
  assert.match(fn, /const peekThisAyah = /, 'peek must be computed per ayah, not session-wide')
  assert.match(
    fn,
    /shouldMask = \(maskOn \|\| !peekThisAyah\) && isHiddenTarget && !attempted/,
    'peek may unmask the current ayah only',
  )
  assert.match(
    fn,
    /peekThisAyah && isHiddenTarget && !isCorrect \? 'amd-word-peeked'/,
    'peeked class must stay on the current ayah',
  )
}

// Peek CSS must not fill hidden words outside the current ayah.
{
  assert.match(amdCss, /\.amd-mushaf-shell\.is-peeking \.amd-word-peeked\b/)
  assert.doesNotMatch(
    amdCss,
    /\.amd-mushaf-shell\.is-peeking \.amd-word-hidden\b/,
    'peek chrome must not unmask every hidden word in the session',
  )
  assert.doesNotMatch(
    amdCss,
    /\.amd-mushaf-shell\.is-peeking \.recitation-word-notAttempted\b/,
    'peek chrome must not paint every not-attempted word in the session',
  )
}

// Live word patches must remask the previous ayah when peek follows the cursor.
{
  const fn = extractMethod(memorisationJs, 'patchAmdLiveWordStatuses')
  assert.match(
    fn,
    /const hideAllWords = normaliseDifficultyPercent\(this\.amdDifficultyPercent\) === 100/,
    'live patches must preserve the 0%-shown all-word mask',
  )
  assert.match(fn, /const isHiddenTarget = hideAllWords \|\| hiddenSet\.has\(index\)/)
  assert.match(fn, /const peekThisWord = /, 'live peek must be per-word against the current ayah')
  assert.match(
    fn,
    /shouldMask = \(maskOn \|\| !peekThisWord\) && isHiddenTarget && !attempted/,
    'live peek may unmask the current ayah only',
  )
  assert.match(
    fn,
    /peeked: peekThisWord && isHiddenTarget && !isCorrect/,
    'live peeked flag must stay on the current ayah',
  )
}

// Surface sync must keep live mask semantics through endingSoon/processing.
{
  const fn = extractMethod(memorisationJs, 'syncAmdMushafSurface')
  assert.match(fn, /const live = this\.amdStage !== AMD_STAGES\.COMPLETE/)
  assert.doesNotMatch(
    fn,
    /amdEndingSoon/,
    'endingSoon must not force an unmasked result rebuild while the modal is open',
  )
}

// Modal must not force-replace mushaf HTML on every stage change.
{
  assert.doesNotMatch(
    modalVue,
    /stage\(\)\s*\{[\s\S]*?scheduleMushafHtml\(this\.ayahHtml,\s*true\)/,
    'stage watcher must not force a mushaf DOM replace (flash on start/stop)',
  )
  assert.match(
    modalVue,
    /ayahHtml\(\)\s*\{[\s\S]*?scheduleMushafHtml\(this\.ayahHtml,\s*!listening\)/,
    'ayahHtml updates apply immediately when not listening (defer during live STT)',
  )
  assert.match(
    modalVue,
    /keepVisibilityMask/,
    'shell must keep gap/blur mask chrome through processing',
  )
  assert.match(
    modalVue,
    /if \(immediate\)\s*\{\s*apply\(\)/,
    'forced mushaf HTML must apply synchronously (no setTimeout flash frame)',
  )
  assert.match(
    modalVue,
    /mounted\(\)\s*\{[\s\S]*?scheduleMushafHtml\(this\.ayahHtml,\s*true\)/,
    'v-if mount with open=true must seed mushaf HTML (open watcher does not run)',
  )
}

{
  assert.equal(hidePercentForStartingVisibility(100), null)
  assert.equal(hidePercentForStartingVisibility(75), 25)
  assert.equal(hidePercentForStartingVisibility(50), 50)
  assert.equal(hidePercentForStartingVisibility(25), 75)
  assert.equal(hidePercentForStartingVisibility(10), 75)
  const plain = selectHiddenWordIndexes(20, 50, 'priority-seed')
  const prioritised = selectHiddenWordIndexes(20, 50, 'priority-seed', [1, 1, 4, 99])
  assert.equal(prioritised.length, 10)
  assert.ok(prioritised.includes(1))
  assert.ok(prioritised.includes(4))
  assert.ok(!prioritised.includes(99))
  assert.deepEqual(selectHiddenWordIndexes(20, 50, 'priority-seed', [1, 4]), prioritised)
  assert.notDeepEqual(plain, prioritised)
  assert.match(memorisationJs, /adaptiveHidePriorityKeys/)
  assert.match(memorisationJs, /assignmentHidePercent/)
  assert.match(memorisationJs, /teacherAssignmentHidingLock\) \{\s*this\.assignmentHidePercent = next/)
}

console.log('amd-visibility-mask-persistence.test.mjs: ok')
