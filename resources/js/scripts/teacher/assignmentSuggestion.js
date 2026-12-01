import { applyTeacherTaskType, resolveTeacherTaskType } from './taskTypes.js'

const STAGES = ['sabaq', 'sabqi', 'manzil']

/**
 * One optional next assignment after a homework review.
 * These helpers never create or publish an assignment.
 */
export function pickReviewSuggestion(payload, { studentId, recipientId, openAssignments } = {}) {
  const rows = Array.isArray(payload?.suggestions) ? payload.suggestions : []
  const available = rows.filter((row) => {
    if (!row || row.creates_assignment === true || row.assigns_homework === true) return false
    if (row.status && row.status !== 'suggested') return false
    if (studentId && Number(row.student_id) !== Number(studentId)) return false
    return !suggestionDuplicatesOpenAssignment(row, openAssignments)
  })
  if (recipientId) {
    return available.find((row) => Number(row.source_recipient_id) === Number(recipientId)) || null
  }
  return available[0] || null
}

export async function loadReviewSuggestion(studentId, options = {}, request) {
  if (!Number(studentId) || typeof request !== 'function') return null
  try {
    const payload = await request(studentId)
    if (!payload || payload.enabled === false) return null
    return pickReviewSuggestion(payload, { ...options, studentId: options.studentId || studentId })
  } catch {
    return null
  }
}

export function suggestionDuplicatesOpenAssignment(suggestion, rows) {
  if (!suggestion) return false
  return (rows || []).some((row) => {
    const source = row?.assignment || row || {}
    const recipients = row?.recipients || source.recipients || []
    const samePassage = Number(source.surah_number) === Number(suggestion.surah_number)
      && Number(source.ayah_start) === Number(suggestion.ayah_start)
      && Number(source.ayah_end) === Number(suggestion.ayah_end)
      && String(source.activity || '') === String(suggestion.activity || '')
    if (!samePassage) return false
    return recipients.some((recipient) => {
      const status = String(recipient?.status || '')
      return Number(recipient?.student_id) === Number(suggestion.student_id)
        && status !== 'completed'
        && status !== 'cancelled'
    })
  })
}

export function describeSuggestion(suggestion) {
  if (!suggestion) return null
  const due = String(suggestion.suggested_due_on || '')
  return {
    passage: String(suggestion.label || '').trim(),
    surahNumber: Number(suggestion.surah_number),
    ayahStart: Number(suggestion.ayah_start),
    ayahEnd: Number(suggestion.ayah_end),
    activity: suggestion.activity || '',
    kind: suggestion.kind || '',
    hifzCategory: suggestion.hifz_category || '',
    repetitions: clampRepetitions(suggestion.repetition_target),
    deadline: /^\d{4}-\d{2}-\d{2}$/.test(due) ? due : '',
    reason: String(suggestion.reason || '').trim(),
    createsAssignment: false,
  }
}

/**
 * Prefill the existing assignment form. Publication stays on the form's confirm button.
 */
export function suggestionAssignmentDraft(suggestion, baseForm = {}, mode = 'use') {
  if (!suggestion || mode === 'dismiss') {
    return { mode: 'dismiss', createsAssignment: false, requiresConfirmation: false, focus: null, form: null }
  }
  const focus = mode === 'edit' ? 'controls' : 'confirm'
  return {
    mode: focus === 'controls' ? 'edit' : 'use',
    createsAssignment: false,
    requiresConfirmation: true,
    focus,
    form: assignmentFormFromSuggestion(suggestion, baseForm),
  }
}

export function assignmentFormFromSuggestion(suggestion, baseForm = {}) {
  const taskType = resolveTeacherTaskType(suggestion.kind, suggestion.hifz_category, suggestion.activity)
  let next = applyTeacherTaskType({
    ...baseForm,
    student_id: suggestion.student_id ? String(suggestion.student_id) : (baseForm.student_id || ''),
    student_ids: [],
    surah_number: String(suggestion.surah_number || ''),
    ayah_start: Number(suggestion.ayah_start) || 1,
    ayah_end: Number(suggestion.ayah_end) || Number(suggestion.ayah_start) || 1,
    repetition_target: clampRepetitions(suggestion.repetition_target),
    due_at: dueDate(suggestion.suggested_due_on, baseForm.due_at || ''),
    suggestion_id: Number(suggestion.id) || null,
    lesson_fields_edited: true,
  }, taskType)
  if (STAGES.includes(suggestion.hifz_category)) {
    next = { ...next, hifz_category: suggestion.hifz_category }
  }
  return next
}

export function suggestionStateAfterDismiss(current, { ok = false, id } = {}) {
  if (!ok) return { suggestion: current || null, createdAssignment: false }
  if (current && Number(current.id) === Number(id)) return { suggestion: null, createdAssignment: false }
  return { suggestion: current || null, createdAssignment: false }
}

function clampRepetitions(value) {
  const number = Number(value)
  if (!Number.isInteger(number) || number < 1) return 1
  return Math.min(50, number)
}

function dueDate(value, fallback) {
  const text = String(value || '')
  return /^\d{4}-\d{2}-\d{2}$/.test(text) ? text : String(fallback || '')
}
