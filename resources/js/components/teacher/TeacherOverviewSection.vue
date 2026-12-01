<template>
  <section
    class="teacher-stack teacher-overview"
    :class="mobileShell ? 'teacher-overview--mobile' : 'teacher-overview--desktop'"
    aria-labelledby="teacher-overview-heading"
  >
    <h2 id="teacher-overview-heading" class="visually-hidden">{{ t('teacher.nav_overview') }}</h2>
    <TeacherKpiGrid :cards="kpiCards" compact selectable @select="$emit('select-kpi', $event)" />

    <TeacherNextStep
      :guidance="overview?.guidance || null"
      @add-student="$emit('import-students')"
      @setup-student="$emit('open-student', $event, 'ai')"
      @create-lesson="$emit('create-assignment', $event)"
      @invite="$emit('open-settings')"
      @review="$emit('review-recitation', $event)"
      @dismiss="$emit('dismiss-guidance')"
    />

    <TeacherSectionPane v-if="actionQueue.length" class="teacher-overview-queue" :title="t('teacher.overview_action_queue')" icon="bi bi-lightning" flat>
      <ul class="teacher-activity-list">
        <li v-for="item in actionQueue" :key="`${item.kind}-${item.recordId}`">
          <button type="button" :aria-label="queueAria(item)" @click="openQueueItem(item)">
            <ProfileAvatar
              class="teacher-activity-list__avatar"
              :name="item.name"
              :avatar-url="item.avatar_url"
              :initials="item.avatar_initials"
              size="sm"
            />
            <span class="teacher-activity-list__copy"><strong>{{ item.name }}</strong><small>{{ item.detail }}</small></span>
            <span class="teacher-activity-list__score">{{ queueAction(item) }}</span>
            <i class="bi bi-chevron-right" aria-hidden="true"></i>
          </button>
        </li>
      </ul>
    </TeacherSectionPane>
    <p v-else class="teacher-overview-clear" role="status">{{ t('teacher.overview_action_queue_empty') }}</p>

    <section class="teacher-overview-facts" :aria-label="t('teacher.today_priorities')">
      <header class="teacher-overview-facts__head">
        <h3>{{ t('teacher.today_priorities') }}</h3>
        <p class="visually-hidden">{{ t('teacher.today_priorities_help') }}</p>
      </header>
      <div class="teacher-overview-facts__grid teacher-overview-facts__grid--quad">
        <component
          :is="item.count ? 'button' : 'div'"
          v-for="item in todayItems"
          :key="item.id"
          :type="item.count ? 'button' : null"
          class="teacher-overview-facts__card"
          :class="item.count ? ['is-attention', item.tone] : 'is-clear'"
          :role="item.count ? null : 'status'"
          :aria-label="item.aria"
          @click="item.count && openPriority(item)"
        >
          <strong aria-hidden="true">{{ item.count }}</strong>
          <span aria-hidden="true">{{ item.label }}</span>
          <small aria-hidden="true">{{ item.count ? item.action : item.clear }}</small>
        </component>
      </div>
    </section>

    <div class="teacher-overview-columns">
      <TeacherSectionPane :title="t('teacher.overview_need_look')" icon="bi bi-exclamation-circle" tone="warn" flat>
        <TeacherAttentionList v-if="attentionRows.length" :rows="attentionRows" :format-when="formatWhen" @open-student="openStudent" @assign-revision="$emit('assign-revision', $event)" />
        <TeacherEmpty v-else inline icon="bi bi-check2-circle" :message="attentionEmpty" />
      </TeacherSectionPane>
      <TeacherSectionPane :title="t('teacher.overview_recent_activity')" icon="bi bi-activity" flat>
        <ul v-if="recentActivity.length" class="teacher-activity-list">
          <li v-for="student in recentActivity" :key="student.id" :class="{ 'has-wording': typeof student.ai_success_rate === 'number' }">
            <button type="button" @click="openActivity(student)">
              <ProfileAvatar
                class="teacher-activity-list__avatar"
                :name="student.name"
                :avatar-url="student.avatar_url"
                :initials="student.avatar_initials"
                size="sm"
              />
              <span class="teacher-activity-list__copy"><strong>{{ student.name }}</strong><small>{{ activityLabel(student) }}</small></span>
              <i v-if="typeof student.ai_success_rate !== 'number'" class="bi bi-chevron-right" aria-hidden="true"></i>
            </button>
            <TeacherWordingMatch v-if="typeof student.ai_success_rate === 'number'" class="teacher-activity-list__score" :class="`teacher-activity-list__score--${scoreTone(student.ai_success_rate)}`">{{ student.ai_success_rate }}%<small>{{ t('teacher.ai_word_match_short') }}</small></TeacherWordingMatch>
            <i v-if="typeof student.ai_success_rate === 'number'" class="bi bi-chevron-right" aria-hidden="true"></i>
          </li>
        </ul>
        <TeacherEmpty v-else inline icon="bi bi-calendar2" :message="t('teacher.activity_empty')" />
      </TeacherSectionPane>
    </div>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import { scoreBadgeTone, studentInitial, teacherActionQueue, teacherAttentionAction, teacherAttentionRank, teacherDeskCounts } from '../../scripts/teacher/formatters'
import TeacherAttentionList from './TeacherAttentionList.vue'
import TeacherEmpty from './TeacherEmpty.vue'
import TeacherNextStep from './TeacherNextStep.vue'
import TeacherKpiGrid from './TeacherKpiGrid.vue'
import TeacherSectionPane from './TeacherSectionPane.vue'
import TeacherWordingMatch from './TeacherWordingMatch.vue'

export default {
  name: 'TeacherOverviewSection',
  components: {
    ProfileAvatar,
    TeacherAttentionList,
    TeacherEmpty,
    TeacherNextStep,
    TeacherKpiGrid,
    TeacherSectionPane,
    TeacherWordingMatch,
  },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    overview: { type: Object, required: true },
    kpiCards: { type: Array, default: () => [] },
    attentionPreview: { type: Array, default: () => [] },
    formatWhen: { type: Function, required: true },
  },
  emits: ['open-student', 'select-kpi', 'assign-revision', 'open-assignments', 'open-plans', 'open-attendance', 'open-messages', 'create-assignment', 'import-students', 'open-settings', 'review-recitation', 'dismiss-guidance'],
  computed: {
    deskCounts() {
      return teacherDeskCounts(this.overview)
    },
    classHifz() {
      const hifz = this.overview?.hifz
      if (!hifz || !hifz.students) return null
      return hifz
    },
    recentActivity() {
      return (this.overview.recently_active || []).slice(0, 5)
    },
    outstandingRevision() {
      return [...(this.overview?.outstanding_revision || [])].sort((a, b) => {
        if (Boolean(a.overdue) !== Boolean(b.overdue)) return a.overdue ? -1 : 1
        return String(a.due_at || '9999').localeCompare(String(b.due_at || '9999'))
      })
    },
    todayItems() {
      const counts = this.deskCounts
      return [
        {
          id: 'recitations',
          count: counts.recitations,
          label: this.t('teacher.today_chip_recitations'),
          action: this.t('teacher.today_chip_go_recitations'),
          clear: this.t('teacher.today_chip_clear_recitations'),
          aria: counts.recitations
            ? this.t('teacher.today_chip_recitations_label', { count: counts.recitations })
            : this.t('teacher.today_chip_clear_recitations'),
          tone: '',
        },
        {
          id: 'overdue',
          count: counts.overdue,
          label: this.t('teacher.today_chip_overdue'),
          action: this.t('teacher.today_chip_go_overdue'),
          clear: this.t('teacher.today_chip_clear_overdue'),
          aria: counts.overdue
            ? this.t('teacher.today_chip_overdue_label', { count: counts.overdue })
            : this.t('teacher.today_chip_clear_overdue'),
          tone: 'is-overdue',
        },
        {
          id: 'plans',
          count: counts.plans,
          label: this.t('teacher.today_chip_plans'),
          action: this.t('teacher.today_chip_go_plans'),
          clear: this.t('teacher.today_chip_clear_plans'),
          aria: counts.plans
            ? this.t('teacher.today_chip_plans_label', { count: counts.plans })
            : this.t('teacher.today_chip_clear_plans'),
          tone: '',
        },
        {
          id: 'messages',
          count: counts.unread,
          label: this.t('teacher.today_chip_messages'),
          action: this.t('teacher.today_chip_go_messages'),
          clear: this.t('teacher.today_chip_clear_messages'),
          aria: counts.unread
            ? this.t('teacher.today_chip_messages_label', { count: counts.unread })
            : this.t('teacher.today_chip_clear_messages'),
          tone: '',
        },
        {
          id: 'attendance',
          count: counts.attendanceUnmarked,
          label: this.t('teacher.today_chip_attendance'),
          action: this.t('teacher.today_chip_go_attendance'),
          clear: this.t('teacher.today_chip_clear_attendance'),
          aria: counts.attendanceUnmarked
            ? this.t('teacher.today_chip_attendance_label', { count: counts.attendanceUnmarked })
            : this.t('teacher.today_chip_clear_attendance'),
          tone: 'is-attendance',
        },
      ]
    },
    recentCompletions() {
      return this.overview?.recent_completions || []
    },
    planRows() {
      return this.overview?.plan_progress?.rows || []
    },
    attentionSource() {
      if (this.attentionPreview.length) return this.attentionPreview
      const inactive = this.overview.inactive || []
      const extra = (this.overview.recently_active || []).filter((student) => student.needs_attention)
      const seen = new Set()
      return [...inactive, ...extra].filter((student) => {
        if (!student?.needs_attention || seen.has(student.id)) return false
        seen.add(student.id)
        return true
      }).sort((a, b) => teacherAttentionRank(a) - teacherAttentionRank(b))
    },
    actionQueue() {
      return teacherActionQueue(this.overview, this.attentionSource)
    },
    attentionRows() {
      const queued = new Set(this.actionQueue.map((item) => item.studentId))
      return this.attentionSource.filter((student) => !queued.has(Number(student.id)))
    },
    attentionEmpty() {
      if (this.actionQueue.length) return this.t('teacher.overview_attention_rest_empty')
      return this.t('teacher.need_look_empty')
    },
  },
  methods: {
    initial: studentInitial,
    scoreTone: scoreBadgeTone,
    activityLabel(student) {
      const action = teacherAttentionAction(student, this.t)
      const when = this.formatWhen(student.last_activity_at)
      return when ? `${action.label} · ${when}` : action.label
    },
    openActivity(student) {
      const action = teacherAttentionAction(student, this.t)
      if (action.assign) {
        this.$emit('assign-revision', student)
        return
      }
      this.openStudent(student.id, action.section || 'ai', action.focus || null)
    },
    openStudent(id, section = 'ai', focus = null) {
      this.$emit('open-student', id, section, focus)
    },
    queueAction(item) {
      if (item.kind === 'recitation') return this.t('teacher.overview_action_review')
      if (item.kind === 'overdue') return this.t('teacher.overview_action_overdue')
      if (item.kind === 'decision') {
        return item.status === 'accepted'
          ? this.t('teacher.overview_queue_open_plan')
          : this.t('teacher.overview_queue_decide')
      }
      const student = this.attentionSource.find((row) => Number(row.id) === item.studentId)
      return student ? teacherAttentionAction(student, this.t).label : this.t('teacher.overview_action_progress')
    },
    queueAria(item) {
      return `${item.name}. ${item.detail}. ${this.queueAction(item)}`
    },
    openQueueItem(item) {
      if (item.kind === 'recitation') {
        this.openStudent(item.studentId, 'ai', { attemptId: item.recordId })
        return
      }
      if (item.kind === 'overdue') {
        this.openStudent(item.studentId, 'tasks', { taskId: item.recordId })
        return
      }
      if (item.kind === 'decision') {
        this.$emit('open-plans', item.studentId)
        return
      }
      const student = this.attentionSource.find((row) => Number(row.id) === item.studentId)
      if (student) {
        this.openActivity(student)
        return
      }
      this.openStudent(item.studentId, 'ai')
    },
    openPriority(item) {
      if (!item.count) return
      if (item.id === 'recitations') {
        this.$emit('open-assignments', 'submitted')
        return
      }
      if (item.id === 'plans') {
        this.$emit('open-plans')
        return
      }
      if (item.id === 'messages') {
        const studentId = Number(this.overview?.snapshot?.unread_student_id || 0)
        if (studentId > 0) {
          this.openStudent(studentId, 'messages')
          return
        }
        this.$emit('open-messages')
        return
      }
      if (item.id === 'attendance') {
        this.$emit('open-attendance')
        return
      }
      this.$emit('open-assignments', 'overdue')
    },
    planDetail(row) {
      const progress = this.t('teacher.plan_progress', { done: row.completed || 0, total: row.total || 0 })
      return row.title ? `${row.title} · ${progress}` : progress
    },
    revisionWhen(row) {
      if (row.overdue && row.due_at) return this.t('teacher.reviews_revision_was_due', { date: this.formatWhen(row.due_at) })
      if (row.due_at) return this.t('teacher.task_due_date', { date: this.formatWhen(row.due_at) })
      return this.t('teacher.no_due_date')
    },
    revisionDetail(row) {
      const when = this.revisionWhen(row)
      return when ? `${row.label} · ${when}` : row.label
    },
    revisionStatus(row) {
      if (row.overdue || row.status === 'overdue') return this.t('teacher.status_overdue')
      const key = {
        pending: 'teacher.status_pending',
        in_progress: 'teacher.status_in_progress',
        awaiting_confirmation: 'teacher.status_awaiting_confirmation',
      }[row.status]
      return this.t(key || 'teacher.status_pending')
    },
  },
}
</script>
