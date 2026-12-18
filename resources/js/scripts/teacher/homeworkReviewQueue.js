export function waitingReviewItems(items, isWaiting) {
  return (Array.isArray(items) ? items : []).filter((item) => isWaiting(item))
}

export function nextWaitingReview(items, currentKey, keyOf, isWaiting) {
  const waiting = waitingReviewItems(items, isWaiting)
  if (!waiting.length) return null
  const index = waiting.findIndex((item) => String(keyOf(item)) === String(currentKey))
  if (index < 0) return waiting[0]
  return waiting[index + 1] || null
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
