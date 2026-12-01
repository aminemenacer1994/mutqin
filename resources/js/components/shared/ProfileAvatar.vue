<template>
  <span class="mutqin-profile-avatar" :class="sizeClass" data-mutqin-avatar>
    <img
      v-if="showImage"
      class="mutqin-profile-avatar__img"
      :src="resolvedUrl"
      :alt="altText"
      width="48"
      height="48"
      loading="lazy"
      decoding="async"
      @error="onImageError"
    >
    <span v-else class="mutqin-profile-avatar__initials" :aria-hidden="decorative ? 'true' : null">
      {{ displayInitials }}
    </span>
  </span>
</template>

<script>
import { avatarInitialsFromName } from '../../scripts/api/profileAvatar'

export default {
  name: 'ProfileAvatar',
  props: {
    name: { type: String, default: '' },
    email: { type: String, default: '' },
    avatarUrl: { type: String, default: '' },
    initials: { type: String, default: '' },
    size: { type: String, default: 'md' },
    decorative: { type: Boolean, default: true },
    alt: { type: String, default: '' },
  },
  data() {
    return { imageBroken: false }
  },
  computed: {
    sizeClass() {
      return `mutqin-profile-avatar--${this.size}`
    },
    resolvedUrl() {
      return String(this.avatarUrl || '').trim()
    },
    showImage() {
      return this.resolvedUrl !== '' && !this.imageBroken
    },
    displayInitials() {
      const fromProp = String(this.initials || '').trim()
      if (fromProp) return fromProp
      return avatarInitialsFromName(this.name, this.email)
    },
    altText() {
      if (this.decorative) return ''
      return this.alt || this.name || 'Profile photo'
    },
  },
  watch: {
    avatarUrl() {
      this.imageBroken = false
    },
  },
  methods: {
    onImageError() {
      this.imageBroken = true
    },
  },
}
</script>