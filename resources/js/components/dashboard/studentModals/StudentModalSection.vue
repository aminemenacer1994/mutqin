<template>
  <section
    class="student-modal-section learner-assignment-modal__section"
    :aria-label="ariaLabel || undefined"
  >
    <header v-if="title" class="student-modal-section__head">
      <h3 class="student-modal-section__title">{{ title }}</h3>
      <p v-if="hint" class="student-modal-section__hint">{{ hint }}</p>
    </header>
    <div class="student-modal-section__body" :class="{ 'student-modal-section__body--flush': !title }">
      <slot />
    </div>
  </section>
</template>

<script>
export default {
  name: 'StudentModalSection',
  props: {
    title: { type: String, default: '' },
    hint: { type: String, default: '' },
    ariaLabel: { type: String, default: '' },
  },
}
</script>