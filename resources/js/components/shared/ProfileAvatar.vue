<template>
  <span class="mutqin-profile-avatar" :class="sizeClass" data-mutqin-avatar>
    <img
      v-if="showImage"
      class="mutqin-profile-avatar__img"
      :src="resolvedUrl"
      :srcset="resolvedSrcset || undefined"
      :sizes="resolvedSizes"
      :alt="altText"
      :width="pixelSize"
      :height="pixelSize"
      :loading="priority ? 'eager' : 'lazy'"
      :fetchpriority="priority ? 'high' : undefined"
      decoding="async"
      @error="onImageError"
    >
    <span v-else class="mutqin-profile-avatar__initials" :aria-hidden="decorative ? 'true' : null">
      {{ displayInitials }}
    </span>
  </span>
</template>

<script>
import {
  avatarDisplayPixels,
  avatarInitialsFromName,
  avatarSrcsetFromUrl,
} from '../../scripts/api/profileAvatar'

export default {
  name: 'ProfileAvatar',
  props: {
    name: { type: String, default: '' },
    email: { type: String, default: '' },
    avatarUrl: { type: String, default: '' },
    avatarSrcset: { type: String, default: '' },
    initials: { type: String, default: '' },
    size: { type: String, default: 'md' },
    priority: { type: Boolean, default: false },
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
    pixelSize() {
      return avatarDisplayPixels(this.size)
    },
    resolvedUrl() {
      return String(this.avatarUrl || '').trim()
    },
    resolvedSrcset() {
      const fromProp = String(this.avatarSrcset || '').trim()
      if (fromProp) return fromProp
      return avatarSrcsetFromUrl(this.resolvedUrl)
    },
    resolvedSizes() {
      return `${this.pixelSize}px`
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