import {
  calendarPartsForValue,
  calendarPartsInTimeZone,
  compareYmd,
  daysBetweenYmd,
  isPastDueCalendarDay,
  resolveViewerTimeZone,
} from '../../utils/appDateTime.js'
import { homeworkDisplayStatusClass } from './familyLearning.js'

const DUE_SOON_MS = 48 * 60 * 60 * 1000
const WEEK_MS = 7 * 24 * 60 * 60 * 1000

function dueInstant(row) {
  return row?.due_on || row?.due_at
}

export function isHomeworkOverdue(row) {
  return Boolean(row?.overdue) || row?.display_status === 'overdue' || row?.status === 'overdue'
}

export function isDueSoon(row, now = new Date(), timeZone) {
  const dueValue = dueInstant(row)
  if (!dueValue || isHomeworkOverdue(row)) return false
  const due = new Date(dueValue)
  if (Number.isNaN(due.getTime())) return false
  const delta = due.getTime() - now.getTime()
  return delta > 0 && delta <= DUE_SOON_MS
}

export function isDueToday(row, now = new Date(), timeZone) {
  const dueValue = dueInstant(row)
  if (!dueValue || isHomeworkOverdue(row)) return false
  const due = calendarPartsForValue(dueValue, timeZone)
  if (!due) return false
  const today = calendarPartsInTimeZone(now, resolveViewerTimeZone(timeZone))
  return compareYmd(due, today) === 0
}

export function isDueThisWeek(row, now = new Date(), timeZone) {
  const dueValue = dueInstant(row)
  if (!dueValue || isHomeworkOverdue(row)) return false
  const due = calendarPartsForValue(dueValue, timeZone)
  if (!due) return false
  const today = calendarPartsInTimeZone(now, resolveViewerTimeZone(timeZone))
  const days = daysBetweenYmd(today, due)
  return days > 0 && days <= 7
}

export function isHomeworkDateOverdue(row, now = new Date(), timeZone) {
  if (isHomeworkOverdue(row)) return true
  return isPastDueCalendarDay(dueInstant(row), timeZone, now)
}

export function homeworkForChild(homework, childId) {
  return (homework || []).filter((row) => Number(row.child_id) === Number(childId))
}

export function countUrgent({ homework = [], feedback = [], messageUnread = 0 } = {}, now = new Date()) {
  const overdue = (homework || []).filter(isHomeworkOverdue).length
  const dueSoon = (homework || []).filter((row) => isDueSoon(row, now)).length
  const unreadFeedback = (feedback || []).filter((row) => row.unread).length
  const unreadMessages = Number(messageUnread || 0)
  return overdue + dueSoon + unreadFeedback + unreadMessages
}

export function countUpcomingHomework(homework = [], now = new Date()) {
  return (homework || []).filter((row) => !isHomeworkOverdue(row) && (row.due_at || row.status !== 'completed')).length
}

export function homeStatusSubtitle(t, { homework = [], feedback = [], messageUnread = 0, hasChildren = true } = {}, now = new Date()) {
  if (!hasChildren) return t('parent.home_status_no_children')
  const urgent = countUrgent({ homework, feedback, messageUnread }, now)
  if (urgent > 0) {
    return urgent === 1 ? t('parent.home_status_urgent_one') : t('parent.home_status_urgent', { count: urgent })
  }
  const upcoming = (homework || []).filter((row) => !isHomeworkOverdue(row)).length
  if (upcoming > 0) {
    return upcoming === 1 ? t('parent.home_status_upcoming_one') : t('parent.home_status_upcoming', { count: upcoming })
  }
  return t('parent.home_status_clear')
}

const ATTENTION_REASON_KEYS = {
  overdue: 'parent.attention_why_overdue',
  due_soon: 'parent.attention_why_due_soon',
  feedback: 'parent.attention_why_feedback',
  messages: 'parent.attention_why_messages',
  attendance: 'parent.attention_why_attendance',
}

export function buildAttentionItems({
  t,
  homework = [],
  feedback = [],
  messageUnread = 0,
  attendanceAlerts = [],
  formatWhen,
  activityName,
  passageLabel,
}, now = new Date()) {
  const items = []

  ;(homework || []).filter(isHomeworkOverdue).forEach((row) => {
    const task = [activityName(t, row.activity), passageLabel(row)].filter(Boolean).join(' · ')
    items.push({
      id: `overdue-${row.id}`,
      rank: 0,
      kind: 'overdue',
      icon: 'bi bi-exclamation-circle',
      childId: row.child_id,
      name: row.child_name,
      detail: task
        ? t('parent.attention_overdue_when', { task, when: formatWhen(row.due_at) || t('parent.homework_overdue') })
        : t('parent.attention_overdue', { task: t('parent.nav_learning') }),
      reason: t(ATTENTION_REASON_KEYS.overdue),
      action: t('parent.attention_open_homework'),
    })
  })

  ;(homework || []).filter((row) => isDueSoon(row, now)).forEach((row) => {
    const task = [activityName(t, row.activity), passageLabel(row)].filter(Boolean).join(' · ')
    items.push({
      id: `due-soon-${row.id}`,
      rank: 1,
      kind: 'due_soon',
      icon: 'bi bi-alarm',
      childId: row.child_id,
      name: row.child_name,
      detail: task
        ? t('parent.attention_due', { task, when: formatWhen(row.due_at) })
        : t('parent.attention_due_soon'),
      reason: t(ATTENTION_REASON_KEYS.due_soon),
      action: t('parent.attention_open_homework'),
    })
  })

  ;(feedback || []).filter((row) => row.unread).forEach((row) => {
    items.push({
      id: `feedback-${row.id}`,
      rank: 2,
      kind: 'feedback',
      icon: 'bi bi-chat-square-text',
      childId: row.child_id,
      name: row.child_name,
      detail: row.excerpt || t('teacher.voice_feedback'),
      reason: t(ATTENTION_REASON_KEYS.feedback),
      action: t('parent.attention_open_progress'),
    })
  })

  ;(attendanceAlerts || []).forEach((row) => {
    const when = formatWhen(row.date) || row.date
    items.push({
      id: `attendance-${row.child_id}-${row.date}`,
      rank: 2.5,
      kind: 'attendance',
      icon: row.status === 'late' ? 'bi bi-clock' : 'bi bi-calendar-x',
      childId: row.child_id,
      name: row.child_name,
      detail: t('parent.attention_attendance_detail', {
        status: t(`parent.attendance_${row.status}`),
        when,
      }),
      reason: t(ATTENTION_REASON_KEYS.attendance),
      action: t('parent.attention_open_progress'),
    })
  })

  const unread = Number(messageUnread || 0)
  if (unread > 0) {
    items.push({
      id: 'unread-messages',
      rank: 3,
      kind: 'messages',
      icon: 'bi bi-chat-heart',
      childId: null,
      name: t('parent.attention_messages_name'),
      detail: unread === 1 ? t('parent.attention_messages_one') : t('parent.attention_messages', { count: unread }),
      reason: t(ATTENTION_REASON_KEYS.messages),
      action: t('parent.attention_open_messages'),
    })
  }

  return items.sort((a, b) => a.rank - b.rank || String(a.name).localeCompare(String(b.name)))
}

export function attentionHomeworkIds(items = []) {
  return new Set(
    (items || [])
      .filter((row) => row.kind === 'overdue' || row.kind === 'due_soon')
      .map((row) => Number(String(row.id).replace(/^(overdue|due-soon)-/, ''))),
  )
}

export function attentionFeedbackIds(items = []) {
  return new Set(
    (items || [])
      .filter((row) => row.kind === 'feedback')
      .map((row) => Number(String(row.id).replace(/^feedback-/, ''))),
  )
}

export function homeworkExcludingAttention(homework = [], attentionItems = []) {
  const skip = attentionHomeworkIds(attentionItems)
  return (homework || []).filter((row) => !skip.has(Number(row.id)))
}

export function feedbackExcludingAttention(feedback = [], attentionItems = []) {
  const skip = attentionFeedbackIds(attentionItems)
  return (feedback || []).filter((row) => !row.unread || !skip.has(Number(row.id)))
}

export function resolveFocusChild(children = [], selectedChildId = null) {
  const list = Array.isArray(children) ? children : []
  if (selectedChildId) {
    return list.find((row) => Number(row.id) === Number(selectedChildId)) || null
  }
  if (list.length === 1) return list[0]
  return null
}

export function nextScheduledHomework(homework = [], childId = null) {
  const rows = (homework || []).filter((row) => {
    if (childId && Number(row.child_id) !== Number(childId)) return false
    return Boolean(row.due_at) && !isHomeworkOverdue(row)
  })
  return upcomingHomeworkRows(rows, 1)[0] || null
}

export function weeklyProgressCards(t, children = [], selectedChildId = null) {
  const list = (children || []).filter((child) => child.permissions?.progress || child.permissions?.assignments)
  const scoped = selectedChildId ? list.filter((row) => Number(row.id) === Number(selectedChildId)) : list
  return scoped
    .map((child) => {
      const weekly = child.weekly || { completed: 0, due: 0, practice_ayahs: 0 }
      const total = Number(weekly.completed || 0) + Number(weekly.due || 0)
      return {
        childId: child.id,
        childName: child.name,
        completed: Number(weekly.completed || 0),
        due: Number(weekly.due || 0),
        practiceAyahs: Number(weekly.practice_ayahs || 0),
        total,
        label: t('teacher.learner_header_line', {
          done: Number(weekly.completed || 0),
          total,
          open: Number(weekly.due || 0),
        }),
        practiceLabel: weekly.practice_ayahs
          ? (weekly.practice_ayahs === 1
            ? t('parent.home_weekly_practice_one')
            : t('parent.home_weekly_practice', { count: weekly.practice_ayahs }))
          : t('parent.home_weekly_practice_none'),
      }
    })
    .filter((row) => row.total > 0 || row.practiceAyahs > 0)
}

export function todayHomeworkRows(homework = [], now = new Date(), limit = 5) {
  const rows = homework || []
  const priority = rows
    .filter((row) => isHomeworkOverdue(row) || isDueToday(row, now))
    .slice()
    .sort((a, b) => {
      const overdueA = isHomeworkOverdue(a) ? 0 : 1
      const overdueB = isHomeworkOverdue(b) ? 0 : 1
      if (overdueA !== overdueB) return overdueA - overdueB
      const dueA = a.due_at ? new Date(a.due_at).getTime() : Number.POSITIVE_INFINITY
      const dueB = b.due_at ? new Date(b.due_at).getTime() : Number.POSITIVE_INFINITY
      return dueA - dueB
    })
  if (priority.length) return priority.slice(0, limit)
  return upcomingHomeworkRows(rows, Math.min(limit, 3), now)
}

export function upcomingHomeworkRows(homework = [], limit = 5, now = new Date()) {
  return (homework || [])
  .filter((row) => !isHomeworkOverdue(row))
  .slice()
  .sort((a, b) => {
    if (a.due_at && b.due_at) return new Date(a.due_at) - new Date(b.due_at)
    if (a.due_at) return -1
    if (b.due_at) return 1
    return Number(a.id) - Number(b.id)
  })
  .slice(0, limit)
}

export function latestFeedbackRows(feedback = [], limit = 3) {
  return [...(feedback || [])]
    .sort((a, b) => {
      const aTime = Date.parse(a?.at || '') || 0
      const bTime = Date.parse(b?.at || '') || 0
      if (aTime !== bTime) return bTime - aTime
      return Number(b?.id || 0) - Number(a?.id || 0)
    })
    .slice(0, limit)
}

/** Open homework, newest deadline first. */
export function recentHomeworkRows(homework = [], limit = 5) {
  return [...(homework || [])]
    .sort((a, b) => {
      const aTime = Date.parse(a?.due_at || a?.at || '') || 0
      const bTime = Date.parse(b?.due_at || b?.at || '') || 0
      if (aTime !== bTime) return bTime - aTime
      return Number(b?.id || 0) - Number(a?.id || 0)
    })
    .slice(0, limit)
}

/**
 * Mutually exclusive homework counts from the guardian monitoring snapshot.
 * Open excludes tasks already counted as overdue or awaiting review.
 */
export function homeworkOverviewCounts(children = []) {
  const totals = { completed: 0, awaiting: 0, overdue: 0, open: 0, shared: false }
  ;(children || []).forEach((child) => {
    const tasks = child?.monitoring?.tasks
    if (!tasks) return
    totals.shared = true
    const awaiting = Number(tasks.awaiting_review || 0)
    const overdue = Number(tasks.overdue || 0)
    const outstanding = Number(tasks.outstanding || 0)
    totals.completed += Number(tasks.completed || 0)
    totals.awaiting += awaiting
    totals.overdue += overdue
    totals.open += Math.max(0, outstanding - awaiting - overdue)
  })
  return totals
}

export function childHomeworkPill(t, child, homework = [], now = new Date()) {
  if (!child.permissions?.assignments) {
    return { tone: 'quiet', icon: 'bi bi-lock', text: t('parent.child_private') }
  }
  const rows = homeworkForChild(homework, child.id)
  const overdue = rows.filter(isHomeworkOverdue).length
  const dueWeek = rows.filter((row) => isDueThisWeek(row, now)).length
  const active = Number(child.assignments?.active || 0)

  if (overdue > 0) {
    return {
      tone: 'late',
      icon: 'bi bi-exclamation-circle',
      text: overdue === 1 ? t('parent.child_overdue_one') : t('parent.child_overdue', { count: overdue }),
    }
  }
  if (dueWeek > 0) {
    return {
      tone: 'open',
      icon: 'bi bi-calendar-week',
      text: dueWeek === 1 ? t('parent.child_due_week_one') : t('parent.child_due_week', { count: dueWeek }),
    }
  }
  if (active > 0) {
    return { tone: 'ok', icon: 'bi bi-check-circle', text: t('parent.child_on_track') }
  }
  return { tone: 'ok', icon: 'bi bi-check-circle', text: t('parent.child_caught_up') }
}

export function homeworkRowStatusClass(row, now = new Date()) {
  const status = row?.display_status || (isHomeworkOverdue(row) ? 'overdue' : row?.status)
  if (status === 'overdue' || isHomeworkOverdue(row)) return 'is-late'
  if (!row?.display_status && isDueSoon(row, now)) return 'is-open'
  return homeworkDisplayStatusClass(status)
}