<template>
  <ProfileAvatarEditor
    :display-name="displayName"
    :heading-id="headingId"
    :compact-actions="compactActions"
    @updated="onUpdated"
  />
</template>

<script>
import ProfileAvatarEditor from './ProfileAvatarEditor.vue'
import { bustAvatarUrl, syncGlobalUserAvatars } from '../../scripts/api/profileAvatar'

export default {
  name: 'ProfileAvatarSettings',
  components: { ProfileAvatarEditor },
  props: {
    compactActions: { type: Boolean, default: false },
    displayName: { type: String, default: '' },
    headingId: { type: String, default: 'profile-avatar-heading' },
  },
  emits: ['updated'],
  methods: {
    onUpdated(avatar) {
      const next = {
        ...avatar,
        avatar_url: bustAvatarUrl(avatar?.avatar_url),
      }
      syncGlobalUserAvatars(next)
      this.$emit('updated', next)
      if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent('mutqin:profile-avatar-updated', { detail: next }))
      }
    },
  },
}
</script>