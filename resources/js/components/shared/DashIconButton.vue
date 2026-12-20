<template>
  <AccessibleTooltip
    :text="tooltipText"
    :disabled="!showTooltip || !tooltipText || disabled"
    :clickable="touchToggle && !hint"
    :inline="inlineTip"
  >
    <component
      :is="tag"
      :type="tag === 'button' ? 'button' : null"
      :class="buttonClass"
      :aria-label="accessibleName"
      :aria-expanded="ariaExpanded"
      :aria-pressed="ariaPressed"
      :disabled="tag === 'button' ? disabled : null"
      :title="nativeTitle ? tooltipText : undefined"
      v-bind="mergedAttrs"
      @click="onClick"
    >
      <i v-if="icon" class="bi" :class="icon" aria-hidden="true"></i>
      <span v-if="showVisuallyHidden && label" class="visually-hidden">{{ label }}</span>
      <slot />
    </component>
  </AccessibleTooltip>
</template>

<script>
import AccessibleTooltip from './AccessibleTooltip.vue'

export default {
  name: 'DashIconButton',
  components: { AccessibleTooltip },
  inheritAttrs: false,
  props: {
    label: { type: String, required: true },
    /** Longer help copy; defaults to `label` when omitted. */
    hint: { type: String, default: '' },
    icon: { type: String, default: '' },
    buttonClass: { type: [String, Array, Object], default: 'dash-icon-btn' },
    disabled: { type: Boolean, default: false },
    showVisuallyHidden: { type: Boolean, default: false },
    /** Keep native title for environments without Vue hydration (optional). */
    nativeTitle: { type: Boolean, default: false },
    tag: { type: String, default: 'button' },
    ariaExpanded: { type: [String, Boolean], default: null },
    ariaPressed: { type: [String, Boolean], default: null },
    inlineTip: { type: Boolean, default: true },
    /** Allow tap-to-toggle tooltip on coarse pointers (icon actions with extra hint text). */
    touchToggle: { type: Boolean, default: false },
    showTooltip: { type: Boolean, default: true },
  },
  emits: ['click'],
  computed: {
    accessibleName() {
      const label = String(this.label || '').trim()
      const hint = String(this.hint || '').trim()
      return hint ? `${label}. ${hint}` : label
    },
    tooltipText() {
      const hint = String(this.hint || '').trim()
      return hint || String(this.label || '').trim()
    },
    mergedAttrs() {
      const { class: _c, ...rest } = this.$attrs
      return rest
    },
  },
  methods: {
    onClick(event) {
      this.$emit('click', event)
    },
    focus(options) {
      const control = this.$el?.querySelector('button, a, [tabindex]:not([tabindex="-1"])')
      control?.focus(options)
    },
  },
}
</script>
