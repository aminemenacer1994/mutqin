import { metricScopeText, withMetricScope } from '../teacher/homeworkMonitor.js'
import {
  calendarPartsForValue,
  coerceDisplayInstant,
  daysBetweenYmd,
  resolveViewerTimeZone,
} from '../../utils/appDateTime.js'
import { resolveIntlLocale } from '../../utils/i18nFormat.js'

/** Minimum teacher-confirmed weak-spot attempts before we show the ayah. */
export const STUDENT_PROGRESS_WEAK_MIN_EVIDENCE = 2

/** Passages with at least two scored checks before aggregate trend copy is shown. */
export const STUDENT_PROGRESS_WORDING_TREND_MIN_PASSAGES = 2

export const STUDENT_PROGRESS_SECTION_IDS = Object.freeze([
  'dash-progress',
  'progress-memorisation',
  'progress-recitation',
  'progress-feedback',
])

/** Count calendar dates rather than elapsed 24-hour blocks across DST. */
export function inclusiveCalendarDays(from, to) {
  const parse = value => {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value || '').slice(0, 10))
    if (!match) return null
    const day = Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]))
    const date = new Date(day)
    return date.getUTCFullYear() === Number(match[1])
      && date.getUTCMonth() === Number(match[2]) - 1
      && date.getUTCDate() === Number(match[3]) ? day : null
  }
  const start = parse(from)
  const end = parse(to)
  if (start == null || end == null || end < start) return null
  return (end - start) / 86400000 + 1
}

export function progressMetricDisplay(value) {
  if (value == null || value === '') return '—'
  const n = Number(value)
  if (!Number.isFinite(n)) return '—'
  return String(n)
}

export function progressLifetimeMetricValue(metric) {
  if (!metric || typeof metric !== 'object') return null
  if (metric.period_days == null) return metric.value == null ? null : Number(metric.value)
  return null
}

export function progressPeriodMetricValue(metric) {
  if (!metric || typeof metric !== 'object') return null
  if (metric.period_days != null) return metric.value == null ? null : Number(metric.value)
  if (metric.period_value != null) return Number(metric.period_value)
  return null
}

export function mergePracticeMetrics(fallback, practice) {
  const base = fallback && typeof fallback === 'object' ? fallback : {}
  const next = practice && typeof practice === 'object' ? practice : {}
  return { ...base, ...next }
}

/**
 * Overview cards for the progress pane: lifetime memorisation vs period activity.
 */
export function buildProgressOverviewGroups(t, metrics, { periodDays = 30, scopeLabel = '' } = {}) {
  const revised = metrics?.revised || {}
  const recited = metrics?.recited || {}
  const aiChecks = metrics?.ai_checks || {}
  const revisedHint = revised.capped
    ? `${t('dashboard.learning_revised_hint')} ${t('dashboard.learning_capped')}`
    : t('dashboard.learning_revised_hint')
  let recitedHint = Number(recited.repeats || 0) > 0
    ? t('dashboard.learning_repeats', { n: recited.repeats })
    : t('dashboard.learning_recited_hint')
  if (recited.capped) recitedHint = `${recitedHint} ${t('dashboard.learning_capped')}`

  const allTime = metricScopeText(t, 'all')
  const lifetime = [{
    key: 'memorised',
    label: withMetricScope(t('dashboard.progress_memorised_lifetime'), allTime),
    value: progressMetricDisplay(progressLifetimeMetricValue(metrics?.memorised)),
    hint: t('dashboard.progress_memorised_lifetime_hint'),
    icon: 'bi-bookmark-check',
    action: 'hifz',
  }]

  const period = [
    {
      key: 'revised',
      label: withMetricScope(t('dashboard.learning_revised'), scopeLabel),
      value: progressMetricDisplay(progressPeriodMetricValue(revised)),
      hint: revisedHint,
      icon: 'bi-arrow-repeat',
      action: 'revision',
    },
    {
      key: 'recited',
      label: withMetricScope(t('dashboard.learning_recited'), scopeLabel),
      value: progressMetricDisplay(progressPeriodMetricValue(recited)),
      hint: recitedHint,
      icon: 'bi-mic',
      action: 'recitation',
    },
    {
      key: 'ai_checks',
      label: withMetricScope(t('dashboard.progress_ai_checks_period'), scopeLabel),
      value: progressMetricDisplay(
        aiChecks.period_value != null ? Number(aiChecks.period_value) : progressPeriodMetricValue(aiChecks),
      ),
      hint: t('dashboard.progress_ai_checks_period_hint'),
      icon: 'bi-stars',
      action: 'ai',
    },
  ]

  return {
    lifetime,
    period,
    periodLabel: t('dashboard.progress_period_heading', { days: periodDays }),
  }
}

export function wordingTrendSummary(t, wording, { minPassages = STUDENT_PROGRESS_WORDING_TREND_MIN_PASSAGES } = {}) {
  if (!wording || !Number(wording.comparable_passages || 0)) {
    return t('dashboard.progress_recitation_wording_empty')
  }
  const comparable = Number(wording.comparable_passages || 0)
  const direction = String(wording.direction || '')
  if (direction === 'insufficient' || comparable < minPassages) {
    return t('dashboard.progress_recitation_wording_raw', { n: comparable })
  }
  if (['improving', 'slipping', 'mixed'].includes(direction)) {
    return t('dashboard.progress_recitation_wording_summary', {
      n: comparable,
      direction: t(`dashboard.progress_wording_${direction}`),
    })
  }
  return t('dashboard.progress_recitation_wording_raw', { n: comparable })
}

export function filterWeakPassagesForDisplay(passages, minEvidence = STUDENT_PROGRESS_WEAK_MIN_EVIDENCE) {
  return (Array.isArray(passages) ? passages : [])
    .filter((item) => Number(item?.count || 0) >= minEvidence)
}

export function recitationChecksReconciliationNote(t, metrics) {
  const recited = Number(metrics?.recited?.value ?? 0)
  const checks = Number(metrics?.ai_checks?.period_value ?? metrics?.ai_checks?.value ?? 0)
  if (!recited && !checks) return ''
  return checks === 1
    ? t('dashboard.progress_recitation_totals_note_one', { ayahs: recited, checks })
    : t('dashboard.progress_recitation_totals_note', { ayahs: recited, checks })
}

function metricIconClass(icon) {
  if (!icon) return 'bi bi-activity'
  const raw = String(icon)
  return raw.startsWith('bi ') ? raw : `bi ${raw}`
}

/** Flat overview stats for the parent-style compact card grid. */
export function flattenProgressOverviewStats(groups) {
  const mapRow = (metric, scope) => ({
    key: `${scope}-${metric.key}`,
    metricKey: metric.key,
    label: metric.label,
    value: metric.value,
    hint: metric.hint,
    icon: metricIconClass(metric.icon),
    action: metric.action,
    scope,
    empty: metric.value === '—',
  })
  const lifetime = Array.isArray(groups?.lifetime) ? groups.lifetime : []
  const period = Array.isArray(groups?.period) ? groups.period : []
  return [...lifetime.map((row) => mapRow(row, 'lifetime')), ...period.map((row) => mapRow(row, 'period'))]
}

export function progressOverviewLeadLine(t, metrics, { periodDays = 30 } = {}) {
  const revised = progressPeriodMetricValue(metrics?.revised)
  const recited = progressPeriodMetricValue(metrics?.recited)
  const checks = metrics?.ai_checks?.period_value != null
    ? Number(metrics.ai_checks.period_value)
    : progressPeriodMetricValue(metrics?.ai_checks)
  const bits = []
  if (Number.isFinite(revised) && revised > 0) {
    bits.push(t('dashboard.progress_overview_lead_revised', { n: revised }))
  }
  if (Number.isFinite(recited) && recited > 0) {
    bits.push(t('dashboard.progress_overview_lead_recited', { n: recited }))
  }
  if (Number.isFinite(checks) && checks > 0) {
    bits.push(checks === 1
      ? t('dashboard.progress_overview_lead_checks_one')
      : t('dashboard.progress_overview_lead_checks', { n: checks }))
  }
  if (!bits.length) return t('dashboard.progress_overview_lead_quiet', { days: periodDays })
  return t('dashboard.progress_overview_lead', { detail: bits.join(' · '), days: periodDays })
}

const WORDING_DIRECTION_CLASS = Object.freeze({
  up: 'is-improving',
  down: 'is-slipping',
  steady: 'is-steady',
})

/**
 * Submission stamp for a real instant: "17 Dec 2026, 9:15 AM".
 * Returns "" when the value is missing or unparseable.
 */
export function formatRecitationComparisonStamp(value, locale = 'en', timeZone) {
  const instant = coerceDisplayInstant(value)
  if (!instant) return ''
  const tz = resolveViewerTimeZone(timeZone)
  const english = String(locale || 'en').toLowerCase().startsWith('en')
  try {
    const formatted = new Intl.DateTimeFormat(resolveIntlLocale(locale), {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
      timeZone: tz,
      ...(english ? { hour12: true } : {}),
    }).format(instant)
    return formatted
      .replace(/\u202f/g, ' ')
      .replace(/\s+at\s+/i, ', ')
      .replace(/\b(a\.?m\.?|p\.?m\.?)\b/gi, (match) => match.replace(/\./g, '').toUpperCase())
  } catch (_) {
    return ''
  }
}

/** Short date for side-by-side cards, e.g. "21 Nov". */
export function formatRecitationComparisonDateShort(value, locale = 'en', timeZone) {
  const instant = coerceDisplayInstant(value)
  if (!instant) return ''
  const tz = resolveViewerTimeZone(timeZone)
  const now = new Date()
  const showYear = (() => {
    try {
      const y = new Intl.DateTimeFormat(resolveIntlLocale(locale), { year: 'numeric', timeZone: tz }).format(instant)
      const current = new Intl.DateTimeFormat(resolveIntlLocale(locale), { year: 'numeric', timeZone: tz }).format(now)
      return y !== current
    } catch (_) {
      return true
    }
  })()
  try {
    return new Intl.DateTimeFormat(resolveIntlLocale(locale), {
      day: 'numeric',
      month: 'short',
      ...(showYear ? { year: 'numeric' } : {}),
      timeZone: tz,
    }).format(instant).replace(/\u202f/g, ' ')
  } catch (_) {
    return ''
  }
}

/**
 * Calendar days from the earlier recording to the later one in the viewer's timezone.
 * Same calendar day is 0. Missing or reversed instants return null.
 */
export function calendarDaysBetweenRecordings(from, to, timeZone) {
  const start = calendarPartsForValue(from, timeZone)
  const end = calendarPartsForValue(to, timeZone)
  if (!start || !end) return null
  const days = daysBetweenYmd(start, end)
  if (!Number.isInteger(days) || days < 0) return null
  return days
}

function positiveDurationMs(audio) {
  const ms = Number(audio?.duration_ms)
  return Number.isFinite(ms) && ms > 0 ? ms : null
}

function passageSurahName(label) {
  const text = String(label || '').trim()
  if (!text) return ''
  const splitAt = text.lastIndexOf(' · ')
  return (splitAt > 0 ? text.slice(0, splitAt) : text).trim()
}

function passageAyahLabel(t, passage) {
  let start = Number(passage?.ayah_start)
  let end = Number(passage?.ayah_end)
  if (!Number.isFinite(start) || start < 1) {
    const suffix = String(passage?.label || '').split(' · ').pop()
    const match = /^(\d+)(?:[–-](\d+))?$/.exec(String(suffix || '').trim())
    if (!match) return ''
    start = Number(match[1])
    end = match[2] ? Number(match[2]) : start
  }
  if (!Number.isFinite(end) || end < start) end = start
  if (end === start) return t('dashboard.progress_recitation_improvement_ayah', { n: start })
  return t('dashboard.progress_recitation_improvement_ayahs', { start, end })
}

function countsAreComparable(status, wording) {
  return status === 'comparable'
    && wording
    && wording.comparison !== 'unavailable'
    && wording.baseline_mistakes != null
    && wording.latest_mistakes != null
    && wording.delta != null
    && Number.isFinite(Number(wording.delta))
}

function comparisonWhen(t, calendarDays) {
  if (calendarDays == null || !Number.isFinite(calendarDays) || calendarDays < 0) return ''
  if (calendarDays === 0) return t('dashboard.progress_recitation_improvement_when_same_day')
  if (calendarDays === 1) return t('dashboard.progress_recitation_improvement_when_day')
  return t('dashboard.progress_recitation_improvement_when_days', { days: calendarDays })
}

export function recitationImprovementPeriodLabel(t, calendarDays) {
  if (calendarDays == null || !Number.isFinite(calendarDays) || calendarDays < 0) return ''
  if (calendarDays === 0) return t('dashboard.progress_recitation_improvement_period_same_day')
  if (calendarDays === 1) return t('dashboard.progress_recitation_improvement_period_one_day')
  return t('dashboard.progress_recitation_improvement_period_days', { days: calendarDays })
}

export function recitationImprovementDeltaChip(t, delta) {
  if (delta == null || !Number.isFinite(Number(delta))) return ''
  const n = Number(delta)
  if (n === 0) return t('dashboard.progress_recitation_improvement_delta_same')
  if (n < 0) return t('dashboard.progress_recitation_improvement_delta_fewer', { n: Math.abs(n) })
  return t('dashboard.progress_recitation_improvement_delta_more', { n })
}

export function recitationImprovementDifference(t, wording, { calendarDays = null, name = '' } = {}) {
  if (!countsAreComparable('comparable', wording)) return ''
  const delta = Number(wording.delta)
  const n = Math.abs(delta)
  const when = comparisonWhen(t, calendarDays)
  if (delta < 0) {
    const detail = t(n === 1
      ? 'dashboard.progress_recitation_improvement_detail_fewer_one'
      : 'dashboard.progress_recitation_improvement_detail_fewer', { n, when })
    return t('dashboard.progress_recitation_improvement_fewer_sentence', { detail })
  }
  if (delta > 0) {
    const detail = t(n === 1
      ? 'dashboard.progress_recitation_improvement_detail_more_one'
      : 'dashboard.progress_recitation_improvement_detail_more', { n, when })
    const learner = String(name || '').trim()
    if (!learner) return t('dashboard.progress_recitation_improvement_more_sentence_unnamed', { detail })
    return t('dashboard.progress_recitation_improvement_more_sentence', { name: learner, detail })
  }
  return t('dashboard.progress_recitation_improvement_same_sentence', { when })
}

function improvementStatus(t, status, wording) {
  if (status === 'awaiting_another') {
    return {
      tone: 'waiting',
      statusLabel: t('dashboard.progress_recitation_improvement_awaiting'),
    }
  }
  if (!countsAreComparable(status, wording)) {
    return {
      tone: 'unknown',
      statusLabel: t('dashboard.progress_recitation_improvement_insufficient'),
    }
  }
  const delta = Number(wording.delta)
  if (delta < 0) {
    return { tone: 'fewer', statusLabel: t('dashboard.progress_recitation_improvement_status_fewer') }
  }
  if (delta > 0) {
    return { tone: 'more', statusLabel: t('dashboard.progress_recitation_improvement_status_more') }
  }
  return { tone: 'same', statusLabel: t('dashboard.progress_recitation_improvement_status_same') }
}

/** One comparable passage. Later readings win. No passage switcher. */
export function primaryRecitationImprovementPassage(passages) {
  const rows = (Array.isArray(passages) ? passages : []).filter(Boolean)
  if (!rows.length) return null
  const comparable = rows.filter((row) => row.status === 'comparable' || row.status === 'recordings_only')
  const pool = comparable.length ? comparable : rows
  return pool.slice().sort((left, right) => {
    const leftTime = Date.parse(left.latest_at || left.baseline_at || '') || 0
    const rightTime = Date.parse(right.latest_at || right.baseline_at || '') || 0
    return rightTime - leftTime
  })[0]
}

/** Flat before/after rows for Hear the difference. Rows stay collapsed until opened. */
export function mapRecitationImprovementRows(t, passages, {
  locale = 'en',
  timeZone,
  name = '',
} = {}) {
  return (Array.isArray(passages) ? passages : []).map((passage, index) => {
    const wording = passage?.wording || {}
    const baseline = passage?.baseline || {}
    const latest = passage?.latest || {}
    const status = String(passage?.status || 'comparable')
    const comparable = status === 'comparable' || status === 'recordings_only'
    const showCounts = countsAreComparable(status, wording)
    const baselineAt = passage?.baseline_at || baseline.at || null
    const latestAt = comparable ? (passage?.latest_at || latest?.at || null) : null
    const calendarDays = showCounts ? calendarDaysBetweenRecordings(baselineAt, latestAt, timeZone) : null
    const mistakeDelta = showCounts ? Number(wording.delta) : null
    const difference = showCounts
      ? recitationImprovementDifference(t, wording, { calendarDays, name })
      : ''
    const periodLabel = showCounts ? recitationImprovementPeriodLabel(t, calendarDays) : ''
    const deltaChip = showCounts ? recitationImprovementDeltaChip(t, mistakeDelta) : ''
    const { tone, statusLabel } = improvementStatus(t, status, wording)
    const surahName = passageSurahName(passage?.label)
    const baselineAudio = baseline.audio?.available ? baseline.audio.url : ''
    const latestAudio = comparable && latest?.audio?.available ? latest.audio.url : ''
    let statusDetail = ''
    if (status === 'recordings_only') {
      statusDetail = t('dashboard.progress_recitation_improvement_recordings_only')
    } else if (status === 'awaiting_another') {
      statusDetail = t('dashboard.progress_recitation_improvement_awaiting')
    }
    return {
      key: passage?.key || `${passage?.label || 'passage'}-${index}`,
      surahLabel: surahName
        ? t('dashboard.progress_recitation_improvement_surah', { name: surahName })
        : '',
      ayahLabel: passageAyahLabel(t, passage),
      tone,
      statusLabel,
      statusDetail,
      baselineAt: baselineAt || null,
      latestAt: latestAt || null,
      baselineAtLabel: formatRecitationComparisonStamp(baselineAt, locale, timeZone),
      latestAtLabel: formatRecitationComparisonStamp(latestAt, locale, timeZone),
      baselineDateShort: formatRecitationComparisonDateShort(baselineAt, locale, timeZone),
      latestDateShort: formatRecitationComparisonDateShort(latestAt, locale, timeZone),
      mistakeDelta,
      periodLabel,
      deltaChip,
      baselineAudio,
      latestAudio,
      baselineDurationMs: positiveDurationMs(baseline.audio),
      latestDurationMs: comparable ? positiveDurationMs(latest?.audio) : null,
      showLatest: comparable && !!latest?.attempt_id,
      showCounts,
      baselineMistakes: showCounts ? wording.baseline_mistakes : null,
      latestMistakes: showCounts ? wording.latest_mistakes : null,
      difference,
      hasAnyAudio: !!(baselineAudio || latestAudio),
    }
  })
}

export function mapWordingPassageRows(t, passages) {
  return (Array.isArray(passages) ? passages : []).map((passage) => {
    const direction = String(passage?.direction || 'steady')
    const checks = Number(passage?.checks || 0)
    const first = passage?.first
    const latest = passage?.latest
    return {
      key: passage?.key || `${passage?.label || 'passage'}-${first}-${latest}`,
      label: passage?.label || '',
      checks,
      first: first != null ? Number(first) : null,
      latest: latest != null ? Number(latest) : null,
      delta: passage?.delta != null ? Number(passage.delta) : null,
      direction,
      directionLabel: t(`dashboard.progress_wording_${direction === 'up' ? 'improving' : direction === 'down' ? 'slipping' : 'steady'}`),
      directionClass: WORDING_DIRECTION_CLASS[direction] || 'is-steady',
      sampleLabel: checks > 0 ? t('dashboard.progress_wording_sample', { n: checks }) : '',
      firstAt: passage?.first_at || null,
      latestAt: passage?.latest_at || null,
    }
  })
}

export function progressSectionDeepLinks(t, sections) {
  return (Array.isArray(sections) ? sections : [])
    .filter((row) => row?.id && row?.label)
    .map((row) => ({
      id: row.id,
      label: row.label,
      href: `#${row.id}`,
    }))
}
