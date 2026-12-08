import assert from 'node:assert/strict'
import {
  SCORE_HIGH,
  SCORE_LOW,
  scoreBadgeTone,
  teacherStatusToneFromDisplay,
  hifzCategoryTone,
  normalizeDueTone,
  countDisplayTone,
} from '../../resources/js/scripts/teacher/statusSemantic.js'

assert.equal(SCORE_HIGH, 85)
assert.equal(SCORE_LOW, 70)

assert.equal(scoreBadgeTone(90), 'good')
assert.equal(scoreBadgeTone(85), 'focus')
assert.equal(scoreBadgeTone(70), 'focus')
assert.equal(scoreBadgeTone(69), 'revision')
assert.equal(scoreBadgeTone(null), 'muted')

assert.equal(teacherStatusToneFromDisplay('DONE'), 'good')
assert.equal(teacherStatusToneFromDisplay('OVERDUE'), 'danger')
assert.equal(teacherStatusToneFromDisplay('IN_PROGRESS'), 'info')
assert.equal(teacherStatusToneFromDisplay('WAITING_REVIEW'), 'attention')
assert.equal(teacherStatusToneFromDisplay('NOT_STARTED'), 'muted')

assert.equal(normalizeDueTone('danger'), 'muted')
assert.equal(normalizeDueTone('warning'), 'attention')
assert.equal(normalizeDueTone('warn'), 'attention')
assert.equal(normalizeDueTone('neutral'), 'muted')

assert.equal(hifzCategoryTone('sabqi'), 'focus')
assert.equal(hifzCategoryTone('sabaq'), 'focus-purple')
assert.equal(hifzCategoryTone('manzil'), 'focus-purple')

assert.equal(countDisplayTone('danger', 0), 'muted')
assert.equal(countDisplayTone('danger', 0, 'neutral'), 'neutral')
assert.equal(countDisplayTone('warn', 3), 'warn')
assert.equal(countDisplayTone('good', null), 'muted')
assert.equal(countDisplayTone('danger', '—'), 'muted')

console.log('status-semantic.test.mjs: ok')
