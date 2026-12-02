<template>
  <TeacherDialog
    :open="open"
    :size="size"
    :title="title"
    :close-label="resolvedCloseLabel"
    :busy="busy"
    :close-on-backdrop="!busy"
    @close="onClose"
  >
    <p v-if="lead" class="teacher-consequential-confirm__lead">{{ lead }}</p>
    <ul v-if="bullets.length" class="teacher-consequential-confirm__effects">
      <li v-for="(line, index) in bullets" :key="`effect-${index}`">{{ line }}</li>
    </ul>
    <p v-if="message" class="teacher-consequential-confirm__message">{{ message }}</p>
    <p v-if="footnote" class="teacher-consequential-confirm__footnote">{{ footnote }}</p>
    <slot />
    <template #footer>
      <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="onCancel">
        {{ resolvedCancelLabel }}
      </button>
      <button
        type="button"
        class="btn"
        :class="destructive ? 'btn-danger' : 'btn-primary'"
        :disabled="busy"
        :aria-busy="busy ? 'true' : undefined"
        @click="onConfirm"
      >
        {{ resolvedConfirmLabel }}
      </button>
    </template>
  </TeacherDialog>
</template>

<script>
import TeacherDialog from '../teacher/TeacherDialog.vue'
import { i18nMixin } from '../../mixins/i18nMixin'

export default {
  name: 'TeacherConsequentialConfirm',
  components: { TeacherDialog },
  mixins: [i18nMixin],
  props: {
    open: { type: Boolean, default: false },
    title: { type: String, default: '' },
    lead: { type: String, default: '' },
    message: { type: String, default: '' },
    footnote: { type: String, default: '' },
    bullets: { type: Array, default: () => [] },
    confirmLabel: { type: String, default: '' },
    cancelLabel: { type: String, default: '' },
    closeLabel: { type: String, default: '' },
    destructive: { type: Boolean, default: true },
    busy: { type: Boolean, default: false },
    size: { type: String, default: 'sm' },
  },
  emits: ['confirm', 'cancel', 'close'],
  computed: {
    resolvedCancelLabel() {
      return this.cancelLabel || this.t('common.cancel')
    },
    resolvedCloseLabel() {
      return this.closeLabel || this.t('teacher.close')
    },
    resolvedConfirmLabel() {
      if (this.confirmLabel) return this.confirmLabel
      return this.destructive ? this.t('common.delete') : this.t('common.continue')
    },
  },
  methods: {
    onClose() {
      if (this.busy) return
      this.$emit('close')
      this.$emit('cancel')
    },
    onCancel() {
      if (this.busy) return
      this.$emit('cancel')
      this.$emit('close')
    },
    onConfirm() {
      if (this.busy) return
      this.$emit('confirm')
    },
  },
}
</script>