<template>
  <article class="card parent-child-card">
    <button type="button" class="parent-child-card__main" @click="$emit('open-profile', child.id)">
      <ProfileAvatar
        class="parent-avatar"
        :name="child.name"
        :avatar-url="child.avatar_url"
        :initials="child.avatar_initials"
        size="lg"
      />
      <span class="parent-child-card__copy">
        <span class="parent-child-card__title-row">
          <strong>{{ child.name }}</strong>
          <span v-if="child.group_name" class="parent-status is-quiet parent-child-card__badge">{{ child.group_name }}</span>
        </span>
        <small>{{ teacherLine }}</small>
      </span>
      <i class="bi bi-chevron-right parent-child-card__go" aria-hidden="true"></i>
    </button>
  </article>
</template>

<script>
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import { i18nMixin } from '../../mixins/i18nMixin'

export default {
  name: 'ParentHomeChildCard',
  components: { ProfileAvatar },
  mixins: [i18nMixin],
  props: {
    child: { type: Object, required: true },
  },
  emits: ['open-profile'],
  computed: {
    teacherLine() {
      const name = this.child.teachers?.[0]?.name
      return name ? this.t('parent.home_teacher_line', { name }) : this.t('parent.teachers_empty')
    },
  },
}
</script>
