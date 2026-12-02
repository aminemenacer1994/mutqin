function readPaneScroll() {
  const panes = {}
  document.querySelectorAll('[data-mobile-scroll-pane]').forEach((node) => {
    const id = node.getAttribute('data-mobile-scroll-pane')
    if (!id) return
    panes[id] = node.scrollTop
  })
  return panes
}

export function captureMobileScrollSnapshot() {
  return {
    windowY: typeof window !== 'undefined' ? window.scrollY : 0,
    panes: typeof document !== 'undefined' ? readPaneScroll() : {},
  }
}

export function restoreMobileScrollSnapshot(snapshot = null) {
  if (!snapshot || typeof window === 'undefined') return
  const apply = () => {
    window.scrollTo(0, Number(snapshot.windowY) || 0)
    Object.entries(snapshot.panes || {}).forEach(([id, top]) => {
      const node = document.querySelector(`[data-mobile-scroll-pane="${id}"]`)
      if (node) node.scrollTop = Number(top) || 0
    })
  }
  if (typeof requestAnimationFrame === 'function') {
    requestAnimationFrame(() => requestAnimationFrame(apply))
  } else {
    apply()
  }
}

const SESSION_KEY = 'mutqin.mobileRefresh.scroll'

export function stashMobileScrollForNativeReload(snapshot = captureMobileScrollSnapshot()) {
  try {
    sessionStorage.setItem(SESSION_KEY, JSON.stringify(snapshot))
  } catch {
    /* ignore quota / private mode */
  }
}

export function consumeStashedMobileScroll() {
  try {
    const raw = sessionStorage.getItem(SESSION_KEY)
    if (!raw) return null
    sessionStorage.removeItem(SESSION_KEY)
    return JSON.parse(raw)
  } catch {
    return null
  }
}