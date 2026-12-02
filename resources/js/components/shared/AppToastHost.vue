<template>
  <Teleport to="body">
    <div class="app-toast-host" aria-hidden="true">
      <Transition name="app-toast">
        <div
          v-if="current"
          class="app-toast"
          :class="[`app-toast--${current.kind}`, { 'app-toast--important': current.important }]"
          :role="liveRole"
          :aria-live="livePoliteness"
        >
          <i class="bi app-toast__icon" :class="iconClass" aria-hidden="true"></i>
          <span class="app-toast__message">{{ current.message }}</span>
          <div v-if="current.actionLabel" class="app-toast__actions">
            <button type="button" class="app-toast__action" @click="onAction">
              {{ current.actionLabel }}
            </button>
          </div>
          <button
            type="button"
            class="app-toast__dismiss"
            :aria-label="dismissLabel"
            :title="dismissLabel"
            @click="dismiss"
          >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </div>
      </Transition>
    </div>
  </Teleport>
</template>

<script>
import {
  appToastState,
  dismissAppToast,
  runAppToastAction,
} from '../../utils/appToast'

const ICONS = {
  success: 'bi-check2-circle',
  warning: 'bi-exclamation-triangle',
  error: 'bi-x-octagon',
  info: 'bi-info-circle',
}

export default {
  name: 'AppToastHost',
  emits: ['action'],
  computed: {
    current() {
      return appToastState.current
    },
    iconClass() {
      const kind = this.current?.kind || 'info'
      return ICONS[kind] || ICONS.info
    },
    liveRole() {
      const kind = this.current?.kind || 'info'
      return kind === 'error' || kind === 'warning' ? 'alert' : 'status'
    },
    livePoliteness() {
      return this.liveRole === 'alert' ? 'assertive' : 'polite'
    },
    dismissLabel() {
      if (typeof this.$t === 'function') return this.$t('common.close')
      return 'Close'
    },
  },
  methods: {
    dismiss() {
      dismissAppToast()
    },
    onAction() {
      const action = runAppToastAction()
      if (action) this.$emit('action', action)
    },
  },
}
</script>