<template>
  <component :is="mobileShell ? 'details' : 'div'" class="teacher-filter-disclosure">
    <summary v-if="mobileShell" :class="{ 'is-filtered': active }">
      <i class="bi bi-sliders" aria-hidden="true"></i>
      <span>{{ t('teacher.filters') }}</span>
      <span v-if="active" class="visually-hidden">: {{ t('teacher.filters_applied') }}</span>
      <i class="bi bi-chevron-down" aria-hidden="true"></i>
    </summary>
    <slot />
  </component>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'

export default {
  name: 'TeacherMobileFilters',
  mixins: [i18nMixin, teacherViewportMixin],
  props: { active: { type: Boolean, default: false } },
}
</script>
