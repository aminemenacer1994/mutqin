<template>
  <div v-if="children.length" class="parent-child-context" :class="{ 'parent-child-context--solo': children.length === 1 }">
    <ParentChildFilter
      v-if="children.length > 1"
      :children="children"
      :selected-id="selectedId"
      :allow-all="allowAll"
      @select="$emit('select', $event)"
    />
    <p v-else class="parent-child-context__solo" role="status">
      <ProfileAvatar
        class="parent-avatar"
        :name="children[0].name"
        :avatar-url="children[0].avatar_url"
        :initials="children[0].avatar_initials"
        size="sm"
      />
      <span>{{ t('parent.showing_child_named', { name: children[0].name }) }}</span>
    </p>
  </div>
</template>

<script>
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import ParentChildFilter from './ParentChildFilter.vue'
import { i18nMixin } from '../../mixins/i18nMixin'

export default {
  name: 'ParentChildContextBar',
  components: { ParentChildFilter, ProfileAvatar },
  mixins: [i18nMixin],
  props: {
    children: { type: Array, default: () => [] },
    selectedId: { type: Number, default: null },
    allowAll: { type: Boolean, default: true },
  },
  emits: ['select'],
}
</script>