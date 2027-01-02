<template>
  <AppStatus
    class="teacher-empty"
    :class="rootClasses"
    :variant="variant"
    :title="resolvedTitle"
    :description="resolvedDescription"
    :icon="resolvedIcon"
    :action-label="actionLabel"
    :action-icon="actionIcon"
    :action-href="actionHref"
    :secondary-action-label="secondaryActionLabel"
    :compact="inline"
    size="sm"
    @action="$emit('action')"
    @secondary-action="$emit('secondary-action')"
  >
    <template v-if="$slots.default" #description>
      <slot />
    </template>
  </AppStatus>
</template>

<script>
import AppStatus from '../AppStatus.vue'

function stripBootstrapIcon(icon) {
  if (!icon) return ''
  return String(icon).replace(/^bi\s+bi-/, 'bi-')
}

export default {
  name: 'TeacherEmpty',
  components: { AppStatus },
  props: {
    message: { type: String, default: '' },
    title: { type: String, default: '' },
    description: { type: String, default: '' },
    icon: { type: String, default: '' },
    /** @deprecated Illustrations removed — use compact AppStatus instead. */
    illustrated: { type: Boolean, default: false },
    inline: { type: Boolean, default: false },
    variant: {
      type: String,
      default: 'empty',
      validator: (value) => ['empty', 'no-results', 'unavailable', 'error'].includes(value),
    },
    actionLabel: { type: String, default: '' },
    actionIcon: { type: String, default: '' },
    actionHref: { type: String, default: '' },
    secondaryActionLabel: { type: String, default: '' },
  },
  emits: ['action', 'secondary-action'],
  computed: {
    rootClasses() {
      return {
        'teacher-empty--inline': this.inline,
        'teacher-empty--panel': !this.inline,
      }
    },
    resolvedIcon() {
      return stripBootstrapIcon(this.icon)
    },
    resolvedTitle() {
      if (this.title) return this.title
      if (this.inline) return this.message
      if (this.description) return ''
      return this.message
    },
    resolvedDescription() {
      if (this.description) return this.description
      if (this.title && this.message && this.message !== this.title) return this.message
      return ''
    },
  },
}
</script>

<style scoped>
.teacher-empty.app-status {
  --app-status-min-h: 0;
  min-height: 0;
  width: 100%;
}

.teacher-empty--panel.app-status {
  padding: 1rem 0.85rem;
}

.teacher-empty--inline.app-status {
  border: none;
  background: transparent;
  padding: 0.65rem 0;
  justify-items: start;
  text-align: start;
}

.teacher-empty--inline :deep(.app-status__icon) {
  justify-self: start;
}

.teacher-empty--inline :deep(.app-status__copy) {
  text-align: start;
}
</style>