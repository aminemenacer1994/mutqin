export const PARENT_PRIMARY_VIEWS = Object.freeze([
  'children',
  'learning',
  'reports',
  'messages',
  'profile',
])

export const PARENT_DETAIL_VIEWS = Object.freeze(['child', 'child-messages', 'more'])

export const PARENT_MORE_VIEWS = PARENT_DETAIL_VIEWS

export const PARENT_VIEWS = Object.freeze([...PARENT_PRIMARY_VIEWS, ...PARENT_DETAIL_VIEWS])

export const PARENT_CHILD_STORAGE_KEY = 'mutqin_parent_active_child'

export const PARENT_NAV = [
  { id: 'children', label: 'parent.nav_children', shortLabel: 'parent.nav_children_short', icon: 'bi bi-people' },
  { id: 'learning', label: 'parent.nav_learning', shortLabel: 'parent.nav_learning_short', icon: 'bi bi-journal-check' },
  { id: 'reports', label: 'parent.nav_reports', shortLabel: 'parent.nav_reports_short', icon: 'bi bi-file-earmark-text', mobile: false },
  { id: 'messages', label: 'parent.nav_messages', icon: 'bi bi-chat-left-text' },
  { id: 'profile', label: 'parent.nav_profile', icon: 'bi bi-person' },
]

/** Phone bottom bar: Children, Homework, Messages, Profile. Reports stay in the desktop menu. */
export const PARENT_MOBILE_NAV = Object.freeze([
  { id: 'children', label: 'parent.nav_children_short', icon: 'bi bi-people' },
  { id: 'learning', label: 'parent.nav_learning', icon: 'bi bi-journal-check' },
  { id: 'messages', label: 'parent.nav_messages', icon: 'bi bi-chat-left-text' },
  { id: 'profile', label: 'parent.nav_profile', icon: 'bi bi-person' },
])

export const PARENT_SIDEBAR_COLLAPSED_KEY = 'mutqin.parent.sidebarCollapsed'

export function parentNavActiveView(view) {
  const id = String(view || '').trim()
  if (id === 'child' || id === 'child-messages') return 'children'
  if (id === 'more') return 'children'
  if (id === 'settings' || id === 'profile') return 'profile'
  if (id === 'overview' || id === 'progress') return 'children'
  return PARENT_PRIMARY_VIEWS.includes(id) ? id : 'children'
}

/** Bottom bar: Children, Homework, Messages, and Profile. */
export function parentMobileNavActiveView(view) {
  const id = String(view || '').trim()
  if (id === 'learning') return 'learning'
  if (id === 'messages' || id === 'child-messages') return 'messages'
  if (id === 'settings' || id === 'profile') return 'profile'
  if (id === 'children' || id === 'child' || id === 'more' || id === 'overview' || id === 'progress') return 'children'
  return id === 'reports' ? 'reports' : 'children'
}

export function normalizeParentView(value, fallback = 'children') {
  const view = String(value || '').trim()
  if (view === 'more' || view === 'overview' || view === 'progress') return 'children'
  if (view === 'settings') return 'profile'
  return PARENT_VIEWS.includes(view) ? view : fallback
}

/** @param {string} view */
export function parentChildSelectorAllowsAll(view) {
  const id = String(view || '').trim()
  return ['messages', 'learning', 'children', 'reports'].includes(id)
}
