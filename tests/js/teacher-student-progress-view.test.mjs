import assert from 'node:assert/strict'
import test from 'node:test'
import {
  TEACHER_PROGRESS_DEFAULT_WINDOW,
  composeTeacherProgressView,
  filterWordingPassagesByKey,
  listWordingPassageOptions,
  recitationChart,
  teacherProgressAnswer,
  teacherProgressStatusDetail,
  teacherProgressStatusLabel,
  teacherProgressStatusTone,
  teacherProgressVerdictFacts,
  teacherProgressWindowRange,
  teacherProgressSummaryStrip,
  teacherProgressRevisionRows,
  teacherProgressAssessmentGroups,
  teacherProgressChartMeta,
  weakPassagesForDisplay,
} from '../../resources/js/scripts/teacher/teacherStudentProgressView.js'
import { primaryRecitationImprovementPassage } from '../../resources/js/scripts/dashboard/studentProgressView.js'

const t = (key, params = {}) => {
  if (key === 'teacher.progress_passage_ayahs' && params.surah) {
    return `${params.surah} · ${params.start}–${params.end}`
  }
  if (key === 'teacher.progress_passage_ayah' && params.surah) {
    return `${params.surah} · ${params.n}`
  }
  if (key === 'teacher.progress_ayah' && params.n) return `Ayah ${params.n}`
  if (key === 'teacher.progress_ayahs' && params.start) return `Ayahs ${params.start}–${params.end}`
  if (key === 'teacher.progress_revision_readings' && params.n) return `${params.n} times`
  if (key === 'teacher.progress_revision_last' && params.when) return `Last ${params.when}`
  if (key === 'teacher.progress_reviewed_count' && params.n) return `${params.n} reviewed`
  return key
}

test('default progress window is 30-day month', () => {
  assert.equal(TEACHER_PROGRESS_DEFAULT_WINDOW, 'month')
  const range = teacherProgressWindowRange('month')
  assert.equal(range.days, 30)
  assert.match(range.from, /^\d{4}-\d{2}-\d{2}$/)
  assert.match(range.to, /^\d{4}-\d{2}-\d{2}$/)
})

test('progress window supports 1, 7, 30 and 90 days', () => {
  assert.equal(teacherProgressWindowRange('day').days, 1)
  assert.equal(teacherProgressWindowRange('week').days, 7)
  assert.equal(teacherProgressWindowRange('month').days, 30)
  assert.equal(teacherProgressWindowRange('quarter').days, 90)
})

test('summary strip shows no-data text instead of zero progress', () => {
  const rows = teacherProgressSummaryStrip(t, { period: { tasks: { due: 0, completed: 0 } }, report: { attendance: { total: 0 } } })
  assert.deepEqual(rows.map((row) => row.value), ['teacher.progress_no_data', 'teacher.progress_no_data', 'teacher.progress_no_data'])
})

test('summary wording hint keeps passage and date without repeating reviewed', () => {
  const rows = teacherProgressSummaryStrip(t, {
    period: {
      tasks: { due: 4, completed: 4 },
      latest_reviewed_wording: {
        percent: 94,
        at: '26 Dec',
        label: 'Al-Fatihah · 1–7',
        ayah_start: 1,
        ayah_end: 7,
      },
    },
    report: { attendance: { total: 21, present: 21 } },
    formatWhen: (value) => value,
  })
  assert.equal(rows[2].value, '94%')
  assert.equal(rows[2].hint, 'Al-Fatihah · Ayahs 1–7 · 26 Dec')
  assert.equal(rows[2].reviewed, true)
})

test('revision rows keep evidence count and linked assessment', () => {
  const rows = teacherProgressRevisionRows(t, [{
    id: 'word:112:1:0:mismatch',
    label: 'Al-Ikhlas · 1',
    count: 2,
    last_at: '2026-12-02',
    last_attempt_id: 44,
    surah_number: 112,
    ayah: 1,
    source: 'teacher_reviewed_wording',
  }], (value) => value)
  assert.equal(rows.length, 1)
  assert.equal(rows[0].attempt_id, 44)
  assert.equal(rows[0].count, 2)
  assert.equal(rows[0].ayah_end, 1)
  assert.equal(teacherProgressRevisionRows(t, [{ id: 'once', count: 1 }]).length, 0)
  const passage = teacherProgressRevisionRows(t, [{
    id: 'passage:1:1:7:memorisation',
    label: 'Al-Fatihah 1–7',
    count: 2,
    last_attempt_id: 960,
    surah_number: 1,
    ayah: 1,
    ayah_start: 1,
    ayah_end: 7,
    category: 'memorisation',
    source: 'teacher',
  }])
  assert.equal(passage[0].ayah_start, 1)
  assert.equal(passage[0].ayah_end, 7)
  assert.equal(passage[0].evidence, 'teacher.assessment_memorisation')
  assert.equal(passage[0].label, 'Al-Fatihah · Ayahs 1–7')
  assert.match(passage[0].meta, /teacher.assessment_memorisation/)
  assert.equal(rows[0].label, 'Al-Ikhlas · Ayah 1')
  assert.match(rows[0].meta, /2 times/)
})

test('recent assessments keep a shared passage once and stay newest first', () => {
  const groups = teacherProgressAssessmentGroups(t, [
    { attempt_id: 1, percent: 76, at: '2026-12-05', label: 'Al-Fatiha · 1–7', ayah_start: 1, ayah_end: 7, status: 'reviewed' },
    { attempt_id: 4, percent: 94, at: '2026-12-26', label: 'Al-Fatiha · 1–7', ayah_start: 1, ayah_end: 7, status: 'reviewed' },
    { attempt_id: 3, percent: 90, at: '2026-12-19', label: 'Al-Fatiha · 1–7', ayah_start: 1, ayah_end: 7, status: 'reviewed' },
  ], (value) => value)
  assert.equal(groups.length, 1)
  assert.equal(groups[0].shared, true)
  assert.equal(groups[0].passage, 'Al-Fatiha · Ayahs 1–7')
  assert.deepEqual(groups[0].rows.map((row) => row.percent), [94, 90, 76])
})

test('mixed assessment passages stay explicit per group', () => {
  const groups = teacherProgressAssessmentGroups(t, [
    { attempt_id: 2, percent: 88, at: '2026-12-20', label: 'Al-Ikhlas · 1–4', ayah_start: 1, ayah_end: 4, status: 'reviewed' },
    { attempt_id: 1, percent: 80, at: '2026-12-10', label: 'Al-Fatiha · 1–7', ayah_start: 1, ayah_end: 7, status: 'reviewed' },
  ], (value) => value)
  assert.equal(groups.length, 2)
  assert.equal(groups[0].shared, false)
  assert.match(groups[0].passage, /Ikhlas/)
  assert.match(groups[1].passage, /Fatiha/)
})

test('chart empty states distinguish none, one reading, and incomparable passages', () => {
  assert.equal(teacherProgressChartMeta(t, { sample_count: 0 }, { coords: [] }, null).empty, 'teacher.progress_chart_not_assessed')
  const emptyView = composeTeacherProgressView({
    hifz: { wording_match: { sample_count: 0, passages: [] } },
    period: { wording: { sample_count: 0, passages: [] } },
    t,
    formatWhen: (value) => value,
  })
  assert.equal(emptyView.chartEmptyTitle, 'teacher.progress_chart_empty_title')
  assert.equal(emptyView.revisionEmptyTitle, 'teacher.progress_revision_insufficient_title')
  assert.equal(emptyView.assessmentsEmptyTitle, 'teacher.progress_assessments_empty_title')
  const one = teacherProgressChartMeta(t, { sample_count: 1 }, { coords: [] }, { percent: 81 })
  assert.equal(one.oneScore, 81)
  assert.equal(one.empty, 'teacher.progress_chart_one_reading')
  assert.equal(
    teacherProgressChartMeta(t, { sample_count: 3, comparable_passages: 0 }, { coords: [] }, { percent: 81 }).empty,
    'teacher.progress_chart_insufficient',
  )
})

test('progress status maps on_track to consistent label key', () => {
  assert.equal(
    teacherProgressStatusLabel(t, { key: 'on_track' }),
    'teacher.progress_status_consistent',
  )
  assert.equal(
    teacherProgressStatusLabel(t, { key: 'insufficient_evidence' }),
    'teacher.progress_status_not_assessed',
  )
})

test('weak passages require minimum teacher evidence', () => {
  const rows = weakPassagesForDisplay([
    { id: 1, count: 1 },
    { id: 2, count: 2 },
  ])
  assert.equal(rows.length, 1)
  assert.equal(rows[0].id, 2)
})

test('status detail does not repeat the status label', () => {
  const detail = teacherProgressStatusDetail(t, { key: 'on_track' }, () => '', null)
  assert.equal(detail, 'teacher.progress_status_from_reviews')
  assert.doesNotMatch(detail, /consistent/i)
})

test('progress view omits empty metrics and keeps wording separate', () => {
  const view = composeTeacherProgressView({
    hifz: {
      coverage: { learning_ayahs: 0, new_memorisation: { items: [] }, recent_revision: { items: [], ayahs: 0 }, older_revision: { items: [], ayahs: 0 } },
      validated_memorisation: { validated_ayahs: 0, ranges: { items: [] } },
      wording_match: { comparable_passages: 0, passages: [] },
      weak_passages: [{ id: 1, count: 1, label: 'skip' }],
    },
    period: {
      newly_validated_ayahs: 0,
      revision: { reviewed_ayahs: 0, memorised_ayahs: 12, percent: 0 },
      corrected_mistakes: [],
      wording: { comparable_passages: 0, passages: [] },
    },
    learningStatus: { key: 'insufficient_evidence' },
    t,
    formatWhen: (value) => value,
  })
  assert.equal(view.recordRows.length, 0)
  assert.equal(view.recordQuiet, 'teacher.progress_record_empty')
  assert.equal(view.windowRows.length, 0)
  assert.equal(view.windowQuiet, 'teacher.progress_window_quiet')
  assert.equal(view.weakRows.length, 0)
  assert.equal(view.wordingQuiet, 'teacher.progress_evidence_wording_empty')
})

test('empty period payload does not fall back to all-time wording', () => {
  const view = composeTeacherProgressView({
    hifz: {
      wording_match: {
        sample_count: 3,
        comparable_passages: 1,
        passages: [{ key: '1|1|7', label: 'Al-Fatihah', checks: 3, first: 65, latest: 65, scores: [{ value: 65 }, { value: 92 }, { value: 65 }] }],
      },
      weak_passages: [{ id: 'old', count: 4, label: 'Old' }],
    },
    period: {},
    t,
    formatWhen: (value) => value,
  })
  assert.equal(view.chart.coords.length, 0)
  assert.equal(view.revisionRows.length, 0)
  assert.equal(view.chartMeta.sampleCount, 0)
})

test('progress view shows teacher-confirmed window evidence only', () => {
  const view = composeTeacherProgressView({
    hifz: {
      coverage: {
        learning_ayahs: 2,
        new_memorisation: { items: [{ surah_name: 'Al-Ikhlas', ayah_start: 1, ayah_end: 2 }], omitted: 0 },
        recent_revision: { items: [], ayahs: 0 },
        older_revision: { items: [], ayahs: 0 },
      },
      validated_memorisation: {
        validated_ayahs: 4,
        last_validated_at: '2026-12-01',
        ranges: { items: [{ surah_name: 'Al-Fatiha', ayah_start: 1, ayah_end: 4 }], omitted: 0 },
      },
    },
    period: {
      newly_validated_ayahs: 4,
      revision: { reviewed_ayahs: 2, memorised_ayahs: 10, percent: 20 },
      corrected_mistakes: [{ id: 9, label: 'Al-Ikhlas · 1', at: '2026-12-02' }],
    },
    learningStatus: { key: 'improving' },
    t,
    formatWhen: (value) => value,
  })
  assert.deepEqual(view.windowRows.map((row) => row.key), ['validated', 'revision', 'corrected'])
  assert.equal(view.recordRows[0].key, 'validated')
  assert.equal(view.recordRows[1].key, 'learning')
  assert.match(view.recordRows[0].value, /Al-Fatiha/)
})

test('improving review status does not hide a falling recitation score', () => {
  assert.equal(teacherProgressStatusTone({ key: 'improving' }), 'good')
  const falling = teacherProgressAnswer(t, { key: 'improving' }, [
    { direction: 'steady', first: 82, latest: 80, delta: -2 },
  ])
  assert.equal(falling.trend, 'down')
  assert.equal(falling.headline, 'teacher.progress_answer_down')
  assert.equal(falling.detail, 'teacher.progress_answer_down_detail_conflict')
  assert.equal(falling.action, 'teacher.progress_answer_down_action')
  assert.equal(falling.conflict, '')
  const view = composeTeacherProgressView({
    hifz: {
      coverage: { learning_ayahs: 0, new_memorisation: { items: [] }, recent_revision: { items: [], ayahs: 0 }, older_revision: { items: [], ayahs: 0 } },
      validated_memorisation: { validated_ayahs: 0, ranges: { items: [] } },
    },
    period: {
      newly_validated_ayahs: 0,
      revision: { reviewed_ayahs: 0, memorised_ayahs: 0, percent: 0 },
      corrected_mistakes: [],
      wording: {
        comparable_passages: 1,
        passages: [{ label: 'Al-Fatihah · 1-7', direction: 'steady', first: 82, latest: 80, delta: -2, checks: 5 }],
      },
    },
    learningStatus: { key: 'improving' },
    t,
    formatWhen: (value) => value,
  })
  assert.equal(view.answer.trend, 'down')
  assert.equal(view.answer.headline, 'teacher.progress_answer_down')
  assert.equal(view.statusLabel, 'teacher.performance_status_improving')
  assert.equal(view.verdictFacts.map((row) => row.key).join(','), 'change')
  assert.equal(view.verdictFacts[0].value, '82% → 80%')
  assert.equal(view.verdictFacts[0].tone, 'attention')
  assert.deepEqual(view.verdictFacts[0].parts?.map((part) => part.tone), ['muted', '', 'attention'])
  const facts = teacherProgressVerdictFacts(t, falling)
  assert.equal(facts.length, 1)
  assert.equal(facts[0].key, 'change')
  assert.equal(view.cards.map((card) => card.key).join(','), 'mistakes,new,revision')
  assert.equal(view.chart.coords.length, 2)
  assert.equal(view.wordingRows[0].changeLabel, 'teacher.progress_score_down')
  assert.equal(view.wordingRows[0].meter, 80)
})

test('chart follows before-and-after comparable group when present', () => {
  const comparableKey = '67|1|10|practice|memorising|align-v1|words-v1'
  const otherKey = '67|1|10|practice|memorising|align-v2|words-v2'
  const passages = [
    {
      key: otherKey,
      label: 'Al-Mulk · 1–10',
      direction: 'up',
      first: 70,
      latest: 95,
      delta: 25,
      checks: 3,
      scores: [
        { value: 70, at: '2026-12-01T10:00:00Z' },
        { value: 88, at: '2026-12-07T10:00:00Z' },
        { value: 95, at: '2026-12-08T10:00:00Z' },
      ],
    },
    {
      key: comparableKey,
      label: 'Al-Mulk · 1–10',
      direction: 'up',
      first: 72,
      latest: 80,
      delta: 8,
      checks: 2,
      scores: [
        { value: 72, at: '2026-11-20T10:00:00Z' },
        { value: 80, at: '2026-12-02T10:00:00Z' },
      ],
    },
  ]
  const improvementPassages = [{
    key: comparableKey,
    label: 'Al-Mulk · 1–10',
    status: 'comparable',
    baseline_at: '2026-11-20T10:00:00Z',
    latest_at: '2026-12-02T10:00:00Z',
    baseline: { attempt_id: 1, at: '2026-11-20T10:00:00Z', audio: { available: false } },
    latest: { attempt_id: 2, at: '2026-12-02T10:00:00Z', audio: { available: false }, attempt_id: 2 },
    wording: { comparison: 'counts_only', baseline_mistakes: 2, latest_mistakes: 1, delta: -1 },
  }]
  assert.equal(primaryRecitationImprovementPassage(improvementPassages)?.key, comparableKey)
  const view = composeTeacherProgressView({
    hifz: { coverage: { learning_ayahs: 0, new_memorisation: { items: [] }, recent_revision: { items: [], ayahs: 0 }, older_revision: { items: [], ayahs: 0 } }, validated_memorisation: { validated_ayahs: 0, ranges: { items: [] } } },
    period: { newly_validated_ayahs: 0, revision: { reviewed_ayahs: 0, memorised_ayahs: 0, percent: 0 }, corrected_mistakes: [], wording: { comparable_passages: 2, passages } },
    learningStatus: { key: 'on_track' },
    improvementPassages,
    t,
    formatWhen: (value) => value,
  })
  assert.equal(view.chart.coords.length, 2)
  assert.equal(view.chart.points[1].value, 80)
  assert.match(view.chart.label, /Mulk/)
})

test('progress view can focus a single recitation passage', () => {
  const passages = [
    { label: 'Al-Ikhlas · 1–4', direction: 'up', first: 70, latest: 86, delta: 16, checks: 4 },
    { label: 'Al-Fatihah · 1–7', direction: 'down', first: 88, latest: 80, delta: -8, checks: 5 },
  ]
  const options = listWordingPassageOptions(t, passages)
  assert.equal(options.length, 2)
  const focusedKey = options[1].key
  const filtered = filterWordingPassagesByKey(passages, focusedKey, t)
  assert.equal(filtered.length, 1)
  assert.equal(filtered[0].label, 'Al-Fatihah · 1–7')
  const chart = recitationChart(filtered)
  assert.equal(chart.label, 'Al-Fatihah · 1–7')
  const view = composeTeacherProgressView({
    hifz: {
      coverage: { learning_ayahs: 0, new_memorisation: { items: [] }, recent_revision: { items: [], ayahs: 0 }, older_revision: { items: [], ayahs: 0 } },
      validated_memorisation: { validated_ayahs: 0, ranges: { items: [] } },
    },
    period: {
      newly_validated_ayahs: 0,
      revision: { reviewed_ayahs: 0, memorised_ayahs: 0, percent: 0 },
      corrected_mistakes: [],
      wording: { comparable_passages: 2, passages },
    },
    learningStatus: { key: 'on_track' },
    selectedPassageKey: focusedKey,
    t,
    formatWhen: (value) => value,
  })
  assert.equal(view.answer.trend, 'down')
  assert.equal(view.chart.label, 'Al-Fatihah · 1–7')
  assert.equal(view.wordingRows.length, 1)
})