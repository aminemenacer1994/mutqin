import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  buildAssessmentProvenanceLine,
  buildLearningTargetRows,
  buildNeedsPracticeRows,
  buildPerformanceOverviewCards,
  buildTrackRows,
  performanceComparisonLine,
} from '../../resources/js/scripts/dashboard/studentLearnerPerformanceView.js'

const dashboard = readFileSync(new URL('../../resources/js/views/Dashboard.vue', import.meta.url), 'utf8')
const learning = readFileSync(new URL('../../resources/js/scripts/api/learning.js', import.meta.url), 'utf8')

assert.doesNotMatch(dashboard, /data-testid="student-performance-overview"/, 'The separate overview was removed in the three-section Progress layout')
assert.match(dashboard, /student-progress__zone--assignments/)
assert.match(dashboard, /progressPerformanceCompareLine/)
assert.match(dashboard, /ParentSimpleBarChart/)
assert.match(dashboard, /progress_corrected_mistakes/)
assert.match(dashboard, /progressPerformanceTargets/)
assert.match(dashboard, /progressPerformanceNeedsPractice/)
assert.match(dashboard, /student-progress__custom-range/)
assert.match(learning, /window === 'custom' \? 'custom'/)

const t = (key, params = {}) => {
  let out = key
  Object.entries(params).forEach(([name, value]) => {
    out = out.replace(`{${name}}`, String(value))
  })
  return out
}

const cards = buildPerformanceOverviewCards(t, {
  overview: {
    ai_word_match_average: 82,
    teacher_tajweed_average: 4,
    homework_completion_percent: 50,
    revision_consistency: 70,
    attendance_rate_percent: 90,
    missing_data: { wording: false, teacher_tajweed: false, attendance: false },
  },
})
assert.equal(cards.length, 5)
assert.equal(cards[0].value, '82%')

const tracks = buildTrackRows(t, {
  sabaq: { assigned: 2, completed: 1, completion_percent: 50 },
  sabqi: { assigned: 0, completed: 0 },
  manzil: { assigned: 1, completed: 1, completion_percent: 100 },
})
assert.equal(tracks[0].value, '1/2')

const line = performanceComparisonLine(t, { comparable: true, direction: 'improving' })
assert.equal(line, 'dashboard.progress_performance_compare_improving')

const targets = buildLearningTargetRows({
  revision_recommendations: ['Al-Fatiha 1–7'],
  learning_plans: [{ id: 1, title: 'Week plan', items: [{ id: 2, label: 'Review Juz 1' }] }],
})
assert.equal(targets.length, 2)

const needs = buildNeedsPracticeRows([
  { kind: 'weak_passage', label: '2:255' },
  { kind: 'recurring_mistake', label: '18:10' },
])
assert.equal(needs.length, 2)

const assessmentLine = buildAssessmentProvenanceLine(t, {
  teacher_verified: { count: 2, average_tajweed: 4.5 },
})
assert.equal(assessmentLine, 'dashboard.progress_performance_assessments_split')

console.log('phase3-student-learner-performance.test.mjs: ok')