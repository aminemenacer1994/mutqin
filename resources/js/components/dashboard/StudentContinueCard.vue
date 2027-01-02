<template>
  <TeacherSectionPane class="student-continue teacher-overview-queue" :title="label || action.label" flat>
    <ul class="teacher-activity-list">
      <li>
        <a class="teacher-activity-list__link" v-bind="$attrs" :href="action.href" :aria-label="action.ariaLabel || undefined">
          <ProfileAvatar class="teacher-activity-list__avatar" :name="action.title" size="sm" />
          <span class="teacher-activity-list__copy"><strong>{{ action.title }}</strong><small v-if="action.hint || action.range">{{ action.hint || action.range }}</small></span>
          <span class="teacher-activity-list__score">{{ action.cta }}</span>
          <i class="bi bi-chevron-right" aria-hidden="true"></i>
        </a>
      </li>
    </ul>
  </TeacherSectionPane>
</template>
<script>
import TeacherSectionPane from '../teacher/TeacherSectionPane.vue'
import ProfileAvatar from '../shared/ProfileAvatar.vue'
export default {
  name: 'StudentContinueCard',
  inheritAttrs: false,
  components: { TeacherSectionPane, ProfileAvatar },
  props: { action: { type: Object, required: true }, label: { type: String, default: '' } },
}
</script>
