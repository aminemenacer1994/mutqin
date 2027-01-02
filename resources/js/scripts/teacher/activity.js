// First-party engagement signal, with no heartbeat, visibility timer or background
// request instrumentation. The server supplies identity/time and enforces throttling.
let lastRecorded = 0
let inFlight = false
export async function recordTeacherActivity(event = 'navigation') {
  if (typeof document === 'undefined' || document.visibilityState !== 'visible' || document.prerendering
    || !document.querySelector('[data-teacher-activity-page]') || inFlight
    || (lastRecorded && Date.now() - lastRecorded < 300000)) return
  const token = document.querySelector('meta[name="csrf-token"]')?.content
  if (!token) return
  inFlight = true
  try {
    const response = await fetch('/teacher/activity', {
      method: 'POST', credentials: 'same-origin', cache: 'no-store',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ event }),
    })
    if (response.ok) lastRecorded = Date.now()
  } catch (_) {
    // A later real interaction can try again; never interrupt the workspace.
  } finally { inFlight = false }
}

export function installTeacherActivity() {
  if (typeof document === 'undefined') return
  const navigate = () => { void recordTeacherActivity('navigation') }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', navigate, { once: true })
  else navigate()
  // Back/forward cache restores are navigations, not idle-tab activation.
  window.addEventListener('pageshow', event => { if (event.persisted) navigate() })
}
