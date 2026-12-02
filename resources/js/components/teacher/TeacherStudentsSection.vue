<template>
  <section class="teacher-stack" :class="mobileShell ? 'teacher-students--mobile' : 'teacher-students--desktop'">
    <header class="teacher-page-header teacher-page-header--actions">
      <div><p class="teacher-kicker">{{ t('teacher.workspace_label') }}</p><h1 class="teacher-page-header__title">{{ t('teacher.nav_students') }}</h1></div>
      <div class="teacher-page-header__aside d-flex flex-wrap align-items-center gap-2">
        <span class="teacher-page-count">{{ meta.total || students.length }} {{ t('teacher.kpi_students') }}</span>
        <button type="button" class="btn btn-outline-secondary btn-sm" @click="$emit('import-students')">
          <i class="bi bi-upload" aria-hidden="true"></i>
          {{ t('teacher.import_title') }}
        </button>
      </div>
    </header>
    <div
      class="teacher-toolbar teacher-toolbar--filters teacher-toolbar--notion teacher-student-toolbar teacher-student-toolbar--compact d-flex align-items-center gap-2"
      :class="desktopShell ? 'teacher-toolbar--one-row flex-nowrap' : 'flex-wrap'"
    >
      <TeacherStudentSearch
        :model-value="filters.q"
        :directory="directoryStudents"
        :syncing="refreshing"
        :wrapper-class="desktopShell ? 'teacher-student-toolbar__search' : 'w-100'"
        @update:model-value="onQueryChange"
        @queue-search="$emit('queue-search')"
        @open-student="$emit('open-student', $event)"
      />
      <span
        v-if="desktopShell"
        class="teacher-student-toolbar__divider"
        aria-hidden="true"
      ></span>
      <div class="teacher-student-toolbar__group">
      <div
        class="teacher-student-toolbar__fields d-flex gap-2"
        :class="desktopShell ? 'flex-nowrap' : 'flex-wrap'"
      >
        <label
          class="teacher-field teacher-field--inline teacher-student-toolbar__field"
          :class="{ 'is-filtered': (filters.roster || 'active') !== 'active' }"
        >
          <span class="visually-hidden">{{ t('teacher.student_roster_filter') }}</span>
          <select class="form-select form-select-sm" :value="filters.roster || 'active'" @change="onFilterChange('roster', $event.target.value)">
            <option value="active">{{ t('teacher.student_roster_active') }}</option>
            <option value="archived">{{ t('teacher.student_roster_archived') }}</option>
          </select>
        </label>
        <label
          class="teacher-field teacher-field--inline teacher-student-toolbar__field"
          :class="{ 'is-filtered': Boolean(filters.activity) }"
        >
          <span class="visually-hidden">{{ t('teacher.activity_filter') }}</span>
          <select class="form-select form-select-sm" :value="filters.activity" @change="onFilterChange('activity', $event.target.value)">
            <option value="">{{ t('teacher.filter_any_activity') }}</option>
            <option value="active_7">{{ t('teacher.active_7') }}</option>
            <option value="active_30">{{ t('teacher.active_30') }}</option>
            <option value="inactive_7">{{ t('teacher.inactive_7') }}</option>
          </select>
        </label>
        <label
          class="teacher-field teacher-field--inline teacher-student-toolbar__field"
          :class="{ 'is-filtered': Boolean(filters.learning_status) }"
        >
          <span class="visually-hidden">{{ t('teacher.performance_status_label') }}</span>
          <select class="form-select form-select-sm" :value="filters.learning_status || ''" @change="onFilterChange('learning_status', $event.target.value)">
            <option value="">{{ t('teacher.filter_any_status') }}</option>
            <option v-for="status in learningStatusOptions" :key="status" :value="status">{{ learningStatusOptionLabel(status) }}</option>
          </select>
        </label>
        <label
          class="teacher-field teacher-field--inline teacher-student-toolbar__field"
          :class="{ 'is-filtered': filters.sort && filters.sort !== 'name' }"
        >
          <span class="visually-hidden">{{ t('teacher.sort_by') }}</span>
          <select class="form-select form-select-sm" :value="filters.sort || 'name'" @change="onFilterChange('sort', $event.target.value)">
            <option value="name">{{ t('teacher.sort_name') }}</option>
            <option value="last_seen">{{ t('teacher.sort_recent') }}</option>
            <option value="score">{{ t('teacher.sort_score') }}</option>
            <option value="attention">{{ t('teacher.sort_attention') }}</option>
            <option value="learning_status">{{ t('teacher.sort_learning_status') }}</option>
          </select>
        </label>
      </div>
      <button
        v-if="desktopShell"
        type="button"
        class="btn btn-outline-secondary btn-sm teacher-density-toggle"
        :class="{ 'is-active': compactView }"
        :aria-pressed="compactView ? 'true' : 'false'"
        :aria-label="compactView ? t('teacher.switch_comfortable_view') : t('teacher.switch_compact_view')"
        :title="compactView ? t('teacher.comfortable_view_help') : t('teacher.compact_view_help')"
        @click="toggleCompactView"
      >
        <i :class="compactView ? 'bi bi-arrows-angle-expand' : 'bi bi-list'" aria-hidden="true"></i>
        <span class="visually-hidden">{{ compactView ? t('teacher.switch_comfortable_view') : t('teacher.switch_compact_view') }}</span>
      </button>
      <button
        v-if="hasFilters"
        type="button"
        class="btn btn-link teacher-directory-actions__clear"
        @click="resetFilters"
      >
        <i class="bi bi-x-circle" aria-hidden="true"></i>
        <span>{{ t('teacher.clear_filters') }}</span>
      </button>
      </div>
    </div>

    <div
      v-if="showRecentStudents"
      class="teacher-student-recent"
      :aria-label="t('teacher.students_recently_viewed')"
    >
      <p class="teacher-student-recent__label">
        <i class="bi bi-clock-history" aria-hidden="true"></i>
        {{ t('teacher.students_recently_viewed') }}
      </p>
      <ul class="teacher-student-recent__list">
        <li v-for="student in recentStudents" :key="student.id">
          <button
            type="button"
            class="teacher-student-recent__chip"
            :title="student.name"
            @click="$emit('open-student', student.id)"
          >
            <ProfileAvatar
              :name="student.name"
              :avatar-url="student.avatar_url"
              :initials="student.avatar_initials"
              size="sm"
            />
            <span class="teacher-student-recent__name">{{ student.name }}</span>
          </button>
        </li>
      </ul>
    </div>

    <p v-if="showBlockingLoad" class="teacher-loading-inline" role="status">
      <span class="dash-spinner" aria-hidden="true"></span>
      {{ t('teacher.loading') }}
    </p>
    <p v-if="refreshing" class="visually-hidden" aria-live="polite">{{ t('teacher.students_search_syncing') }}</p>
    <div v-else-if="!students.length && !refreshing" class="teacher-students-empty">
      <TeacherEmpty
        icon="bi bi-people"
        :variant="hasFilters ? 'no-results' : 'empty'"
        :title="t(emptyTitleKey)"
        :description="t(emptyDescriptionKey)"
        :action-label="hasFilters ? t('teacher.clear_filters') : t('teacher.import_empty_action')"
        @action="hasFilters ? resetFilters() : $emit('import-students')"
      />
    </div>
    <template v-else-if="students.length || refreshing">
    <p v-if="viewingArchived" class="teacher-student-archive-hint" role="status">{{ t('teacher.students_archived_hint') }}</p>
    <div v-if="selectedIds.length && !viewingArchived" class="teacher-priorities">
      <p>{{ t('teacher.task_bulk_selected', { n: selectedIds.length }) }}</p>
      <div class="teacher-priorities__actions">
        <button type="button" class="btn btn-primary btn-sm" @click="$emit('assign-selected', selectedIds)">{{ t('teacher.task_bulk_assign') }}</button>
        <button type="button" class="btn btn-outline-secondary btn-sm" @click="selectedIds = []">{{ t('teacher.clear') }}</button>
      </div>
    </div>
    <div class="teacher-students-results" :class="{ 'is-syncing': refreshing }">
    <TeacherStudentTable
      :students="students"
      :format-when="formatWhen"
      :compact="compactView"
      :selected="selectedIds"
      :visible-columns="visibleColumns"
      :period="filters.period || 'week'"
      :archived-view="viewingArchived"
      @open="$emit('open-student', $event)"
      @restore="$emit('restore-student', $event)"
      @view-homework="$emit('open-student', $event, 'tasks')"
      @view-history="$emit('open-student', $event, 'ai')"
      @view-mistakes="$emit('open-student', $event, 'weak')"
      @contact-parent="$emit('open-messages')"
      @review="$emit('open-student', $event.id, 'tasks')"
      @remind="openReminder"
      @assign="$emit('assign-revision', $event)"
      @toggle="toggleStudent"
    />
    </div>
    <TeacherTaskReminder
      :open="Boolean(remindStudent)"
      :student-name="remindStudent?.name || ''"
      :task-title="remindStudent?.monitoring?.latest_submission?.label || t('teacher.monitor_tasks')"
      :due-label="remindStudent?.monitoring?.latest_submission?.at ? formatWhen(remindStudent.monitoring.latest_submission.at) : ''"
      :due-at="remindStudent?.monitoring?.latest_submission?.at || ''"
      :recipient-id="remindRecipientId"
      @close="remindStudent = null"
      @sent="remindStudent = null"
    />
    </template>
    <TeacherPagination
      :current-page="currentPage"
      :page-count="pageCount"
      :total="meta.total || 0"
      :loading="loading && !refreshing"
      summary-mode="students"
      :aria-label="t('teacher.pagination_label')"
      @page="$emit('page', $event)"
    />
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import TeacherStudentSearch from './TeacherStudentSearch.vue'
import TeacherEmpty from './TeacherEmpty.vue'
import TeacherPagination from './TeacherPagination.vue'
import TeacherStudentTable from './TeacherStudentTable.vue'
import TeacherTaskReminder from './TeacherTaskReminder.vue'
import {
  LEARNING_STATUS_KEYS,
  learningStatusLabel,
  loadPerformanceColumns,
} from '../../scripts/teacher/classPerformance'

export default {
  name: 'TeacherStudentsSection',
  components: { ProfileAvatar, TeacherStudentSearch, TeacherEmpty, TeacherPagination, TeacherStudentTable, TeacherTaskReminder },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    filters: { type: Object, required: true },
    groups: { type: Array, default: () => [] },
    students: { type: Array, default: () => [] },
    meta: { type: Object, required: true },
    loading: { type: Boolean, default: false },
    refreshing: { type: Boolean, default: false },
    loadingMore: { type: Boolean, default: false },
    formatWhen: { type: Function, required: true },
    recentStudents: { type: Array, default: () => [] },
    directoryStudents: { type: Array, default: () => [] },
  },
  emits: ['update:filters', 'search', 'queue-search', 'page', 'open-student', 'assign-revision', 'assign-selected', 'import-students', 'open-messages', 'restore-student'],
  data() {
    return { compactView: true, selectedIds: [], remindStudent: null, visibleColumns: loadPerformanceColumns() }
  },
  created() {
    const cleared = {
      group_id: '',
      attention: '',
      homework: '',
      performance: '',
      track: '',
    }
    const active = Object.keys(cleared).some((key) => this.filters[key])
    if (!active) return
    this.$emit('update:filters', { ...this.filters, ...cleared })
    this.$emit('search')
  },
  watch: {
    mobileShell: {
      immediate: true,
      handler(mobile) {
        if (mobile) {
          this.compactView = true
          return
        }
        try {
          const saved = window.localStorage.getItem('mutqin.teacher.students.compact')
          this.compactView = saved === null ? false : saved === '1'
        } catch {
          this.compactView = false
        }
      },
    },
  },
  computed: {
    remindRecipientId() {
      return this.remindStudent?.monitoring?.tasks?.overdue_recipient_id
        || this.remindStudent?.attention_overdue_recipient_id
        || null
    },
    learningStatusOptions() {
      return LEARNING_STATUS_KEYS
    },
    viewingArchived() {
      return (this.filters.roster || 'active') === 'archived'
    },
    emptyTitleKey() {
      if (this.viewingArchived) {
        return this.hasFilters ? 'teacher.students_archived_filter_empty' : 'teacher.students_archived_empty'
      }
      return this.hasFilters ? 'teacher.students_filter_empty' : 'teacher.students_empty_title'
    },
    emptyDescriptionKey() {
      if (this.hasFilters) return 'teacher.students_filter_empty_desc'
      if (this.viewingArchived) return ''
      return 'teacher.students_empty_desc'
    },
    hasFilters() {
      return Boolean(
        this.filters.q
        || this.filters.activity
        || this.filters.learning_status
        || (this.filters.roster && this.filters.roster !== 'active')
        || (this.filters.sort && this.filters.sort !== 'name'),
      )
    },
    currentPage() {
      return Number(this.meta.current_page || 1)
    },
    pageCount() {
      return Math.max(1, Number(this.meta.last_page || 1))
    },
    showRecentStudents() {
      return !this.filters.q && this.recentStudents.length > 0
    },
    showBlockingLoad() {
      return this.loading && !this.students.length && !this.refreshing
    },
  },
  methods: {
    toggleCompactView() {
      this.compactView = !this.compactView
      try { window.localStorage.setItem('mutqin.teacher.students.compact', this.compactView ? '1' : '0') } catch { /* Storage is optional. */ }
    },
    resetFilters() {
      this.$emit('update:filters', {
        ...this.filters,
        q: '',
        group_id: '',
        activity: '',
        performance: '',
        learning_status: '',
        track: '',
        attention: '',
        homework: '',
        roster: 'active',
        period: 'week',
        sort: 'name',
      })
      this.$emit('search')
    },
    toggleStudent(id) {
      const key = String(id)
      this.selectedIds = this.selectedIds.includes(key)
        ? this.selectedIds.filter((item) => item !== key)
        : [...this.selectedIds, key]
    },
    onQueryChange(value) {
      this.$emit('update:filters', { ...this.filters, q: value })
    },
    onFilterChange(key, value) {
      this.$emit('update:filters', { ...this.filters, [key]: value })
      this.$emit('search')
    },
    openReminder(student) {
      this.remindStudent = student
    },
    learningStatusOptionLabel(status) {
      return learningStatusLabel(status, this.t)
    },
  },
}
</script>
