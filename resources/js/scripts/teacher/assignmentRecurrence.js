const DATE_ONLY = /^\d{4}-\d{2}-\d{2}$/

export const REPEAT_NEVER = 'never'
export const REPEAT_DAILY = 'daily'
export const REPEAT_WEEKLY = 'weekly'

export const WEEKDAY_OPTIONS = [
  { id: 1, labelKey: 'teacher.weekday_mon' },
  { id: 2, labelKey: 'teacher.weekday_tue' },
  { id: 3, labelKey: 'teacher.weekday_wed' },
  { id: 4, labelKey: 'teacher.weekday_thu' },
  { id: 5, labelKey: 'teacher.weekday_fri' },
  { id: 6, labelKey: 'teacher.weekday_sat' },
  { id: 7, labelKey: 'teacher.weekday_sun' },
]

export function isDateOnly(value) {
  return DATE_ONLY.test(String(value || '').trim())
}

export function parseDateOnly(ymd) {
  if (!isDateOnly(ymd)) return null
  const [year, month, day] = String(ymd).split('-').map(Number)
  return new Date(Date.UTC(year, month - 1, day))
}

export function formatDateOnly(date) {
  if (!(date instanceof Date) || Number.isNaN(date.getTime())) return ''
  return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`
}

export function isoWeekday(ymd) {
  const date = parseDateOnly(ymd)
  if (!date) return 0
  const day = date.getUTCDay()
  return day === 0 ? 7 : day
}

export function addDays(ymd, amount) {
  const date = parseDateOnly(ymd)
  if (!date) return ''
  date.setUTCDate(date.getUTCDate() + amount)
  return formatDateOnly(date)
}

export function normaliseWeekdays(weekdays) {
  const days = [...new Set((Array.isArray(weekdays) ? weekdays : []).map(Number))]
    .filter((day) => Number.isInteger(day) && day >= 1 && day <= 7)
    .sort((a, b) => a - b)
  return days
}

export function matchesRepeat(frequency, weekdays, ymd) {
  if (frequency === REPEAT_DAILY) return isDateOnly(ymd)
  if (frequency !== REPEAT_WEEKLY) return false
  return normaliseWeekdays(weekdays).includes(isoWeekday(ymd))
}

export function nextOnOrAfter(frequency, weekdays, fromYmd, endsOn = '') {
  if (!isDateOnly(fromYmd)) return ''
  let cursor = fromYmd
  for (let i = 0; i < 370; i += 1) {
    if (endsOn && cursor > endsOn) return ''
    if (matchesRepeat(frequency, weekdays, cursor)) return cursor
    cursor = addDays(cursor, 1)
  }
  return ''
}

export function nextAfter(frequency, weekdays, afterYmd, endsOn = '') {
  const next = addDays(afterYmd, 1)
  return next ? nextOnOrAfter(frequency, weekdays, next, endsOn) : ''
}

export function recurrenceError(form = {}) {
  const repeat = form.repeat || REPEAT_NEVER
  if (repeat === REPEAT_NEVER) return ''
  if (repeat !== REPEAT_DAILY && repeat !== REPEAT_WEEKLY) return 'repeat'
  if (!isDateOnly(form.due_at)) return 'due'
  if (repeat === REPEAT_WEEKLY) {
    const days = normaliseWeekdays(form.repeat_weekdays)
    if (!days.length) return 'weekdays'
    if (!days.includes(isoWeekday(form.due_at))) return 'due_weekday'
  }
  if (form.repeat_ends_on) {
    if (!isDateOnly(form.repeat_ends_on)) return 'end'
    if (form.repeat_ends_on < form.due_at) return 'end_before'
  }
  return ''
}

export function previewOccurrences(form = {}, count = 2) {
  const repeat = form.repeat || REPEAT_NEVER
  if (repeat === REPEAT_NEVER || recurrenceError(form)) return []
  const dates = []
  let cursor = nextOnOrAfter(repeat, form.repeat_weekdays, form.due_at, form.repeat_ends_on || '')
  while (cursor && dates.length < count) {
    dates.push(cursor)
    cursor = nextAfter(repeat, form.repeat_weekdays, cursor, form.repeat_ends_on || '')
  }
  return dates
}

export function weekdayFromDueDate(ymd) {
  const day = isoWeekday(ymd)
  return day ? [day] : []
}
