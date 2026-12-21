import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (rel) => readFileSync(join(root, rel), 'utf8')

const profile = read('resources/js/components/teacher/TeacherStudentProfileSection.vue')
const table = read('resources/js/components/teacher/TeacherStudentTable.vue')
const addStudent = read('resources/js/components/teacher/TeacherAddStudent.vue')
const reviewBar = read('resources/js/components/teacher/TeacherReviewActionBar.vue')
const attendance = read('resources/js/components/teacher/TeacherAttendanceSection.vue')
const assignments = read('resources/js/components/teacher/TeacherAssignmentsSection.vue')
const css = read('resources/js/styles/teacher-mobile.css')

assert.match(profile, /teacher-profile-hero__back/, 'student profile exposes a mobile back control')
assert.match(profile, /teacher\.back_to_students/, 'profile back control uses the existing students label')
assert.match(table, /v-if="mobileShell"/, 'student cards mount only on the mobile shell')
assert.match(table, /v-if="desktopShell"/, 'student table mounts only on the desktop shell')
assert.match(addStudent, /:size="mobileShell \? 'lg' : 'sm'"/, 'add student uses a full-screen phone dialog')
assert.match(reviewBar, /teacher\.task_request_revision/, 'review keeps Request another attempt')
assert.match(reviewBar, /class="btn btn-outline-secondary"[^>]*request-revision/, 'mobile review shows Request another attempt as a labelled action')
assert.match(attendance, /shiftDay\(-1\)/, 'attendance phone layout can step to the previous day')
assert.match(attendance, /attendance_next_day/, 'attendance phone layout can step to the next day')
assert.match(assignments, /TeacherHomeworkSubmissionWordingAudio[\s\S]*TeacherTaskDetailBreakdown/, 'review shows the recording before the assignment breakdown')
assert.match(css, /teacher-profile-hero__back/, 'mobile CSS sizes the profile back control')
assert.match(css, /teacher-attendance__date-row/, 'mobile CSS lays out the attendance date stepper')

console.log('teacher-mobile-overhaul-gaps.test.mjs: ok')
