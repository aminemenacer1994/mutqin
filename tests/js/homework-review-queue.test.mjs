import assert from 'node:assert/strict'
import { hasAnotherWaitingReview, nextWaitingReview, waitingReviewItems } from '../../resources/js/scripts/teacher/homeworkReviewQueue.js'

const items = [
  { key: 'a', waiting: true },
  { key: 'b', waiting: false },
  { key: 'c', waiting: true },
]
const isWaiting = (item) => item.waiting
const keyOf = (item) => item.key

assert.deepEqual(waitingReviewItems(items, isWaiting).map((item) => item.key), ['a', 'c'])
assert.equal(nextWaitingReview(items, 'a', keyOf, isWaiting).key, 'c')
assert.equal(nextWaitingReview(items, 'c', keyOf, isWaiting).key, 'a')
assert.equal(nextWaitingReview([{ key: 'c', waiting: false }, { key: 'a', waiting: true }], 'c', keyOf, isWaiting).key, 'a')
assert.equal(hasAnotherWaitingReview(items, 'a', keyOf, isWaiting), true)
assert.equal(hasAnotherWaitingReview([{ key: 'a', waiting: true }], 'a', keyOf, isWaiting), false)
assert.equal(nextWaitingReview([{ key: 'a', waiting: true }], 'a', keyOf, isWaiting), null)

console.log('homework-review-queue.test.mjs: ok')
