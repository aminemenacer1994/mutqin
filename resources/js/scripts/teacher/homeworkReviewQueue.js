export function waitingReviewItems(items, isWaiting) {
  return (Array.isArray(items) ? items : []).filter((item) => isWaiting(item))
}

export function nextWaitingReview(items, currentKey, keyOf, isWaiting) {
  const list = Array.isArray(items) ? items : []
  const waiting = waitingReviewItems(list, isWaiting)
  if (!waiting.length) return null
  const current = String(currentKey)
  const currentIndex = list.findIndex((item) => String(keyOf(item)) === current)
  const after = (currentIndex < 0 ? list : list.slice(currentIndex + 1))
    .find((item) => isWaiting(item) && String(keyOf(item)) !== current)
  if (after) return after
  return waiting.find((item) => String(keyOf(item)) !== current) || null
}

export function hasAnotherWaitingReview(items, currentKey, keyOf, isWaiting) {
  return waitingReviewItems(items, isWaiting).some((item) => String(keyOf(item)) !== String(currentKey))
}

export function reviewQueuePosition(items, currentKey, keyOf, isWaiting) {
  const waiting = waitingReviewItems(items, isWaiting)
  const index = waiting.findIndex((item) => String(keyOf(item)) === String(currentKey))
  return {
    total: waiting.length,
    index: index >= 0 ? index + 1 : 0,
  }
}
