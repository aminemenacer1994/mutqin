<template>
  <p v-if="message && retry" class="teacher-inline-feedback" role="status">
    <span>{{ message }}</span>
    <button type="button" class="btn btn-link btn-sm" :disabled="busy" @click="$emit('retry')">{{ $t('teacher.retry') }}</button>
  </p>
</template>

<script>
import { pushAppToast } from '../../utils/appToast'

export default {
  props: {
    message: { type: String, default: '' },
    kind: { type: String, default: 'info' },
    retry: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
  },
  emits: ['retry'],
  watch: {
    message: {
      immediate: true,
      handler(message) {
        if (message && !this.retry) pushAppToast({ kind: this.kind, message })
      },
    },
  },
}
</script>
