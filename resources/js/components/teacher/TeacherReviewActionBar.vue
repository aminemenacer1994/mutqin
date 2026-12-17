<template>
  <div class="teacher-review-bar">
    <div v-if="showDecisions" class="teacher-review-bar__decisions">
      <button type="button" class="btn btn-outline-secondary" :disabled="decisionLocked" @click="$emit('request-revision')">
        {{ t('teacher.task_request_revision') }}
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
      <button v-if="showDecisions" type="button" class="btn btn-primary" :disabled="decisionLocked" @click="$emit('complete')">
        {{ t('teacher.task_mark_complete') }}
      </button>
    </div>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'

export default {
  name: 'TeacherReviewActionBar',
  mixins: [i18nMixin],
  props: {
    busy: { type: Boolean, default: false },
    saving: { type: Boolean, default: false },
    recording: { type: Boolean, default: false },
    hasDraft: { type: Boolean, default: false },
    canSend: { type: Boolean, default: false },
    showDecisions: { type: Boolean, default: true },
  },
  emits: ['request-revision', 'clear', 'save-draft', 'send', 'complete'],
  computed: {
    decisionLocked() {
      return this.busy || this.saving || this.recording
    },
    sendLocked() {
      return this.busy || this.saving || !this.canSend
    },
  },
}
</script>
