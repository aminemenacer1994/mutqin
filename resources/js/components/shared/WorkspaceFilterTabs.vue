<template>
  <nav class="teacher-tabs workspace-filter-tabs" :aria-label="label">
    <button
      v-for="item in items"
      :key="item.key"
      type="button"
      class="nav-link teacher-tabs__tab"
      :class="{ 'is-active': modelValue === item.key }"
      :aria-pressed="modelValue === item.key"
      :disabled="item.disabled"
      @click="$emit('update:modelValue', item.key)"
    >
      <i v-if="item.icon" class="workspace-filter-tabs__icon bi" :class="item.icon" aria-hidden="true"></i>
      <span>{{ item.label }}</span>
    </button>
  </nav>
</template>

<script>
// Filters keep normal button keyboard behavior; selection is announced with aria-pressed.
export default {
  name: 'WorkspaceFilterTabs',
  props: {
    label: { type: String, required: true },
    items: { type: Array, default: () => [] },
    modelValue: { type: String, required: true },
  },
  emits: ['update:modelValue'],
}
</script>

<style scoped>
.workspace-filter-tabs.teacher-tabs { padding: 4px; scroll-padding-inline: 4px; }
</style>
