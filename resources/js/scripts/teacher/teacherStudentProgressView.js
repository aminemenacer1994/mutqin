import {
  inclusiveCalendarDays,
  mapWordingPassageRows,
  primaryRecitationImprovementPassage,
  wordingTrendSummary,
} from '../dashboard/studentProgressView.js'

export { mapWordingPassageRows, wordingTrendSummary }

export const TEACHER_PROGRESS_DEFAULT_WINDOW = 'month'

export const TEACHER_PROGRESS_WINDOW_DAYS = Object.freeze({
  week: 7,
  month: 30,
})

const PROGRESS_STATUS_LABEL_KEYS = Object.freeze({
  on_track: 'teacher.progress_status_consistent',
  improving: 'teacher.performance_status_improving',
  requires_support: 'teacher.performance_status_support',
  behind_plan: 'teacher.performance_status_behind_plan',
  insufficient_evidence: 'teacher.progress_status_not_assessed',
})

/** Inclusive calendar window ending today (local date). */
export function teacherProgressWindowRange(window = TEACHER_PROGRESS_DEFAULT_WINDOW) {
  const days = TEACHER_PROGRESS_WINDOW_DAYS[window === 'week' ? 'week' : 'month'] ?? 30
  const end = new Date()
  const start = new Date(end)
  start.setDate(start.getDate() - (days - 1))
  const iso = (date) => {
    const y = date.getFullYear()
    const m = String(date.getMonth() + 1).padStart(2, '0')
    const d = String(date.getDate()).padStart(2, '0')
    return `${y}-${m}-${d}`
  }
  return { window: window === 'week' ? 'week' : 'month', days, from: iso(start), to: iso(end) }
}

export function teacherProgressScopeLabel(t, window) {
  const days = TEACHER_PROGRESS_WINDOW_DAYS[window === 'week' ? 'week' : 'month'] ?? 30
  return t('teacher.metric_scope_days', { days })
}

export function teacherProgressStatusLabel(t, status) {
  const key = String(status?.key || 'insufficient_evidence')
  const labelKey = PROGRESS_STATUS_LABEL_KEYS[key] || PROGRESS_STATUS_LABEL_KEYS.insufficient_evidence
  return t(labelKey)
}

export function teacherProgressStatusTone(status) {
  const key = String(status?.key || 'insufficient_evidence')
  switch (key) {
    case 'on_track':
    case 'improving':
      return 'good'
    case 'requires_support':
      return 'attention'
    case 'behind_plan':
      return 'revision'
    default:
      return 'muted'
  }
}

/** Supporting line under the status. Does not repeat the status label or raw engine copy. */
export function teacherProgressStatusDetail(t, status, formatWhen, lastAssessment) {
  const assessedAt = lastAssessment?.assessed_at || null
  if (assessedAt && typeof formatWhen === 'function') {
    return t('teacher.progress_last_assessed', { when: formatWhen(assessedAt) })
  }
  if (!status?.key || status.key === 'insufficient_evidence') {
    return t('teacher.progress_status_not_assessed_help')
  }
  return t('teacher.progress_status_from_reviews')
}

export function teacherProgressStatusSummary(t, status, formatWhen, lastAssessment) {
  return [teacherProgressStatusLabel(t, status), teacherProgressStatusDetail(t, status, formatWhen, lastAssessment)]
    .filter(Boolean)
    .join(' · ')
}

export function teacherWordingSummary(t, wording, scopeLabel) {
  const base = wordingTrendSummary(t, wording)
  if (!wording?.comparable_passages) return base
  return scopeLabel ? `${base} · ${scopeLabel}` : base
}

export function periodDaysFromReport(period) {
  if (!period?.from || !period?.to) return null
  return inclusiveCalendarDays(period.from, period.to)
}

export function mergePeriodHifz(baseHifz, periodPayload) {
  if (!periodPayload || typeof periodPayload !== 'object') return null
  return {
    ...periodPayload,
    wording_match: periodPayload.wording || periodPayload.wording_match || null,
  }
}

export function weakPassagesForDisplay(passages, minEvidence = 2) {
  return (Array.isArray(passages) ? passages : []).filter((row) => Number(row?.count || 0) >= minEvidence)
}

function rangeLabel(range, t = null) {
  const name = range?.surah_name || ''
  const start = Number(range?.ayah_start)
  const end = Number(range?.ayah_end)
  if (!name && !Number.isFinite(start)) return ''
  if (typeof t === 'function' && Number.isFinite(start)) {
    if (Number.isFinite(end) && end > start) return t('teacher.progress_passage_ayahs', { surah: name, start, end })
    return t('teacher.progress_passage_ayah', { surah: name, n: start })
  }
  const span = Number.isFinite(start) && Number.isFinite(end) && end > start ? `–${end}` : ''
  const ayah = Number.isFinite(start) ? `${start}${span}` : ''
  return [name, ayah].filter(Boolean).join(' · ')
}

function passageLabelList(bucket, t) {
  return (bucket?.items || []).map((range) => rangeLabel(range, t)).filter(Boolean)
}

function clarifyJoinedPassageLine(line) {
  return String(line || '')
    .replace(/\s+·\s+(\d+)–(\d+)/g, ', ayahs $1–$2')
    .replace(/\s+·\s+(\d+)\b/g, ', ayah $1')
    .trim()
}

export function passageBucketLine(bucket, t) {
  const items = bucket?.items || []
  if (!items.length) return ''
  const shown = items.map((range) => rangeLabel(range, t)).filter(Boolean)
  if (bucket.omitted) shown.push(t('teacher.hifz_ranges_more', { n: bucket.omitted }))
  return shown.join(' · ')
}

function dueRevisionRows(recommendations) {
  const today = new Date()
  const iso = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`
  return (Array.isArray(recommendations) ? recommendations : []).filter((row) => {
    const due = String(row?.due_on || '').slice(0, 10)
    return /^\d{4}-\d{2}-\d{2}$/.test(due) && due <= iso
  })
}

const PROGRESS_PLAIN_KEYS = Object.freeze({
  on_track: 'teacher.progress_plain_consistent',
  improving: 'teacher.progress_plain_improving',
  requires_support: 'teacher.progress_plain_support',
  behind_plan: 'teacher.progress_plain_behind',
  insufficient_evidence: 'teacher.progress_plain_not_assessed',
})

export function plainScoreChange(t, previous, current) {
  const from = Math.round(Number(previous))
  const to = Math.round(Number(current))
  if (!Number.isFinite(from) || !Number.isFinite(to)) return ''
  const points = Math.abs(to - from)
  if (points === 0) return t('teacher.progress_card_same')
  if (to > from && points >= 15) return t('teacher.progress_card_much_better', { n: from })
  if (to > from) return t('teacher.progress_card_better', { n: from })
  if (points >= 15) return t('teacher.progress_card_much_lower', { n: from })
  return t('teacher.progress_card_lower', { n: from })
}

function scoreChangeLabel(t, row) {
  let delta = Number(row?.delta)
  if (!Number.isFinite(delta) && row?.first != null && row?.latest != null) {
    delta = Number(row.latest) - Number(row.first)
  }
  if (!Number.isFinite(delta)) return ''
  const points = Math.abs(Math.round(delta))
  if (points === 0) return t('teacher.progress_score_same')
  if (delta > 0) return t(points === 1 ? 'teacher.progress_score_up_one' : 'teacher.progress_score_up', { n: points })
  return t(points === 1 ? 'teacher.progress_score_down_one' : 'teacher.progress_score_down', { n: points })
}

/** Score trend for one passage: any real drop or gain beats a coarse "steady" label. */
function passageScoreTrend(row) {
  let delta = Number(row?.delta)
  if (!Number.isFinite(delta) && row?.first != null && row?.latest != null) {
    delta = Number(row.latest) - Number(row.first)
  }
  if (Number.isFinite(delta)) {
    if (delta > 0) return 'up'
    if (delta < 0) return 'down'
    return 'steady'
  }
  const direction = String(row?.direction || '')
  if (direction === 'up' || direction === 'down') return direction
  return 'steady'
}

function primaryScoredRow(rows) {
  return [...(Array.isArray(rows) ? rows : [])]
    .filter((row) => row?.first != null && row?.latest != null)
    .sort((a, b) => Number(b?.checks || 0) - Number(a?.checks || 0))[0] || null
}

function scoredDetail(t, trend, row, { conflict = false, statusLabel = '' } = {}) {
  if (!row || trend === 'none' || trend === 'mixed') return ''
  const from = Math.round(Number(row.first))
  const to = Math.round(Number(row.latest))
  if (!Number.isFinite(from) || !Number.isFinite(to)) return ''
  const params = { from, to, status: statusLabel }
  if (conflict && statusLabel) {
    return t(`teacher.progress_answer_${trend}_detail_conflict`, params)
  }
  return t(`teacher.progress_answer_${trend}_detail_scored`, params)
}

/**
 * Answers "are they improving?" from repeat recitation scores.
 * Teacher review status stays a separate fact, so a review label cannot hide a flat or falling score.
 */
export function teacherProgressAnswer(t, status, wordingRows) {
  const rows = (Array.isArray(wordingRows) ? wordingRows : []).filter((row) => row?.first != null && row?.latest != null)
  const up = rows.filter((row) => passageScoreTrend(row) === 'up').length
  const down = rows.filter((row) => passageScoreTrend(row) === 'down').length
  let trend = 'none'
  if (rows.length) {
    if (up > 0 && down === 0) trend = 'up'
    else if (down > 0 && up === 0) trend = 'down'
    else if (up > 0 && down > 0) trend = 'mixed'
    else trend = 'steady'
  }
  const statusKey = String(status?.key || 'insufficient_evidence')
  const statusLabel = t(PROGRESS_STATUS_LABEL_KEYS[statusKey] || PROGRESS_STATUS_LABEL_KEYS.insufficient_evidence)
  const reviewNegative = statusKey === 'requires_support' || statusKey === 'behind_plan'
  const hasConflict = (statusKey === 'improving' && trend !== 'up' && trend !== 'none')
    || (statusKey === 'on_track' && (trend === 'down' || trend === 'mixed'))
    || (reviewNegative && trend === 'up')
  const primary = primaryScoredRow(rows)
  const scoreFrom = primary?.first != null ? Math.round(Number(primary.first)) : null
  const scoreTo = primary?.latest != null ? Math.round(Number(primary.latest)) : null
  const hasScores = Number.isFinite(scoreFrom) && Number.isFinite(scoreTo)
  const canFact = hasScores && trend !== 'mixed' && trend !== 'none'
  const action = canFact ? t(`teacher.progress_answer_${trend}_action`) : ''
  const detailFromScores = scoredDetail(t, trend, primary, {
    conflict: hasConflict,
    statusLabel: hasConflict ? statusLabel : '',
  })
  const detail = canFact
    ? detailFromScores
    : (detailFromScores || t(`teacher.progress_answer_${trend}_detail`))
  return {
    trend,
    headline: t(`teacher.progress_answer_${trend}`),
    detail,
    action,
    passageLabel: primary?.label || '',
    scoreFrom: hasScores ? scoreFrom : null,
    scoreTo: hasScores ? scoreTo : null,
    reviewConflict: hasConflict,
    reviewsPlain: t(PROGRESS_PLAIN_KEYS[statusKey] || PROGRESS_PLAIN_KEYS.insufficient_evidence),
    conflict: hasConflict && !canFact
      ? t('teacher.progress_answer_conflict', { status: statusLabel })
      : '',
  }
}

function verdictToneForTrend(trend) {
  if (trend === 'up') return 'good'
  if (trend === 'down') return 'attention'
  return 'muted'
}

export function teacherProgressVerdictFacts(t, answer) {
  const from = answer?.scoreFrom
  const to = answer?.scoreTo
  if (!Number.isFinite(from) || !Number.isFinite(to)) return []
  const trend = String(answer?.trend || '')
  const toneForTrend = verdictToneForTrend(trend)
  return [
    {
      key: 'change',
      label: t('teacher.progress_fact_change'),
      value: `${from}% → ${to}%`,
      tone: toneForTrend,
      parts: [
        { text: `${from}%`, tone: 'muted' },
        { text: ' → ', tone: '' },
        { text: `${to}%`, tone: toneForTrend },
      ],
    },
  ]
}

function primaryWordingRow(rows) {
  return [...(Array.isArray(rows) ? rows : [])].sort((a, b) => Number(b?.checks || 0) - Number(a?.checks || 0))[0] || null
}

export function teacherProgressCards(t, { period = null, weakCount = 0 } = {}) {
  const mistakes = period ? Number(period.recurring_mistake_count || 0) : Number(weakCount || 0)
  const validated = period ? Number(period.newly_validated_ayahs || 0) : null
  const revision = period?.revision || null
  const reviewed = Number(revision?.reviewed_ayahs || 0)
  const memorised = Number(revision?.memorised_ayahs || 0)
  return [
    {
      key: 'mistakes',
      label: t('teacher.progress_card_mistakes'),
      value: String(Number.isFinite(mistakes) ? mistakes : 0),
      hint: '',
      tone: '',
    },
    {
      key: 'new',
      label: t('teacher.progress_card_new'),
      value: validated == null ? '—' : t('teacher.hifz_ayahs', { n: validated }),
      hint: '',
      tone: '',
    },
    {
      key: 'revision',
      label: t('teacher.progress_card_revision'),
      value: reviewed > 0 && memorised > 0
        ? t('teacher.progress_card_reviewed', { reviewed, memorised })
        : reviewed > 0
          ? t('teacher.hifz_ayahs', { n: reviewed })
          : t('teacher.progress_card_revision_empty'),
      hint: reviewed > 0 && memorised > 0 ? t('teacher.progress_card_revision_hint') : '',
      tone: reviewed > 0 ? '' : 'is-quiet',
    },
  ]
}

const CHART_WIDTH = 640
const CHART_HEIGHT = 188
const CHART_PAD_X = 28
const CHART_PAD_TOP = 24
const CHART_PAD_BOTTOM = 18

function chartY(value) {
  const plotHeight = CHART_HEIGHT - CHART_PAD_TOP - CHART_PAD_BOTTOM
  const clamped = Math.max(0, Math.min(100, Number(value) || 0))
  return Math.round((CHART_PAD_TOP + (1 - clamped / 100) * plotHeight) * 10) / 10
}

export function listWordingPassageOptions(t, passages) {
  return mapWordingPassageRows(t, passages)
    .map((row) => ({ key: row.key, label: row.label }))
    .filter((row) => row.key && row.label)
}

export function filterWordingPassagesByKey(passages, selectedKey, t) {
  if (!selectedKey) return Array.isArray(passages) ? passages : []
  const rows = mapWordingPassageRows(t, passages)
  return (Array.isArray(passages) ? passages : []).filter((passage, index) => rows[index]?.key === selectedKey)
}

export function recitationChart(passages) {
  const empty = {
    label: '',
    width: CHART_WIDTH,
    height: CHART_HEIGHT,
    padX: CHART_PAD_X,
    points: [],
    line: '',
    area: '',
    ticks: [],
    coords: [],
  }
  const rows = (Array.isArray(passages) ? passages : []).map((passage) => {
    const series = Array.isArray(passage?.scores)
      ? passage.scores.filter((score) => Number.isFinite(Number(score?.value)))
      : []
    const points = series.length > 1
      ? series.map((score) => ({ value: Math.round(Number(score.value)), at: score.at || '' }))
      : (passage?.first != null && passage?.latest != null
        ? [
          { value: Math.round(Number(passage.first)), at: passage.first_at || '' },
          { value: Math.round(Number(passage.latest)), at: passage.latest_at || '' },
        ]
        : [])
    return { label: passage?.label || '', points }
  }).filter((row) => row.points.length > 1)
  if (!rows.length) return empty
  const best = rows.length === 1
    ? rows[0]
    : rows.sort((a, b) => b.points.length - a.points.length)[0]
  const plotWidth = CHART_WIDTH - CHART_PAD_X * 2
  const coords = best.points.map((point, index) => {
    const x = best.points.length === 1
      ? CHART_WIDTH / 2
      : CHART_PAD_X + (index / (best.points.length - 1)) * plotWidth
    return { ...point, x: Math.round(x * 10) / 10, y: chartY(point.value) }
  })
  const line = coords.map((point, index) => `${index ? 'L' : 'M'}${point.x},${point.y}`).join(' ')
  const baseline = chartY(0)
  const area = `${line} L${coords[coords.length - 1].x},${baseline} L${coords[0].x},${baseline} Z`
  return {
    label: best.label,
    width: CHART_WIDTH,
    height: CHART_HEIGHT,
    padX: CHART_PAD_X,
    points: best.points,
    line,
    area,
    ticks: [100, 75, 50, 25, 0].map((value) => ({
      value,
      label: `${value}%`,
      y: chartY(value),
    })),
    coords,
  }
}

/**
 * One view model for the teacher Progress tab.
 * Empty metrics are omitted. AI wording stays separate from teacher status.
 */
export function composeTeacherProgressView({
  hifz = {},
  period = null,
  learningStatus = null,
  lastAssessment = null,
  recommendations = [],
  selectedPassageKey = '',
  improvementPassages = null,
  t,
  formatWhen = (value) => value,
} = {}) {
  const coverage = hifz?.coverage || {}
  const validated = hifz?.validated_memorisation || {}
  const lessons = hifz?.lessons || {}
  const next = hifz?.next || null
  const nextLesson = lessons.next || (next?.activity === 'hifz' ? next : null)

  const windowRows = []
  const validatedInWindow = period ? Number(period.newly_validated_ayahs ?? 0) : null
  if (validatedInWindow > 0) {
    const validatedLabel = t('teacher.hifz_ayahs', { n: validatedInWindow })
    windowRows.push({
      key: 'validated',
      label: t('teacher.progress_evidence_validated_period'),
      headline: validatedLabel,
      value: validatedLabel,
      meta: t('teacher.progress_confirmed_by_you'),
    })
  }

  const revision = period?.revision
  const reviewed = Number(revision?.reviewed_ayahs || 0)
  const memorised = Number(revision?.memorised_ayahs || 0)
  if (reviewed > 0 && memorised > 0) {
    windowRows.push({
      key: 'revision',
      label: t('teacher.progress_evidence_revision'),
      headline: t('teacher.progress_revision_count', {
        reviewed,
        memorised,
        percent: revision.percent,
      }),
      value: t('teacher.hifz_revision_rate', {
        reviewed,
        memorised,
        percent: revision.percent,
      }),
      meta: t('teacher.progress_revision_basis'),
    })
  }

  const corrected = Array.isArray(period?.corrected_mistakes) ? period.corrected_mistakes : []
  if (corrected.length) {
    windowRows.push({
      key: 'corrected',
      label: t('teacher.progress_evidence_corrected'),
      headline: t('teacher.progress_corrected_count', { n: corrected.length }),
      value: '',
      meta: t('teacher.progress_confirmed_by_you'),
      items: corrected.map((item) => ({
        id: item.id,
        label: item.label,
        when: item.at ? formatWhen(item.at) : '',
      })),
    })
  }

  const recordRows = []
  const validatedCount = Number(validated.validated_ayahs || 0)
  const validatedLine = passageBucketLine(validated.ranges, t)
  if (validatedCount > 0 || validatedLine) {
    recordRows.push({
      key: 'validated',
      label: t('teacher.hifz_summary_validated'),
      count: validatedCount || null,
      value: validatedLine,
      meta: validated.last_validated_at
        ? t('teacher.hifz_last_validated', { when: formatWhen(validated.last_validated_at) })
        : t('dashboard.progress_teacher_confirmed'),
    })
  }

  const learningLine = passageBucketLine(coverage.new_memorisation, t)
  const learningCount = Number(coverage.learning_ayahs || 0)
  if (learningCount > 0 || learningLine || nextLesson) {
    const meta = []
    if (nextLesson?.due_at) meta.push(t('teacher.task_due_date', { date: formatWhen(nextLesson.due_at) }))
    const active = Number(lessons.upcoming_lessons || 0)
    if (active > 0) meta.push(t('teacher.hifz_active_lessons', { n: active }))
    recordRows.push({
      key: 'learning',
      label: t('teacher.hifz_summary_learning'),
      count: learningCount || null,
      value: learningLine || nextLesson?.label || '',
      meta: meta.join(' · '),
      action: !lessons.next && next ? next : null,
    })
  }

  const due = dueRevisionRows(recommendations)
  const recentLine = passageBucketLine(coverage.recent_revision, t)
  const olderLine = passageBucketLine(coverage.older_revision, t)
  const recentDays = Number(coverage.recent_days || 14)
  if (due.length || recentLine || olderLine) {
    const primary = due[0]
    recordRows.push({
      key: 'revision',
      label: t('teacher.hifz_summary_revision'),
      count: due.length || Number(coverage.recent_revision?.ayahs || 0) + Number(coverage.older_revision?.ayahs || 0) || null,
      value: primary?.label || recentLine || olderLine,
      meta: primary?.due_on
        ? t('teacher.task_due_date', { date: formatWhen(primary.due_on) })
        : (olderLine && !recentLine
          ? t('teacher.hifz_older_help', { days: recentDays })
          : (recentLine ? t('teacher.hifz_recent_help', { days: recentDays }) : '')),
    })
  }

  const wording = period?.wording || hifz?.wording_match || {}
  const allPassages = wording.passages || []
  const trendPassages = selectedPassageKey
    ? filterWordingPassagesByKey(allPassages, selectedPassageKey, t)
    : allPassages
  const chartPassages = trendPassages.length ? trendPassages : allPassages
  const wordingRows = mapWordingPassageRows(t, trendPassages).map((row) => ({
    ...row,
    changeLabel: scoreChangeLabel(t, row),
    meter: row.latest == null ? 0 : Math.max(0, Math.min(100, Math.round(Number(row.latest)))),
  }))
  const answer = teacherProgressAnswer(t, learningStatus, wordingRows)
  const verdictFacts = teacherProgressVerdictFacts(t, answer)
  const primaryForChart = primaryWordingRow(wordingRows)
  const improvementPassage = primaryRecitationImprovementPassage(
  Array.isArray(improvementPassages) ? improvementPassages : (period?.improvement?.passages || []))
  let chartPassageList = chartPassages
  if (!selectedPassageKey && improvementPassage?.key) {
    const narrowed = filterWordingPassagesByKey(allPassages, improvementPassage.key, t)
    if (narrowed.length) chartPassageList = narrowed
  } else if (!selectedPassageKey && allPassages.length > 1 && primaryForChart?.key) {
    const narrowed = filterWordingPassagesByKey(allPassages, primaryForChart.key, t)
    if (narrowed.length) chartPassageList = narrowed
  }
  const learning = recordRows.find((row) => row.key === 'learning')
  const windowQuiet = period && !windowRows.length
  const chart = recitationChart(chartPassageList)

  return {
    statusLabel: teacherProgressStatusLabel(t, learningStatus),
    statusTone: teacherProgressStatusTone(learningStatus),
    statusDetail: teacherProgressStatusDetail(t, learningStatus, formatWhen, lastAssessment),
    statusPlain: answer.reviewsPlain,
    answer,
    verdictFacts,
    cards: teacherProgressCards(t, {
      period,
      weakCount: weakPassagesForDisplay(hifz?.weak_passages).length,
    }),
    chart,
    now: learning?.value || '',
    nowPassages: (() => {
      const fromCoverage = passageLabelList(coverage.new_memorisation, t)
      if (fromCoverage.length) return fromCoverage
      const fallback = clarifyJoinedPassageLine(nextLesson?.label || learning?.value || '')
      return fallback ? [fallback] : []
    })(),
    nowDetail: nextLesson?.due_at
      ? t('teacher.progress_next_lesson_due', { date: formatWhen(nextLesson.due_at) })
      : '',
    attention: [
      ...weakPassagesForDisplay(hifz?.weak_passages).map((item) => ({
        key: `weak-${item.id}`,
        title: item.label,
        detail: t(Number(item.count) === 1 ? 'teacher.weak_spot_short_one' : 'teacher.weak_spot_short', { n: item.count }),
      })),
      ...dueRevisionRows(recommendations).map((row) => ({
        key: `due-${row.id || row.label}`,
        title: row.label,
        detail: row.due_on ? formatWhen(row.due_on) : '',
      })),
    ],
    windowRows,
    windowQuiet: windowQuiet ? t('teacher.progress_window_quiet') : '',
    windowQuietHelp: windowQuiet ? t('teacher.progress_window_quiet_help') : '',
    recordRows,
    recordQuiet: recordRows.length ? '' : t('teacher.progress_record_empty'),
    weakRows: weakPassagesForDisplay(hifz?.weak_passages),
    wordingSummary: teacherWordingSummary(t, wording, ''),
    wordingRows,
    wordingQuiet: wordingRows.length ? '' : t('teacher.progress_evidence_wording_empty'),
    wordingNote: t('teacher.hifz_wording_not_validation'),
  }
}

export function hifzStageRows(coverage, t) {
  const rows = []
  const learning = Number(coverage?.learning_ayahs || 0) || Number(coverage?.new_memorisation?.ayahs || 0)
  if (learning > 0 || (coverage?.new_memorisation?.items || []).length) {
    rows.push({
      key: 'sabaq',
      label: t('teacher.hifz_sabaq'),
      help: t('teacher.hifz_sabaq_help'),
      count: learning,
      bucket: coverage?.new_memorisation,
    })
  }
  const recent = Number(coverage?.recent_revision?.ayahs || 0)
  if (recent > 0 || (coverage?.recent_revision?.items || []).length) {
    rows.push({
      key: 'sabqi',
      label: t('teacher.hifz_sabqi'),
      help: t('teacher.hifz_sabqi_help'),
      count: recent,
      bucket: coverage?.recent_revision,
    })
  }
  const older = Number(coverage?.older_revision?.ayahs || 0)
  if (older > 0 || (coverage?.older_revision?.items || []).length) {
    rows.push({
      key: 'manzil',
      label: t('teacher.hifz_manzil'),
      help: t('teacher.hifz_manzil_help'),
      count: older,
      bucket: coverage?.older_revision,
    })
  }
  return rows
}