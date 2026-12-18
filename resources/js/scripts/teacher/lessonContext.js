import { applyTeacherTaskType } from './taskTypes.js'

/**
 * Apply one student's saved category and passage.
 * A classroom onboarding lesson preference is ignored even if it is passed in.
 */
function planPrefillForStudent(student) {
  const context = student?.lesson_context
  if (!context || typeof context !== 'object') return null
  if (context.has_open_assignment) return null
  if (context.plan_prefill && typeof context.plan_prefill === 'object') return context.plan_prefill
  if (context.source === 'plan') return context
  return null
}

export function applyStudentLessonContext(form, student) {
  const context = student?.lesson_context
  const studentId = student?.id ? String(student.id) : (form?.student_id || '')
  const next = { ...form, student_id: studentId, lesson_fields_edited: false }
  const plan = planPrefillForStudent(student)
  const source = plan || context
  if (!source || typeof source !== 'object') return next

  if (source.task_type) {
    const typed = applyTeacherTaskType(next, source.task_type)
    Object.assign(next, typed)
    if (source.hifz_category) next.hifz_category = source.hifz_category
    if (source.kind) next.kind = source.kind
    if (source.activity) next.activity = source.activity
    if (typeof source.recording_required === 'boolean') next.recording_required = source.recording_required
  }
  if (source.surah_number) {
    next.surah_number = String(source.surah_number)
    next.ayah_start = Number(source.ayah_start || 1)
    next.ayah_end = Number(source.ayah_end || source.ayah_start || 1)
  }
  if (plan) {
    if (plan.repetition_target) next.repetition_target = Number(plan.repetition_target)
    if (plan.due_on) next.due_at = String(plan.due_on).slice(0, 10)
    if (plan.instructions && !String(form?.feedback || '').trim()) next.feedback = String(plan.instructions)
    next.learning_plan_id = plan.learning_plan_id || null
    next.learning_plan_item_id = plan.learning_plan_item_id || null
    next.plan_prefilled = true
  } else {
    next.plan_prefilled = false
    next.learning_plan_id = null
    next.learning_plan_item_id = null
  }
  next.lesson_fields_edited = false
  return next
}

/** Fields stored on that student's own assignment. Edited forms stay as the teacher left them. */
export function lessonPayloadForStudent(form, student) {
  const source = form?.lesson_fields_edited ? form : applyStudentLessonContext(form, student)
  return {
    kind: source.kind,
    hifz_category: source.hifz_category,
    activity: source.activity || null,
    recording_required: Boolean(source.recording_required),
    surah_number: Number(source.surah_number),
    ayah_start: Number(source.ayah_start),
    ayah_end: Number(source.ayah_end),
  }
}
