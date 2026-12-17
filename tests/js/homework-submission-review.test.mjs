import assert from 'node:assert/strict'
import test from 'node:test'
import {
  homeworkSubmissionReviewMedia,
  submissionWordingScore,
} from '../../resources/js/scripts/teacher/homeworkSubmissionReview.js'

test('homeworkSubmissionReviewMedia returns audio and wording percent from evidence', () => {
  const media = homeworkSubmissionReviewMedia({
    evidence: {
      audio: { available: true, url: '/audio.webm', duration_ms: 12000 },
      words: [
        { type: 'WORD', status: 'correct' },
        { type: 'WORD', status: 'correct' },
        { type: 'WORD', status: 'incorrect' },
      ],
    },
    last_attempt: { accuracy_percent: 96 },
  })

  assert.equal(media.audio.url, '/audio.webm')
  assert.equal(media.score.percent, 96)
})

test('submissionWordingScore falls back to stored accuracy when word evidence is missing', () => {
  const score = submissionWordingScore(null, { accuracy_percent: 88 })
  assert.equal(score.percent, 88)
})