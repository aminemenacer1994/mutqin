import {
  calendarPartsForValue,
  calendarPartsInTimeZone,
  compareYmd,
  formatUnambiguousDate,
  resolveViewerTimeZone,
} from './appDateTime.js'

/**
 * Shared learner dashboard dates: Today / Yesterday / "27 Oct" (+ year if not current).
 * @param {string|number|Date|null|undefined} value
 * @param {(key: string, params?: object) => string} t
 * @param {string} [locale='en']
 * @param {Date} [now=new Date()]
 * @param {string|undefined} [timeZone]
 */
export function formatLearnerDisplayDate(value, t, locale = 'en', now = new Date(), timeZone) {
  if (!value && value !== 0) return ''

  const tz = resolveViewerTimeZone(timeZone)
  const target = calendarPartsForValue(value, tz)
  if (!target) return ''

  const today = calendarPartsInTimeZone(now, tz)
  const diffDays = compareYmd(target, today)

  if (diffDays === 0) return t('common.relative.today')
  if (diffDays === -1) return t('common.relative.yesterday')

  return formatUnambiguousDate(value, locale, tz, { now })
}
