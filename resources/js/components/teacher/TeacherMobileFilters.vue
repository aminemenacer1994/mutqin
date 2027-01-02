<template>
  <div v-if="!collapsible" class="teacher-filter-disclosure">
    <slot />
  </div>
  <div
    v-else
    class="teacher-filter-disclosure"
    :class="{ 'is-filtered': active, 'is-open': open }"
  >
    <button
      type="button"
      ref="toggleButton"
      class="teacher-filter-disclosure__toggle"
      :class="{ 'is-filtered': active, 'is-open': open }"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-haspopup="true"
      :aria-controls="panelId"
      :aria-label="active ? `${t('teacher.filters')}: ${t('teacher.filters_applied')}` : t('teacher.filters')"
      :title="t('teacher.filters')"
      @click="toggle"
    >
      <i class="bi" :class="icon" aria-hidden="true"></i>
    </button>
    <div
      v-show="open"
      :id="panelId"
      ref="panel"
      class="teacher-filter-disclosure__panel"
      role="region"
      :aria-label="t('teacher.filters')"
      @keydown.esc.prevent="close"
    >
      <div class="teacher-filter-disclosure__panel-head">
        <p class="teacher-filter-disclosure__panel-title">{{ t('teacher.filters') }}</p>
        <button
          type="button"
          class="teacher-filter-disclosure__panel-close"
          :aria-label="t('teacher.close')"
          @click="close"
        >
          <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
      </div>
      <div class="teacher-filter-disclosure__panel-body">
        <slot />
      </div>
    </div>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'

let filterPanelUid = 0

export default {
  name: 'TeacherMobileFilters',
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    active: { type: Boolean, default: false },
    disclosure: { type: Boolean, default: false },
    icon: { type: String, default: 'bi-funnel' },
  },
  computed: {
    collapsible() { return this.disclosure || this.mobileShell },
  },
  data() {
    filterPanelUid += 1
    return { open: false, panelId: `teacher-filter-panel-${filterPanelUid}` }
  },
  watch: {
    mobileShell(value) {
      if (!value) this.close()
    },
  },
  mounted() {
    document.addEventListener('pointerdown', this.onPointerDown, true)
    document.addEventListener('keydown', this.onKeydown)
  },
  beforeUnmount() {
    document.removeEventListener('pointerdown', this.onPointerDown, true)
    document.removeEventListener('keydown', this.onKeydown)
  },
  methods: {
    toggle() {
      this.open = !this.open
    },
    close() {
      const restoreFocus = this.disclosure && this.open && this.$refs.panel?.contains(document.activeElement)
      this.open = false
      if (restoreFocus) this.$nextTick(() => this.$refs.toggleButton?.focus())
    },
    onKeydown(event) {
      if (event.key === 'Escape' && this.open) this.close()
    },
    onPointerDown(event) {
      if (!this.open) return
      const target = event.target
      if (!(target instanceof Node)) return
      if (this.$el?.contains(target)) return
      this.close()
    },
  },
}
</script>
