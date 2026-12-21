<template>
  <div v-if="!mobileShell" class="teacher-filter-disclosure">
    <slot />
  </div>
  <div v-else class="teacher-filter-disclosure" :class="{ 'is-open': open, 'is-filtered': active }">
    <button
      type="button"
      class="teacher-filter-disclosure__toggle"
      :class="{ 'is-filtered': active }"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-label="active ? `${t('teacher.filters')}: ${t('teacher.filters_applied')}` : t('teacher.filters')"
      @click="open = !open"
    >
      <i class="bi bi-funnel" aria-hidden="true"></i>
    </button>
    <div v-show="open" class="teacher-filter-disclosure__panel">
      <slot />
    </div>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'

export default {
  name: 'TeacherMobileFilters',
  mixins: [i18nMixin, teacherViewportMixin],
  props: { active: { type: Boolean, default: false } },
  data() {
    return { open: false }
  },
}
</script>
