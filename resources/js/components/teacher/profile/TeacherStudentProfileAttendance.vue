<template>
  <div class="teacher-stack teacher-profile-attendance">
    <TeacherEmpty
      v-if="!summary.total"
      class="teacher-profile-quiet"
      icon="bi bi-calendar-check"
      :title="t('teacher.attendance_empty_title')"
      :description="t('teacher.attendance_empty_desc')"
    />
    <section v-else class="teacher-profile-sheet" :aria-label="t('teacher.nav_attendance')">
      <header class="teacher-profile-sheet__head">
        <div class="teacher-profile-sheet__copy">
          <strong>{{ attendanceTitle }}</strong>
          <p>{{ t('teacher.profile_overview_attendance_help') }}</p>
          <p class="teacher-profile-attendance__source">{{ t('teacher.attendance_teacher_recorded_short') }}</p>
        </div>
        <div v-if="summary.total" class="teacher-profile-attendance__rate">
          <span class="teacher-fact" :class="rateFactClass">
            {{ rateLabel }}
          </span>
        </div>
      </header>
      <template v-if="summary.total">
        <div
          v-if="summary.rate_percent !== null && summary.rate_percent !== undefined"
          class="teacher-profile-attendance__rate-track"
          role="progressbar"
          :aria-valuenow="summary.rate_percent"
          aria-valuemin="0"
          aria-valuemax="100"
          :aria-label="t('teacher.attendance_rate_label')"
        >
          <i :style="{ width: `${summary.rate_percent}%` }"></i>
        </div>
        <p class="teacher-profile-attendance__rate-hint">{{ t('teacher.profile_attendance_rate_hint') }}</p>
        <p class="teacher-profile-attendance__marks-total">
          {{ t('teacher.attendance_period_summary', periodSummary) }}
        </p>
        <div class="teacher-profile-attendance__metrics" role="list">
          <p
            v-for="chip in countChips"
            :key="chip.id"
            class="teacher-profile-attendance__metric"
            :class="`is-${chip.id}`"
            role="listitem"
          >
            <strong>{{ chip.value }}</strong>
            <span>{{ chip.label }}</span>
          </p>
        </div>
      </template>
    </section>

    <section v-if="history.length" class="teacher-profile-sheet" :aria-label="t('teacher.attendance_recent')">
      <header class="teacher-profile-sheet__head">
        <div class="teacher-profile-sheet__copy">
          <strong>{{ t('teacher.attendance_recent') }}</strong>
          <p v-if="historyTruncated">{{ t('teacher.attendance_recent_truncated', { shown: history.length, total: summary.total }) }}</p>
        </div>
        <label class="teacher-attendance__student-filter">
          <span class="visually-hidden">{{ t('teacher.attendance_status') }}</span>
          <select v-model="statusFilter" class="form-select form-select-sm">
            <option value="">{{ t('teacher.task_filter_all') }}</option>
            <option value="present">{{ t('teacher.attendance_present') }}</option>
            <option value="absent">{{ t('teacher.attendance_absent') }}</option>
            <option value="late">{{ t('teacher.attendance_late') }}</option>
            <option value="excused">{{ t('teacher.attendance_excused') }}</option>
          </select>
        </label>
      </header>
      <p v-if="statusFilter && !filteredHistory.length" class="teacher-profile-attendance__filter-empty">
        {{ t('teacher.attendance_filter_empty') }}
      </p>
      <div v-else class="table-responsive">
        <table class="table align-middle mb-0 teacher-profile-table teacher-profile-attendance__table">
          <thead>
            <tr>
              <th scope="col">{{ t('teacher.col_status') }}</th>
              <th scope="col">{{ t('teacher.col_active') }}</th>
              <th scope="col">{{ t('teacher.group') }}</th>
              <th scope="col">{{ t('teacher.attendance_notes') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in pagedHistory"
              :key="`${row.date}-${row.status}-${row.group}`"
              :class="`is-${row.status}`"
            >
              <th scope="row">
                <span class="teacher-status-pill" :class="`is-${row.status}`">{{ statusLabel(row.status) }}</span>
              </th>
              <td>{{ formatWhen(`${row.date}T12:00:00`) }}</td>
              <td>{{ row.group || '—' }}</td>
              <td
                class="teacher-profile-attendance__note"
                :class="{ 'is-empty': !noteText(row) }"
                :title="noteText(row) || undefined"
              >
                {{ noteText(row) || '—' }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <TeacherPagination
        v-if="filteredHistory.length"
        :current-page="historyPage"
        :page-count="historyPageCount"
        :total="filteredHistory.length"
        summary-mode="rows"
        @page="historyPage = $event"
      />
    </section>
  </div>
</template>

<script>
import { i18nMixin } from '../../../mixins/i18nMixin'
import TeacherEmpty from '../TeacherEmpty.vue'
import TeacherPagination from '../TeacherPagination.vue'
import { tablePageCount, tablePageSlice } from '../../../scripts/teacher/tablePagination.js'
import { metricScopeText, withMetricScope } from '../../../scripts/teacher/homeworkMonitor'

const PROFILE_TABLE_PAGE_SIZE = 10

export default {
  name: 'TeacherStudentProfileAttendance',
  components: { TeacherEmpty, TeacherPagination },
  mixins: [i18nMixin],
  props: {
    profile: { type: Object, required: true },
    formatWhen: { type: Function, required: true },
  },
  data() {
    return {
      statusFilter: '',
      historyPage: 1,
    }
  },
  computed: {
    attendanceTitle() {
      return withMetricScope(this.t('teacher.attendance_summary'), metricScopeText(this.t.bind(this), 'all'))
    },
    summary() {
      return this.profile.payload?.attendance_summary || { counts: {}, total: 0, rate_percent: null }
    },
    history() {
      return Array.isArray(this.profile.payload?.attendance) ? this.profile.payload.attendance : []
    },
    historyTruncated() {
      const total = Number(this.summary.total || 0)
      return total > this.history.length
    },
    periodSummary() {
      const counts = this.summary.counts || {}
      return {
        present: counts.present || 0,
        absent: counts.absent || 0,
        late: counts.late || 0,
        excused: counts.excused || 0,
        total: this.summary.total || 0,
      }
    },
    rateLabel() {
      const rate = this.summary.rate_percent
      if (rate === null || rate === undefined) return this.t('teacher.attendance_rate_label')
      return this.t('teacher.attendance_rate_percent', { rate })
    },
    rateFactClass() {
      const rate = this.summary.rate_percent
      if (rate === null || rate === undefined) return 'teacher-fact--neutral'
      if (rate >= 90) return 'teacher-fact--good'
      if (rate >= 75) return 'teacher-fact--warn'
      return 'teacher-fact--danger'
    },
    filteredHistory() {
      const rows = this.statusFilter
        ? this.history.filter((row) => row.status === this.statusFilter)
        : this.history
      return [...rows].sort((a, b) => String(b.date || '').localeCompare(String(a.date || '')))
    },
    historyPageCount() {
      return tablePageCount(this.filteredHistory.length, PROFILE_TABLE_PAGE_SIZE)
    },
    pagedHistory() {
      return tablePageSlice(this.filteredHistory, this.historyPage, PROFILE_TABLE_PAGE_SIZE)
    },
    countChips() {
      const counts = this.summary.counts || {}
      return [
        { id: 'present', label: this.t('teacher.attendance_present'), value: counts.present || 0 },
        { id: 'absent', label: this.t('teacher.attendance_absent'), value: counts.absent || 0 },
        { id: 'late', label: this.t('teacher.attendance_late'), value: counts.late || 0 },
        { id: 'excused', label: this.t('teacher.attendance_excused'), value: counts.excused || 0 },
      ]
    },
  },
  watch: {
    statusFilter() { this.historyPage = 1 },
    history() { this.historyPage = 1 },
  },
  methods: {
    statusLabel(status) {
      if (status === 'present') return this.t('teacher.attendance_present')
      if (status === 'absent') return this.t('teacher.attendance_absent')
      if (status === 'late') return this.t('teacher.attendance_late')
      if (status === 'excused') return this.t('teacher.attendance_excused')
      return status
    },
    noteText(row) {
      return String(row?.notes || '').trim()
    },
  },
}
</script>