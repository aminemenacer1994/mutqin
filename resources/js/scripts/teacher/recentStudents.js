export const RECENT_STUDENT_LIMIT = 5

const STORAGE_PREFIX = 'mutqin.teacher.recentStudents.v1'

function storageKey(teacherId) {
  return `${STORAGE_PREFIX}.${Number(teacherId) || 0}`
}

function normalizeEntry(raw) {
  const id = Number(raw?.id)
  if (!id) return null
  const name = String(raw?.name || '').trim()
  if (!name) return null
  return {
    id,
    name,
    avatar_url: raw.avatar_url ?? raw.avatarUrl ?? null,
    avatar_initials: raw.avatar_initials ?? raw.avatarInitials ?? null,
  }
}

export function isViewableStudent(student) {
  if (!student?.id) return false
  if (student.accessible === false || student.is_accessible === false) return false
  if (student.archived === true || student.is_archived === true) return false
  return true
}

export function snapshotFromStudent(student) {
  if (!isViewableStudent(student)) return null
  return normalizeEntry(student)
}

export function loadRecentStudents(teacherId) {
  const id = Number(teacherId)
  if (!id) return []
  try {
    const raw = window.localStorage.getItem(storageKey(id))
    if (!raw) return []
    const parsed = JSON.parse(raw)
    if (!Array.isArray(parsed)) return []
    return parsed.map(normalizeEntry).filter(Boolean).slice(0, RECENT_STUDENT_LIMIT)
  } catch {
    return []
  }
}

export function saveRecentStudents(teacherId, entries) {
  const id = Number(teacherId)
  if (!id) return
  const rows = (entries || []).map(normalizeEntry).filter(Boolean).slice(0, RECENT_STUDENT_LIMIT)
  try {
    if (!rows.length) window.localStorage.removeItem(storageKey(id))
    else window.localStorage.setItem(storageKey(id), JSON.stringify(rows))
  } catch {
    /* Storage is optional. */
  }
  return rows
}

export function pushRecentStudent(teacherId, student) {
  const snapshot = snapshotFromStudent(student)
  if (!snapshot) return loadRecentStudents(teacherId)
  const prior = loadRecentStudents(teacherId).filter((row) => row.id !== snapshot.id)
  const next = [snapshot, ...prior].slice(0, RECENT_STUDENT_LIMIT)
  return saveRecentStudents(teacherId, next)
}

/**
 * @param {Iterable<number>} accessibleIds
 */
export function pruneRecentStudents(teacherId, accessibleIds) {
  const allowed = new Set(
    [...accessibleIds].map((id) => Number(id)).filter((id) => id > 0),
  )
  if (!allowed.size) return loadRecentStudents(teacherId)
  const next = loadRecentStudents(teacherId).filter((row) => allowed.has(row.id))
  return saveRecentStudents(teacherId, next)
}

/**
 * @param {Map<number, object>} rosterById
 * @param {{ authoritative?: boolean }} [options]
 */
export function materializeRecentStudents(entries, rosterById, options = {}) {
  const authoritative = options.authoritative === true
  return (entries || [])
    .map((entry) => {
      const id = Number(entry?.id)
      if (!id) return null
      if (authoritative && !rosterById.has(id)) return null
      const live = rosterById.get(id)
      if (live && !isViewableStudent(live)) return null
      if (live) {
        return {
          id,
          name: live.name || entry.name,
          avatar_url: live.avatar_url ?? entry.avatar_url,
          avatar_initials: live.avatar_initials ?? entry.avatar_initials,
        }
      }
      return {
        id,
        name: entry.name,
        avatar_url: entry.avatar_url,
        avatar_initials: entry.avatar_initials,
      }
    })
    .filter(Boolean)
}