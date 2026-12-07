import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import {
  RECENT_STUDENT_LIMIT,
  loadRecentStudents,
  materializeRecentStudents,
  pruneRecentStudents,
  pushRecentStudent,
  snapshotFromStudent,
} from '../../resources/js/scripts/teacher/recentStudents.js'

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '../..')

const storage = new Map()
globalThis.window = {
  localStorage: {
    getItem(key) {
      return storage.has(key) ? storage.get(key) : null
    },
    setItem(key, value) {
      storage.set(key, String(value))
    },
    removeItem(key) {
      storage.delete(key)
    },
  },
}

const teacherId = 42
const alice = { id: 1, name: 'Alice Rahman', avatar_url: '/a.png', avatar_initials: 'AR' }
const bob = { id: 2, name: 'Bob Saleh' }
const carol = { id: 3, name: 'Carol Idris', archived: true }

assert.equal(snapshotFromStudent(carol), null)
assert.deepEqual(snapshotFromStudent(alice), {
  id: 1,
  name: 'Alice Rahman',
  avatar_url: '/a.png',
  avatar_initials: 'AR',
})

let rows = pushRecentStudent(teacherId, alice)
assert.deepEqual(rows.map((row) => row.id), [1])

rows = pushRecentStudent(teacherId, bob)
assert.deepEqual(rows.map((row) => row.id), [2, 1])

rows = pushRecentStudent(teacherId, alice)
assert.deepEqual(rows.map((row) => row.id), [1, 2])

for (let index = 4; index < 4 + RECENT_STUDENT_LIMIT + 2; index += 1) {
  rows = pushRecentStudent(teacherId, { id: index, name: `Student ${index}` })
}
assert.equal(rows.length, RECENT_STUDENT_LIMIT)
assert.ok(!rows.some((row) => row.id === 2))

storage.clear()
pushRecentStudent(teacherId, alice)
pushRecentStudent(teacherId, bob)
const pruned = pruneRecentStudents(teacherId, [1, 99])
assert.deepEqual(pruned.map((row) => row.id), [1])
assert.deepEqual(loadRecentStudents(teacherId).map((row) => row.id), [1])

const roster = new Map([
  [1, { id: 1, name: 'Alice Updated', avatar_url: '/new.png' }],
])
const visible = materializeRecentStudents(loadRecentStudents(teacherId), roster, { authoritative: true })
assert.equal(visible.length, 1)
assert.equal(visible[0].name, 'Alice Updated')
assert.equal(visible[0].avatar_url, '/new.png')

assert.equal(
  materializeRecentStudents([{ id: 5, name: 'Ghost' }], roster, { authoritative: true }).length,
  0,
)

assert.equal(
  materializeRecentStudents([{ id: 5, name: 'Ghost' }], roster, { authoritative: false }).length,
  1,
)

const section = fs.readFileSync(
  path.join(root, 'resources/js/components/teacher/TeacherStudentsSection.vue'),
  'utf8',
)
assert.doesNotMatch(section, /teacher-student-recent/, 'Recently viewed is not shown on the student directory')
assert.doesNotMatch(section, /recentStudents/)

const css = fs.readFileSync(path.join(root, 'resources/js/views/TeacherDashboard.css'), 'utf8')
assert.match(css, /\.teacher-student-recent__chip/)

console.log('teacher-recent-students.test.mjs ok')