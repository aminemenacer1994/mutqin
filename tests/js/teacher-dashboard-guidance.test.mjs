import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { applyStudentLessonContext, lessonPayloadForStudent } from '../../resources/js/scripts/teacher/lessonContext.js'

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '../..')

function read(rel) {
  return fs.readFileSync(path.join(root, rel), 'utf8')
}

const hifzStudent = {
  id: 4,
  lesson_context: {
    task_type: 'hifz',
    activity: 'hifz',
    kind: 'practice',
    hifz_category: 'sabqi',
    recording_required: false,
    surah_number: 36,
    ayah_start: 2,
    ayah_end: 2,
  },
}
const revisionStudent = {
  id: 8,
  lesson_context: {
    task_type: 'revision',
    activity: 'revision',
    kind: 'practice',
    hifz_category: 'manzil',
    recording_required: false,
    surah_number: 67,
    ayah_start: 1,
    ayah_end: 4,
  },
}
const classroomPreference = { lesson_focus: 'memorisation', teaching_focus: 'both' }
const blank = {
  task_type: 'nazra',
  activity: 'nazra',
  kind: 'practice',
  hifz_category: 'sabqi',
  recording_required: false,
  student_id: '',
  surah_number: '1',
  ayah_start: 1,
  ayah_end: 7,
  lesson_fields_edited: false,
}

const hifzForm = applyStudentLessonContext(blank, hifzStudent, classroomPreference)
const revisionForm = applyStudentLessonContext(blank, revisionStudent, classroomPreference)

assert.equal(hifzForm.task_type, 'hifz')
assert.equal(hifzForm.hifz_category, 'sabqi')
assert.equal(hifzForm.surah_number, '36')
assert.equal(hifzForm.ayah_start, 2)
assert.equal(revisionForm.task_type, 'revision')
assert.equal(revisionForm.hifz_category, 'manzil')
assert.equal(revisionForm.surah_number, '67')
assert.notEqual(hifzForm.hifz_category, revisionForm.hifz_category)
assert.equal(hifzForm.activity, 'hifz')
assert.equal(JSON.stringify(hifzForm).includes('memorisation'), false)

const edited = lessonPayloadForStudent({ ...hifzForm, lesson_fields_edited: true, surah_number: '112', ayah_start: 1, ayah_end: 4 }, hifzStudent)
assert.equal(edited.surah_number, 112)
const perStudent = lessonPayloadForStudent({ ...blank, lesson_fields_edited: false }, revisionStudent)
assert.equal(perStudent.hifz_category, 'manzil')
assert.equal(perStudent.surah_number, 67)

const planStudent = {
  id: 12,
  lesson_context: {
    source: 'assignment',
    has_open_assignment: false,
    task_type: 'hifz',
    surah_number: 2,
    ayah_start: 1,
    ayah_end: 5,
    plan_prefill: {
      learning_plan_id: 3,
      learning_plan_item_id: 8,
      task_type: 'revision',
      activity: 'revision',
      kind: 'practice',
      hifz_category: 'manzil',
      recording_required: false,
      surah_number: 67,
      ayah_start: 1,
      ayah_end: 4,
      repetition_target: 5,
      due_on: '2026-12-20',
      instructions: 'Revise slowly.',
    },
  },
}
const planForm = applyStudentLessonContext({ ...blank, feedback: '' }, planStudent)
assert.equal(planForm.surah_number, '67')
assert.equal(planForm.task_type, 'revision')
assert.equal(planForm.repetition_target, 5)
assert.equal(planForm.due_at, '2026-12-20')
assert.equal(planForm.feedback, 'Revise slowly.')
assert.equal(planForm.plan_prefilled, true)

const overview = read('resources/js/components/teacher/TeacherOverviewSection.vue')
const nextStep = read('resources/js/components/teacher/TeacherNextStep.vue')
const hiding = read('resources/js/components/teacher/TeacherAssignmentProgressiveHidingFields.vue')
const revision = read('resources/js/components/teacher/profile/TeacherStudentProfileRevision.vue')
const taskSheet = read('resources/js/components/teacher/TeacherTaskSheet.vue')
const css = read('resources/js/views/TeacherDashboard.css')

assert.match(overview, /TeacherNextStep/)
assert.doesNotMatch(overview, /TeacherGettingStarted|getting_started_/)
assert.doesNotMatch(nextStep, /<ol|tutorial|AI Tajweed|tajweed grade/i)
assert.match(hiding, /featureId === 'progressive-hiding'/)
assert.match(hiding, /Watch a short video|tutorial_progressive_hiding/)
assert.match(revision, /\/teacher\/tutorials\/revise-surah/)
assert.match(taskSheet, /teacherTaskTypesForForm/)
assert.match(read('resources/js/scripts/teacher/taskTypes.js'), /TEACHER_HIDDEN_TASK_TYPE_IDS = new Set\(\['tajweed', 'hifz_examination'\]\)/)
assert.doesNotMatch(`${hiding}\n${revision}\n${taskSheet}\n${nextStep}`, /AI Tajweed/)
assert.match(css, /:is\(\[data-platform-shell="teacher"\], \[data-workspace-design="teacher"\]\)\[data-teacher-viewport="mobile"\] \.teacher-next-step--mobile/)
assert.match(css, /flex-direction:\s*column/)
assert.match(css, /min-height:\s*44px/)

console.log('teacher-dashboard-guidance.test.mjs: ok')
