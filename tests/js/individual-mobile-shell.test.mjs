import assert from 'node:assert/strict'
import { groupWeakItems } from '../../resources/js/scripts/dashboard/individualWeakAreas.js'

const grouped = groupWeakItems([
  { surah_number: 2, from: 5, word_index: 1, label: 'Al-Baqarah 5', flagged_checks: 1, last_identified_at: '2026-01-01T00:00:00Z', status: 'needs_practice' },
  { surah_number: 2, ayah_number: 5, word_index: 4, label: 'Al-Baqarah 5', flagged_checks: 3, last_identified_at: '2026-02-01T00:00:00Z', status: 'recurring' },
  { surah_number: 1, from: 1, label: 'Al-Fatihah 1', flagged_checks: 1, last_identified_at: '2026-03-01T00:00:00Z', status: 'needs_practice' },
])

assert.equal(grouped.length, 2)
assert.equal(grouped[0].surah_number, 1)
assert.equal(grouped[1].from, 5)
assert.equal(grouped[1].flagged_checks, 3)
assert.equal(grouped[1].status, 'recurring')

console.log('individual-mobile-shell.test.mjs: ok')
