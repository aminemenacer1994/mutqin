import { isMobileRefreshBlocked } from './mobileRefreshGuards.js'

export const MOBILE_PTR_ROOT_ATTR = 'data-mobile-ptr-root'
export const MOBILE_PTR_THRESHOLD = 72
export const MOBILE_PTR_MAX = 112

export const MOBILE_SHELL_MQ = '(max-width: 991.98px)'

export function readCoarseMobileShell() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return false
  return window.matchMedia(MOBILE_SHELL_MQ).matches
}

export function readStandalonePwa() {
  if (typeof document === 'undefined') return false
  return document.documentElement.classList.contains('mutqin-pwa-standalone')
}

/** In a normal mobile browser tab, OS pull-to-reload can refresh the document. */
export function nativeDocumentRefreshReliable() {
  return readCoarseMobileShell() && !readStandalonePwa()
}

export function resolveMobilePtrRoot(fromTarget = null) {
  if (typeof window === 'undefined') return fromTarget || null
  if (!(fromTarget instanceof Element)) return window

  const marked = fromTarget.closest(`[${MOBILE_PTR_ROOT_ATTR}]`)
  if (marked) {
    // Document scrolls on student progress/home; only treat the marked root as PTR
    // when it is actually the vertical scroller (otherwise window.scrollY is ignored).
    if (marked.scrollHeight > marked.clientHeight + 4) return marked
    return window
  }

  const nested = fromTarget.closest('[data-mobile-scroll-pane], .teacher-attendance__scroll, .teacher-messages-desk__workspace')
  if (nested && nested.scrollHeight > nested.clientHeight + 4) return nested

  return window
}

export function scrollTopForRoot(root) {
  if (typeof window === 'undefined') return Number(root?.scrollTop) || 0
  if (!root || root === window || root === document.documentElement || root === document.body) {
    return window.scrollY || 0
  }
  return root.scrollTop || 0
}

export function isRootAtTop(root) {
  return scrollTopForRoot(root) <= 1
}

function ensureIndicator() {
  let node = document.getElementById('mutqin-mobile-ptr')
  if (node) return node
  node = document.createElement('div')
  node.id = 'mutqin-mobile-ptr'
  node.className = 'mutqin-mobile-ptr'
  node.setAttribute('aria-hidden', 'true')
  node.innerHTML = '<span class="mutqin-mobile-ptr__ring"></span>'
  document.body.appendChild(node)
  return node
}

function paintPull(distance) {
  const node = ensureIndicator()
  const pull = Math.max(0, Math.min(MOBILE_PTR_MAX, distance))
  const ready = pull >= MOBILE_PTR_THRESHOLD
  node.classList.toggle('is-visible', pull > 6)
  node.classList.toggle('is-ready', ready)
  node.style.setProperty('--mutqin-ptr-pull', `${pull}px`)
}

function paintRefreshing(active) {
  const node = ensureIndicator()
  node.classList.toggle('is-refreshing', active)
  if (!active) {
    node.classList.remove('is-visible', 'is-ready')
    node.style.setProperty('--mutqin-ptr-pull', '0px')
  }
}

function nativeRefreshEnabled(useNative = nativeDocumentRefreshReliable) {
  if (typeof useNative === 'function') return !!useNative()
  return !!useNative
}

function shouldPreferCustomPtr(root, useNative = nativeDocumentRefreshReliable) {
  if (!nativeRefreshEnabled(useNative)) return true
  return root !== window && root !== document.documentElement && root !== document.body
}

/**
 * Lightweight pull-to-refresh for installed PWAs and nested workspace scrollers.
 * Returns a dispose function.
 */
export function attachMobilePullRefresh({
  enabled = () => true,
  isBlocked = () => isMobileRefreshBlocked(),
  onRefresh,
  useNative = nativeDocumentRefreshReliable,
}) {
  if (typeof window === 'undefined' || typeof document === 'undefined') return () => {}

  let activeRoot = window
  let pulling = false
  let tracking = false
  let startY = 0
  let pull = 0
  let refreshing = false

  const refresh = async () => {
    if (refreshing || typeof onRefresh !== 'function') return
    refreshing = true
    paintRefreshing(true)
    try {
      await onRefresh({ root: activeRoot })
    } finally {
      refreshing = false
      paintRefreshing(false)
      pull = 0
      pulling = false
      tracking = false
    }
  }

  const onTouchStart = (event) => {
    if (refreshing || !enabled() || isBlocked()) return
    if (event.touches?.length !== 1) return
    const target = event.target instanceof Element ? event.target : null
    if (!target) return
    if (target.closest('.modal-overlay, .teacher-dialog, .mutqin-modal-overlay, input, textarea, select, [contenteditable="true"]')) return

    const root = resolveMobilePtrRoot(target)
    if (!isRootAtTop(root)) return

    activeRoot = root
    tracking = true
    pulling = shouldPreferCustomPtr(root, useNative)
    startY = event.touches[0].clientY
    pull = 0
  }

  const onTouchMove = (event) => {
    if (!tracking || refreshing) return
    if (!enabled()) return

    const y = event.touches[0].clientY
    const delta = y - startY

    if (isBlocked()) {
      if (nativeDocumentRefreshReliable() && isRootAtTop(activeRoot) && delta > 8) {
        event.preventDefault()
      }
      paintPull(0)
      return
    }

    if (delta <= 0) {
      pull = 0
      if (pulling) paintPull(0)
      return
    }

    if (!pulling) {
      if (shouldPreferCustomPtr(activeRoot, useNative)) {
        pulling = true
      } else {
        return
      }
    }

    if (!isRootAtTop(activeRoot)) {
      pull = 0
      paintPull(0)
      return
    }

    event.preventDefault()
    pull = Math.min(MOBILE_PTR_MAX, delta * 0.42)
    paintPull(pull)
  }

  const onTouchEnd = () => {
    if (!tracking) return
    tracking = false
    if (!pulling) return

    if (pull >= MOBILE_PTR_THRESHOLD && !isBlocked()) {
      void refresh()
      return
    }

    pulling = false
    pull = 0
    paintPull(0)
  }

  document.addEventListener('touchstart', onTouchStart, { passive: true })
  document.addEventListener('touchmove', onTouchMove, { passive: false })
  document.addEventListener('touchend', onTouchEnd, { passive: true })
  document.addEventListener('touchcancel', onTouchEnd, { passive: true })

  return () => {
    document.removeEventListener('touchstart', onTouchStart)
    document.removeEventListener('touchmove', onTouchMove)
    document.removeEventListener('touchend', onTouchEnd)
    document.removeEventListener('touchcancel', onTouchEnd)
    document.getElementById('mutqin-mobile-ptr')?.remove()
  }
}