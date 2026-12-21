import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import {
  describeSuggestion,
  loadReviewSuggestion,
  pickReviewSuggestion,
  suggestionAssignmentDraft,
  suggestionDuplicatesOpenAssignment,
  suggestionStateAfterDismiss,
} from '../../resources/js/scripts/teacher/assignmentSuggestion.js'

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '../..')

function read(rel) {
  return fs.readFileSync(path.join(root, rel), 'utf8')
}

const suggestion = {
  id: 9,
  student_id: 4,
  status: 'suggested',
  intent: 'progression',
  kind: 'practice',
  activity: 'hifz',
  hifz_category: 'sabaq',
  surah_number: 2,
  surah_name: 'Al-Baqarah',
  ayah_start: 6,
  ayah_end: 8,
  label: 'Al-Baqarah · 6–8',
  repetition_target: 5,
  suggested_due_on: '2026-12-08',
  reason: 'Teacher review supports continuing with this passage.',
  creates_assignment: false,
  assigns_homework: false,
  source_recipient_id: 15,
}

const older = { ...suggestion, id: 3, source_recipient_id: 8, ayah_start: 1, ayah_end: 3, label: 'Al-Baqarah · 1–3' }
const base = {
  task_type: 'nazra',
  activity: 'nazra',
  kind: 'practice',
  hifz_category: 'sabqi',
  recording_required: false,
  student_id: '',
  surah_number: '1',
  ayah_start: 1,
  ayah_end: 7,
  repetition_target: 1,
  due_at: '2026-12-01',
  priority: 'normal',
  feedback: '',
  session_settings: {},
}

const summary = describeSuggestion(suggestion)
assert.equal(summary.passage, 'Al-Baqarah · 6–8')
assert.equal(summary.repetitions, 5)
assert.equal(summary.deadline, '2026-12-08')
assert.equal(summary.reason, suggestion.reason)
assert.equal(summary.createsAssignment, false)
assert.equal(describeSuggestion({ ...suggestion, suggested_due_on: null }).deadline, '')

const picked = pickReviewSuggestion({
  enabled: true,
  suggestions: [older, suggestion, { ...suggestion, id: 10, status: 'dismissed' }],
}, { studentId: 4, recipientId: 15 })
assert.equal(picked.id, 9)
assert.equal(pickReviewSuggestion({ suggestions: [older, suggestion] }, { studentId: 4, recipientId: 99 }), null)

const openRows = [{
  assignment: { surah_number: 2, ayah_start: 6, ayah_end: 8, activity: 'hifz' },
  recipients: [{ student_id: 4, status: 'assigned' }],
}]
assert.equal(suggestionDuplicatesOpenAssignment(suggestion, openRows), true)
assert.equal(pickReviewSuggestion({ suggestions: [suggestion] }, { studentId: 4, recipientId: 15, openAssignments: openRows }), null)
assert.equal(suggestionDuplicatesOpenAssignment(suggestion, [{
  assignment: { surah_number: 2, ayah_start: 6, ayah_end: 8, activity: 'revision' },
  recipients: [{ student_id: 4, status: 'assigned' }],
}]), false)
assert.equal(suggestionDuplicatesOpenAssignment(suggestion, [{
  assignment: { surah_number: 2, ayah_start: 6, ayah_end: 8, activity: 'hifz' },
  recipients: [{ student_id: 4, status: 'completed' }],
}]), false)

const useDraft = suggestionAssignmentDraft(suggestion, base, 'use')
const editDraft = suggestionAssignmentDraft(suggestion, base, 'edit')
const dismissDraft = suggestionAssignmentDraft(suggestion, base, 'dismiss')
assert.equal(useDraft.createsAssignment, false)
assert.equal(useDraft.requiresConfirmation, true)
assert.equal(useDraft.focus, 'confirm')
assert.equal(editDraft.createsAssignment, false)
assert.equal(editDraft.requiresConfirmation, true)
assert.equal(editDraft.focus, 'controls')
assert.equal(editDraft.form.surah_number, useDraft.form.surah_number)
assert.equal(editDraft.form.ayah_start, 6)
assert.equal(editDraft.form.ayah_end, 8)
assert.equal(editDraft.form.repetition_target, 5)
assert.equal(editDraft.form.due_at, '2026-12-08')
assert.equal(editDraft.form.task_type, 'hifz')
assert.equal(editDraft.form.hifz_category, 'sabaq')
assert.equal(editDraft.form.student_id, '4')
assert.equal(editDraft.form.lesson_fields_edited, true)
assert.equal(editDraft.form.suggestion_id, 9)
assert.equal(dismissDraft.form, null)
assert.equal(dismissDraft.createsAssignment, false)

const revision = suggestionAssignmentDraft({
  ...suggestion,
  activity: 'revision',
  hifz_category: 'manzil',
  suggested_due_on: null,
}, base, 'use')
assert.equal(revision.form.task_type, 'revision')
assert.equal(revision.form.hifz_category, 'manzil')
assert.equal(revision.form.due_at, base.due_at)
assert.equal(revision.requiresConfirmation, true)

const failedDismiss = suggestionStateAfterDismiss(suggestion, { ok: false, id: 9 })
assert.equal(failedDismiss.suggestion.id, 9)
assert.equal(failedDismiss.createdAssignment, false)
const acceptedDismiss = suggestionStateAfterDismiss(suggestion, { ok: true, id: 9 })
assert.equal(acceptedDismiss.suggestion, null)
assert.equal(acceptedDismiss.createdAssignment, false)
assert.equal(suggestionStateAfterDismiss(suggestion, { ok: true, id: 3 }).suggestion.id, 9)

const failedLoad = await loadReviewSuggestion(4, { recipientId: 15 }, async () => {
  throw new Error('network')
})
assert.equal(failedLoad, null)
const disabledLoad = await loadReviewSuggestion(4, { recipientId: 15 }, async () => ({ enabled: false, suggestions: [suggestion] }))
assert.equal(disabledLoad, null)
const loaded = await loadReviewSuggestion(4, { recipientId: 15, openAssignments: [] }, async () => ({
  enabled: true,
  suggestions: [older, suggestion],
}))
assert.equal(loaded.id, 9)

const card = read('resources/js/components/teacher/TeacherAssignmentSuggestion.vue')
const assignments = read('resources/js/components/teacher/TeacherAssignmentsSection.vue')
const sheet = read('resources/js/components/teacher/TeacherTaskSheet.vue')
const dashboard = read('resources/js/scripts/composables/useTeacherDashboard.js')
assert.match(card, /teacher\.suggestion_use/)
assert.match(card, /teacher\.suggestion_edit/)
assert.match(card, /teacher\.suggestion_dismiss/)
assert.match(card, /summary\.reason/)
assert.match(card, /summary\.repetitions/)
assert.doesNotMatch(card, /createTeacherAssignment/)
assert.match(assignments, /queueReviewSuggestion\(target\.studentId, target\.recipientId\)/)
assert.match(assignments, /openReviewedSuggestion\('use'\)/)
assert.match(assignments, /openReviewedSuggestion\('edit'\)/)
assert.match(sheet, /suggestionNote/)
assert.match(sheet, /entryFocus === 'confirm'/)
assert.match(sheet, /entryFocus === 'controls'/)
assert.match(sheet, /teacher\.assign_action/)
assert.match(dashboard, /acceptedSuggestionId > 0/)
assert.match(dashboard, /skippedDuplicates/)
assert.doesNotMatch(dashboard, /beginSuggestedAssignment[\s\S]{0,400}createTeacherAssignment/)
const navigation = read('resources/js/scripts/teacher/constants.js')
assert.match(navigation, /id: 'overview'/)
assert.match(navigation, /id: 'assignments'/)
assert.doesNotMatch(navigation, /id: 'suggestions'/)

console.log('teacher-assignment-suggestion.test.mjs: ok')
