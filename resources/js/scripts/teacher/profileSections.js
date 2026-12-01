const PROFILE_HOMEWORK = new Set(['tasks', 'homework'])
const PROFILE_PROGRESS = new Set(['progress', 'ai', 'recite', 'recitation', 'revision', 'focus', 'weak', 'analytics', 'practice', 'reports', 'memorisation', 'learning', 'history'])
const PROFILE_DETAILS = new Set(['details', 'guardians', 'notes', 'profile'])

/** Map a stored or linked section onto the five profile tabs. Messages stays an action, not a tab. */
export function canonicalTeacherProfileSection(section) {
  const value = String(section || '')
  if (PROFILE_HOMEWORK.has(value)) return 'tasks'
  if (value === 'attendance') return 'attendance'
  if (PROFILE_DETAILS.has(value)) return 'details'
  if (value === 'messages') return 'messages'
  if (value === 'overview' || value === '') return 'overview'
  if (PROFILE_PROGRESS.has(value)) return 'progress'
  return 'overview'
}

/** API section that already holds the data for a profile tab. */
export function teacherProfileFetchSection(section) {
  if (section === 'progress') return 'ai'
  if (section === 'tasks') return 'tasks'
  if (section === 'messages') return 'messages'
  return 'overview'
}
