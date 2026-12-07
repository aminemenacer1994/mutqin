<template>
  <span class="offline-upgrade-host" hidden></span>
</template>

<script>
/**
 * Offline downloads use the shared upgrade dialog in the app shell.
 * Opening this component follows a blocked download; it does not navigate away.
 */
export default {
  name: 'OfflineAudioUpgradeModal',
  props: {
    open: { type: Boolean, default: false },
  },
  emits: ['close'],
  watch: {
    open(value) {
      if (!value || typeof window === 'undefined') return
      const detail = {
        feature: 'offline_downloads',
        minTier: 'premium_plus',
      }
      window.dispatchEvent(new CustomEvent('mutqin:upgrade-required', { detail }))
      this.$emit('close')
    },
  },
}
</script>
