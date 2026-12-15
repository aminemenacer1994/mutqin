import {
  homeworkIndicatorFromDisplayStatus,
  homeworkParentStatusClass,
  homeworkStatusIcon,
  homeworkStatusLabelKey,
  resolveHomeworkIndicator,
} from '../learning/homeworkStatus.js'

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
    const aTime = dueTimestamp(a)
    const bTime = dueTimestamp(b)
    const aMissing = !Number.isFinite(aTime)
    const bMissing = !Number.isFinite(bTime)
    if (aMissing !== bMissing) return aMissing ? 1 : -1
    if (aTime !== bTime) return bTime - aTime
    return Number(b?.id || 0) - Number(a?.id || 0)
  })
}

/** Canonical indicator id for i18n (`learning.homework_status_*`). */
export function homeworkDisplayStatusKey(status) {
  return homeworkIndicatorFromDisplayStatus(status)
}

export function homeworkDisplayStatusClass(status) {
  return homeworkParentStatusClass(homeworkIndicatorFromDisplayStatus(status))
}

export function homeworkDisplayStatusIcon(status) {
  return homeworkStatusIcon(homeworkIndicatorFromDisplayStatus(status))
}

export function homeworkRowIndicator(row) {
  return resolveHomeworkIndicator(row)
}

export function homeworkRowStatusLabelKey(row) {
  return homeworkStatusLabelKey(resolveHomeworkIndicator(row))
}

/**
 * Parent-facing homework state. Needs revision stays distinct from in progress
 * without changing the learner indicator map.
 */
export function parentHomeworkPresentation(t, row) {
  const raw = String(row?.display_status || (row?.overdue ? 'overdue' : row?.status) || 'pending')
  if (raw === 'needs_correction' || raw === 'needs_revision' || row?.review_state === 'needs_correction') {
    return {
      className: 'is-revision',
      label: t('parent.homework_status_needs_revision'),
      icon: 'bi bi-arrow-repeat',
    }
  }
  const indicator = resolveHomeworkIndicator({ ...row, display_status: raw === 'overdue' ? 'overdue' : (row?.display_status || row?.status) })
  if (indicator === 'submitted') {
    return {
      className: 'is-submitted',
      label: t('parent.homework_status_awaiting_review'),
      icon: 'bi bi-hourglass-split',
    }
  }
  return {
    className: homeworkParentStatusClass(indicator),
    label: t(homeworkStatusLabelKey(indicator)),
    icon: homeworkStatusIcon(indicator),
  }
}

export function homeworkModalMode(status) {
  const key = homeworkIndicatorFromDisplayStatus(status)
  if (key === 'overdue') return 'overdue'
  if (key === 'in_progress') return 'active'
  if (key === 'submitted') return 'submitted'
  if (key === 'reviewed') return 'reviewed'
  return 'waiting'
}

/** Word-colour category for a saved recitation check. */
export function reviewWordCategory(word) {
  const visual = String(word?.visual_status || word?.highlight || '').toLowerCase()
  const status = String(word?.status || '').toLowerCase()
  if (visual === 'green' || status === 'correct' || status === 'matched') return 'matched'
  if (visual === 'amber' || visual === 'yellow' || ['uncertain', 'partial', 'minor_mistake'].includes(status)) return 'uncertain'
  if (visual === 'black' || visual === 'grey' || visual === 'gray' || ['missing', 'skipped', 'omitted'].includes(status)) return 'missing'
  if (visual === 'red' || ['wrong', 'mismatch', 'incorrect'].includes(status)) return 'flagged'
  return ''
}

/** Collapse teacher marks and word-check results onto the parent colour key. */
export function parentColourTone(category) {
  const key = String(category || '').toLowerCase()
  if (['matched', 'correct'].includes(key)) return 'matched'
  if (['uncertain', 'hesitation', 'fluency', 'partial', 'tajweed', 'makharij'].includes(key)) return 'uncertain'
  if (['missing', 'missing_word', 'skipped', 'omitted', 'other'].includes(key)) return 'missing'
  if (!key) return ''
  return 'flagged'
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
  if (homeworkIndicatorFromDisplayStatus(item?.display_status) === 'submitted') {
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