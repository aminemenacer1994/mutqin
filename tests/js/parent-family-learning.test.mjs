import test from 'node:test'
import assert from 'node:assert/strict'

import {
  parentAssessmentSummary,
  parentHomeworkStudioRows,
  parentMushafOverlays,
} from '../../resources/js/scripts/parent/homeworkPlayback.js'
import {
  DEFAULT_LEARNING_FILTERS,
  homeworkModalMode,
  reviewWordCategory,
  hasLearningFiltersActive,
  homeworkDetailHasContent,
  homeworkDisplayStatusClass,
  homeworkDisplayStatusKey,
  isLearningRowOverdue,
  passageTitleDirection,
  resetLearningFilters,
  sharedReviewedAssessment,
  learningTermHelp,
  mushafCategoryHelp,
  publishedHomeworkFeedback,
  sortLearningRows,
  visibleAssignmentFeedback,
} from '../../resources/js/scripts/parent/familyLearning.js'

test('hasLearningFiltersActive respects defaults', () => {
  assert.equal(hasLearningFiltersActive(DEFAULT_LEARNING_FILTERS), false)
  assert.equal(hasLearningFiltersActive({ ...DEFAULT_LEARNING_FILTERS, status: 'overdue' }), true)
  assert.equal(hasLearningFiltersActive({ ...DEFAULT_LEARNING_FILTERS, activity: 'hifz' }), true)
  assert.equal(hasLearningFiltersActive({ ...DEFAULT_LEARNING_FILTERS, from: '2026-01-01' }), true)
})

test('resetLearningFilters returns a fresh copy', () => {
  const next = resetLearningFilters()
  next.status = 'completed'
  assert.equal(DEFAULT_LEARNING_FILTERS.status, 'all')
})

test('sortLearningRows lists newest deadlines first', () => {
  const sorted = sortLearningRows([
    { id: 1, display_status: 'in_progress', assignment: { due_at: '2026-12-01T12:00:00Z' } },
    { id: 2, display_status: 'overdue', assignment: { due_at: '2026-10-01T12:00:00Z' } },
    { id: 3, display_status: 'in_progress', assignment: { due_at: '2026-11-01T12:00:00Z' } },
  ])
  assert.deepEqual(sorted.map((row) => row.id), [1, 3, 2])
})

test('isLearningRowOverdue follows display_status', () => {
  assert.equal(isLearningRowOverdue({ display_status: 'overdue' }), true)
  assert.equal(isLearningRowOverdue({ display_status: 'completed' }), false)
})

test('homework status mapping helpers stay stable', () => {
  assert.equal(homeworkDisplayStatusKey('pending'), 'not_started')
  assert.equal(homeworkDisplayStatusKey('awaiting_confirmation'), 'submitted')
  assert.equal(homeworkDisplayStatusClass('awaiting_confirmation'), 'is-submitted')
  assert.equal(homeworkDisplayStatusClass('in_progress'), 'is-wait')
  assert.equal(homeworkDisplayStatusClass('completed'), 'is-ok')
})

test('passageTitleDirection detects Arabic surah names', () => {
  assert.equal(passageTitleDirection('Al-Baqarah'), 'ltr')
  assert.equal(passageTitleDirection('البقرة'), 'rtl')
})

test('visibleAssignmentFeedback hides duplicates shared with reviewed assessment', () => {
  const row = {
    teacher_feedback: 'Steady pace.',
    latest_assessment: { source: 'teacher_reviewed', teacher_note: 'Steady pace.' },
  }
  assert.equal(visibleAssignmentFeedback(row), '')
  assert.ok(sharedReviewedAssessment(row))
})

test('sharedReviewedAssessment ignores automatic checks', () => {
  const row = {
    latest_assessment: { source: 'ai_prediction', word_match_percent: 88, teacher_note: '' },
  }
  assert.equal(sharedReviewedAssessment(row), null)
  assert.equal(homeworkDetailHasContent({ instructions: 'Read aloud.' }), true)
})

test('learning terms explain activity, hifz stage and submitted review in plain language', () => {
  const t = (key) => ({
    'parent.activity_hifz_help': 'Memorisation means learning the passage.',
    'parent.activity_tajweed_help': 'Pronunciation practice is about how the letters should sound.',
    'parent.hifz_sabaq_help': 'Sabaq is the new portion.',
    'parent.hifz_manzil_help': 'Manzil is older revision.',
    'parent.homework_awaiting_confirmation_help': 'Your child submitted this homework.',
    'parent.mushaf_category_makharij_help': 'Makharij is where the letter is pronounced from.',
  }[key] || key)
  const help = learningTermHelp(t, {
    display_status: 'awaiting_confirmation',
    assignment: { activity: 'hifz', hifz_category: 'sabaq' },
  })
  assert.match(help, /Memorisation means/)
  assert.match(help, /Sabaq is/)
  assert.match(help, /submitted this homework/)
  assert.match(mushafCategoryHelp(t, 'makharij'), /where the letter/)
  assert.equal(learningTermHelp(t, { assignment: { activity: 'unknown' } }), '')
  const pronunciation = learningTermHelp(t, { assignment: { activity: 'tajweed', hifz_category: 'manzil' } })
  assert.match(pronunciation, /Pronunciation practice/)
  assert.doesNotMatch(pronunciation, /Manzil/)
})

test('publishedHomeworkFeedback surfaces voice-only published notes', () => {
  const row = {
    published_feedback: { body: '', audio: { available: true, url: '/api/task-messages/9/audio' } },
  }
  assert.deepEqual(publishedHomeworkFeedback(row), row.published_feedback)
  assert.equal(homeworkDetailHasContent(row), true)
})

test('homework modals map each status to its own interaction', () => {
  assert.equal(homeworkModalMode('pending'), 'waiting')
  assert.equal(homeworkModalMode('in_progress'), 'active')
  assert.equal(homeworkModalMode('awaiting_confirmation'), 'submitted')
  assert.equal(homeworkModalMode('completed'), 'reviewed')
  assert.equal(homeworkModalMode('overdue'), 'overdue')
})

test('parent assessment summary prefers stored colour counts', () => {
  const summary = parentAssessmentSummary({
    word_match_percent: 80,
    color_counts: { green: 9, amber: 0, red: 1, black: 0 },
  })
  assert.deepEqual(summary.counts, { correct: 9, uncertain: 0, flagged: 1, skipped: 0 })
  assert.equal(summary.score, 80)
})

test('parent mushaf overlays map recite check words to parent colour tones', () => {
  const map = parentMushafOverlays({
    surah: 112,
    annotations: [],
    reviewWords: [
      { ayah: 1, word_index: 2, visual_status: 'green', status: 'correct' },
      { ayah: 2, word_index: 0, visual_status: 'red', status: 'wrong' },
    ],
  })
  assert.equal(map['112:1:3']?.category, 'matched')
  assert.equal(map['112:2:1']?.category, 'flagged')
  assert.equal(map['112:1:3']?.source, 'ai_word_match')
})

test('parent studio rows keep only passage homework', () => {
  const rows = parentHomeworkStudioRows([
    { id: 1, assignment: { surah_number: 1, ayah_start: 1 } },
    { id: 2, assignment: { surah_number: 0, ayah_start: 0 } },
  ])
  assert.deepEqual(rows.map((row) => row.id), [1])
})

test('review word colours follow the recitation check', () => {
  assert.equal(reviewWordCategory({ visual_status: 'green', status: 'correct' }), 'matched')
  assert.equal(reviewWordCategory({ visual_status: 'amber', status: 'uncertain' }), 'uncertain')
  assert.equal(reviewWordCategory({ visual_status: 'red', status: 'wrong' }), 'flagged')
  assert.equal(reviewWordCategory({ visual_status: 'black', status: 'missing' }), 'missing')
})