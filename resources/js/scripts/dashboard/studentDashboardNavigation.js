export const STUDENT_DASHBOARD_PANES = Object.freeze(['home', 'learning', 'progress', 'messages', 'settings'])

/** Individual accounts use the student shell with these destinations only. */
export const INDIVIDUAL_DASHBOARD_PANES = Object.freeze(['progress', 'profile'])

/** Legacy sidebar destinations fold into Profile sections. */
export const INDIVIDUAL_PROFILE_SECTIONS = Object.freeze(['general', 'subscription', 'preferences', 'security'])

const INDIVIDUAL_PANE_SET = new Set(INDIVIDUAL_DASHBOARD_PANES)
const INDIVIDUAL_PROFILE_SECTION_SET = new Set(INDIVIDUAL_PROFILE_SECTIONS)
const INDIVIDUAL_PANE_ALIASES = Object.freeze({
  settings: 'profile',
  security: 'profile',
  photo: 'profile',
  home: 'progress',
  learning: 'progress',
  messages: 'progress',
  practice: 'progress',
  plan: 'profile',
  billing: 'profile',
  subscription: 'profile',
  downloads: 'profile',
  preferences: 'profile',
})

const INDIVIDUAL_PROFILE_SECTION_ALIASES = Object.freeze({
  profile: 'general',
  general: 'general',
  photo: 'general',
  plan: 'subscription',
  billing: 'subscription',
  subscription: 'subscription',
  downloads: 'preferences',
  preferences: 'preferences',
  security: 'security',
  password: 'security',
  'sign-in-methods': 'security',
  'delete-account': 'security',
  'personal-details': 'general',
})

const PANE_SET = new Set(STUDENT_DASHBOARD_PANES)
const CONTEXT_HASH_PANES = Object.freeze({
  '#ai-recite-results': 'home',
  '#achievements': 'home',
})

const PANE_ALIASES = Object.freeze({
  'my-learning': 'learning',
  my_learning: 'learning',
  activity: 'learning',
  practice: 'home',
  profile: 'settings',
})

/** Sidebar destinations. Profile and Log out are rendered by the shared account footer. */
export function studentNavItems({ messaging = false } = {}) {
  const items = [
    { id: 'home', label: 'dashboard.jump_home', icon: 'bi bi-house' },
    { id: 'learning', label: 'dashboard.jump_learning', mobileLabel: 'dashboard.jump_learning_mobile', icon: 'bi bi-journal-check' },
    { id: 'progress', label: 'dashboard.jump_progress', mobileLabel: 'dashboard.jump_progress', icon: 'bi bi-graph-up' },
  ]
  if (messaging) {
    items.push({ id: 'messages', label: 'dashboard.jump_messages', icon: 'bi bi-chat-left-text', mobile: false })
  }
  return items
}

/** Individual sidebar: Progress and Profile. Legacy Home links resolve to Progress. */
export function individualNavItems() {
  return [
    { id: 'progress', label: 'dashboard.jump_progress', icon: 'bi bi-graph-up' },
    { id: 'profile', label: 'dashboard.jump_profile', icon: 'bi bi-person' },
  ]
}

export function normalizeIndividualProfileSection(value, fallback = 'general') {
  const section = String(value || '').trim().toLowerCase()
  const aliased = INDIVIDUAL_PROFILE_SECTION_ALIASES[section] || section
  return INDIVIDUAL_PROFILE_SECTION_SET.has(aliased)
    ? aliased
    : (INDIVIDUAL_PROFILE_SECTION_SET.has(fallback) ? fallback : 'general')
}

export function individualProfileSectionFromLocation(locationLike, fallback = 'general') {
  if (!locationLike) return normalizeIndividualProfileSection(fallback)
  const hash = String(locationLike.hash || '').replace(/^#/, '').trim().toLowerCase()
  if (hash) {
    const aliased = INDIVIDUAL_PROFILE_SECTION_ALIASES[hash] || hash
    if (INDIVIDUAL_PROFILE_SECTION_SET.has(aliased)) return aliased
  }
  const params = new URLSearchParams(String(locationLike.search || '').replace(/^\?/, ''))
  const fromSection = params.get('section') || params.get('settings_section')
  if (fromSection) return normalizeIndividualProfileSection(fromSection, fallback)
  const tab = String(params.get('tab') || '').trim().toLowerCase()
  if (tab && tab !== 'profile' && INDIVIDUAL_PROFILE_SECTION_ALIASES[tab]) {
    return normalizeIndividualProfileSection(tab, fallback)
  }
  return normalizeIndividualProfileSection(fallback)
}

/** Bottom bar primary row (under 992px) — Home, My Learning, Progress, and Messages when allowed. */
export function studentMobilePrimaryNav({ messaging = false } = {}) {
  const items = [
    { id: 'home', label: 'dashboard.jump_home', mobileLabel: 'dashboard.jump_home', icon: 'bi bi-house' },
    {
      id: 'learning',
      label: 'dashboard.jump_learning',
      mobileLabel: 'dashboard.jump_learning_mobile',
      icon: 'bi bi-journal-check',
    },
    {
      id: 'progress',
      label: 'dashboard.jump_progress',
      mobileLabel: 'dashboard.jump_progress',
      icon: 'bi bi-graph-up',
    },
  ]
  if (messaging) {
    items.push({
      id: 'messages',
      label: 'dashboard.jump_messages',
      mobileLabel: 'dashboard.jump_messages_mobile',
      icon: 'bi bi-chat-left-text',
    })
  }
  return items
}

/** More sheet: teachers, saved sessions, profile, help. Practice and Activity are not destinations. */
export function studentMobileMoreNav({
  teacherSection = false,
  savedSessionsHref = '/memorisation?panel=saved',
} = {}) {
  const items = []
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
    { id: 'settings', label: 'dashboard.jump_profile', icon: 'bi bi-person' },
    { id: 'help', label: 'dashboard.more_help', icon: 'bi bi-question-circle', href: '/guides' },
  )
  return items
}

export function normalizeIndividualDashboardPane(value, fallback = 'progress') {
  const pane = String(value || '').trim().toLowerCase()
  const aliased = INDIVIDUAL_PANE_ALIASES[pane] || pane
  return INDIVIDUAL_PANE_SET.has(aliased) ? aliased : (INDIVIDUAL_PANE_SET.has(fallback) ? fallback : 'progress')
}

export function individualDashboardPaneFromLocation(locationLike, fallback = 'progress') {
  if (!locationLike) return normalizeIndividualDashboardPane(fallback)
  if (String(locationLike.hash || '').toLowerCase() === '#achievements') return 'progress'
  const params = new URLSearchParams(String(locationLike.search || '').replace(/^\?/, ''))
  const queryPane = params.get('tab') || params.get('settings_section')
  if (queryPane) return normalizeIndividualDashboardPane(queryPane, fallback)
  return normalizeIndividualDashboardPane(fallback)
}

export function individualDashboardUrlForPane(locationLike, pane, { progressWindow = null, profileSection = null } = {}) {
  const base = locationLike?.href || 'http://localhost/progress'
  const url = new URL(base, 'http://localhost')
  const normalized = normalizeIndividualDashboardPane(pane)
  url.searchParams.set('tab', normalized)
  url.searchParams.delete('view')
  url.searchParams.delete('from')
  url.searchParams.delete('to')
  url.searchParams.delete('settings_section')
  if (normalized === 'progress' && (progressWindow === 'week' || progressWindow === 'month' || progressWindow === 'all')) {
    url.searchParams.set('window', progressWindow)
  } else {
    url.searchParams.delete('window')
  }
  if (normalized === 'profile') {
    const section = normalizeIndividualProfileSection(
      profileSection
        || individualProfileSectionFromLocation(locationLike, 'general'),
    )
    url.searchParams.set('section', section)
  } else {
    url.searchParams.delete('section')
  }
  if (CONTEXT_HASH_PANES[url.hash.toLowerCase()]) url.hash = ''
  return `${url.pathname}${url.search}${url.hash}`
}

export function normalizeStudentDashboardPane(value, fallback = 'home') {
  const pane = String(value || '').trim().toLowerCase()
  const aliased = PANE_ALIASES[pane] || pane
  return PANE_SET.has(aliased) ? aliased : (PANE_SET.has(fallback) ? fallback : 'home')
}

/** My Learning is homework. Older Activity and History links stay on that page. */
export function studentLearningSectionFromLocation() {
  return 'homework'
}

export function studentDashboardPaneFromLocation(locationLike, fallback = 'home') {
  if (!locationLike) return normalizeStudentDashboardPane(fallback)
  if (String(locationLike.hash || '').toLowerCase() === '#achievements') return 'home'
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
  { clearContextHash = false, progressWindow = null, progressFrom = null, progressTo = null, learningSection = null } = {},
) {
  const base = locationLike?.href || 'http://localhost/progress'
  const url = new URL(base, 'http://localhost')
  const normalized = normalizeStudentDashboardPane(pane)
  url.searchParams.set('tab', normalized)
  url.searchParams.delete('view')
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
  const requested = String(pane || '').trim().toLowerCase()
  // Individual Progress is a real tab. The student shell still folds that query back to Home.
  url.searchParams.set('tab', requested === 'progress' ? 'progress' : normalizeStudentDashboardPane(pane))
  return `${url.pathname}${url.search}${url.hash}`
}

export function studentDashboardHistoryState(currentState, pane, scrollY = 0, normalize = normalizeStudentDashboardPane) {
  const normalizePane = typeof normalize === 'function' ? normalize : normalizeStudentDashboardPane
  return {
    ...(currentState && typeof currentState === 'object' ? currentState : {}),
    studentDashboardPane: normalizePane(pane),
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
