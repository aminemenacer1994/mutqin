<template>
  <div class="teacher-table-shell teacher-table-shell--students" :class="{ 'is-compact': compact }">
    <div class="teacher-student-cards" role="list" :aria-label="t('teacher.nav_students')">
      <article v-for="student in students" :key="`mobile-${student.id}`" class="teacher-student-card" :class="rowClasses(student)" role="listitem">
        <label v-if="!archivedView" class="teacher-student-card__select">
          <input type="checkbox" :checked="isSelected(student.id)" :aria-label="t('teacher.select_student', { name: student.name })" @change="$emit('toggle', student.id)">
        </label>
        <div class="teacher-student-card__main">
          <ProfileAvatar
            class="teacher-table__avatar"
            :name="student.name"
            :email="student.email"
            :avatar-url="student.avatar_url"
            :initials="student.avatar_initials"
            size="md"
          />
          <span class="teacher-student-card__identity">
            <strong>{{ student.name }}</strong>
            <small v-if="student.email" class="d-block text-body-secondary">{{ student.email }}</small>
          </span>
        </div>
        <dl class="teacher-student-card__metrics">
          <div v-if="showColumn('status')"><dt>{{ t('teacher.performance_col_status') }}</dt><dd><span class="teacher-learning-status" :class="statusClass(student)">{{ statusLabel(student) }}</span></dd></div>
          <div><dt>{{ homeworkColumnLabel }}</dt><dd>{{ taskRatio(student) }}</dd></div>
          <div v-if="showColumn('revision')"><dt>{{ revisionColumnLabel }}</dt><dd>{{ revisionLabel(student) }}</dd></div>
          <div v-if="showColumn('attendance')"><dt>{{ attendanceColumnLabel }}</dt><dd>{{ attendanceLabel(student) }}</dd></div>
          <div v-if="showColumn('mistakes')"><dt>{{ mistakesColumnLabel }}</dt><dd>{{ weak(student) }}</dd></div>
          <div v-if="showColumn('assessment')"><dt>{{ assessmentColumnLabel }}</dt><dd>{{ assessmentLabel(student) }}</dd></div>
          <div><dt>{{ openColumnLabel }}</dt><dd>{{ outstandingLabel(student) }}</dd></div>
        </dl>
        <p v-if="statusReason(student)" class="teacher-student-card__status-reason">{{ statusReason(student) }}</p>
        <div class="teacher-student-card__actions">
          <span class="teacher-student-card__last">{{ t('teacher.last') }}: {{ lastSeen(student) }}</span>
          <button v-if="archivedView" type="button" class="btn btn-outline-primary btn-sm" @click="$emit('restore', student.id)">{{ t('teacher.student_restore') }}</button>
          <button type="button" class="btn btn-primary btn-sm" :aria-label="t('teacher.open_profile_for', { name: student.name })" :title="t('teacher.open_profile')" @click="$emit('open', student.id)">
            {{ t('teacher.open_profile') }}<i class="bi bi-arrow-up-right" aria-hidden="true"></i>
          </button>
        </div>
      </article>
    </div>
  <div class="teacher-table-wrap" role="region" :aria-label="t('teacher.student_table_region')">
    <table class="table align-middle mb-0 teacher-table teacher-table--students" :aria-label="t('teacher.nav_students')">
      <thead class="table-light">
        <tr>
          <th scope="col"><span class="visually-hidden">{{ t('teacher.select_student', { name: '' }) }}</span></th>
          <th scope="col">{{ t('teacher.col_name') }}</th>
          <th scope="col">{{ homeworkColumnLabel }}</th>
          <th scope="col">{{ openColumnLabel }}</th>
          <th v-if="showColumn('attendance')" scope="col">{{ attendanceColumnLabel }}</th>
          <th v-if="showColumn('revision')" scope="col">{{ revisionColumnLabel }}</th>
          <th v-if="showColumn('mistakes')" scope="col">{{ mistakesColumnLabel }}</th>
          <th v-if="showColumn('assessment')" scope="col">{{ assessmentColumnLabel }}</th>
          <th v-if="showColumn('status')" scope="col">{{ t('teacher.performance_col_status') }}</th>
          <th scope="col">{{ t('teacher.last') }}</th>
          <th scope="col" class="text-end">{{ t('teacher.student_actions') }}</th>
        </tr>
      </thead>
      <tbody>
      <tr
        v-for="student in students"
        :key="student.id"
        class="teacher-table__row"
        :class="rowClasses(student)"
      >
        <td v-if="!archivedView" class="teacher-table__cell">
          <input type="checkbox" :checked="isSelected(student.id)" :aria-label="t('teacher.select_student', { name: student.name })" @change="$emit('toggle', student.id)">
        </td>
        <td v-else class="teacher-table__cell" aria-hidden="true"></td>
        <td class="teacher-table__cell teacher-table__cell--name">
          <span class="teacher-table__name-block">
            <ProfileAvatar
            class="teacher-table__avatar"
            :name="student.name"
            :email="student.email"
            :avatar-url="student.avatar_url"
            :initials="student.avatar_initials"
            size="md"
          />
            <span class="teacher-table__identity">
              <span class="teacher-table__name">{{ student.name }}</span>
              <small v-if="student.email" class="d-block text-body-secondary fw-normal">{{ student.email }}</small>
            </span>
          </span>
        </td>
        <td class="teacher-table__cell teacher-monitor"><span class="teacher-table__value">{{ taskRatio(student) }}</span></td>
        <td class="teacher-table__cell teacher-monitor">
          <span class="teacher-table__concern" :class="outstandingTone(student)">{{ outstandingLabel(student) }}</span>
        </td>
        <td v-if="showColumn('attendance')" class="teacher-table__cell teacher-monitor">
          <span class="teacher-table__concern" :class="attendanceTone(student)">{{ attendanceLabel(student) }}</span>
        </td>
        <td v-if="showColumn('revision')" class="teacher-table__cell teacher-monitor"><span class="teacher-table__value">{{ revisionLabel(student) }}</span></td>
        <td v-if="showColumn('mistakes')" class="teacher-table__cell teacher-monitor">
          <button v-if="student.recurring_weak" type="button" class="teacher-table__action" @click.stop="$emit('view-mistakes', student.id)">{{ weak(student) }}</button>
          <span v-else class="teacher-table__quiet">{{ t('teacher.none') }}</span>
        </td>
        <td v-if="showColumn('assessment')" class="teacher-table__cell teacher-monitor"><span class="teacher-table__value">{{ assessmentLabel(student) }}</span></td>
        <td v-if="showColumn('status')" class="teacher-table__cell teacher-table__cell--concern">
          <span class="teacher-learning-status" :class="statusClass(student)" :title="statusReason(student)">{{ statusLabel(student) }}</span>
        </td>
        <td class="teacher-table__cell teacher-table__cell--meta">{{ lastSeen(student) }}</td>
        <td class="teacher-table__cell teacher-table__cell--actions text-end">
          <span class="teacher-table__actions" :class="{ 'teacher-table__actions--solo': !archivedView }">
            <button
              v-if="archivedView"
              type="button"
              class="teacher-table__action"
              @click.stop="$emit('restore', student.id)"
            >
              <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
              <span>{{ t('teacher.student_restore') }}</span>
            </button>
            <button
              type="button"
              class="teacher-table__action teacher-table__action--primary"
              :aria-label="t('teacher.open_profile_for', { name: student.name })"
              :title="t('teacher.open_profile')"
              @click.stop="$emit('open', student.id)"
            >
              <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
              <span>{{ t('teacher.open') }}</span>
            </button>
          </span>
        </td>
      </tr>
      </tbody>
    </table>
  </div>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import { attentionReasonTags, scoreBadgeTone, studentInitial } from '../../scripts/teacher/formatters'
import { metricScopeText, monitorAttendanceKey, monitorOutstanding, monitorRatio, withMetricScope } from '../../scripts/teacher/homeworkMonitor'
import {
  lastAssessmentLabel,
  learningStatusLabel,
  learningStatusTone,
} from '../../scripts/teacher/classPerformance'
export default {
  name: 'TeacherStudentTable',
  components: { ProfileAvatar },
  mixins: [i18nMixin],
  props: {
    students: { type: Array, default: () => [] },
    formatWhen: { type: Function, required: true },
    compact: { type: Boolean, default: false },
    selected: { type: Array, default: () => [] },
    visibleColumns: { type: Array, default: () => [] },
    period: { type: String, default: 'week' },
    archivedView: { type: Boolean, default: false },
  },
  computed: {
    periodScope() {
      return metricScopeText(this.t.bind(this), this.period === 'month' ? 'month' : 'week')
    },
    allTimeScope() {
      return metricScopeText(this.t.bind(this), 'all')
    },
    homeworkColumnLabel() {
      return withMetricScope(this.t('teacher.monitor_tasks'), this.periodScope)
    },
    openColumnLabel() {
      return withMetricScope(this.t('teacher.monitor_outstanding'), this.periodScope)
    },
    attendanceColumnLabel() {
      return withMetricScope(this.t('teacher.monitor_attendance'), this.periodScope)
    },
    revisionColumnLabel() {
      return withMetricScope(this.t('teacher.performance_col_revision'), this.periodScope)
    },
    mistakesColumnLabel() {
      return withMetricScope(this.t('teacher.performance_col_mistakes'), this.allTimeScope)
    },
    assessmentColumnLabel() {
      return withMetricScope(this.t('teacher.performance_col_assessment'), this.allTimeScope)
    },
  },
  emits: ['open', 'toggle', 'restore', 'view-homework', 'view-history', 'view-mistakes', 'contact-parent', 'review', 'remind', 'assign'],
  methods: {
    initial: studentInitial,
    lastSeen(student) {
      return student.last_activity_at ? this.formatWhen(student.last_activity_at) : this.t('teacher.no_activity')
    },
    rowClasses(student) {
      const concern = this.concern(student)
      const tone = typeof student.ai_success_rate === 'number'
        ? scoreBadgeTone(student.ai_success_rate)
        : 'muted'
      const statusTone = learningStatusTone(student.learning_status?.key)
      return [
        concern ? `is-${concern.tone}` : 'is-quiet',
        `is-performance-${tone}`,
        student.learning_status?.key ? `is-learning-${statusTone}` : '',
      ]
    },
    showColumn(key) {
      return (this.visibleColumns || []).includes(key)
    },
    assessmentLabel(student) {
      return lastAssessmentLabel(student, this.formatWhen, this.t)
    },
    statusLabel(student) {
      return learningStatusLabel(student.learning_status?.key, this.t)
    },
    statusReason(student) {
      return student.learning_status?.reason || ''
    },
    statusClass(student) {
      return `teacher-learning-status--${learningStatusTone(student.learning_status?.key)}`
    },
    revisionLabel(student) {
      const rate = student.revision_consistency
      if (rate == null) return this.t('teacher.monitor_unknown')
      const trend = student.wording_trend
        ? this.t(`teacher.performance_trend_${student.wording_trend}`)
        : ''
      const base = this.t('teacher.performance_revision_rate', { n: rate })
      return trend ? `${base} · ${trend}` : base
    },
    weak(student) {
      if (!student.weak_count) return '—'
      if (student.weak_example?.surah_name) {
        return `${student.weak_example.surah_name} ${student.weak_example.ayah_number}`
      }
      return String(student.weak_count)
    },
    concern(student) {
      return attentionReasonTags(student, this.t, this.formatterLocale)[0] || null
    },
    taskRatio(student) {
      const ratio = monitorRatio(student.monitoring)
      if (!ratio || ratio.assigned === 0) return this.t('teacher.monitor_none_period')
      return this.t('teacher.monitor_done_ratio', ratio)
    },
    outstandingLabel(student) {
      const counts = monitorOutstanding(student.monitoring)
      if (counts.outstanding == null) return this.t('teacher.monitor_unknown')
      const open = this.t('teacher.monitor_open_count', { n: counts.outstanding })
      const extra = counts.overdue + counts.carried
      return extra > 0 ? `${open} · ${this.t('teacher.monitor_overdue_count', { n: extra })}` : open
    },
    outstandingTone(student) {
      const counts = monitorOutstanding(student.monitoring)
      if ((counts.overdue || 0) + (counts.carried || 0) > 0) return 'is-danger'
      return ''
    },
    attendanceLabel(student) {
      return this.t(`teacher.monitor_attendance_${monitorAttendanceKey(student.monitoring)}`)
    },
    attendanceTone(student) {
      const key = monitorAttendanceKey(student.monitoring)
      if (key === 'absent') return 'is-danger'
      if (key === 'late') return 'is-warn'
      return ''
    },
    rowLabel(student) {
      const concern = this.concern(student)?.label
      return [student.name, student.email, this.lastSeen(student), concern].filter(Boolean).join(', ')
    },
    isSelected(id) {
      return this.selected.map(String).includes(String(id))
    },
  },
}
</script>
