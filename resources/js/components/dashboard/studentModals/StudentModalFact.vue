<template>
  <div class="student-modal-fact" :class="{ 'is-wide': wide }">
    <dt class="student-modal-fact__label">{{ label }}</dt>
    <dd class="student-modal-fact__value">
      <slot>{{ value }}</slot>
    </dd>
  </div>
</template>

<script>
export default {
  name: 'StudentModalFact',
  props: {
    label: { type: String, required: true },
    value: { type: String, default: '' },
    wide: { type: Boolean, default: false },
  },
}
</script>