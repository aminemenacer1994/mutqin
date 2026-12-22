<template>
  <div v-if="!mobileShell" class="teacher-filter-disclosure">
    <slot />
  </div>
  <div v-else class="teacher-filter-disclosure" :class="{ 'is-filtered': active }">
    <button
      type="button"
      class="teacher-filter-disclosure__toggle"
      :class="{ 'is-filtered': active }"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-haspopup="true"
      :aria-controls="open ? panelId : undefined"
      :aria-label="active ? `${t('teacher.filters')}: ${t('teacher.filters_applied')}` : t('teacher.filters')"
      @click="open = !open"
    >
      <i class="bi bi-funnel" aria-hidden="true"></i>
    </button>
    <Teleport to="body">
      <template v-if="open">
        <div
          class="teacher-filter-modal__backdrop"
          aria-hidden="true"
          @click="open = false"
        />
        <div
          :id="panelId"
          class="teacher-filter-modal"
          role="dialog"
          aria-modal="true"
          :aria-label="t('teacher.filters')"
          @keydown.esc.prevent="open = false"
        >
          <div class="teacher-filter-modal__sheet">
            <div class="teacher-filter-modal__head">
              <p class="teacher-filter-modal__title">{{ t('teacher.filters') }}</p>
              <button
                type="button"
                class="teacher-filter-modal__close"
                :aria-label="t('teacher.close')"
                @click="open = false"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
            <div class="teacher-filter-modal__body">
              <slot />
            </div>
          </div>
        </div>
      </template>
    </Teleport>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import { setModalScrollLock } from '../../utils/modalScrollLock.js'

let filterPanelUid = 0

export default {
  name: 'TeacherMobileFilters',
  mixins: [i18nMixin, teacherViewportMixin],
  props: { active: { type: Boolean, default: false } },
  data() {
    filterPanelUid += 1
    return { open: false, panelId: `teacher-filter-modal-${filterPanelUid}` }
  },
  watch: {
    open(value) {
      setModalScrollLock(this, value)
    },
  },
  beforeUnmount() {
    setModalScrollLock(this, false)
  },
}
</script>