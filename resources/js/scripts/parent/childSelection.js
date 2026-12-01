import { PARENT_CHILD_STORAGE_KEY } from './navigation.js'

export const PARENT_CHILD_SELECTOR_VIEWS = Object.freeze([
  'overview',
  'learning',
  'progress',
  'reports',
  'messages',
])

/** @param {string} view */
export function parentShowsChildSelector(view) {
  return PARENT_CHILD_SELECTOR_VIEWS.includes(String(view || '').trim())
}

/** @param {number|null|undefined} parentUserId */
export function parentChildStorageKey(parentUserId) {
  const id = Number(parentUserId || 0)
  if (id > 0) return `${PARENT_CHILD_STORAGE_KEY}:${id}`
  return PARENT_CHILD_STORAGE_KEY
}

/** @param {number|null|undefined} parentUserId */
export function readStoredParentChildId(parentUserId) {
  if (typeof window === 'undefined') return 0
  const key = parentChildStorageKey(parentUserId)
  try {
    let raw = window.localStorage.getItem(key)
    if (raw == null) {
      const legacy = window.sessionStorage.getItem(PARENT_CHILD_STORAGE_KEY)
      if (legacy) {
        raw = legacy
        window.localStorage.setItem(key, legacy)
        window.sessionStorage.removeItem(PARENT_CHILD_STORAGE_KEY)
      }
    }
    return Number(raw || 0)
  } catch {
    return 0
  }
}

/** @param {number|null|undefined} parentUserId @param {number|null} childId */
export function writeStoredParentChildId(parentUserId, childId) {
  if (typeof window === 'undefined') return
  const key = parentChildStorageKey(parentUserId)
  const id = Number(childId || 0)
  try {
    if (id > 0) window.localStorage.setItem(key, String(id))
    else window.localStorage.removeItem(key)
    window.sessionStorage.removeItem(PARENT_CHILD_STORAGE_KEY)
  } catch {
    /* Storage is optional. */
  }
}

/** @param {Array<{ id: number }>} children @param {number|null} childId */
export function childById(children, childId) {
  const id = Number(childId || 0)
  if (!id) return null
  const list = Array.isArray(children) ? children : []
  return list.find((row) => Number(row.id) === id) || null
}