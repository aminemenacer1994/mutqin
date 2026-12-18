<template>
  <section
    class="teacher-stack teacher-overview"
    :class="mobileShell ? 'teacher-overview--mobile' : 'teacher-overview--desktop'"
    aria-labelledby="teacher-overview-heading"
  >
    <h2 id="teacher-overview-heading" class="visually-hidden">{{ t('teacher.nav_overview') }}</h2>
    <TeacherKpiGrid v-if="!mobileShell" :cards="kpiCards" compact selectable @select="$emit('select-kpi', $event)" />

    <section
      v-if="classProgressItems.length"
      class="teacher-class-progress"
      :aria-label="t('teacher.progress_answer_kicker')"
    >
      <h3>{{ t('teacher.progress_answer_kicker') }}</h3>
      <div class="teacher-class-progress__counts" role="group">
        <button
          v-for="item in classProgressItems"
          :key="item.key"
          type="button"
          class="teacher-class-progress__count"
          @click="$emit('filter-progress', item.key)"
        >
          <strong>{{ item.count }}</strong>
          <span>{{ item.label }}</span>
        </button>
      </div>
    </section>

    <TeacherNextStep
      :guidance="overview?.guidance || null"
      @add-student="$emit('import-students')"
      @setup-student="$emit('open-student', $event, 'ai')"
      @create-lesson="$emit('create-assignment', $event)"
      @invite="$emit('open-settings')"
      @review="$emit('review-recitation', $event)"
      @dismiss="$emit('dismiss-guidance')"
    />

    <TeacherSectionPane v-for="group in queueGroups" :key="group.title" class="teacher-overview-queue" :title="group.title" icon="bi bi-lightning" flat>
      <ul class="teacher-activity-list">
        <li v-for="item in group.items" :key="`${item.kind}-${item.recordId}`">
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
    <p v-if="!actionQueue.length" class="teacher-overview-clear" role="status">{{ t('teacher.overview_action_queue_empty') }}</p>

    <TeacherSectionPane v-if="attentionRows.length" :title="t('teacher.overview_need_look')" icon="bi bi-exclamation-circle" tone="warn" flat>
      <TeacherAttentionList :rows="attentionRows" :format-when="formatWhen" @open-student="openStudent" @assign-revision="$emit('assign-revision', $event)" />
    </TeacherSectionPane>
    <TeacherSectionPane v-if="mobileShell && overview.recently_active?.length" :title="t('teacher.overview_recent_activity')" flat>
      <ul class="teacher-activity-list">
        <li v-for="student in overview.recently_active.slice(0, 5)" :key="student.id">
          <button type="button" @click="openStudent(student.id, 'memorisation')">
            <ProfileAvatar :name="student.name" :avatar-url="student.avatar_url" size="sm" />
            <span class="teacher-activity-list__copy"><strong dir="auto">{{ student.name }}</strong><small>{{ student.last_activity_at ? formatWhen(student.last_activity_at) : t('teacher.no_activity') }}</small></span>
            <i class="bi bi-chevron-right" aria-hidden="true"></i>
          </button>
        </li>
      </ul>
    </TeacherSectionPane>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import { teacherActionQueue, teacherAttentionAction, teacherAttentionRank } from '../../scripts/teacher/formatters'
import TeacherAttentionList from './TeacherAttentionList.vue'
import TeacherNextStep from './TeacherNextStep.vue'
import TeacherKpiGrid from './TeacherKpiGrid.vue'
import TeacherSectionPane from './TeacherSectionPane.vue'

export default {
  name: 'TeacherOverviewSection',
  components: {
    ProfileAvatar,
    TeacherAttentionList,
    TeacherNextStep,
    TeacherKpiGrid,
    TeacherSectionPane,
  },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    overview: { type: Object, required: true },
    kpiCards: { type: Array, default: () => [] },
    attentionPreview: { type: Array, default: () => [] },
    formatWhen: { type: Function, required: true },
  },
  emits: ['open-student', 'select-kpi', 'assign-revision', 'open-assignments', 'open-plans', 'open-attendance', 'open-messages', 'create-assignment', 'import-students', 'open-settings', 'review-recitation', 'dismiss-guidance', 'filter-progress'],
  computed: {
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
    queueGroups() {
      if (!this.mobileShell) return this.actionQueue.length ? [{ title: this.t('teacher.overview_action_queue'), items: this.actionQueue }] : []
      return [
        { title: this.t('teacher.overview_action_queue'), items: this.actionQueue.filter(item => !['overdue', 'attention'].includes(item.kind)) },
        { title: this.t('teacher.overview_need_look'), items: this.actionQueue.filter(item => ['overdue', 'attention'].includes(item.kind)) },
      ].filter(group => group.items.length)
    },
    classProgressItems() {
      const progress = this.overview?.class_progress
      if (!progress || typeof progress !== 'object') return []
      return [
        { key: 'improving', count: Number(progress.improving || 0), label: this.t('teacher.performance_status_improving') },
        { key: 'on_track', count: Number(progress.on_track || 0), label: this.t('teacher.task_student_progress_consistent') },
        { key: 'requires_support', count: Number(progress.requires_support || 0), label: this.t('teacher.performance_status_support') },
        { key: 'not_assessed', count: Number(progress.not_assessed || 0), label: this.t('teacher.recite_not_assessed') },
      ]
    },
    attentionRows() {
      if (this.mobileShell) return []
      const queued = new Set(this.actionQueue.map((item) => item.studentId))
      return this.attentionSource.filter((student) => !queued.has(Number(student.id)))
    },
  },
  methods: {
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
  },
}
</script>
