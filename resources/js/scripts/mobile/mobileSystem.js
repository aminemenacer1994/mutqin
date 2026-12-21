const MOBILE_MQ = '(max-width: 991.98px)'

function viewportName() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return 'desktop'
  return window.matchMedia(MOBILE_MQ).matches ? 'mobile' : 'desktop'
}

function applyViewport() {
  if (typeof document === 'undefined') return
  document.documentElement.dataset.mutqinViewport = viewportName()
}

function enhanceDateFields(root = document) {
  if (viewportName() !== 'mobile' || !root?.querySelectorAll) return
  root.querySelectorAll('input[type="date"], input[type="datetime-local"]').forEach((input) => {
    if (input.dataset.mutqinDateReady === '1') return
    input.dataset.mutqinDateReady = '1'
    input.classList.add('mutqin-mobile-date')
  })
}

function bindDropdownSheets() {
  if (typeof document === 'undefined') return
  document.addEventListener('shown.bs.dropdown', (event) => {
    if (viewportName() !== 'mobile') return
    const host = event.target
    const menu = host?.querySelector?.('.dropdown-menu') || host?.parentElement?.querySelector?.('.dropdown-menu')
    menu?.classList.add('mutqin-mobile-sheet-menu')
  })
}

export function initMobileSystem() {
  if (typeof window === 'undefined') return
  applyViewport()
  enhanceDateFields()
  bindDropdownSheets()

  const mq = window.matchMedia(MOBILE_MQ)
  const onChange = () => {
    applyViewport()
    enhanceDateFields()
  }
  if (typeof mq.addEventListener === 'function') mq.addEventListener('change', onChange)
  else if (typeof mq.addListener === 'function') mq.addListener(onChange)

  window.addEventListener('pageshow', () => enhanceDateFields())
}

export default initMobileSystem
