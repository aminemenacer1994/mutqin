import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { compareTeacherRecitationNewest } from '../../resources/js/scripts/teacher/formatters.js'

const ai = readFileSync(
  new URL('../../resources/js/components/teacher/profile/TeacherStudentProfileAi.vue', import.meta.url),
  'utf8',
)

assert.match(ai, /compareTeacherRecitationNewest/, 'progress queue uses shared newest-first sort')

const rows = [
  { sortAt: '2026-11-16T12:00:00.000Z', attemptId: 1 },
  { sortAt: '2026-12-12T12:00:00.000Z', attemptId: 2 },
  { sortAt: '2026-12-12T12:00:00.000Z', attemptId: 3 },
]
const sorted = rows.slice().sort(compareTeacherRecitationNewest)
assert.deepEqual(sorted.map((row) => row.attemptId), [3, 2, 1])

assert.match(
  readFileSync(
    new URL('../../resources/js/components/teacher/TeacherRecordList.vue', import.meta.url),
    'utf8',
  ),
  /orderedRows/,
  'record list sorts rows before display',
)

console.log('teacher-recitation-sort.test.mjs ok')