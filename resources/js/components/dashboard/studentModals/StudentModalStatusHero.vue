<template>
  <div
    class="student-modal-hero student-homework-detail__banner"
    :class="[
      `is-${family}`,
      phase ? `is-phase-${phase}` : '',
    ]"
    role="status"
  >
    <span class="student-modal-hero__icon" aria-hidden="true">
      <i :class="icon"></i>
    </span>
    <div class="student-modal-hero__copy">
      <p class="student-modal-hero__type">{{ title }}</p>
      <p v-if="status" class="student-modal-hero__status">{{ status }}</p>
    </div>
  </div>
</template>

<script>
export default {
  name: 'StudentModalStatusHero',
  props: {
    family: { type: String, default: 'memorisation' },
    icon: { type: String, required: true },
    title: { type: String, required: true },
    status: { type: String, default: '' },
    phase: { type: String, default: '' },
  },
}
</script>
