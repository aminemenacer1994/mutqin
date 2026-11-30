export const STUDENT_DASHBOARD_PANES = Object.freeze(['home', 'learning', 'practice', 'progress', 'activity', 'messages', 'settings'])

const PANE_SET = new Set(STUDENT_DASHBOARD_PANES)
const CONTEXT_HASH_PANES = Object.freeze({
  '#ai-recite-results': 'progress',
  '#achievements': 'progress',
})

/** Full sidebar destinations — desktop keeps activity, messages, and settings visible. */
export function studentNavItems({ learning = false, messaging = false } = {}) {
  const items = [
    { id: 'home', label: 'dashboard.jump_home', icon: 'bi bi-house' },
  ]
  if (learning) {
    items.push({ id: 'learning', label: 'dashboard.jump_learning', mobileLabel: 'dashboard.jump_learning_mobile', icon: 'bi bi-journal-check' })
  }
  items.push(
    { id: 'practice', label: 'dashboard.jump_practice', mobileLabel: 'dashboard.jump_practice_mobile', icon: 'bi bi-play-circle' },
    { id: 'progress', label: 'dashboard.jump_progress', icon: 'bi bi-graph-up' },
    { id: 'activity', label: 'dashboard.jump_activity', icon: 'bi bi-clock-history', mobile: false },
  )
  if (messaging) {
    items.push({ id: 'messages', label: 'dashboard.jump_messages', icon: 'bi bi-chat-left-text', mobile: false })
  }
  return items
}

/** Bottom bar primary row (under 992px) — Home, My Learning, Practise, Progress. */
export function studentMobilePrimaryNav({ learning = false } = {}) {
  const items = [
    { id: 'home', label: 'dashboard.jump_home', mobileLabel: 'dashboard.jump_home', icon: 'bi bi-house' },
  ]
  if (learning) {
    items.push({
      id: 'learning',
      label: 'dashboard.jump_learning',
      mobileLabel: 'dashboard.jump_learning_mobile',
      icon: 'bi bi-journal-check',
    })
  }
  items.push(
    { id: 'practice', label: 'dashboard.jump_practice', mobileLabel: 'dashboard.jump_practice_mobile', icon: 'bi bi-play-circle' },
    { id: 'progress', label: 'dashboard.jump_progress', icon: 'bi bi-graph-up' },
  )
  return items
}

/** More sheet: activity, messages, teachers, saved sessions, settings, help. */
export function studentMobileMoreNav({
  messaging = false,
  teacherSection = false,
  savedSessionsHref = '/memorisation?panel=saved',
} = {}) {
  const items = [
    { id: 'activity', label: 'dashboard.jump_activity', icon: 'bi bi-clock-history' },
  ]
  if (messaging) {
    items.push({
      id: 'messages',
      label: 'dashboard.jump_messages',
      mobileLabel: 'dashboard.jump_messages_mobile',
      icon: 'bi bi-chat-left-text',
    })
  }
  if (teacherSection) {
    items.push({
      id: 'teachers',
      label: 'dashboard.settings_teachers_title',
      icon: 'bi bi-people',
    })
  }
  items.push(
    {
      id: 'saved',
      label: 'dashboard.more_saved_sessions',
      icon: 'bi bi-bookmark-heart',
      href: savedSessionsHref,
    },
    { id: 'settings', label: 'dashboard.jump_settings', icon: 'bi bi-gear' },
    { id: 'help', label: 'dashboard.more_help', icon: 'bi bi-question-circle', href: '/guides' },
  )
  return items
}

export function normalizeStudentDashboardPane(value, fallback = 'home') {
  const pane = String(value || '').trim().toLowerCase()
  if (pane === 'my-learning' || pane === 'my_learning') return 'learning'
  if (pane === 'practice') return 'practice'
  return PANE_SET.has(pane) ? pane : (PANE_SET.has(fallback) ? fallback : 'home')
}

export function studentDashboardPaneFromLocation(locationLike, fallback = 'home') {
  if (!locationLike) return normalizeStudentDashboardPane(fallback)
  if (String(locationLike.hash || '').toLowerCase() === '#achievements') return 'progress'
  const params = new URLSearchParams(String(locationLike.search || '').replace(/^\?/, ''))
  const queryPane = params.get('tab')
  if (queryPane) return normalizeStudentDashboardPane(queryPane, fallback)
  const hashPane = CONTEXT_HASH_PANES[String(locationLike.hash || '').toLowerCase()]
  return normalizeStudentDashboardPane(hashPane, fallback)
}

export function progressWindowFromSearch(search) {
  const params = new URLSearchParams(String(search || '').replace(/^\?/, ''))
  const raw = String(params.get('window') || '').trim().toLowerCase()
  if (raw === 'week') return 'week'
  if (raw === 'month') return 'month'
  if (raw === 'custom') return 'custom'
  return null
}

export function progressCustomRangeFromSearch(search) {
  const params = new URLSearchParams(String(search || '').replace(/^\?/, ''))
  return {
    from: String(params.get('from') || '').slice(0, 10),
    to: String(params.get('to') || '').slice(0, 10),
  }
}

export function studentDashboardUrlForPane(
  locationLike,
  pane,
  { clearContextHash = false, progressWindow = null, progressFrom = null, progressTo = null } = {},
) {
  const base = locationLike?.href || 'http://localhost/progress'
  const url = new URL(base, 'http://localhost')
  const normalized = normalizeStudentDashboardPane(pane)
  url.searchParams.set('tab', normalized)
  if (normalized === 'progress' && (progressWindow === 'week' || progressWindow === 'month' || progressWindow === 'custom')) {
    url.searchParams.set('window', progressWindow)
    if (progressWindow === 'custom' && progressFrom && progressTo) {
      url.searchParams.set('from', progressFrom)
      url.searchParams.set('to', progressTo)
    } else {
      url.searchParams.delete('from')
      url.searchParams.delete('to')
    }
  } else {
    url.searchParams.delete('window')
    url.searchParams.delete('from')
    url.searchParams.delete('to')
  }
  if (clearContextHash && CONTEXT_HASH_PANES[url.hash.toLowerCase()]) url.hash = ''
  return `${url.pathname}${url.search}${url.hash}`
}

export function studentDashboardReturnHref(base, pane) {
  const url = new URL(String(base || '/dashboard'), 'http://localhost')
  url.searchParams.set('tab', normalizeStudentDashboardPane(pane))
  return `${url.pathname}${url.search}${url.hash}`
}

export function studentDashboardHistoryState(currentState, pane, scrollY = 0) {
  return {
    ...(currentState && typeof currentState === 'object' ? currentState : {}),
    studentDashboardPane: normalizeStudentDashboardPane(pane),
    studentDashboardScrollY: Math.max(0, Number(scrollY) || 0),
  }
}

export function studentDashboardPaneFromHistory(eventState, locationLike, fallback = 'home') {
  const statePane = eventState?.studentDashboardPane
  return statePane
    ? normalizeStudentDashboardPane(statePane, fallback)
    : studentDashboardPaneFromLocation(locationLike, fallback)
}

export function isStudentDashboardContextHash(hash) {
  return Boolean(CONTEXT_HASH_PANES[String(hash || '').toLowerCase()])
}