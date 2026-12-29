import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (rel) => readFileSync(join(root, rel), 'utf8')

const assignments = read('resources/js/components/teacher/TeacherAssignmentsSection.vue')
const profile = read('resources/js/components/teacher/profile/TeacherStudentProfileTasks.vue')
const breakdown = read('resources/js/components/teacher/TeacherTaskDetailBreakdown.vue')
const reviewBar = read('resources/js/components/teacher/TeacherReviewActionBar.vue')
const css = read('resources/js/views/TeacherDashboard.css')

function reviewFooterSlice(source) {
  const markers = [
    "detailPhase === 'submitted'\" #footer",
    'teacher-homework-detail__actions--review',
  ]
  for (const marker of markers) {
    const start = source.indexOf(marker)
    if (start >= 0) return source.slice(start, start + 1200)
  }
  return ''
}

for (const [name, source] of [['assignments', assignments], ['profile', profile]]) {
  assert.doesNotMatch(source, /TeacherTaskDetailBreakdown[\s\S]{0,120}\bexpanded\b/, `${name}: timeline stays in collapsible details`)
  assert.match(source, /TeacherHomeworkSubmissionWordingAudio[\s\S]*TeacherTaskDetailBreakdown/, `${name}: recording appears before breakdown`)
  assert.match(source, /detailPhase !== 'submitted'[\s\S]*TeacherPreviousPassageFeedback[\s\S]*:collapsed="false"/, `${name}: todo previous feedback is visible`)
  assert.match(source, /detailPhase === 'submitted'[\s\S]*TeacherPreviousPassageFeedback[\s\S]*\n\s+collapsed\n/, `${name}: review previous feedback stays collapsed`)
  assert.match(source, /TeacherHomeworkStudentProgressField[\s\S]*\bcompact\b/, `${name}: assessment field uses compact layout`)
  const footer = reviewFooterSlice(source)
  assert.ok(footer.length > 0, `${name}: review footer present`)
  assert.doesNotMatch(footer, /teacher\.close/, `${name}: review footer does not duplicate Close`)
}

assert.match(breakdown, /:is="expanded \|\| !mobileShell \? 'div' : 'details'"/, 'breakdown stays open on desktop')
assert.match(reviewBar, /teacher\.task_complete_and_next/, 'footer keeps Complete & next')
assert.match(reviewBar, /teacher\.task_mark_complete/, 'footer keeps Mark complete')
assert.match(reviewBar, /teacher\.task_request_revision/, 'footer keeps Request another attempt')
assert.match(assignments, /#pills[\s\S]*teacher-homework-detail__student/, 'header shows student in pills')
assert.match(assignments, /close-label="t\('teacher\.close'\)"/, 'header close stays accessible')
assert.match(css, /\.teacher-dialog\.teacher-homework-detail \.teacher-task-breakdown__history:not\(details\)/, 'expanded timeline strip is not styled in homework review')

console.log('teacher-homework-review-modal.test.mjs: ok')