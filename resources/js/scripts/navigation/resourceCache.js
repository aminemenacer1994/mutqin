/** @typedef {{ at: number, payload?: unknown }} CacheEntry */

export const DEFAULT_NAV_RESOURCE_TTL_MS = 60_000
export const DEFAULT_PARENT_DETAIL_TTL_MS = 30_000

/**
 * Short-lived in-memory cache for SPA view transitions (not a substitute for server auth).
 *
 * @param {number} [ttlMs]
 */
export function createResourceCache(ttlMs = DEFAULT_NAV_RESOURCE_TTL_MS) {
  /** @type {Map<string, CacheEntry>} */
  const entries = new Map()

  return {
    fresh(key) {
      const entry = entries.get(key)
      if (!entry) return false
      return Date.now() - entry.at < ttlMs
    },
    read(key) {
      const entry = entries.get(key)
      if (!entry || Date.now() - entry.at >= ttlMs) return null
      return entry.payload
    },
    write(key, payload) {
      entries.set(key, { at: Date.now(), payload })
    },
    touch(key) {
      const entry = entries.get(key)
      if (entry) entries.set(key, { ...entry, at: Date.now() })
      else entries.set(key, { at: Date.now() })
    },
    invalidate(prefix = '') {
      if (!prefix) {
        entries.clear()
        return
      }
      for (const key of [...entries.keys()]) {
        if (key === prefix || key.startsWith(`${prefix}:`)) {
          entries.delete(key)
        }
      }
    },
    studentsKey(filters) {
      return `students:${JSON.stringify(filters || {})}`
    },
    stableKey(parts) {
      return parts.filter(Boolean).join(':')
    },
  }
}