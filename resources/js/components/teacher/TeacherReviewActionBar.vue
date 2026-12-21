<template>
  <div v-if="mobileShell" class="teacher-review-bar teacher-review-bar--mobile">
    <button v-if="hasDraft || !showDecisions" type="button" class="btn" :class="showDecisions ? 'btn-outline-secondary' : 'btn-primary'" :disabled="sendLocked" @click="$emit('send')">
      <i class="bi bi-send" aria-hidden="true"></i>{{ saving ? t('teacher.saving') : t('teacher.send_audio_feedback') }}
    </button>
      <button v-if="showDecisions" type="button" class="btn btn-primary" :disabled="decisionLocked" @click="$emit(hasNextReview ? 'complete-next' : 'complete')">
      {{ busy ? t('teacher.saving_pending') : t(hasNextReview ? 'teacher.task_complete_and_next' : 'teacher.task_mark_complete') }}
    </button>
    <button v-if="showDecisions" type="button" class="btn btn-outline-secondary" :disabled="decisionLocked" @click="$emit('request-revision')">{{ busy ? t('teacher.saving_pending') : t('teacher.task_request_revision') }}</button>
    <details v-if="(showDecisions && hasNextReview) || hasDraft" class="teacher-review-bar__more">
      <summary>{{ t('teacher.profile_more_actions') }}<i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
      <div class="teacher-review-bar__options">
        <button v-if="showDecisions && hasNextReview" type="button" class="btn btn-outline-secondary" :disabled="decisionLocked" @click="$emit('complete')">{{ t('teacher.task_mark_complete') }}</button>
        <button v-if="hasDraft" type="button" class="btn btn-outline-secondary" :disabled="busy || saving" @click="$emit('save-draft')">{{ t('teacher.task_save_draft') }}</button>
        <button v-if="hasDraft" type="button" class="btn btn-link" :disabled="busy || saving" @click="$emit('clear')">{{ t('teacher.clear_message') }}</button>
      </div>
    </details>
  </div>
  <div v-else class="teacher-review-bar">
  <p
    v-if="showDecisions && hasNextReview"
    class="teacher-review-bar__queue-hint"
    role="status"
  >
    <i class="bi bi-layers" aria-hidden="true"></i>
    <span>{{ queueHint }}</span>
  </p>
    <div class="teacher-review-bar__row">
    <div v-if="showDecisions" class="teacher-review-bar__decisions">
      <button type="button" class="btn btn-outline-secondary" :disabled="decisionLocked" @click="$emit('request-revision')">
        {{ busy ? t('teacher.saving_pending') : t('teacher.task_request_revision') }}
      </button>
    </div>
    <div class="teacher-review-bar__commit">
      <button v-if="hasDraft" type="button" class="btn btn-link" :disabled="busy || saving" @click="$emit('clear')">
        <i class="bi bi-eraser" aria-hidden="true"></i>{{ t('teacher.clear_message') }}
      </button>
      <button v-if="hasDraft" type="button" class="btn btn-outline-secondary" :disabled="busy || saving" @click="$emit('save-draft')">
        {{ t('teacher.task_save_draft') }}
      </button>
      <button type="button" class="btn btn-outline-secondary" :disabled="sendLocked" @click="$emit('send')">
        <i class="bi" :class="saving ? 'bi-arrow-repeat' : 'bi-send'" aria-hidden="true"></i>
        {{ saving ? t('teacher.saving') : t('teacher.send_audio_feedback') }}
      </button>
      <button v-if="showDecisions" type="button" class="btn" :class="hasNextReview ? 'btn-outline-secondary' : 'btn-primary'" :disabled="decisionLocked" @click="$emit('complete')">
        {{ busy ? t('teacher.saving_pending') : t('teacher.task_mark_complete') }}
      </button>
      <button v-if="showDecisions && hasNextReview" type="button" class="btn btn-primary" :disabled="decisionLocked" @click="$emit('complete-next')">
        {{ busy ? t('teacher.saving_pending') : t('teacher.task_complete_and_next') }}
      </button>
    </div>
    </div>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'

export default {
  name: 'TeacherReviewActionBar',
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    busy: { type: Boolean, default: false },
    saving: { type: Boolean, default: false },
    recording: { type: Boolean, default: false },
    hasDraft: { type: Boolean, default: false },
    canSend: { type: Boolean, default: false },
    showDecisions: { type: Boolean, default: true },
    hasNextReview: { type: Boolean, default: false },
    queuePosition: { type: Object, default: null },
  },
  emits: ['request-revision', 'clear', 'save-draft', 'send', 'complete', 'complete-next'],
  computed: {
    decisionLocked() {
      return this.busy || this.saving || this.recording
    },
    sendLocked() {
      return this.busy || this.saving || !this.canSend
    },
    queueHint() {
      const position = this.queuePosition
      if (position?.total > 1 && position.index > 0) {
        return this.t('teacher.task_feedback_queue_banner', {
          current: position.index,
          total: position.total,
        })
      }
      return this.t('teacher.task_feedback_queue_next_hint')
    },
  },
}
</script>
