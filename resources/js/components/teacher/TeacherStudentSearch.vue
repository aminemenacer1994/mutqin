<template>
  <div class="teacher-student-search" :class="[{ 'teacher-student-search--compact': compact }, wrapperClass]">
    <label class="input-group teacher-search teacher-search--compact" :class="searchGroupClass">
      <span class="visually-hidden">{{ t('teacher.search') }}</span>
      <span class="input-group-text" :class="{ 'is-syncing': syncing }">
        <span v-if="syncing" class="teacher-student-search__sync" aria-hidden="true"></span>
        <i v-else class="bi bi-search" aria-hidden="true"></i>
      </span>
      <input
        :id="inputId"
        ref="field"
        class="form-control"
        type="search"
        role="combobox"
        aria-autocomplete="list"
        :aria-controls="typeaheadEnabled ? listboxId : undefined"
        :aria-expanded="typeaheadVisible ? 'true' : 'false'"
        :aria-activedescendant="typeaheadVisible && activeOptionId ? activeOptionId : undefined"
        :value="modelValue"
        :placeholder="placeholder || t('teacher.student_search_placeholder')"
        autocomplete="off"
        @input="onInput"
        @focus="openTypeahead"
        @click="openTypeahead"
        @keydown.down.prevent="moveHighlight(1)"
        @keydown.up.prevent="moveHighlight(-1)"
        @keydown.home.prevent="jumpHighlight(0)"
        @keydown.end.prevent="jumpHighlight(-1)"
        @keydown.enter.prevent="onEnter"
        @keydown.esc="onEscape"
        @blur="closeTypeahead"
      >
    </label>
    <ul
      v-if="typeaheadVisible"
      :id="listboxId"
      class="teacher-student-search__options"
      role="listbox"
      :aria-label="t('teacher.student_search_results')"
    >
      <li
        v-for="(student, index) in matches"
        :id="`${listboxId}-option-${student.id}`"
        :key="student.id"
        role="option"
        :aria-selected="index === highlighted ? 'true' : 'false'"
        :class="{ 'is-highlighted': index === highlighted }"
        @mousedown.prevent="selectStudent(student)"
      >
        <ProfileAvatar
          :name="student.name"
          :avatar-url="student.avatar_url"
          :initials="student.avatar_initials"
          size="sm"
        />
        <span class="teacher-student-search__copy">
          <strong>{{ primaryName(student) }}</strong>
          <small v-if="subtitle(student)">{{ subtitle(student) }}</small>
        </span>
      </li>
      <li
        v-if="!matches.length"
        class="teacher-student-search__empty"
        role="status"
        aria-live="polite"
      >
        {{ emptyMessage }}
      </li>
    </ul>
  </div>
</template>

<script>
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import {
  createStudentSearchDebouncer,
  createStudentRosterNameContext,
  filterStudentDirectory,
  normalizeStudentSearchQuery,
  studentDirectoryPrimaryName,
} from '../../scripts/teacher/studentDirectory'

let uid = 0

export default {
  name: 'TeacherStudentSearch',
  components: { ProfileAvatar },
  mixins: [i18nMixin],
  props: {
    modelValue: { type: String, default: '' },
    directory: { type: Array, default: () => [] },
    placeholder: { type: String, default: '' },
    compact: { type: Boolean, default: true },
    searchGroupClass: { type: [String, Array, Object], default: '' },
    wrapperClass: { type: [String, Array, Object], default: '' },
    enableTypeahead: { type: Boolean, default: true },
    resultLimit: { type: Number, default: 8 },
    syncing: { type: Boolean, default: false },
  },
  emits: ['update:modelValue', 'queue-search', 'open-student'],
  data() {
    uid += 1
    return {
      inputId: `teacher-student-search-${uid}`,
      listboxId: `teacher-student-search-list-${uid}`,
      typeaheadOpen: false,
      highlighted: 0,
      blurTimer: null,
      searchDebouncer: createStudentSearchDebouncer(200),
    }
  },
  computed: {
    query() {
      return normalizeStudentSearchQuery(this.modelValue)
    },
    typeaheadEnabled() {
      return this.enableTypeahead && Array.isArray(this.directory) && this.directory.length > 0
    },
    typeaheadVisible() {
      if (!this.typeaheadOpen || !this.typeaheadEnabled) return false
      return this.matches.length > 0 || !this.query
    },
    matches() {
      if (!this.typeaheadEnabled || !this.query) return []
      return filterStudentDirectory(this.directory, this.query, { limit: this.resultLimit })
    },
    activeOptionId() {
      const student = this.matches[this.highlighted]
      return student ? `${this.listboxId}-option-${student.id}` : ''
    },
    emptyMessage() {
      return this.query
        ? this.t('teacher.student_no_results')
        : this.t('teacher.student_search_type')
    },
    rosterNames() {
      return createStudentRosterNameContext(this.directory)
    },
  },
  watch: {
    modelValue() {
      this.highlighted = 0
    },
    matches() {
      if (this.highlighted >= this.matches.length) this.highlighted = 0
    },
  },
  beforeUnmount() {
    window.clearTimeout(this.blurTimer)
    this.searchDebouncer.cancel()
  },
  methods: {
    primaryName(student) {
      return studentDirectoryPrimaryName(student)
    },
    subtitle(student) {
      return this.rosterNames.subtitle(student)
    },
    onInput(event) {
      const value = event.target.value
      this.$emit('update:modelValue', value)
      this.highlighted = 0
      this.typeaheadOpen = true
      this.searchDebouncer.push(() => this.$emit('queue-search'))
    },
    openTypeahead() {
      window.clearTimeout(this.blurTimer)
      if (this.typeaheadEnabled) this.typeaheadOpen = true
    },
    closeTypeahead() {
      this.blurTimer = window.setTimeout(() => {
        if (document.activeElement !== this.$refs.field) this.typeaheadOpen = false
      }, 120)
    },
    moveHighlight(step) {
      if (!this.typeaheadEnabled || !this.query) return
      this.typeaheadOpen = true
      const count = this.matches.length
      if (!count) return
      this.highlighted = (this.highlighted + step + count) % count
    },
    jumpHighlight(index) {
      if (!this.typeaheadEnabled || !this.query) return
      this.typeaheadOpen = true
      const count = this.matches.length
      if (!count) return
      this.highlighted = index < 0 ? count - 1 : Math.min(index, count - 1)
    },
    onEnter() {
      if (this.typeaheadOpen && this.matches.length) {
        this.selectStudent(this.matches[this.highlighted] || this.matches[0])
        return
      }
      this.$emit('queue-search')
    },
    onEscape(event) {
      if (!this.typeaheadOpen) return
      event.stopPropagation()
      this.typeaheadOpen = false
    },
    selectStudent(student) {
      if (!student?.id) return
      this.typeaheadOpen = false
      this.$emit('open-student', student.id)
    },
    focus() {
      this.$refs.field?.focus({ preventScroll: true })
    },
  },
}
</script>