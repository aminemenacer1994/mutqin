import { setMobileRefreshGuard } from './mobileRefreshGuards.js'

const MUSHAF_NAV_GUARD = 'memorisation-mushaf-nav'
let mushafNavTimer = null
let observer = null
let touchBound = false

function syncStaticGuards() {
  if (typeof document === 'undefined' || !document.body?.classList?.contains('memorisation-page')) {
    setMobileRefreshGuard('memorisation-mushaf', false)
    setMobileRefreshGuard('memorisation-tools', false)
    setMobileRefreshGuard('memorisation-recording', false)
    setMobileRefreshGuard(MUSHAF_NAV_GUARD, false)
    return false
  }

  const main = document.querySelector('.app .main')
  const mushafOpen = Boolean(
    main?.classList?.contains('mushaf-mode-active')
      || main?.classList?.contains('madani-qpc-mode-active'),
  )
  setMobileRefreshGuard('memorisation-mushaf', mushafOpen)
  setMobileRefreshGuard('memorisation-tools', document.body.classList.contains('tools-panel-open'))

  const recording = document.querySelector(
    '[data-recording-active="true"], .voice-note-recording-active, .workspace-ai-recite-cta.is-recording, .amd-recite-bar.is-recording',
  )
  setMobileRefreshGuard('memorisation-recording', Boolean(recording))
  return true
}

function bumpMushafNavGuard() {
  setMobileRefreshGuard(MUSHAF_NAV_GUARD, true)
  if (mushafNavTimer) clearTimeout(mushafNavTimer)
  mushafNavTimer = window.setTimeout(() => {
    setMobileRefreshGuard(MUSHAF_NAV_GUARD, false)
    mushafNavTimer = null
  }, 480)
}

function onMushafTouchStart(event) {
  if (event.touches?.length !== 1) return
  const target = event.target
  if (!(target instanceof Element)) return
  if (!target.closest('.qpc-madani-session-scroll, .madani-qpc-viewport, .mushaf-viewport-scroll, .madani-session-scroll')) return
  bumpMushafNavGuard()
}

function bindMushafTouch() {
  if (touchBound || typeof document === 'undefined') return
  touchBound = true
  document.addEventListener('touchstart', onMushafTouchStart, { passive: true })
}

function unbindMushafTouch() {
  if (!touchBound || typeof document === 'undefined') return
  touchBound = false
  document.removeEventListener('touchstart', onMushafTouchStart)
}

/** Keep memorisation pull-to-refresh from firing during tools, mushaf, recording, or page swipes. */
export function startMemorisationRefreshGuards() {
  if (typeof document === 'undefined' || typeof window === 'undefined') return () => {}
  bindMushafTouch()

  const tick = () => {
    const active = syncStaticGuards()
    if (!active) unbindMushafTouch()
    else bindMushafTouch()
  }

  tick()
  observer = new MutationObserver(() => tick())
  observer.observe(document.body, { attributes: true, attributeFilter: ['class'] })
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })
  const main = document.querySelector('.app .main')
  if (main) observer.observe(main, { attributes: true, attributeFilter: ['class'], subtree: false })

  const interval = window.setInterval(tick, 1200)

  return () => {
    window.clearInterval(interval)
    observer?.disconnect()
    observer = null
    if (mushafNavTimer) clearTimeout(mushafNavTimer)
    unbindMushafTouch()
    setMobileRefreshGuard('memorisation-mushaf', false)
    setMobileRefreshGuard('memorisation-tools', false)
    setMobileRefreshGuard('memorisation-recording', false)
    setMobileRefreshGuard(MUSHAF_NAV_GUARD, false)
  }
}