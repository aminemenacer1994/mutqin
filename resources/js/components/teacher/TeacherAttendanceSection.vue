<template>
  <section
    class="teacher-stack teacher-attendance teacher-attendance--workspace"
    :class="mobileShell ? 'teacher-attendance--mobile-shell' : 'teacher-attendance--desktop-shell'"
  >
    <header v-if="(loading && !loaded) || !groups.length || !students.length" class="teacher-attendance__page-head" data-tour="teacher-attendance">
      <div class="teacher-page-header">
        <div>
          <h1 class="teacher-page-header__title">{{ t('teacher.nav_attendance') }}<BetaTeacherTip section="attendance" /></h1>
        </div>
      </div>
    </header>

    <TeacherFeedback :message="error" retry :busy="loading" @retry="load" />
    <TeacherWorkspaceSkeleton v-if="loading && !loaded" variant="attendance" />

    <div v-else-if="!groups.length" class="teacher-attendance__empty">
      <p>{{ t('teacher.attendance_no_group') }}</p>
    </div>
    <div v-else-if="!students.length" class="teacher-attendance__empty">
      <p>{{ t('teacher.attendance_no_students') }}</p>
    </div>

    <template v-else>
      <div class="teacher-attendance__nav-card teacher-attendance__planner">
        <header class="teacher-attendance__page-head" data-tour="teacher-attendance">
          <div class="teacher-page-header">
            <div>
              <h1 class="teacher-page-header__title">{{ t('teacher.nav_attendance') }}<BetaTeacherTip section="attendance" /></h1>
            </div>
          </div>
        </header>
        <div class="teacher-attendance__planner-top">
          <div class="teacher-attendance__planner-title">
            <p class="teacher-attendance__planner-kicker">{{ t('teacher.attendance_week') }}</p>
            <div class="teacher-attendance__date-row">
              <button
                v-if="mobileShell"
                type="button"
                class="btn btn-outline-secondary teacher-attendance__icon-btn"
                :aria-label="t('teacher.attendance_previous_day')"
                @click="shiftDay(-1)"
              >
                <i class="bi bi-chevron-left" aria-hidden="true"></i>
              </button>
              <h2 class="teacher-attendance__planner-date">{{ formatDay(focusDay) }}</h2>
              <button
                v-if="mobileShell"
                type="button"
                class="btn btn-outline-secondary teacher-attendance__icon-btn"
                :aria-label="t('teacher.attendance_next_day')"
                :disabled="!canMark(nextFocusDay)"
                @click="shiftDay(1)"
              >
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
              </button>
            </div>
            <p v-if="activeLesson" class="teacher-attendance__lesson-pill">
              <i class="bi bi-book" aria-hidden="true"></i>
              <span>{{ activeLesson.title || t('teacher.attendance_lesson_untitled') }}</span>
            </p>
          </div>
          <div class="teacher-attendance__planner-actions">
            <button type="button" class="btn btn-outline-secondary btn-sm" @click="goToday">{{ t('teacher.attendance_today') }}</button>
            <button
              type="button"
              class="btn btn-outline-secondary btn-sm teacher-attendance__icon-btn"
              :aria-label="t('teacher.attendance_calendar')"
              @click="monthOpen = true"
            >
              <i class="bi bi-calendar3" aria-hidden="true"></i>
            </button>
            <button
              type="button"
              class="btn btn-sm teacher-attendance__mark-all"
              :disabled="!canMark(focusDay) || markAllSaving || !registerRows.length"
              :title="markAllScopeLabel"
              @click="markAllPresent"
            >
              <i class="bi bi-check2-all" aria-hidden="true"></i>
              {{ t('teacher.attendance_mark_all_present') }}
            </button>
            <button
              type="button"
              class="btn btn-outline-secondary btn-sm teacher-attendance__expand"
              :aria-expanded="plannerExpanded ? 'true' : 'false'"
              aria-controls="teacher-attendance-planner-details"
              :aria-label="t(plannerExpanded ? 'teacher.attendance_collapse_controls' : 'teacher.attendance_expand_controls')"
              :title="t(plannerExpanded ? 'teacher.attendance_collapse_controls' : 'teacher.attendance_expand_controls')"
              @click="plannerExpanded = !plannerExpanded"
            >
              <i :class="plannerExpanded ? 'bi bi-chevron-up' : 'bi bi-chevron-down'" aria-hidden="true"></i>
            </button>
          </div>
        </div>

        <div id="teacher-attendance-planner-details" v-show="plannerExpanded" class="teacher-attendance__planner-details">
        <div class="teacher-attendance__week-days" :aria-label="t('teacher.attendance_week_days')">
          <button
            type="button"
            class="btn btn-outline-secondary btn-sm teacher-attendance__icon-btn"
            :aria-label="t('teacher.attendance_previous_week')"
            @click="shiftWeek(-1)"
          >
            <i class="bi bi-chevron-left" aria-hidden="true"></i>
          </button>
          <div
            class="teacher-attendance__day-strip"
            role="group"
            :aria-label="weekLabel"
          >
            <button
              v-for="day in weekDays"
              :key="day.date"
              type="button"
              :class="{
                'is-active': day.date === focusDay,
                'is-today': day.date === today,
                'is-future': !canMark(day.date),
                'has-marks': day.marked,
                'is-lesson': lessonDates.has(day.date),
              }"
              :disabled="!canMark(day.date)"
              :aria-pressed="day.date === focusDay ? 'true' : 'false'"
              :aria-current="day.date === today ? 'date' : null"
              @click="pickDay(day.date)"
            >
              <span>{{ day.weekday }}</span>
              <strong>{{ day.dayNum }}</strong>
            </button>
          </div>
          <button
            type="button"
            class="btn btn-outline-secondary btn-sm teacher-attendance__icon-btn"
            :aria-label="t('teacher.attendance_next_week')"
            @click="shiftWeek(1)"
          >
            <i class="bi bi-chevron-right" aria-hidden="true"></i>
          </button>
        </div>

        <div
          v-if="focusDay"
          class="teacher-attendance__metrics"
          role="status"
          :aria-label="daySummaryLabel"
        >
          <div class="teacher-attendance__metric-row">
            <div
              v-for="chip in rosterMetricChips"
              :key="chip.id"
              class="teacher-attendance__metric"
              :class="chip.className"
            >
              <strong :class="metricStrongClass(chip)">{{ chip.value }}</strong>
              <span>{{ chip.label }}</span>
            </div>
          </div>
          <div class="teacher-attendance__completion">
            <span>{{ t('teacher.attendance_register_completion', { marked: rosterCounts.marked, total: rosterCounts.total }) }}</span>
            <div
              class="teacher-attendance__progress"
              role="progressbar"
              :aria-valuenow="completionPercent"
              aria-valuemin="0"
              aria-valuemax="100"
            >
              <i :style="{ width: `${completionPercent}%` }" />
            </div>
          </div>
        </div>
        <div class="teacher-attendance__toolbar teacher-attendance__toolbar--register" role="group" :aria-label="t('teacher.filters')">
            <label v-if="!mobileShell && groups.length > 1" class="teacher-attendance__field">
              <span class="teacher-attendance__field-label">{{ t('teacher.attendance_group') }}</span>
              <select v-model="groupId" class="form-select form-select-sm" @change="load">
                <option v-for="group in groups" :key="group.id" :value="group.id">{{ group.name }}</option>
              </select>
            </label>
            <label v-if="!mobileShell && lessonsOnFocusDay.length > 1" class="teacher-attendance__field">
              <span class="teacher-attendance__field-label">{{ t('teacher.attendance_schedule_name') }}</span>
              <select v-model="selectedLessonId" class="form-select form-select-sm">
                <option v-for="lesson in lessonsOnFocusDay" :key="lesson.id" :value="lesson.id">
                  {{ lesson.title || t('teacher.attendance_lesson_untitled') }}
                </option>
              </select>
            </label>
            <label class="teacher-attendance__field teacher-attendance__field--grow">
              <span class="teacher-attendance__field-label">{{ t('teacher.attendance_filter_student') }}</span>
              <input
                v-model.trim="studentQuery"
                type="search"
                class="form-control form-control-sm"
                :placeholder="t('teacher.attendance_filter_student_placeholder')"
                autocomplete="off"
              >
            </label>
            <label v-if="!mobileShell" class="teacher-attendance__field">
              <span class="teacher-attendance__field-label">{{ t('teacher.attendance_status') }}</span>
              <select v-model="registerStatusFilter" class="form-select form-select-sm">
                <option value="">{{ t('teacher.task_filter_all') }}</option>
                <option value="unmarked">{{ t('teacher.attendance_unmarked') }}</option>
                <option v-for="option in registerStatusOptions" :key="option.id" :value="option.id">{{ t(option.label) }}</option>
              </select>
            </label>
            <TeacherMobileFilters v-if="mobileShell" class="teacher-attendance__mobile-filters">
              <div class="teacher-attendance__mobile-filter-fields">
                <label v-if="groups.length > 1" class="teacher-attendance__field">
                  <span class="teacher-attendance__field-label">{{ t('teacher.attendance_group') }}</span>
                  <select v-model="groupId" class="form-select form-select-sm" @change="load">
                    <option v-for="group in groups" :key="`m-${group.id}`" :value="group.id">{{ group.name }}</option>
                  </select>
                </label>
                <label v-if="lessonsOnFocusDay.length > 1" class="teacher-attendance__field">
                  <span class="teacher-attendance__field-label">{{ t('teacher.attendance_schedule_name') }}</span>
                  <select v-model="selectedLessonId" class="form-select form-select-sm">
                    <option v-for="lesson in lessonsOnFocusDay" :key="`m-${lesson.id}`" :value="lesson.id">
                      {{ lesson.title || t('teacher.attendance_lesson_untitled') }}
                    </option>
                  </select>
                </label>
                <label class="teacher-attendance__field">
                  <span class="teacher-attendance__field-label">{{ t('teacher.attendance_status') }}</span>
                  <select v-model="registerStatusFilter" class="form-select form-select-sm">
                    <option value="">{{ t('teacher.task_filter_all') }}</option>
                    <option value="unmarked">{{ t('teacher.attendance_unmarked') }}</option>
                    <option v-for="option in registerStatusOptions" :key="`m-${option.id}`" :value="option.id">{{ t(option.label) }}</option>
                  </select>
                </label>
                <label class="teacher-attendance__field">
                  <span class="teacher-attendance__field-label">{{ t('teacher.attendance_schedule_date') }}</span>
                  <input
                    :value="focusDay"
                    type="date"
                    class="form-control form-control-sm"
                    :max="today"
                    @change="onDatePicked($event.target.value)"
                  >
                </label>
              </div>
            </TeacherMobileFilters>
          </div>
        </div>
      </div>

      <div class="teacher-attendance__roster-panel">


      <p
        v-if="undoNotice"
        class="teacher-attendance__saved-notice teacher-notice"
        role="status"
        aria-live="polite"
      >
        <span>{{ undoNotice.message }}</span>
        <button
          type="button"
          class="btn btn-link btn-sm teacher-attendance__undo"
          :disabled="undoRunning"
          @click="runAttendanceUndo"
        >
          {{ t('teacher.attendance_undo') }}
        </button>
        <span class="teacher-notice__timer" aria-hidden="true"></span>
      </p>

      <TeacherFeedback :message="panelError" />

        <div v-if="focusDay" class="teacher-attendance__register">
        <p v-if="!registerRows.length" class="teacher-attendance__filter-empty">{{ t('teacher.attendance_filter_empty') }}</p>
        <div v-if="selectedIds.length" class="teacher-attendance__exceptions" role="group" :aria-label="t('teacher.attendance_selected_n', { n: selectedIds.length })">
          <span>{{ t('teacher.attendance_selected_n', { n: selectedIds.length }) }}</span>
          <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="!canMark(focusDay) || markAllSaving" @click="markSelected('absent')">{{ t('teacher.attendance_mark_selected_absent') }}</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="!canMark(focusDay) || markAllSaving" @click="markSelected('late')">{{ t('teacher.attendance_mark_selected_late') }}</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="!canMark(focusDay) || markAllSaving" @click="markSelected('excused')">{{ t('teacher.attendance_mark_selected_excused') }}</button>
          <button type="button" class="btn btn-link btn-sm" @click="selectedIds = []">{{ t('teacher.attendance_clear_selection') }}</button>
        </div>
        <div v-if="registerRows.length" class="teacher-attendance__scroll teacher-attendance__roster-card" data-mobile-ptr-root data-mobile-scroll-pane="attendance-register">
          <p class="teacher-attendance__roster-lead">{{ t('teacher.attendance_register_hint') }}</p>
          <div class="teacher-attendance__roster-columns" aria-hidden="true">
            <span>{{ t('teacher.col_name') }}</span>
            <span>{{ t('teacher.attendance_status') }}</span>
            <span>{{ t('teacher.attendance_notes') }}</span>
          </div>
          <ul class="teacher-attendance__roster-list">
            <li
              v-for="student in pagedRegisterRows"
              :key="student.id"
              class="teacher-attendance__roster-row"
              :class="`is-${rowStatus(student)}`"
            >
              <div class="teacher-attendance__student">
                <label class="teacher-attendance__select">
                  <input
                    type="checkbox"
                    :checked="selectedIds.includes(student.id)"
                    :disabled="!canMark(focusDay) || isRowSaving(student.id)"
                    :aria-label="`${t('teacher.attendance_select_student')}: ${student.name}`"
                    @change="toggleSelected(student.id)"
                  >
                </label>
                <ProfileAvatar
                  class="teacher-attendance__avatar"
                  :name="student.name"
                  :avatar-url="student.avatar_url"
                  :initials="student.avatar_initials"
                  size="sm"
                />
                <span class="teacher-attendance__student-copy">
                  <span class="teacher-attendance__student-name" dir="auto">{{ student.name }}</span>
                  <span v-if="isRowSaving(student.id)" class="teacher-attendance__saving" role="status">{{ t('teacher.loading') }}</span>
                </span>
              </div>
              <div class="teacher-attendance__segmented" role="group" :aria-label="`${t('teacher.attendance_mark_as')}: ${student.name}`">
                <button
                  v-for="option in registerStatusOptions"
                  :key="option.id"
                  type="button"
                  :class="[option.className, { 'is-active': rowStatus(student) === option.id }]"
                  :disabled="!canMark(focusDay) || isRowSaving(student.id)"
                  :aria-pressed="rowStatus(student) === option.id ? 'true' : 'false'"
                  @click="setStudentStatus(student, option.id)"
                >
                  <span class="teacher-attendance__status-dot" aria-hidden="true"></span>
                  <span class="teacher-attendance__segmented-text">{{ t(option.label) }}</span>
                </button>
              </div>
              <button
                type="button"
                class="teacher-attendance__note-toggle"
                :class="{ 'has-note': hasRowNote(student) }"
                :aria-label="t('teacher.attendance_notes')"
                :disabled="!canMark(focusDay) || rowStatus(student) === 'unmarked'"
                @click="openNote(student)"
              >
                <i :class="hasRowNote(student) ? 'bi bi-sticky-fill' : 'bi bi-sticky'" aria-hidden="true"></i>
                <span v-if="hasRowNote(student)" class="teacher-attendance__note-dot" aria-hidden="true"></span>
              </button>
              <p v-if="rowErrors[student.id]" class="teacher-attendance__row-error" role="alert">{{ rowErrors[student.id] }}</p>
            </li>
          </ul>
        </div>
        <TeacherPagination
          :current-page="registerPage"
          :page-count="registerPageCount"
          :total="registerRows.length"
          :loading="loading"
          summary-mode="rows"
          root-class="teacher-attendance__pagination"
          @page="registerPage = $event"
        />
        </div>
      </div>

      <details class="teacher-attendance__history" :open="historyOpen" @toggle="onHistoryToggle">
        <summary>{{ t('teacher.attendance_recent') }}</summary>
        <p v-if="!filteredHistoryRows.length" class="teacher-attendance__empty">{{ t('teacher.attendance_not_marked') }}</p>
        <div v-else class="teacher-attendance__scroll" data-mobile-ptr-root data-mobile-scroll-pane="attendance-history">
          <table class="teacher-attendance__table teacher-attendance__table--history">
            <thead>
              <tr>
                <th scope="col">{{ t('teacher.col_name') }}</th>
                <th scope="col">{{ t('teacher.col_active') }}</th>
                <th scope="col">{{ t('teacher.col_status') }}</th>
                <th scope="col">{{ t('teacher.attendance_notes') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in pagedHistoryRows" :key="`${row.studentId}-${row.date}`">
                <th scope="row" dir="auto">{{ row.studentName }}</th>
                <td>
                  <button type="button" class="btn btn-link teacher-attendance__history-day" @click="editHistoryDay(row.date)">{{ formatDay(row.date) }}</button>
                </td>
                <td><span class="teacher-status-pill" :class="`is-${row.status}`">{{ statusLabel(row.status) }}</span></td>
                <td class="teacher-attendance__history-note" :class="{ 'is-empty': !historyNoteText(row) }">{{ historyNoteText(row) || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <TeacherPagination
          :current-page="historyPage"
          :page-count="historyPageCount"
          :total="filteredHistoryRows.length"
          :loading="loading"
          summary-mode="rows"
          root-class="teacher-attendance__pagination"
          @page="historyPage = $event"
        />
      </details>
    </template>

    <TeacherDialog
      class="teacher-schedule-dialog"
      :open="scheduleOpen"
      size="sm"
      :title="t('teacher.attendance_schedule_title')"
      :close-label="t('teacher.close')"
      :busy="scheduleSaving"
      @close="closeSchedule"
    >
      <form id="teacher-schedule-lesson" class="teacher-attendance__schedule-form" @submit.prevent="scheduleLesson">
        <p class="teacher-attendance__schedule-lead">{{ t('teacher.attendance_schedule_hint') }}</p>
        <p v-if="scheduleGroupName" class="teacher-attendance__schedule-group">
          <i class="bi bi-people" aria-hidden="true"></i>
          <span>{{ scheduleGroupName }}</span>
        </p>
        <label>
          <span>{{ t('teacher.attendance_schedule_date') }}</span>
          <input v-model="lessonDate" type="date" class="form-control" required :disabled="scheduleSaving">
        </label>
        <label>
          <span>{{ t('teacher.attendance_schedule_name') }}</span>
          <input
            v-model.trim="lessonTitle"
            type="text"
            class="form-control"
            maxlength="120"
            :placeholder="t('teacher.attendance_schedule_name_placeholder')"
            :disabled="scheduleSaving"
          >
        </label>
        <p v-if="scheduleError" class="teacher-attendance__schedule-error" role="alert">{{ scheduleError }}</p>
      </form>
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" :disabled="scheduleSaving" @click="closeSchedule">{{ t('common.cancel') }}</button>
        <button type="submit" class="btn btn-primary" form="teacher-schedule-lesson" :disabled="scheduleSaving || !lessonDate">
          <i class="bi bi-calendar-plus" aria-hidden="true"></i>
          {{ t('teacher.attendance_schedule_action') }}
        </button>
      </template>
    </TeacherDialog>

    <TeacherDialog
      :open="Boolean(noteStudent)"
      size="sm"
      compact
      :title="noteDialogTitle"
      :close-label="t('teacher.close')"
      @close="closeNote"
    >
      <label class="d-grid gap-1">
        <span>{{ t('teacher.attendance_notes') }}</span>
        <textarea
          v-model="noteDraft"
          class="form-control"
          rows="4"
          maxlength="500"
          :placeholder="t('teacher.attendance_notes_placeholder')"
          :disabled="noteStudent && isRowSaving(noteStudent.id)"
        ></textarea>
      </label>
      <p v-if="noteStudent && rowErrors[noteStudent.id]" class="text-danger small mb-0" role="alert">{{ rowErrors[noteStudent.id] }}</p>
      <template #footer>
        <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="noteStudent && isRowSaving(noteStudent.id)" @click="closeNote">{{ t('common.cancel') }}</button>
        <button type="button" class="btn btn-primary btn-sm" :disabled="!noteStudent || isRowSaving(noteStudent.id)" @click="saveNoteDialog">{{ t('teacher.attendance_notes_save') }}</button>
      </template>
    </TeacherDialog>

    <TeacherDialog
      :open="monthOpen"
      size="sm"
      compact
      :title="calendarMonthLabel"
      :close-label="t('teacher.close')"
      @close="monthOpen = false"
    >
      <label v-if="mobileShell" class="d-grid gap-2">
        <span>{{ t('teacher.attendance_schedule_date') }}</span>
        <input class="form-control" type="date" :value="focusDay" @change="pickCalendarDay({ date: $event.target.value, inMonth: true })">
      </label>
      <div v-else class="teacher-attendance__month-grid" role="grid" :aria-label="t('teacher.attendance_calendar')">
        <span
          v-for="label in weekdayLabels"
          :key="label"
          class="teacher-attendance__calendar-weekday"
          role="columnheader"
        >{{ label }}</span>
        <button
          v-for="cell in calendarCells"
          :key="cell.date"
          type="button"
          class="teacher-attendance__calendar-day"
          role="gridcell"
          :class="{
            'is-active': cell.date === focusDay,
            'is-today': cell.date === today,
            'is-outside': !cell.inMonth,
            'is-future': cell.inMonth && !canMark(cell.date),
            'is-lesson': lessonDates.has(cell.date),
          }"
          :disabled="!cell.inMonth"
          :aria-pressed="cell.inMonth && cell.date === focusDay ? 'true' : 'false'"
          :aria-current="cell.date === today ? 'date' : null"
          @click="pickCalendarDay(cell)"
        >
          <strong>{{ cell.day }}</strong>
        </button>
      </div>
      <template #footer>
        <button type="button" class="btn btn-outline-secondary btn-sm" @click="shiftCalendarMonth(-1)">
          <i class="bi bi-chevron-left" aria-hidden="true"></i>
          {{ t('teacher.attendance_previous_month') }}
        </button>
        <button type="button" class="btn btn-outline-secondary btn-sm" @click="shiftCalendarMonth(1)">
          {{ t('teacher.attendance_next_month') }}
          <i class="bi bi-chevron-right" aria-hidden="true"></i>
        </button>
      </template>
    </TeacherDialog>
  </section>
</template>

<script>
import TeacherFeedback from './TeacherFeedback.vue'
import BetaTeacherTip from './BetaTeacherTip.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import { learningApi } from '../../scripts/api/learning'
import { formatTeacherWhen } from '../../scripts/teacher/formatters'
import TeacherDialog from './TeacherDialog.vue'
import TeacherPagination from './TeacherPagination.vue'
import { tablePageCount, tablePageSlice } from '../../scripts/teacher/tablePagination.js'
import {
  ATTENDANCE_UNDO_NOTICE_MS,
  attendanceStatusForApi,
  attendanceUndoIsStale,
  snapshotAttendanceDay,
} from '../../scripts/teacher/attendanceUndo.js'
import { studentMatchesQuery } from '../../scripts/teacher/studentDirectory'
import TeacherMobileFilters from './TeacherMobileFilters.vue'
import TeacherWorkspaceSkeleton from './TeacherWorkspaceSkeleton.vue'
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import { registerMobileRefreshHandler } from '../../scripts/mobile/mobileRefreshHub'
import { setMobileRefreshGuard } from '../../scripts/mobile/mobileRefreshGuards'
import { startVisiblePoll } from '../../scripts/teacher/pollWhenVisible'

const ATTENDANCE_TABLE_PAGE_SIZE = 20
const ATTENDANCE_REFRESH_INTERVAL_MS = 15000
const ATTENDANCE_SNAPSHOT_FIELDS = [
  'groups', 'groupId', 'periodSummary', 'panelMode', 'historyStatus', 'historyFrom',
  'historyTo', 'historyStudentQuery', 'registerStatusFilter', 'days', 'focusDay',
  'calendarMonth', 'students', 'lessons', 'selectedLessonId', 'studentQuery',
  'registerPage', 'historyPage', 'loadedAt',
]

export default {
  name: 'TeacherAttendanceSection',
  components: { TeacherFeedback, BetaTeacherTip, TeacherDialog, TeacherPagination, TeacherMobileFilters, TeacherWorkspaceSkeleton, ProfileAvatar },
  mixins: [i18nMixin, teacherViewportMixin],
  inject: { teacherWorkspaceState: { default: null } },
  props: {
    refreshKey: { type: Number, default: 0 },
  },
  data() {
    const saved = this.teacherWorkspaceState?.read('attendance') || {}
    return {
      groups: [],
      groupId: null,
      periodSummary: { present: 0, absent: 0, late: 0, excused: 0, total: 0, rate_percent: null },
      panelMode: 'register',
      historyStatus: '',
      historyFrom: '',
      historyTo: '',
      historyStudentQuery: '',
      registerStatusFilter: '',
      days: [],
      focusDay: '',
      calendarMonth: '',
      students: [],
      lessons: [],
      selectedLessonId: null,
      lessonDate: '',
      lessonTitle: '',
      scheduleOpen: false,
      scheduleSaving: false,
      scheduleError: '',
      monthOpen: false,
      plannerExpanded: false,
      studentQuery: '',
      markStudentId: null,
      markSurah: 1,
      markFrom: 1,
      markTo: 1,
      loading: true,
      loaded: false,
      error: '',
      panelError: '',
      requestId: 0,
      markAllSaving: false,
      selectedIds: [],
      savingRows: {},
      rowErrors: {},
      noteStudent: null,
      noteDraft: '',
      registerStatusOptions: [
        { id: 'present', label: 'teacher.attendance_present', className: 'is-present' },
        { id: 'absent', label: 'teacher.attendance_absent', className: 'is-absent' },
        { id: 'late', label: 'teacher.attendance_late', className: 'is-late' },
        { id: 'excused', label: 'teacher.attendance_excused', className: 'is-excused' },
      ],
      registerPage: 1,
      historyPage: 1,
      undoNotice: null,
      undoTimer: null,
      undoRunning: false,
      studentUndoEpoch: {},
      loadedAt: 0,
      snapshotRefreshKey: this.refreshKey,
      ...saved,
      historyOpen: (saved.panelMode || 'register') === 'history',
    }
  },
  computed: {
    today() {
      return this.dateString(new Date())
    },
    calendarMonthLabel() {
      const anchor = this.monthAnchor()
      return this.localDate(anchor).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' })
    },
    weekdayLabels() {
      const monday = new Date(2024, 0, 1)
      return Array.from({ length: 7 }, (_, index) => {
        const date = new Date(monday)
        date.setDate(monday.getDate() + index)
        return date.toLocaleDateString('en-GB', { weekday: 'short' })
      })
    },
    noteDialogTitle() {
      if (!this.noteStudent) return ''
      const status = this.statusLabel(this.rowStatus(this.noteStudent))
      return [this.noteStudent.name, this.formatDay(this.focusDay), status].filter(Boolean).join(' · ')
    },
    lessonDates() {
      return new Set(this.lessons.map((lesson) => lesson.date))
    },
    lessonsOnFocusDay() {
      if (!this.focusDay) return []
      return this.lessons.filter((lesson) => lesson.date === this.focusDay)
    },
    activeLesson() {
      const id = Number(this.selectedLessonId)
      return this.lessonsOnFocusDay.find((lesson) => Number(lesson.id) === id) || null
    },
    scheduleGroupName() {
      const group = this.groups.find((item) => String(item.id) === String(this.groupId))
      return group?.name || ''
    },
    markRangeValid() {
      const surah = Number(this.markSurah)
      const from = Number(this.markFrom)
      const to = Number(this.markTo)
      return Number.isInteger(surah) && surah >= 1 && surah <= 114
        && Number.isInteger(from) && from >= 1 && from <= 286
        && Number.isInteger(to) && to >= from && to <= 286
    },
    lessonMarkKey() {
      return `${this.activeLesson?.id || 0}-${this.markStudentId}-${this.markSurah}-${this.markFrom}-${this.markTo}`
    },
    nextFocusDay() {
      if (!this.focusDay) return ''
      const anchor = this.localDate(this.focusDay)
      anchor.setDate(anchor.getDate() + 1)
      return this.dateString(anchor)
    },
    weekLabel() {
      const days = this.weekDays
      if (!days.length) return ''
      return `${this.formatDay(days[0].date)} – ${this.formatDay(days[days.length - 1].date)}`
    },
    weekDays() {
      const start = this.localDate(this.weekStartDate())
      return Array.from({ length: 7 }, (_, index) => {
        const date = new Date(start)
        date.setDate(start.getDate() + index)
        const dateKey = this.dateString(date)
        const summary = this.daySummary(dateKey)
        return {
          date: dateKey,
          weekday: date.toLocaleDateString('en-GB', { weekday: 'short' }),
          dayNum: date.getDate(),
          marked: summary.marked,
        }
      })
    },
    registerRows() {
      const query = this.studentQuery
      const status = this.registerStatusFilter
      return this.students.filter((student) => {
        const nameOk = studentMatchesQuery(student, query)
        const row = this.rowStatus(student)
        if (!status) return nameOk
        if (status === 'unmarked') return nameOk && row === 'unmarked'
        return nameOk && row === status
      })
    },
    rosterCounts() {
      const counts = { present: 0, absent: 0, late: 0, excused: 0, unmarked: 0, marked: 0, total: this.students.length }
      if (!this.focusDay) return counts
      for (const student of this.students) {
        const status = student.attendance?.[this.focusDay] || 'unmarked'
        if (counts[status] !== undefined) counts[status] += 1
        else counts.unmarked += 1
      }
      counts.marked = counts.present + counts.absent + counts.late + counts.excused
      return counts
    },
    completionPercent() {
      if (!this.rosterCounts.total) return 0
      return Math.round((this.rosterCounts.marked / this.rosterCounts.total) * 100)
    },
    daySummaryLabel() {
      const counts = this.rosterCounts
      return this.t('teacher.attendance_day_summary', {
        present: counts.present,
        absent: counts.absent,
        late: counts.late,
        excused: counts.excused,
        unmarked: counts.unmarked,
      })
    },
    metricChips() {
      const c = this.rosterCounts
      return [
        { id: 'total', value: c.total, label: this.t('teacher.kpi_students'), className: '' },
        { id: 'present', value: c.present, label: this.t('teacher.attendance_present'), className: 'is-present' },
        { id: 'absent', value: c.absent, label: this.t('teacher.attendance_absent'), className: 'is-absent' },
        { id: 'late', value: c.late, label: this.t('teacher.attendance_late'), className: 'is-late' },
        { id: 'excused', value: c.excused, label: this.t('teacher.attendance_excused'), className: 'is-excused' },
        { id: 'unmarked', value: c.unmarked, label: this.t('teacher.attendance_unmarked'), className: 'is-muted' },
      ]
    },
    rosterMetricChips() {
      return this.metricChips.filter((chip) => chip.id !== 'total' && chip.id !== 'unmarked')
    },
    markAllScopeLabel() {
      if (this.studentQuery.trim() || this.registerStatusFilter) {
        return this.t('teacher.attendance_mark_filtered_hint')
      }
      return ''
    },
    calendarCells() {
      const anchor = this.monthAnchor()
      const monthDate = this.localDate(anchor)
      const year = monthDate.getFullYear()
      const month = monthDate.getMonth()
      const first = new Date(year, month, 1)
      const startOffset = (first.getDay() + 6) % 7
      const gridStart = new Date(year, month, 1 - startOffset)
      const cells = []
      for (let index = 0; index < 42; index++) {
        const date = new Date(gridStart)
        date.setDate(gridStart.getDate() + index)
        const dateKey = this.dateString(date)
        const summary = this.daySummary(dateKey)
        cells.push({
          date: dateKey,
          day: date.getDate(),
          inMonth: date.getMonth() === month,
          marked: summary.marked,
          summary: summary.tone,
        })
      }
      return cells
    },
    historyRows() {
      const rows = []
      for (const student of this.students) {
        const attendance = student.attendance || {}
        const notes = student.notes || {}
        for (const date of this.days) {
          const status = attendance[date]
          if (!status) continue
          rows.push({
            studentId: student.id,
            studentName: student.name,
            date,
            status,
            notes: notes[date] || '',
          })
        }
      }
      return rows.sort((a, b) => b.date.localeCompare(a.date) || String(a.studentName).localeCompare(String(b.studentName)))
    },
    filteredHistoryRows() {
      const q = this.historyStudentQuery
      const from = this.historyFrom
      const to = this.historyTo
      return this.historyRows.filter((row) => {
        if (this.historyStatus && row.status !== this.historyStatus) return false
        if (from && row.date < from) return false
        if (to && row.date > to) return false
        if (q && !studentMatchesQuery({ id: row.studentId, name: row.studentName }, q)) return false
        return true
      })
    },
    registerPageCount() {
      return tablePageCount(this.registerRows.length, ATTENDANCE_TABLE_PAGE_SIZE)
    },
    pagedRegisterRows() {
      return tablePageSlice(this.registerRows, this.registerPage, ATTENDANCE_TABLE_PAGE_SIZE)
    },
    historyPageCount() {
      return tablePageCount(this.filteredHistoryRows.length, ATTENDANCE_TABLE_PAGE_SIZE)
    },
    pagedHistoryRows() {
      return tablePageSlice(this.filteredHistoryRows, this.historyPage, ATTENDANCE_TABLE_PAGE_SIZE)
    },
  },
  watch: {
    focusDay() {
      this.registerPage = 1
      this.panelError = ''
      this.rowErrors = {}
      this.noteStudent = null
      this.noteDraft = ''
      this.clearUndoNotice()
      const dayLessons = this.lessonsOnFocusDay
      this.selectedLessonId = dayLessons[0]?.id || null
    },
    lessonsOnFocusDay: {
      immediate: true,
      handler(rows) {
        if (!rows.find((row) => row.id === this.selectedLessonId)) {
          this.selectedLessonId = rows[0]?.id || null
        }
      },
    },
    students: {
      immediate: true,
      handler(rows) {
        const list = Array.isArray(rows) ? rows : []
        if (!list.some((row) => row.id === this.markStudentId)) {
          this.markStudentId = list[0]?.id || null
        }
      },
    },
    refreshKey(value, previous) {
      if (value !== previous) this.load()
    },
    studentQuery() { this.registerPage = 1 },
    registerStatusFilter() { this.registerPage = 1 },
    historyStudentQuery() { this.historyPage = 1 },
    historyStatus() { this.historyPage = 1 },
    historyFrom() { this.historyPage = 1 },
    historyTo() { this.historyPage = 1 },
    scheduleOpen() { this.syncAttendanceRefreshGuards() },
    noteStudent() { this.syncAttendanceRefreshGuards() },
    monthOpen() { this.syncAttendanceRefreshGuards() },
    noteDraft() { this.syncAttendanceRefreshGuards() },
    lessonDate() { this.syncAttendanceRefreshGuards() },
    lessonTitle() { this.syncAttendanceRefreshGuards() },
  },
  mounted() {
    if (!this.loaded) {
      this.focusDay = this.today
      this.calendarMonth = this.today.slice(0, 7)
      const historyStart = this.localDate(this.today)
      historyStart.setDate(historyStart.getDate() - 6)
      this.historyFrom = this.dateString(historyStart)
      this.historyTo = this.today
    }
    this.lessonDate = this.today
    this._unregisterMobileRefresh = registerMobileRefreshHandler('teacher-attendance', () => this.load())
    this.syncAttendanceRefreshGuards()
    if (!this.loaded || Date.now() - this.loadedAt >= 60000 || this.snapshotRefreshKey !== this.refreshKey) this.load()
    this._stopAttendancePoll = startVisiblePoll(() => {
      if (this.loading || this.scheduleOpen || this.monthOpen || this.noteStudent || this.markAllSaving) return
      if (Object.values(this.savingRows).some(Boolean)) return
      this.load({ background: true })
    }, ATTENDANCE_REFRESH_INTERVAL_MS)
  },
  beforeUnmount() {
    this.requestId += 1
    if (this.loaded && !this.loading && !this.error) this.teacherWorkspaceState?.write('attendance', {
      ...Object.fromEntries(ATTENDANCE_SNAPSHOT_FIELDS.map(key => [key, this[key]])),
      loaded: true, loading: false, snapshotRefreshKey: this.refreshKey,
    })
    else this.teacherWorkspaceState?.invalidate('attendance')
    window.clearTimeout(this.undoTimer)
    this._stopAttendancePoll?.()
    this._stopAttendancePoll = null
    this._unregisterMobileRefresh?.()
    this._unregisterMobileRefresh = null
    setMobileRefreshGuard('teacher-attendance-form', false)
  },
  methods: {
    metricStrongClass(chip) {
      if (!chip?.className) return ''
      if (chip.className === 'is-muted') return 'is-muted'
      const tone = String(chip.className).replace(/^is-/, '')
      return ['present', 'absent', 'late', 'excused'].includes(tone) ? `is-${tone}` : ''
    },
    syncAttendanceRefreshGuards() {
      const noteDirty = Boolean(
        this.noteStudent
        && String(this.noteDraft || '').trim() !== String(this.rowNote(this.noteStudent) || '').trim(),
      )
      const scheduling = Boolean(this.scheduleOpen && (this.lessonDate || String(this.lessonTitle || '').trim()))
      setMobileRefreshGuard('teacher-attendance-form', noteDirty || scheduling || this.monthOpen)
    },
    onHistoryToggle(event) {
      const open = Boolean(event?.target?.open)
      this.historyOpen = open
      this.panelMode = open ? 'history' : 'register'
    },
    editHistoryDay(date) {
      if (!date || !this.canMark(date)) return
      this.focusDay = date
      this.calendarMonth = String(date).slice(0, 7)
    },
    statusLabel(status) {
      if (status === 'present') return this.t('teacher.attendance_present')
      if (status === 'absent') return this.t('teacher.attendance_absent')
      if (status === 'late') return this.t('teacher.attendance_late')
      if (status === 'excused') return this.t('teacher.attendance_excused')
      return status
    },
    weekStartDate() {
      const anchor = this.focusDay || this.today
      const date = this.localDate(anchor)
      const offset = (date.getDay() + 6) % 7
      date.setDate(date.getDate() - offset)
      return this.dateString(date)
    },
    monthAnchor() {
      const value = this.calendarMonth || this.focusDay || this.today
      return `${value.slice(0, 7)}-01`
    },
    localDate(value) { return new Date(`${value}T12:00:00`) },
    dateString(date) { return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}` },
    formatDay(day) { return formatTeacherWhen(`${day}T12:00:00`) },
    canMark(day) { return day <= this.today },
    rowNote(student) {
      return student.notes?.[this.focusDay] || ''
    },
    hasRowNote(student) {
      return String(this.rowNote(student) || '').trim() !== ''
    },
    historyNoteText(row) {
      return String(row?.notes || '').trim()
    },
    daySummary(day) {
      if (!this.students.length) return { marked: false, tone: '' }
      let present = 0
      let absent = 0
      let late = 0
      let excused = 0
      for (const student of this.students) {
        const status = student.attendance?.[day]
        if (status === 'present') present++
        else if (status === 'absent') absent++
        else if (status === 'late') late++
        else if (status === 'excused') excused++
      }
      const marked = present + absent + late + excused > 0
      const tone = absent > present ? 'absent' : late > 0 ? 'late' : present > 0 ? 'present' : excused > 0 ? 'excused' : ''
      return { marked, tone }
    },
    onDatePicked(value) {
      this.pickDay(value)
    },
    pickDay(day) {
      if (!day || !this.canMark(day)) return
      this.focusDay = day
      this.selectedIds = []
      if (day.slice(0, 7) !== (this.calendarMonth || '')) {
        this.calendarMonth = day.slice(0, 7)
        this.load()
      }
    },
    pickCalendarDay(cell) {
      if (!cell?.inMonth || !cell.date) return
      this.focusDay = cell.date
      if (cell.date.slice(0, 7) !== (this.calendarMonth || '')) {
        this.calendarMonth = cell.date.slice(0, 7)
      }
      this.monthOpen = false
      this.$nextTick(() => {
        const active = this.$el?.querySelector?.('.teacher-attendance__day-strip button.is-active')
        active?.scrollIntoView?.({ inline: 'center', block: 'nearest' })
      })
    },
    shiftDay(step) {
      const anchor = this.localDate(this.focusDay || this.today)
      anchor.setDate(anchor.getDate() + step)
      this.onDatePicked(this.dateString(anchor))
    },
    shiftWeek(step) {
      const anchor = this.localDate(this.focusDay || this.today)
      anchor.setDate(anchor.getDate() + step * 7)
      const next = this.dateString(anchor)
      if (next.slice(0, 7) !== (this.calendarMonth || '')) {
        this.calendarMonth = next.slice(0, 7)
        this.load().then(() => { this.focusDay = next })
        return
      }
      this.focusDay = next
    },
    shiftCalendarMonth(step) {
      const anchor = this.monthAnchor()
      const date = this.localDate(anchor)
      date.setMonth(date.getMonth() + step, 1)
      this.calendarMonth = date.toISOString().slice(0, 7)
      this.load()
    },
    selectDefaultDay() {
      const today = this.today
      if (this.days.includes(today) || today.slice(0, 7) === this.calendarMonth) {
        this.focusDay = today
        return
      }
      this.focusDay = [...this.days].reverse().find((day) => this.canMark(day)) || this.days[0] || ''
    },
    async load({ background = false } = {}) {
      const id = ++this.requestId
      if (!background) {
        this.clearUndoNotice()
        this.loading = true
        this.error = ''
      }
      try {
        const month = this.calendarMonth || this.today.slice(0, 7)
        const payload = await learningApi.getTeacherAttendance({ group_id: this.groupId || undefined, month })
        if (id !== this.requestId) return
        this.groups = payload.groups || []
        this.groupId = payload.group_id
        this.periodSummary = payload.summary || this.periodSummary
        this.days = payload.days || []
        this.lessons = payload.lessons || []
        this.students = (payload.students || []).map((student) => ({
          ...student,
          notes: student.notes || {},
        }))
        this.loaded = true
        this.loadedAt = Date.now()
        this.selectDefaultDay()
      } catch {
        if (id === this.requestId && !background) this.error = this.t('teacher.attendance_load_error')
      } finally {
        if (id === this.requestId && !background) this.loading = false
      }
    },
    openSchedule() {
      this.lessonDate = this.focusDay || this.today
      this.scheduleError = ''
      this.scheduleOpen = true
    },
    closeSchedule() {
      this.scheduleOpen = false
      this.scheduleError = ''
    },
    async scheduleLesson() {
      if (!this.groupId || !this.lessonDate || this.scheduleSaving) return
      this.scheduleSaving = true
      this.scheduleError = ''
      try {
        await learningApi.scheduleTeacherLesson(this.groupId, this.lessonDate, this.lessonTitle)
        this.lessonTitle = ''
        this.scheduleOpen = false
        const scheduled = this.lessonDate
        if (scheduled.slice(0, 7) !== (this.calendarMonth || '').slice(0, 7)) {
          this.calendarMonth = scheduled.slice(0, 7)
        }
        await this.load()
        if (this.canMark(scheduled)) this.focusDay = scheduled
      } catch {
        this.scheduleError = this.t('teacher.attendance_schedule_error')
      } finally {
        this.scheduleSaving = false
      }
    },
    goToday() {
      this.calendarMonth = this.today.slice(0, 7)
      this.focusDay = this.today
      this.load()
    },
    rowStatus(student) {
      return student.attendance?.[this.focusDay] || 'unmarked'
    },
    isRowSaving(studentId) {
      return Boolean(this.savingRows[studentId])
    },
    applyLocalStatus(student, status) {
      if (!student.attendance) student.attendance = {}
      if (!student.notes) student.notes = {}
      if (status === 'clear') {
        delete student.attendance[this.focusDay]
        delete student.notes[this.focusDay]
      } else {
        student.attendance[this.focusDay] = status
      }
    },
    revertLocalStatus(student, previous, previousNote) {
      if (!student.attendance) student.attendance = {}
      if (!student.notes) student.notes = {}
      if (!previous || previous === 'unmarked') delete student.attendance[this.focusDay]
      else student.attendance[this.focusDay] = previous
      if (!previousNote) delete student.notes[this.focusDay]
      else student.notes[this.focusDay] = previousNote
    },
    noteMatches(student, note) {
      return String(this.rowNote(student) || '').trim() === String(note || '').trim()
    },
    bumpStudentEpoch(studentIds) {
      const next = { ...this.studentUndoEpoch }
      for (const id of studentIds) {
        next[id] = (next[id] || 0) + 1
      }
      this.studentUndoEpoch = next
      return Object.fromEntries(studentIds.map((id) => [id, next[id]]))
    },
    clearUndoNotice() {
      window.clearTimeout(this.undoTimer)
      this.undoTimer = null
      this.undoNotice = null
    },
    offerAttendanceUndo({ message, entries, studentEpochs }) {
      if (!entries?.length || !this.focusDay || !this.groupId) return
      const revision = (this.undoNotice?.revision || 0) + 1
      this.clearUndoNotice()
      this.undoNotice = {
        message,
        revision,
        day: this.focusDay,
        groupId: this.groupId,
        entries,
        studentEpochs,
      }
      this.undoTimer = window.setTimeout(() => { this.clearUndoNotice() }, ATTENDANCE_UNDO_NOTICE_MS)
    },
    findStudentById(studentId) {
      return this.students.find((row) => Number(row.id) === Number(studentId)) || null
    },
    async runAttendanceUndo() {
      const notice = this.undoNotice
      if (!notice || this.undoRunning) return
      if (attendanceUndoIsStale(
        notice,
        notice.revision,
        this.focusDay,
        this.groupId,
        notice.entries,
        this.studentUndoEpoch,
      )) {
        this.clearUndoNotice()
        this.panelError = this.t('teacher.attendance_undo_stale')
        return
      }
      this.undoRunning = true
      this.panelError = ''
      const snapshots = notice.entries.map((entry) => ({ ...entry }))
      const priorState = snapshots.map((entry) => {
        const student = this.findStudentById(entry.studentId)
        return {
          entry,
          status: student ? this.rowStatus(student) : 'unmarked',
          note: student ? this.rowNote(student) : '',
        }
      })
      for (const entry of snapshots) {
        const student = this.findStudentById(entry.studentId)
        if (!student) continue
        this.applyLocalStatus(student, entry.status === 'unmarked' ? 'clear' : entry.status)
        if (!student.notes) student.notes = {}
        if (!entry.note) delete student.notes[this.focusDay]
        else student.notes[this.focusDay] = entry.note
      }
      try {
        await Promise.all(snapshots.map((entry) => {
          const apiStatus = attendanceStatusForApi(entry.status)
          const notes = entry.note || undefined
          return learningApi.setTeacherAttendance(
            this.groupId,
            entry.studentId,
            this.focusDay,
            apiStatus,
            notes,
          )
        }))
        this.clearUndoNotice()
      } catch {
        for (const row of priorState) {
          const student = this.findStudentById(row.entry.studentId)
          if (!student) continue
          this.revertLocalStatus(student, row.status, row.note)
        }
        this.panelError = this.t('teacher.attendance_save_error')
      } finally {
        this.undoRunning = false
      }
    },
    openNote(student) {
      if (this.rowStatus(student) === 'unmarked') return
      this.noteStudent = student
      this.noteDraft = this.rowNote(student)
    },
    closeNote() {
      this.noteStudent = null
      this.noteDraft = ''
    },
    async saveNoteDialog() {
      if (!this.noteStudent) return
      await this.persistStatus(this.noteStudent, this.rowStatus(this.noteStudent), this.noteDraft)
      this.closeNote()
    },
    toggleSelected(studentId) {
      const id = Number(studentId)
      if (this.selectedIds.includes(id)) this.selectedIds = this.selectedIds.filter((row) => row !== id)
      else this.selectedIds = [...this.selectedIds, id]
    },
    async markSelected(status) {
      if (!this.groupId || !this.focusDay || !this.canMark(this.focusDay) || this.markAllSaving) return
      const ids = this.selectedIds.filter((id) => this.registerRows.some((student) => Number(student.id) === Number(id)))
      if (!ids.length) return
      this.panelError = ''
      this.markAllSaving = true
      const snapshots = this.registerRows
        .filter((student) => ids.includes(Number(student.id)))
        .map((student) => ({
          student,
          previous: this.rowStatus(student),
          previousNote: this.rowNote(student),
        }))
      for (const entry of snapshots) this.applyLocalStatus(entry.student, status)
      try {
        await learningApi.bulkTeacherAttendance(this.groupId, this.focusDay, status, ids)
        const epochs = this.bumpStudentEpoch(ids)
        this.offerAttendanceUndo({
          message: this.t('teacher.attendance_bulk_saved'),
          entries: snapshots.map((entry) => snapshotAttendanceDay(
            {
              id: entry.student.id,
              attendance: { [this.focusDay]: entry.previous === 'unmarked' ? undefined : entry.previous },
              notes: { [this.focusDay]: entry.previousNote },
            },
            this.focusDay,
          )),
          studentEpochs: epochs,
        })
        this.selectedIds = []
      } catch {
        for (const entry of snapshots) this.revertLocalStatus(entry.student, entry.previous, entry.previousNote)
        this.panelError = this.t('teacher.action_failed')
      } finally {
        this.markAllSaving = false
      }
    },
    async setStudentStatus(student, status) {
      if (!this.groupId || !this.focusDay || !this.canMark(this.focusDay)) return
      const previous = this.rowStatus(student)
      if (previous === status) {
        await this.persistStatus(student, 'clear')
        return
      }
      await this.persistStatus(student, status)
    },
    async persistStatus(student, status, notes) {
      const previous = this.rowStatus(student)
      const previousNote = this.rowNote(student)
      this.panelError = ''
      this.rowErrors = { ...this.rowErrors, [student.id]: '' }
      this.savingRows = { ...this.savingRows, [student.id]: true }
      this.applyLocalStatus(student, status)
      if (notes !== undefined && status !== 'clear') {
        if (!student.notes) student.notes = {}
        const trimmed = String(notes).trim()
        if (trimmed) student.notes[this.focusDay] = trimmed
        else delete student.notes[this.focusDay]
      }
      const unchanged = previous === (status === 'clear' ? 'unmarked' : status)
        && (notes === undefined || this.noteMatches(student, notes))
      try {
        const saved = await learningApi.setTeacherAttendance(
          this.groupId,
          student.id,
          this.focusDay,
          status,
          notes !== undefined ? notes : undefined,
        )
        if (!student.notes) student.notes = {}
        if (status === 'clear') delete student.notes[this.focusDay]
        else if (saved?.notes) student.notes[this.focusDay] = saved.notes
        else if (notes !== undefined && !String(notes).trim()) delete student.notes[this.focusDay]
        if (!unchanged) {
          const epochs = this.bumpStudentEpoch([student.id])
          this.offerAttendanceUndo({
            message: this.t('teacher.attendance_saved'),
            entries: [snapshotAttendanceDay(
              { id: student.id, attendance: { [this.focusDay]: previous === 'unmarked' ? undefined : previous }, notes: { [this.focusDay]: previousNote } },
              this.focusDay,
            )],
            studentEpochs: epochs,
          })
        }
      } catch {
        this.revertLocalStatus(student, previous, previousNote)
        this.rowErrors = { ...this.rowErrors, [student.id]: this.t('teacher.action_failed') }
      } finally {
        const next = { ...this.savingRows }
        delete next[student.id]
        this.savingRows = next
      }
    },
    async markAllPresent() {
      if (!this.groupId || !this.focusDay || !this.canMark(this.focusDay) || this.markAllSaving) return
      this.panelError = ''
      this.markAllSaving = true
      const snapshots = this.registerRows.map((student) => ({
        student,
        previous: this.rowStatus(student),
        previousNote: this.rowNote(student),
      }))
      const targets = snapshots.filter((entry) => entry.previous !== 'present')
      for (const entry of targets) this.applyLocalStatus(entry.student, 'present')
      try {
        if (targets.length) {
          await learningApi.bulkTeacherAttendance(
            this.groupId,
            this.focusDay,
            'present',
            targets.map((entry) => entry.student.id),
          )
          const studentIds = targets.map((entry) => entry.student.id)
          const epochs = this.bumpStudentEpoch(studentIds)
          this.offerAttendanceUndo({
            message: this.t('teacher.attendance_bulk_saved'),
            entries: snapshots.map((entry) => snapshotAttendanceDay(
              {
                id: entry.student.id,
                attendance: { [this.focusDay]: entry.previous === 'unmarked' ? undefined : entry.previous },
                notes: { [this.focusDay]: entry.previousNote },
              },
              this.focusDay,
            )),
            studentEpochs: epochs,
          })
        }
      } catch {
        for (const entry of targets) this.revertLocalStatus(entry.student, entry.previous, entry.previousNote)
        this.panelError = this.t('teacher.action_failed')
      } finally {
        this.markAllSaving = false
      }
    },
    exportCsv() {
      const rows = this.filteredHistoryRows
      if (!rows.length) return
      const escape = (value) => `"${String(value ?? '').replace(/"/g, '""')}"`
      const lines = [
        ['Student', 'Date', 'Status', 'Note'].map(escape).join(','),
        ...rows.map((row) => [row.studentName, row.date, row.status, row.notes].map(escape).join(',')),
      ]
      const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' })
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = `attendance-${this.calendarMonth || this.today.slice(0, 7)}.csv`
      anchor.click()
      URL.revokeObjectURL(url)
    },
  },
}
</script>
