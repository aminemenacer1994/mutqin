/**
 * Toast copy for teacher feedback and homework review actions, keyed to what was persisted.
 */

/** @typedef {'feedback' | 'return' | 'complete' | 'reopen'} TeacherHomeworkPersistedOperation */

/**
 * i18n key (without `teacher.` prefix) after a feedback note is saved.
 * Voice-only means audio with no written body; text-only and text+voice use the generic feedback line.
 *
 * @param {object | null | undefined} message Persisted assignment message from the API
 * @param {{ text?: string, hadRecording?: boolean }} [draft]
 */
export function teacherFeedbackSentKey(message = null, draft = {}) {
  const body = String(draft.text ?? message?.body ?? '').trim()
  const hasVoice = Boolean(draft.hadRecording || message?.audio?.available)
  if (hasVoice && !body) return 'voice_feedback_sent'
  return 'feedback_sent'
}

/**
 * i18n key (without `teacher.` prefix) for approve / return / reopen, not standalone feedback.
 *
 * @param {TeacherHomeworkPersistedOperation} operation
 */
export function teacherHomeworkOperationKey(operation) {
  switch (operation) {
    case 'return':
      return 'task_revision_notice'
    case 'complete':
      return 'task_completed_notice'
    case 'reopen':
      return 'reopen_homework_saved'
    default:
      return null
  }
}