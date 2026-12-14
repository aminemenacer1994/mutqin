<template>
  <component :is="mobileShell ? 'details' : 'div'" class="teacher-filter-disclosure">
    <summary v-if="mobileShell">
      <i class="bi bi-sliders" aria-hidden="true"></i>
      <span>{{ t('teacher.filters') }}</span>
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
}
</script>
