<template>
  <span
    class="mutqin-tip"
    :class="[{ 'mutqin-tip--inline': inline }, rootClass]"
    @click.stop
    @mouseenter="onWrapEnter"
    @mouseleave="onWrapLeave"
    @focusin="onFocusIn"
    @focusout="onFocusOut"
  >
    <slot />
    <Teleport to="body">
      <span
        v-if="showBubble"
        :id="tipId"
        ref="tip"
        role="tooltip"
        class="mutqin-tip__bubble"
        :class="bubbleClass"
        :style="tipStyle"
        @mouseenter="onPointerOver(true)"
        @mouseleave="onPointerOver(false)"
        @click.stop
      >
        <slot name="content">{{ text }}</slot>
      </span>
    </Teleport>
  </span>
</template>

<script>
import { placeTooltipBubble, supportsFinePointerHover } from '@/scripts/accessibility/accessibleTooltipPlacement.js'

let tipUid = 0

export default {
  name: 'AccessibleTooltip',
  props: {
    text: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    inline: { type: Boolean, default: true },
    rootClass: { type: String, default: '' },
    bubbleClass: { type: String, default: '' },
    /** When true, tap/click toggles the tip on touch devices (not hover-only). */
    clickable: { type: Boolean, default: false },
  },
  data() {
    tipUid += 1
    return {
      tipId: `mutqin-tip-${tipUid}`,
      pinned: false,
      hovering: false,
      keyboardFocus: false,
      tipStyle: {},
    }
  },
  computed: {
    showBubble() {
      return Boolean(this.text) && !this.disabled && (this.pinned || this.hovering || this.keyboardFocus)
    },
    describedBy() {
      return this.showBubble ? this.tipId : null
    },
  },
  watch: {
    showBubble(value) {
      this.$nextTick(() => this.syncDescribedBy(value))
      if (value) {
        this.$nextTick(() => this.place())
        window.addEventListener('resize', this.place)
        window.addEventListener('scroll', this.place, true)
        if (this.clickable || this.pinned) {
          document.addEventListener('click', this.onDocumentClick)
        }
        document.addEventListener('keydown', this.onDocumentKeydown)
      } else {
        this.unbind()
      }
    },
  },
  mounted() {
    this.bindTriggerClick()
  },
  updated() {
    this.bindTriggerClick()
  },
  beforeUnmount() {
    this.syncDescribedBy(false)
    this.unbind()
    this.unbindTriggerClick()
  },
  methods: {
    triggerEl() {
      return this.$el?.querySelector('button, a, [tabindex]:not([tabindex="-1"]), input, select, textarea')
        || this.$el
    },
    bindTriggerClick() {
      const trigger = this.triggerEl()
      if (!trigger || trigger.dataset.mutqinTipBound === '1') return
      trigger.dataset.mutqinTipBound = '1'
      if (this.clickable) {
        trigger.addEventListener('click', this.onTriggerClick)
      }
    },
    unbindTriggerClick() {
      const trigger = this.triggerEl()
      if (!trigger) return
      trigger.removeEventListener('click', this.onTriggerClick)
      delete trigger.dataset.mutqinTipBound
    },
    onTriggerClick(event) {
      if (!this.clickable) return
      event.stopPropagation()
      this.pinned = !this.pinned
      if (this.pinned) {
        this.hovering = false
        this.$nextTick(() => this.place())
      }
    },
    syncDescribedBy(open) {
      const trigger = this.triggerEl()
      if (!trigger) return
      if (open && this.text) {
        trigger.setAttribute('aria-describedby', this.tipId)
      } else {
        trigger.removeAttribute('aria-describedby')
      }
    },
    onWrapEnter() {
      if (!supportsFinePointerHover()) return
      this.hovering = true
      this.$nextTick(() => this.place())
    },
    onWrapLeave() {
      if (!this.pinned) this.hovering = false
    },
    onFocusIn() {
      this.keyboardFocus = true
      this.$nextTick(() => this.place())
    },
    onFocusOut(event) {
      const next = event.relatedTarget
      if (next && (this.$refs.tip?.contains(next) || this.$el?.contains(next))) return
      this.keyboardFocus = false
      if (!this.pinned) this.hovering = false
    },
    onPointerOver(active) {
      if (!supportsFinePointerHover()) return
      this.hovering = active
      if (active) this.$nextTick(() => this.place())
    },
    onDocumentClick(event) {
      const target = event.target
      const trigger = this.triggerEl()
      if (trigger?.contains(target) || this.$refs.tip?.contains(target)) return
      this.close()
    },
    onDocumentKeydown(event) {
      if (event.key === 'Escape') this.close()
    },
    close() {
      this.pinned = false
      this.hovering = false
      this.keyboardFocus = false
    },
    place() {
      const trigger = this.triggerEl()
      const tip = this.$refs.tip
      if (!trigger || !tip) return
      this.tipStyle = placeTooltipBubble(trigger, tip, this.tipStyle)
    },
    unbind() {
      window.removeEventListener('resize', this.place)
      window.removeEventListener('scroll', this.place, true)
      document.removeEventListener('click', this.onDocumentClick)
      document.removeEventListener('keydown', this.onDocumentKeydown)
    },
  },
}
</script>

<style>
.mutqin-tip {
  display: inline-flex;
  align-items: center;
  max-width: 100%;
  min-width: 0;
  vertical-align: middle;
}

.mutqin-tip--inline {
  display: inline-flex;
}

.mutqin-tip__bubble {
  position: fixed;
  z-index: 1200;
  width: max-content;
  max-width: min(22rem, calc(100vw - 16px));
  padding: 10px 12px;
  border: 1px solid var(--teacher-line, var(--border, #e6dfd4));
  border-radius: 10px;
  background: var(--teacher-surface, var(--surface-strong, #fff));
  color: var(--teacher-text, var(--text, #1c1a17));
  font-size: 13px;
  font-weight: 400;
  line-height: 1.45;
  text-align: start;
  white-space: normal;
  overflow-wrap: anywhere;
  box-shadow: var(--teacher-shadow, var(--shadow-md, 0 8px 24px rgba(0, 0, 0, 0.12)));
  pointer-events: auto;
}

[data-theme="dark"] .mutqin-tip__bubble {
  border-color: var(--teacher-line, var(--border));
  background: var(--teacher-surface, var(--surface-strong));
  color: var(--teacher-text, var(--text));
}
</style>