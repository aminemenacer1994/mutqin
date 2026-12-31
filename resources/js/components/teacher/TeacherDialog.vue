<template>
  <Teleport to="body">
    <template v-if="open">
      <div v-if="!stacked" class="modal-backdrop fade show teacher-dialog-backdrop" @click="onBackdrop"></div>
      <div
        ref="root"
        v-bind="$attrs"
        class="modal fade show d-block teacher-dialog"
        :class="{ 'is-compact': compact, 'has-footer': hasFooter, 'is-stacked': stacked, 'is-keyboard': Boolean(keyboardFrame), 'teacher-dialog--full-mobile': size !== 'sm' }"
        :style="keyboardFrame"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        tabindex="-1"
        @keydown="onKeydown"
        @mousedown.self="onBackdrop"
        @input="onDraftInput"
        @change="onDraftInput"
        @focusin="captureInput"
      >
        <div class="modal-dialog modal-dialog-centered" :class="dialogClass">
          <div class="modal-content">
            <div v-if="compact" class="modal-header teacher-dialog__header is-inline">
                <h2 :id="titleId" class="modal-title h6 mb-0" :dir="titleDir || undefined">{{ title }}</h2>
              <div v-if="hasPills || backLabel" class="teacher-dialog__pills">
                <button v-if="backLabel" type="button" class="teacher-playback__back" @click="requestClose">
                  <i class="bi bi-arrow-left" aria-hidden="true"></i>
                  {{ backLabel }}
                </button>
                <slot name="pills" />
              </div>
              <button type="button" class="teacher-dialog__dismiss" :aria-label="resolvedCloseLabel" :title="resolvedCloseLabel" :disabled="busy" @click="requestClose">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
            <div v-else class="modal-header align-items-start">
              <div class="min-w-0">
                <p v-if="eyebrow" class="text-body-secondary small text-uppercase mb-1">{{ eyebrow }}</p>
                <h2 :id="titleId" class="modal-title h5 mb-0" :dir="titleDir || undefined">{{ title }}</h2>
                <div v-if="hasPills" class="d-flex flex-wrap gap-1 mt-2">
                  <slot name="pills" />
                </div>
              </div>
              <button type="button" class="teacher-dialog__dismiss" :aria-label="resolvedCloseLabel" :title="resolvedCloseLabel" :disabled="busy" @click="requestClose">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
            <div v-if="confirmDiscard" class="teacher-dialog__discard" role="alert">
              <p>{{ t('teacher.unsaved_changes') }}</p>
              <div class="teacher-dialog__discard-actions">
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="keepEditing">{{ t('teacher.keep_editing') }}</button>
                <button type="button" class="btn btn-danger btn-sm" @click="$emit('close')">{{ t('teacher.discard_changes') }}</button>
              </div>
            </div>
            <div class="modal-body" :aria-busy="busy ? 'true' : undefined">
              <slot />
            </div>
            <div v-if="hasFooter" class="modal-footer">
              <slot name="footer" />
            </div>
          </div>
        </div>
      </div>
    </template>
  </Teleport>
</template>

<script>
import { captureReturnFocus, handleModalKeydown, restoreReturnFocus } from '../../utils/modalFocus'
import { i18nMixin } from '../../mixins/i18nMixin'
import { setModalScrollLock } from '../../utils/modalScrollLock.js'

let dialogUid = 0

export default {
  name: 'TeacherDialog',
  inheritAttrs: false,
  mixins: [i18nMixin],
  props: {
    open: { type: Boolean, default: false },
    title: { type: String, default: '' },
    titleDir: { type: String, default: '' },
    eyebrow: { type: String, default: '' },
    size: { type: String, default: 'lg' },
    closeLabel: { type: String, default: '' },
    backLabel: { type: String, default: '' },
    closeOnBackdrop: { type: Boolean, default: true },
    compact: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    dirty: { type: Boolean, default: null },
    stacked: { type: Boolean, default: false },
  },
  emits: ['close'],
  data() {
    dialogUid += 1
    return {
      titleId: `teacher-dialog-title-${dialogUid}`,
      returnFocusEl: null,
      confirmDiscard: false,
      inputSnapshot: new Map(),
      draftChanged: false,
      discardReturnFocus: null,
      keyboardFrame: null,
    }
  },
  computed: {
    dialogClass() {
      if (this.size === 'sm') return 'modal-sm'
      if (this.size === 'xl') return 'modal-xl'
      if (this.size === 'md') return ''
      return 'modal-lg'
    },
    hasPills() {
      return Boolean(this.$slots.pills)
    },
    hasFooter() {
      return Boolean(this.$slots.footer)
    },
    resolvedCloseLabel() {
      return this.closeLabel || this.t('common.close')
    },
  },
  watch: {
    open: {
      immediate: true,
      handler(value) {
        if (typeof document === 'undefined') return
        if (value) {
          this.confirmDiscard = false
          this.draftChanged = false
          this.inputSnapshot.clear()
          this.returnFocusEl = captureReturnFocus()
          this.$nextTick(() => {
            const root = this.$refs.root
            if (root && !root.contains(document.activeElement)) root.focus({ preventScroll: true })
            this.openMobileDetails()
          })
        }
        this.syncDialogViewport()
        this.$nextTick(() => this.syncSafeArea())
        setModalScrollLock(this, value)
        if (!value && this.returnFocusEl) {
          const target = this.returnFocusEl
          this.returnFocusEl = null
          this.$nextTick(() => restoreReturnFocus(target))
        }
      },
    },
  },
  mounted() {
    this.onDialogViewport = () => this.syncDialogViewport()
    window.visualViewport?.addEventListener('resize', this.onDialogViewport)
    window.visualViewport?.addEventListener('scroll', this.onDialogViewport)
  },
  beforeUnmount() {
    window.visualViewport?.removeEventListener('resize', this.onDialogViewport)
    window.visualViewport?.removeEventListener('scroll', this.onDialogViewport)
    setModalScrollLock(this, false)
    restoreReturnFocus(this.returnFocusEl)
  },
  methods: {
    openMobileDetails() {
      if (typeof window === 'undefined' || !window.matchMedia?.('(max-width: 991.98px)').matches) return
      this.$refs.root?.querySelectorAll('details').forEach((panel) => {
        panel.open = true
      })
    },
    onDraftInput(event) {
      const input = event.target
      if (!input?.matches?.('textarea, input:not([type="range"]), select') || input.closest('[data-dialog-transient]')) return
      if (!this.inputSnapshot.has(input)) this.inputSnapshot.set(input, input.defaultValue || '')
      this.draftChanged = true
    },
    captureInput(event) {
      const input = event.target
      if (input?.matches?.('textarea, input:not([type="range"]), select') && !this.inputSnapshot.has(input)) this.inputSnapshot.set(input, input.value)
      if (input?.matches?.('textarea, input, select')) {
        window.setTimeout(() => {
          input.scrollIntoView?.({ block: 'center', inline: 'nearest' })
        }, 280)
      }
    },
    syncSafeArea() {
      const root = this.$refs.root
      if (!root || typeof document === 'undefined') return
      const probe = document.createElement('div')
      probe.setAttribute('aria-hidden', 'true')
      probe.style.cssText = 'position:fixed;visibility:hidden;pointer-events:none;padding:env(safe-area-inset-top,0px) env(safe-area-inset-right,0px) env(safe-area-inset-bottom,0px) env(safe-area-inset-left,0px);'
      document.body.appendChild(probe)
      const style = getComputedStyle(probe)
      let top = parseFloat(style.paddingTop) || 0
      let bottom = parseFloat(style.paddingBottom) || 0
      probe.remove()
      if (top < 1 && this.needsIosSafeFallback()) top = 54
      if (bottom < 1 && this.needsIosSafeFallback()) bottom = 20
      root.style.setProperty('--teacher-safe-top', `${Math.round(top)}px`)
      root.style.setProperty('--teacher-safe-bottom', `${Math.round(bottom)}px`)
    },
    needsIosSafeFallback() {
      if (typeof navigator === 'undefined' || typeof window === 'undefined') return false
      const ios = /iP(hone|ad|od)/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
      if (!ios) return false
      return Math.max(window.screen?.height || 0, window.screen?.width || 0) >= 812
    },
    requestClose() {
      if (this.busy) return
      const changed = this.draftChanged && [...this.inputSnapshot].some(([input, value]) => input.isConnected && input.value !== value)
      const recording = this.$refs.root?.querySelector('.teacher-voice-note.is-recorded, .teacher-voice-note__status, .teacher-task-conversation__recording')
      if (this.dirty ?? (changed || Boolean(recording))) {
        this.discardReturnFocus = document.activeElement
        this.confirmDiscard = true
        this.$nextTick(() => this.$refs.root?.querySelector('.teacher-dialog__discard button')?.focus())
        return
      }
      this.$emit('close')
    },
    keepEditing() {
      this.confirmDiscard = false
      this.$nextTick(() => {
        const target = this.discardReturnFocus
        if (target?.isConnected && this.$refs.root?.contains(target)) target.focus({ preventScroll: true })
        else this.$refs.root?.focus({ preventScroll: true })
      })
    },
    onBackdrop() {
      if (this.closeOnBackdrop) this.requestClose()
    },
    syncDialogViewport() {
      if (typeof window === 'undefined' || !this.open) {
        this.keyboardFrame = null
        return
      }
      const narrow = window.matchMedia?.('(max-width: 991.98px)').matches
      const viewport = window.visualViewport
      this.syncSafeArea()
      if (!narrow || !viewport) {
        this.keyboardFrame = null
        return
      }
      this.keyboardFrame = {
        '--teacher-dialog-vvt': `${Math.round(viewport.offsetTop)}px`,
        '--teacher-dialog-vvh': `${Math.round(viewport.height)}px`,
      }
    },
    onKeydown(event) {
      handleModalKeydown(event, {
        container: this.$refs.root,
        open: this.open,
        onEscape: () => { if (this.confirmDiscard) this.keepEditing(); else this.requestClose() },
      })
    },
  },
}
</script>
