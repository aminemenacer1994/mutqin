/** Cooperative guards — refresh/PTR stays off while any guard is active. */
const guards = new Map()

export function setMobileRefreshGuard(id, blocking) {
  const key = String(id || '').trim()
  if (!key) return
  if (blocking) guards.set(key, true)
  else guards.delete(key)
}

export function isMobileRefreshBlocked() {
  return guards.size > 0
}

export function mobileRefreshGuardIds() {
  return [...guards.keys()]
}