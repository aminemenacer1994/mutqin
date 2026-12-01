/**
 * Shared wiring for the optional card shown after a homework review.
 * Opening a suggestion only prefills the existing assignment form.
 */
export const teacherSuggestionMixin = {
  inject: {
    reviewSuggestion: { default: null },
    reviewSuggestionError: { default: '' },
    reviewSuggestionBusy: { default: false },
    offerReviewSuggestion: { default: null },
    openSuggestedAssignment: { default: null },
    dismissSuggestedAssignment: { default: null },
    pinReviewSuggestion: { default: null },
  },
  methods: {
    queueReviewSuggestion(studentId, recipientId) {
      const offer = this.offerReviewSuggestion
      if (typeof offer !== 'function') return
      Promise.resolve(offer(studentId, recipientId)).catch(() => {})
    },
    suggestionMatches(studentId, recipientId = null) {
      const suggestion = this.reviewSuggestion
      if (!suggestion) return false
      if (studentId && Number(suggestion.student_id) !== Number(studentId)) return false
      if (recipientId && suggestion.source_recipient_id && Number(suggestion.source_recipient_id) !== Number(recipientId)) {
        return false
      }
      return true
    },
    openSuggestionDraft(mode = 'use') {
      const open = this.openSuggestedAssignment
      if (typeof open !== 'function' || !this.reviewSuggestion) return
      open(this.reviewSuggestion, mode)
    },
    dismissVisibleSuggestion() {
      const dismiss = this.dismissSuggestedAssignment
      if (typeof dismiss !== 'function') return
      dismiss(this.reviewSuggestion)
    },
    holdReviewSuggestion() {
      this.pinReviewSuggestion?.(true)
    },
    releaseReviewSuggestion() {
      this.pinReviewSuggestion?.(false)
    },
  },
}
