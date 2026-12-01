import assert from 'node:assert/strict'
import {
  calendarPartsForValue,
  coerceDisplayInstant,
  daysUntilDueCalendarDay,
  formatUnambiguousDate,
  isDateOnlyString,
  isPastDueCalendarDay,
} from '../../resources/js/utils/appDateTime.js'

assert.equal(isDateOnlyString('2026-12-01'), true)
assert.equal(isDateOnlyString('2026-12-01T00:00:00Z'), false)

const dateOnlyParts = calendarPartsForValue('2026-12-01', 'Pacific/Auckland')
assert.deepEqual(dateOnlyParts, { y: 2026, m: 12, d: 1 })

assert.equal(
  formatUnambiguousDate('2026-12-01', 'en', 'UTC', { withYear: true }),
  '1 Dec 2026',
)

const anchor = coerceDisplayInstant('2026-12-01')
assert.equal(anchor?.toISOString(), '2026-12-01T12:00:00.000Z')

const aheadNow = new Date('2026-12-02T08:00:00.000Z')
assert.equal(isPastDueCalendarDay('2026-12-01', 'Pacific/Kiritimati', aheadNow), true)
assert.equal(isPastDueCalendarDay('2026-12-01', 'UTC', aheadNow), false)

const edgeNow = new Date('2026-12-01T20:00:00.000Z')
assert.equal(daysUntilDueCalendarDay('2026-12-02', 'Pacific/Auckland', edgeNow), 1)

console.log('app-date-time.test.mjs: ok')