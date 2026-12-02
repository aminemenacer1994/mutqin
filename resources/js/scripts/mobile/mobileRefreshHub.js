const handlers = new Map()

/** Sections (attendance, messages) register an async soft-refresh handler for their view key. */
export function registerMobileRefreshHandler(key, fn) {
  const id = String(key || '').trim()
  if (!id || typeof fn !== 'function') return () => {}
  handlers.set(id, fn)
  return () => handlers.delete(id)
}

export async function runMobileRefreshHandler(key) {
  const fn = handlers.get(String(key || '').trim())
  if (!fn) return
  await fn()
}