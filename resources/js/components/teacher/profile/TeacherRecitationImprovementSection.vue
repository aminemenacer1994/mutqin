<template>
  <section
    class="teacher-hear-difference"
    :class="{ 'is-loading': loading, [`is-${selectedRow?.tone || 'same'}`]: !!selectedRow }"
    :aria-label="t('dashboard.progress_recitation_improvement_aria')"
    data-testid="teacher-recitation-improvement"
  >
    <header class="teacher-hear-difference__head">
      <div class="teacher-progress__chart-head">
        <h3 id="teacher-hear-difference-title">
          {{ t('dashboard.progress_recitation_improvement') }}
        </h3>
        <p v-if="rows.length">{{ hintText }}</p>
      </div>

      <div
        v-if="rows.length"
        ref="picker"
        class="teacher-hear-difference__picker"
        @focusout="onPickerBlur"
      >
        <button
          type="button"
          class="teacher-hear-difference__picker-btn"
          :aria-expanded="menuOpen ? 'true' : 'false'"
          aria-haspopup="listbox"
          :aria-controls="listId"
          :aria-label="t('teacher.review_filter_label')"
          @click="toggleMenu"
          @keydown="onPickerKey"
        >
          <span class="teacher-hear-difference__picker-label">{{ selectedLabel }}</span>
          <i
            class="bi bi-chevron-down teacher-hear-difference__picker-chevron"
            :class="{ 'is-up': menuOpen }"
            aria-hidden="true"
          ></i>
        </button>
        <transition name="teacher-hear-difference-menu">
          <ul
            v-if="menuOpen"
            :id="listId"
            ref="menu"
            class="teacher-hear-difference__menu"
            :class="{ 'is-up': menuUp }"
            role="listbox"
            :aria-label="t('teacher.review_filter_label')"
            :aria-activedescendant="activeOptionId"
          >
            <li
              v-for="(row, index) in rows"
              :id="optionId(row)"
              :key="row.key"
              role="option"
              :aria-selected="row.key === selectedKey ? 'true' : 'false'"
              :class="[
                `is-${row.tone}`,
                { 'is-active': index === activeIndex, 'is-selected': row.key === selectedKey },
              ]"
            >
              <button
                type="button"
                class="teacher-hear-difference__option"
                @mouseenter="activeIndex = index"
                @click="selectRow(row.key)"
              >
                <span class="teacher-hear-difference__option-copy">
                  <strong>{{ rowTitle(row) }}</strong>
                  <span v-if="row.ayahLabel" class="teacher-hear-difference__meta">{{ row.ayahLabel }}</span>
                </span>
                <span class="teacher-hear-difference__option-status">{{ row.statusLabel }}</span>
              </button>
            </li>
          </ul>
        </transition>
      </div>
    </header>

    <p v-if="loading && !rows.length" class="teacher-hear-difference__loading" role="status">
      {{ t('teacher.loading') }}
    </p>
    <p v-else-if="!rows.length" class="teacher-hear-difference__empty">
      {{ t('teacher.hear_difference_empty') }}
    </p>

    <transition v-else name="teacher-hear-difference-swap" mode="out-in">
      <div
        v-if="selectedRow"
        :key="selectedRow.key"
        class="teacher-hear-difference__stage"
      >
        <p class="teacher-hear-difference__verdict" :class="`is-${selectedRow.tone}`">
          {{ selectedRow.statusLabel }}
        </p>
        <playback-panel :row="selectedRow" :active="true" />
      </div>
    </transition>
  </section>
</template>

<script>
import PlaybackPanel from './TeacherRecitationImprovementPlayback.vue'
import { i18nMixin } from '../../../mixins/i18nMixin'
import { mapRecitationImprovementRows } from '../../../scripts/dashboard/studentProgressView.js'

export default {
  name: 'TeacherRecitationImprovementSection',
  components: { PlaybackPanel },
  mixins: [i18nMixin],
  props: {
    passages: { type: Array, default: () => [] },
    learnerName: { type: String, default: '' },
    timeZone: { type: String, default: '' },
    loading: { type: Boolean, default: false },
  },
  data() {
    return {
      selectedKey: null,
      menuOpen: false,
      menuUp: false,
      activeIndex: 0,
      listId: `teacher-hear-passages-${Math.random().toString(36).slice(2, 8)}`,
    }
  },
  computed: {
    rows() {
      return mapRecitationImprovementRows(this.t, this.passages, {
        locale: this.formatterLocale,
        timeZone: this.timeZone,
        name: this.learnerName,
      })
    },
    passagesFingerprint() {
      return JSON.stringify(this.passages || [])
    },
    hintText() {
      return this.t('dashboard.progress_recitation_improvement_hint')
    },
    selectedRow() {
      return this.rows.find((row) => row.key === this.selectedKey) || null
    },
    selectedLabel() {
      if (!this.selectedRow) return this.t('teacher.learning_all_passages')
      const title = this.rowTitle(this.selectedRow)
      const ayah = this.selectedRow.ayahLabel
      return ayah && this.selectedRow.surahLabel ? `${title} · ${ayah}` : title
    },
    activeOptionId() {
      const row = this.rows[this.activeIndex]
      return row ? this.optionId(row) : undefined
    },
  },
  watch: {
    passagesFingerprint() {
      this.syncSelection()
    },
    rows: {
      immediate: true,
      handler() {
        this.syncSelection()
      },
    },
    menuOpen(open) {
      if (!open) return
      const index = this.rows.findIndex((row) => row.key === this.selectedKey)
      this.activeIndex = index >= 0 ? index : 0
    },
    activeIndex() {
      if (!this.menuOpen) return
      this.$nextTick(() => {
        document.getElementById(this.activeOptionId)?.scrollIntoView({ block: 'nearest' })
      })
    },
  },
  mounted() {
    this.onDocPointer = (event) => {
      if (!this.menuOpen) return
      if (this.$refs.picker?.contains(event.target)) return
      this.menuOpen = false
    }
    document.addEventListener('pointerdown', this.onDocPointer)
  },
  beforeUnmount() {
    document.removeEventListener('pointerdown', this.onDocPointer)
  },
  methods: {
    syncSelection() {
      if (!this.rows.length) {
        this.selectedKey = null
        this.menuOpen = false
        return
      }
      if (this.selectedKey && this.rows.some((row) => row.key === this.selectedKey)) return
      const preferred = this.rows.find((row) => row.tone === 'fewer') || this.rows[0]
      this.selectedKey = preferred?.key || null
    },
    rowTitle(row) {
      return row.surahLabel || row.ayahLabel || this.t('dashboard.progress_recitation_improvement')
    },
    optionId(row) {
      return `${this.listId}-${String(row.key).replace(/[^A-Za-z0-9_-]/g, '-')}`
    },
    toggleMenu() {
      if (!this.menuOpen) this.placeMenu()
      this.menuOpen = !this.menuOpen
    },
    selectRow(key) {
      this.selectedKey = key
      this.menuOpen = false
      this.$nextTick(() => {
        this.$refs.picker?.querySelector('.teacher-hear-difference__picker-btn')?.focus()
      })
    },
    placeMenu() {
      const picker = this.$refs.picker
      if (!picker) return
      const rect = picker.getBoundingClientRect()
      const spaceBelow = window.innerHeight - rect.bottom
      const spaceAbove = rect.top
      this.menuUp = spaceBelow < 180 && spaceAbove > spaceBelow
    },
    onPickerBlur(event) {
      if (!event.currentTarget.contains(event.relatedTarget)) this.menuOpen = false
    },
    onPickerKey(event) {
      const max = this.rows.length - 1
      if (max < 0) return
      if (event.key === 'ArrowDown') {
        event.preventDefault()
        if (!this.menuOpen) {
          this.placeMenu()
          this.menuOpen = true
          return
        }
        this.activeIndex = Math.min(max, this.activeIndex + 1)
      } else if (event.key === 'ArrowUp') {
        event.preventDefault()
        if (!this.menuOpen) return
        this.activeIndex = Math.max(0, this.activeIndex - 1)
      } else if (event.key === 'Home' && this.menuOpen) {
        event.preventDefault()
        this.activeIndex = 0
      } else if (event.key === 'End' && this.menuOpen) {
        event.preventDefault()
        this.activeIndex = max
      } else if ((event.key === 'Enter' || event.key === ' ') && this.menuOpen) {
        event.preventDefault()
        const row = this.rows[this.activeIndex]
        if (row) this.selectRow(row.key)
      } else if (event.key === 'Escape') {
        this.menuOpen = false
      }
    },
  },
}
</script>
