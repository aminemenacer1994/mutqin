/**
 * Position a fixed tooltip bubble relative to a trigger element (visual viewport aware).
 */
export function placeTooltipBubble(trigger, tip, tipStyleRef, margin = 8) {
  if (!trigger || !tip) return tipStyleRef

  const rect = trigger.getBoundingClientRect()
  const view = window.visualViewport
  const width = view?.width || window.innerWidth
  const height = view?.height || window.innerHeight
  const originX = view?.offsetLeft || 0
  const originY = view?.offsetTop || 0
  const maxWidth = Math.max(160, width - margin * 2)
  tip.style.maxWidth = `${Math.floor(maxWidth)}px`
  const tipRect = tip.getBoundingClientRect()
  let top = rect.bottom + margin
  if (top + tipRect.height > originY + height - margin) {
    top = Math.max(originY + margin, rect.top - tipRect.height - margin)
  }
  let left = rect.left + (rect.width / 2) - (tipRect.width / 2)
  const maxLeft = originX + width - tipRect.width - margin
  left = Math.min(Math.max(originX + margin, left), Math.max(originX + margin, maxLeft))

  return {
    top: `${Math.round(top)}px`,
    left: `${Math.round(left)}px`,
    maxWidth: `${Math.floor(maxWidth)}px`,
  }
}

export function supportsFinePointerHover() {
  return typeof window !== 'undefined'
    && window.matchMedia('(hover: hover) and (pointer: fine)').matches
}