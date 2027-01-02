<template>
  <details v-if="value && registered" class="beta-recorded-time"><summary :aria-label="`${relative}; show exact timestamp`">{{ relative }}</summary><time :datetime="value">{{ exact }}</time></details>
  <span v-else class="beta-recorded-time">{{ registered ? 'Not tracked yet' : '—' }}</span>
</template>
<script>
export default {
  props: { value: { type: String, default: null }, registered: Boolean, timezone: { type: String, default: 'UTC' }, locale: { type: String, default: 'en' } },
  computed: {
    exact() { return new Intl.DateTimeFormat(this.locale, { dateStyle: 'medium', timeStyle: 'long', timeZone: this.timezone }).format(new Date(this.value)) },
    relative() {
      const seconds = Math.min(0, (new Date(this.value).getTime() - Date.now()) / 1000)
      const [unit, divisor] = Math.abs(seconds) >= 86400 ? ['day', 86400] : Math.abs(seconds) >= 3600 ? ['hour', 3600] : Math.abs(seconds) >= 60 ? ['minute', 60] : ['second', 1]
      return new Intl.RelativeTimeFormat(this.locale, { numeric: 'auto' }).format(Math.round(seconds / divisor), unit)
    },
  },
}
</script>
