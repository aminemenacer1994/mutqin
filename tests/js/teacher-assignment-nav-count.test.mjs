import assert from 'node:assert/strict'
import test from 'node:test'
import { readFileSync } from 'node:fs'
import {
  teacherAssignmentsAttentionCount,
  teacherAssignmentsNavCount,
} from '../../resources/js/scripts/teacher/taskState.js'

test('assignment attention counts open work once', () => {
  const desk = { overdue: 22, reviews: 22, recitations: 5, outstanding: 22 }
  assert.equal(teacherAssignmentsAttentionCount(desk), 22)
  assert.equal(teacherAssignmentsNavCount(desk, [], false), 22)
})

test('a loaded assignment list counts open recipients, not overlapping buckets', () => {
  const rows = [{
    assignment: { due_at: '2020-01-01' },
    recipients: [
      { status: 'awaiting_confirmation', student_submitted_at: '2020-01-02' },
      { status: 'completed', completed_at: '2020-01-03' },
    ],
  }]
  const count = teacherAssignmentsNavCount(
    { overdue: 22, reviews: 22, recitations: 5, outstanding: 44 },
    rows,
    true,
  )
  assert.equal(count, 1)
})

test('loading and homework screens do not flash empty counts or duplicate headings', () => {
  const students = readFileSync(new URL('../../resources/js/components/teacher/TeacherStudentsSection.vue', import.meta.url), 'utf8')
  const assignments = readFileSync(new URL('../../resources/js/components/teacher/TeacherAssignmentsSection.vue', import.meta.url), 'utf8')
  const overview = readFileSync(new URL('../../resources/js/components/teacher/TeacherOverviewSection.vue', import.meta.url), 'utf8')
  const comparison = readFileSync(new URL('../../resources/js/components/teacher/profile/TeacherRecitationComparison.vue', import.meta.url), 'utf8')
  const addStudent = readFileSync(new URL('../../resources/js/components/teacher/TeacherAddStudent.vue', import.meta.url), 'utf8')
  const dashboard = readFileSync(new URL('../../resources/js/views/TeacherDashboard.vue', import.meta.url), 'utf8')

  assert.match(students, /TeacherWorkspaceSkeleton v-if="showBlockingLoad"/)
  assert.match(students, /!showBlockingLoad && !students\.length/)
  assert.match(assignments, /TeacherWorkspaceSkeleton v-if="loading && !rows\.length"/)
  assert.equal(assignments.includes('teacher.task_detail_breakdown_title'), false)
  assert.match(assignments, /TeacherHomeworkStudentProgressField/)
  assert.match(assignments, /recordingRequired: Boolean\(assignment\.recording_required\)/)
  assert.doesNotMatch(assignments, /recording_required\) \|\| assignment\.kind/)
  assert.doesNotMatch(overview, /teacher-class-progress/)
  assert.doesNotMatch(comparison, /<select/)
  assert.match(comparison, /progress_recitation_improvement_before/)
  assert.match(comparison, /progress_recitation_improvement_now/)
  assert.match(addStudent, /createTeacherStudent/)
  assert.doesNotMatch(addStudent, /this\.importEmail\b/)
  assert.match(dashboard, /studentsLoading \|\| !studentsLoaded/)
  assert.match(dashboard, /assignmentsLoading \|\| !assignmentsSettled/)
})
