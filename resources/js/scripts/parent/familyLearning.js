const ARABIC_RE = /[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF]/

export const DEFAULT_LEARNING_FILTERS = {
  activity: null,
  status: 'all',
  from: '',
  to: '',
}

export function hasLearningFiltersActive(filters = {}) {
  return Boolean(
    filters.activity
    || (filters.status && filters.status !== 'all')
    || filters.from
    || filters.to,
  )
}

export function resetLearningFilters() {
  return { ...DEFAULT_LEARNING_FILTERS }
}

function dueTimestamp(row) {
  const raw = row?.assignment?.due_at || row?.due_at
  if (!raw) return Number.POSITIVE_INFINITY
  const date = new Date(raw)
  return Number.isNaN(date.getTime()) ? Number.POSITIVE_INFINITY : date.getTime()
}

export function isLearningRowOverdue(row) {
  if (!row) return false
  if (row.display_status === 'overdue') return true
  return Boolean(row.overdue)
}

export function sortLearningRows(rows = []) {
  return [...rows].sort((a, b) => {
    const overdueA = isLearningRowOverdue(a) ? 0 : 1
    const overdueB = isLearningRowOverdue(b) ? 0 : 1
    if (overdueA !== overdueB) return overdueA - overdueB
    return dueTimestamp(a) - dueTimestamp(b)
  })
}

export function homeworkDisplayStatusKey(status) {
  if (status === 'pending') return 'pending'
  if (status === 'in_progress') return 'in_progress'
  if (status === 'awaiting_confirmation') return 'awaiting_confirmation'
  if (status === 'completed') return 'completed'
  if (status === 'overdue') return 'overdue'
  if (status === 'needs_correction') return 'needs_correction'
  return status || 'pending'
}

export function homeworkDisplayStatusClass(status) {
  if (status === 'overdue') return 'is-late'
  if (status === 'completed') return 'is-ok'
  if (status === 'awaiting_confirmation') return 'is-open'
  if (status === 'needs_correction') return 'is-late'
  if (status === 'in_progress') return 'is-quiet'
  if (status === 'pending') return 'is-quiet'
  return 'is-quiet'
}

export function homeworkDisplayStatusIcon(status) {
  if (status === 'overdue') return 'bi bi-clock'
  if (status === 'completed') return 'bi bi-check-circle'
  if (status === 'awaiting_confirmation') return 'bi bi-hourglass'
  if (status === 'needs_correction') return 'bi bi-arrow-repeat'
  if (status === 'in_progress') return 'bi bi-pencil'
  return 'bi bi-circle'
}

export function passageTitleDirection(text) {
  return ARABIC_RE.test(String(text || '')) ? 'rtl' : 'ltr'
}

function normaliseNote(text) {
  return String(text || '').trim().toLocaleLowerCase()
}

export function sharedReviewedAssessment(item) {
  const assessment = item?.latest_assessment
  if (!assessment || assessment.source !== 'teacher_reviewed') return null
  const hasNote = Boolean(String(assessment.teacher_note || '').trim())
  const hasRecording = Boolean(assessment.has_recording && assessment.recording_url)
  const hasScore = assessment.word_match_percent !== null && assessment.word_match_percent !== undefined
  if (!hasNote && !hasRecording && !hasScore) return null
  return assessment
}

export function visibleAssignmentFeedback(item) {
  const feedback = String(item?.teacher_feedback || '').trim()
  if (!feedback) return ''
  const reviewNote = String(sharedReviewedAssessment(item)?.teacher_note || '').trim()
  if (reviewNote && normaliseNote(feedback) === normaliseNote(reviewNote)) return ''
  return feedback
}

export function publishedHomeworkFeedback(item) {
  const published = item?.published_feedback
  if (!published) return null
  const body = String(published.body || '').trim()
  const hasAudio = Boolean(published.audio?.available && published.audio?.url)
  if (!body && !hasAudio) return null
  return published
}

function assignmentVoiceAudio(item, role) {
  const audio = item?.assignment?.voice_instructions?.[role]
  if (!audio?.available || !audio?.url) return null
  return audio
}

export function assignmentVoiceInstruction(item) {
  return assignmentVoiceAudio(item, 'instruction')
}

export function assignmentRecitationDemo(item) {
  return assignmentVoiceAudio(item, 'recitation_demo')
}

export function learningTermHelp(t, item) {
  const activity = item?.assignment?.activity
  const stage = activity === 'hifz' ? item?.assignment?.hifz_category : null
  const parts = []
  const activityHelp = translated(t, activity ? `parent.activity_${activity}_help` : '')
  const stageHelp = translated(t, stage ? `parent.hifz_${stage}_help` : '')
  if (activityHelp) parts.push(activityHelp)
  if (stageHelp) parts.push(stageHelp)
  if (item?.display_status === 'awaiting_confirmation') {
    const reviewHelp = translated(t, 'parent.homework_awaiting_confirmation_help')
    if (reviewHelp) parts.push(reviewHelp)
  }
  return parts.join(' ')
}

export function mushafCategoryHelp(t, category) {
  return translated(t, category ? `parent.mushaf_category_${category}_help` : '')
}

function translated(t, key) {
  if (!key) return ''
  const label = t(key)
  return label && label !== key ? label : ''
}

export function homeworkDetailHasContent(item) {
  return Boolean(
    String(item?.instructions || '').trim()
    || visibleAssignmentFeedback(item)
    || assignmentVoiceInstruction(item)
    || assignmentRecitationDemo(item)
    || publishedHomeworkFeedback(item)
    || sharedReviewedAssessment(item)
    || (Array.isArray(item?.history) && item.history.length)
    || (Array.isArray(item?.mushaf_annotations) && item.mushaf_annotations.length)
    || item?.supervision?.acknowledged,
  )
}