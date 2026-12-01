import { resolveIntlLocale } from './i18nFormat.js'

const DATE_ONLY_RE = /^\d{4}-\d{2}-\d{2}$/

export function isDateOnlyString(value) {
  return DATE_ONLY_RE.test(String(value || '').trim())
}

/** @returns {{ y: number, m: number, d: number }|null} */
export function parseDateOnlyParts(value) {
  const raw = String(value || '').trim()
  if (!DATE_ONLY_RE.test(raw)) return null
  const [y, m, d] = raw.split('-').map((part) => Number(part))
  if (!y || !m || !d) return null
  return { y, m, d }
}

export function resolveViewerTimeZone(timeZone) {
  const tz = String(timeZone || '').trim()
  if (!tz) return undefined
  try {
    Intl.DateTimeFormat(undefined, { timeZone: tz })
    return tz
  } catch (_) {
    return undefined
  }
}

/** @param {Date} instant @param {string|undefined} timeZone */
export function calendarPartsInTimeZone(instant, timeZone) {
  const fmt = new Intl.DateTimeFormat('en-CA', {
    timeZone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  })
  const parts = Object.fromEntries(
    fmt.formatToParts(instant)
      .filter((p) => p.type !== 'literal')
      .map((p) => [p.type, p.value]),
  )
  return {
    y: Number(parts.year),
    m: Number(parts.month),
    d: Number(parts.day),
  }
}

/**
 * Calendar day for a deadline or attendance date without shifting date-only values.
 * @param {string|number|Date|null|undefined} value
 * @param {string|undefined} timeZone
 */
export function calendarPartsForValue(value, timeZone) {
  if (value === null || value === undefined || value === '') return null
  if (isDateOnlyString(value)) return parseDateOnlyParts(value)

  const instant = value instanceof Date ? value : new Date(value)
  if (Number.isNaN(instant.getTime())) return null

  return calendarPartsInTimeZone(instant, resolveViewerTimeZone(timeZone))
}

/** @param {{ y: number, m: number, d: number }} parts */
function ymdOrdinal(parts) {
  return parts.y * 10000 + parts.m * 100 + parts.d
}

/** @param {{ y: number, m: number, d: number }} a @param {{ y: number, m: number, d: number }} b */
export function compareYmd(a, b) {
  return ymdOrdinal(a) - ymdOrdinal(b)
}

/** Days from `from` to `to` (positive when `to` is later). */
export function daysBetweenYmd(from, to) {
  const start = Date.UTC(from.y, from.m - 1, from.d)
  const end = Date.UTC(to.y, to.m - 1, to.d)
  return Math.round((end - start) / 86400000)
}

export function isPastDueCalendarDay(dueValue, timeZone, now = new Date()) {
  const due = calendarPartsForValue(dueValue, timeZone)
  if (!due) return false
  const today = calendarPartsInTimeZone(now, resolveViewerTimeZone(timeZone))
  return compareYmd(due, today) < 0
}

export function daysUntilDueCalendarDay(dueValue, timeZone, now = new Date()) {
  const due = calendarPartsForValue(dueValue, timeZone)
  if (!due) return null
  const today = calendarPartsInTimeZone(now, resolveViewerTimeZone(timeZone))
  return daysBetweenYmd(today, due)
}

/**
 * Stable instant for formatting a calendar date (avoids UTC-midnight day shifts).
 * @param {string|number|Date|null|undefined} value
 */
export function coerceDisplayInstant(value) {
  if (value === null || value === undefined || value === '') return null
  const parts = parseDateOnlyParts(value)
  if (parts) return new Date(Date.UTC(parts.y, parts.m - 1, parts.d, 12, 0, 0))
  const date = value instanceof Date ? value : new Date(value)
  if (Number.isNaN(date.getTime())) return null
  return date
}

/**
 * Unambiguous calendar label: 1 Dec 2026 (locale-aware).
 * @param {string|number|Date|null|undefined} value
 * @param {string} [locale='en']
 * @param {string|undefined} [timeZone]
 * @param {{ withYear?: boolean, now?: Date }} [options]
 */
export function formatUnambiguousDate(value, locale = 'en', timeZone, options = {}) {
  const instant = coerceDisplayInstant(value)
  if (!instant) return ''

  const intl = resolveIntlLocale(locale)
  const { withYear, now = new Date() } = options
  const sameYear = instant.getUTCFullYear() === now.getUTCFullYear()
  const includeYear = withYear ?? !sameYear

  try {
    return new Intl.DateTimeFormat(intl, {
      day: 'numeric',
      month: 'short',
      timeZone: resolveViewerTimeZone(timeZone),
      ...(includeYear ? { year: 'numeric' } : {}),
    }).format(instant)
  } catch (_) {
    return instant.toISOString().slice(0, 10)
  }
}

/**
 * @param {string|number|Date|null|undefined} value
 * @param {string} [locale='en']
 * @param {string|undefined} [timeZone]
 */
export function formatMessageClock(value, locale = 'en', timeZone) {
  const instant = coerceDisplayInstant(value)
  if (!instant) return ''
  const intl = resolveIntlLocale(locale)
  try {
    return new Intl.DateTimeFormat(intl, {
      hour: 'numeric',
      minute: '2-digit',
      timeZone: resolveViewerTimeZone(timeZone),
    }).format(instant)
  } catch (_) {
    return ''
  }
}

/**
 * @param {string|number|Date|null|undefined} value
 * @param {(key: string, params?: object) => string} t
 * @param {string} [locale='en']
 * @param {string|undefined} [timeZone]
 * @param {Date} [now=new Date()]
 */
export function formatConversationWhen(value, t, locale = 'en', timeZone, now = new Date()) {
  const instant = coerceDisplayInstant(value)
  if (!instant) return ''

  const tz = resolveViewerTimeZone(timeZone)
  const day = calendarPartsInTimeZone(instant, tz)
  const today = calendarPartsInTimeZone(now, tz)
  const yesterday = calendarPartsInTimeZone(new Date(now.getTime() - 86400000), tz)

  if (compareYmd(day, today) === 0 || compareYmd(day, yesterday) === 0) {
    return formatMessageClock(instant, locale, timeZone)
  }

  return formatUnambiguousDate(instant, locale, timeZone, { withYear: false, now })
}