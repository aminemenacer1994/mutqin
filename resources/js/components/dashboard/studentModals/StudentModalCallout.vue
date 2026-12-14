<template>
  <p
    class="student-modal-callout student-homework-detail__note"
    :class="tone && tone !== 'neutral' ? `is-${tone}` : ''"
    role="note"
  >
    <i v-if="toneIcon" class="student-modal-callout__icon" :class="toneIcon" aria-hidden="true"></i>
    <span class="student-modal-callout__text"><slot /></span>
  </p>
</template>

<script>
const TONE_ICONS = {
  info: 'bi bi-hourglass-split',
  success: 'bi bi-check-circle',
  warning: 'bi bi-exclamation-circle',
  neutral: 'bi bi-info-circle',
}

export default {
  name: 'StudentModalCallout',
  props: {
    tone: { type: String, default: 'neutral' },
  },
  computed: {
    toneIcon() {
      return TONE_ICONS[this.tone] || TONE_ICONS.neutral
    },
  },
}
</script>
