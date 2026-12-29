const PROFILE_HOMEWORK = new Set(['tasks', 'homework'])
const PROFILE_RECITATIONS = new Set(['ai', 'recite', 'recitation', 'history', 'recitations'])
const PROFILE_MEMORISATION = new Set(['memorisation', 'analytics', 'reports', 'focus', 'weak', 'revision', 'practice', 'learning'])
const PROFILE_DETAILS = new Set(['details', 'guardians', 'notes', 'profile'])

/** Map a stored or linked section onto Homework, Recitations, Progress, Learning plans, or Attendance. */
export function canonicalTeacherProfileSection(section) {
  const value = String(section || '')
  if (PROFILE_HOMEWORK.has(value)) return 'tasks'
  if (value === 'attendance') return 'attendance'
  if (PROFILE_DETAILS.has(value)) return 'details'
  if (value === 'messages') return 'tasks'
  if (value === 'plan' || value === 'plans') return 'plans'
  if (value === 'progress') return 'memorisation'
  if (PROFILE_RECITATIONS.has(value)) return 'recitations'
  if (PROFILE_MEMORISATION.has(value)) return 'memorisation'
  return 'tasks'
}

/** API section that holds the data for a profile tab; null skips a round-trip (meta-only tabs). */
export function teacherProfileFetchSection(section) {
  if (section === 'recitations') return 'ai'
  if (section === 'memorisation' || section === 'plans') return null
  if (section === 'tasks') return 'tasks'
  if (section === 'messages') return 'tasks'
  return 'overview'
}