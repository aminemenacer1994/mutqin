<template>
  <AccessibleTooltip
    :text="tooltipText"
    :disabled="!tooltipText"
    clickable
    :inline="inline"
    :root-class="rootClass"
    :bubble-class="bubbleClass"
  >
    <button
      type="button"
      class="mutqin-info-tip"
      :class="buttonClass"
      :aria-label="buttonLabel"
    >
      <i class="bi bi-info-circle" aria-hidden="true"></i>
    </button>
    <template v-if="$slots.content" #content>
      <slot name="content" />
    </template>
  </AccessibleTooltip>
</template>

<script>
import AccessibleTooltip from './AccessibleTooltip.vue'

export default {
  name: 'AccessibleInfoTip',
  components: { AccessibleTooltip },
  props: {
    /** Primary tooltip copy (also used for aria-label when `label` is omitted). */
    text: { type: String, default: '' },
    /** Override accessible name when it should differ from tooltip body. */
    label: { type: String, default: '' },
    inline: { type: Boolean, default: true },
    rootClass: { type: String, default: '' },
    bubbleClass: { type: String, default: '' },
    buttonClass: { type: [String, Array, Object], default: '' },
  },
  computed: {
    tooltipText() {
      return String(this.text || '').trim()
    },
    buttonLabel() {
      const label = String(this.label || '').trim()
      return label || this.tooltipText
    },
  },
}
</script>

<style>
.mutqin-info-tip {
  display: inline-flex;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  margin: 0;
  padding: 0;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: var(--teacher-text-soft, var(--text-muted, #6b6560));
  line-height: 1;
  cursor: help;
  vertical-align: middle;
}

.mutqin-info-tip .bi {
  font-size: 14px;
  pointer-events: none;
}

.mutqin-info-tip:focus-visible {
  outline: 2px solid var(--teacher-accent, var(--primary, #2563eb));
  outline-offset: 2px;
}
</style>