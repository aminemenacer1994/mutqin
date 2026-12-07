/** Ephemeral session keys that belong to one workspace. Preferences stay in localStorage. */
export const ACTIVE_PLATFORM_SESSION_KEY = 'mutqin.activePlatform'

export const PLATFORM_SESSION_PREFIXES = Object.freeze({
  learner: Object.freeze([
    'mutqin.activeSession',
    'mutqin.sessionState',
    'mutqin.practiceFocus',
    'mutqin.dashboardEntryIntent',
  ]),
  teacher: Object.freeze([
    'mutqin-teacher-task-draft:',
    'mutqin.teacher.session',
  ]),
  parent: Object.freeze([
    'mutqin.parent.session',
  ]),
})

const PLATFORMS = new Set(Object.keys(PLATFORM_SESSION_PREFIXES))

/**
 * Drop the other roles' session caches in this tab and remember the workspace being opened.
 * @param {string} nextPlatform
 * @param {{ sessionStorage?: Storage|null }} [stores]
 * @returns {{ cleared: number }}
 */
export function leaveForPlatform(nextPlatform, stores = {}) {
  const next = String(nextPlatform || '').trim().toLowerCase()
  const session = stores.sessionStorage
    ?? (typeof sessionStorage !== 'undefined' ? sessionStorage : null)
  if (!session || !PLATFORMS.has(next)) return { cleared: 0 }

  const keys = []
  for (let index = 0; index < session.length; index += 1) {
    const key = session.key(index)
    if (key) keys.push(key)
  }

  let cleared = 0
  for (const key of keys) {
    if (key === ACTIVE_PLATFORM_SESSION_KEY) continue
    const belongsToOtherRole = Object.entries(PLATFORM_SESSION_PREFIXES).some(([role, prefixes]) => (
      role !== next && prefixes.some((prefix) => key.startsWith(prefix))
    ))
    if (!belongsToOtherRole) continue
    try {
      session.removeItem(key)
      cleared += 1
    } catch {
      /* Storage is optional. */
    }
  }

  try {
    session.setItem(ACTIVE_PLATFORM_SESSION_KEY, next)
  } catch {
    /* Storage is optional. */
  }

  return { cleared }
}
