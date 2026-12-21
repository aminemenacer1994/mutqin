import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import {
  collectStudentSearchFields,
  filterStudentDirectory,
  foldStudentSearchText,
  studentMatchesQuery,
} from '../../resources/js/scripts/teacher/studentDirectory.js'

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '../..')

const fatima = {
  id: 7,
  name: 'Fatima Noor',
  email: 'fatima@example.com',
  groups: [{ id: 3, name: 'Juz Amma Circle' }],
}
const ahmad = {
  id: 12,
  name: 'أحمد سالم',
  groups: [{ id: 4, name: 'Weekend Hifz' }],
}

assert.equal(foldStudentSearchText('Fatima'), 'fatima')
assert.equal(foldStudentSearchText('أحمد'), 'أحمد')
assert.equal(foldStudentSearchText('Fatima أحمد'), 'fatima أحمد')

const mixed = {
  id: 21,
  name: 'Fatima أحمد',
  groups: [{ id: 1, name: 'Circle A' }],
}
assert.ok(studentMatchesQuery(mixed, 'FATIMA'))
assert.ok(studentMatchesQuery(mixed, 'fatima أح'))

assert.ok(studentMatchesQuery(fatima, 'fat'))
assert.ok(studentMatchesQuery(fatima, 'amma'))
assert.ok(studentMatchesQuery(fatima, '7'))
assert.ok(studentMatchesQuery(fatima, 'Fatima Juz'))
assert.ok(!studentMatchesQuery(fatima, 'zzzz'))
assert.ok(studentMatchesQuery(ahmad, 'أح'))
assert.ok(studentMatchesQuery(ahmad, 'Hifz'))

const ranked = filterStudentDirectory([fatima, ahmad], 'fatima')
assert.equal(ranked[0].id, 7)

assert.deepEqual(
  collectStudentSearchFields(fatima).some((field) => field.includes('Juz')),
  true,
)

const section = fs.readFileSync(
  path.join(root, 'resources/js/components/teacher/TeacherStudentsSection.vue'),
  'utf8',
)
assert.match(section, /TeacherStudentSearch/)
assert.match(section, /directoryStudents/)
assert.match(section, /\$emit\('queue-search'\)/)

const search = fs.readFileSync(
  path.join(root, 'resources/js/components/teacher/TeacherStudentSearch.vue'),
  'utf8',
)
assert.match(search, /keydown\.down/)
assert.match(search, /open-student/)
assert.match(search, /typeaheadVisible/)
assert.match(search, /this\.matches\.length > 0 \|\| !this\.query/)

const css = fs.readFileSync(path.join(root, 'resources/js/views/TeacherDashboard.css'), 'utf8')
assert.match(css, /\.teacher-student-search__options/)

console.log('teacher-student-directory.test.mjs ok')