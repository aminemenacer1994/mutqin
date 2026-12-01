import { applyTeacherTaskType } from './taskTypes.js'

/**
 * Apply one student's saved category and passage.
 * A classroom onboarding lesson preference is ignored even if it is passed in.
 */
export function applyStudentLessonContext(form, student) {
  const context = student?.lesson_context
  const studentId = student?.id ? String(student.id) : (form?.student_id || '')
  const next = { ...form, student_id: studentId, lesson_fields_edited: false }
  if (!context || typeof context !== 'object') return next

  if (context.task_type) {
    const typed = applyTeacherTaskType(next, context.task_type)
    Object.assign(next, typed)
    if (context.hifz_category) next.hifz_category = context.hifz_category
    if (context.kind) next.kind = context.kind
    if (context.activity) next.activity = context.activity
    if (typeof context.recording_required === 'boolean') next.recording_required = context.recording_required
  }
  if (context.surah_number) {
    next.surah_number = String(context.surah_number)
    next.ayah_start = Number(context.ayah_start || 1)
    next.ayah_end = Number(context.ayah_end || context.ayah_start || 1)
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
