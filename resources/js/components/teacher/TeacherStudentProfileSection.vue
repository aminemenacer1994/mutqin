<template>
  <section class="teacher-stack teacher-profile">
    <TeacherWorkspaceSkeleton v-if="loading" variant="profile" />

    <template v-else-if="profile">
      <TeacherFeedback v-if="error" :message="error" retry :busy="loading" @retry="$emit('retry')" />
      <header class="card teacher-profile-hero teacher-profile-hero--compact">
        <div class="card-body teacher-profile-hero__body">
          <div class="teacher-profile-hero__identity">
            <button
              v-if="mobileShell"
              type="button"
              class="btn btn-outline-secondary teacher-profile-hero__back"
              :aria-label="t('teacher.back_to_students')"
              @click="$emit('back')"
            >
              <i class="bi bi-arrow-left" aria-hidden="true"></i>
            </button>
            <ProfileAvatar
              class="teacher-profile-hero__avatar"
              :name="profile.student.name"
              :email="profile.student.email"
              :avatar-url="profile.student.avatar_url"
              :initials="profile.student.avatar_initials"
              size="lg"
            />
            <div class="teacher-profile-hero__copy">
              <h2>{{ profile.student.name }}</h2>
              <p v-if="profileGroupName" class="teacher-profile-hero__line">{{ profileGroupName }}</p>
            </div>
          </div>
          <div class="teacher-profile-hero__actions">
            <button
              v-if="studentArchived"
              type="button"
              class="btn btn-primary btn-sm teacher-profile-hero__assign"
              :disabled="rosterBusy"
              @click="confirmRestore"
            >
              <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
              {{ t('teacher.student_restore') }}
            </button>
            <button
              v-else
              type="button"
              class="btn btn-primary btn-sm teacher-profile-hero__assign"
              :aria-label="t('teacher.profile_assign_homework')"
              :title="t('teacher.profile_assign_homework')"
              @click="$emit('assign-revision', profile.student)"
            >
              <i class="bi bi-journal-plus" aria-hidden="true"></i>
              <span>{{ t('teacher.profile_assign_homework') }}</span>
            </button>
          </div>
          <p v-if="studentArchived" class="teacher-profile-hero__archive-note mb-0" role="status">{{ t('teacher.student_archived_badge') }}</p>
        </div>
      </header>

      <div
        :id="tabsId"
        ref="tabStrip"
        class="nav nav-tabs teacher-tabs teacher-tabs--scroll"
        role="tablist"
        :aria-label="t('teacher.student_profile')"
        aria-orientation="horizontal"
      >
        <button
          v-for="tab in tabs"
          :key="tab.id"
          type="button"
          role="tab"
          :id="tabId(tab.id)"
          class="nav-link teacher-tabs__tab"
          :class="{ 'is-active': section === tab.id, active: section === tab.id }"
          :aria-selected="section === tab.id ? 'true' : 'false'"
          :aria-controls="panelId"
          :tabindex="section === tab.id ? 0 : -1"
          @keydown="onTabKeydown($event, tab.id)"
          @click="selectTab(tab.id)"
        >
          <i :class="tab.icon" aria-hidden="true"></i>
          <span>{{ t(tab.label) }}</span>
          <span v-if="tabCount(tab.id)" class="teacher-tabs__count">{{ tabCount(tab.id) }}</span>
        </button>
      </div>

      <div :id="panelId" class="card teacher-tab-panel teacher-profile-stack" :class="`is-${section}`" role="tabpanel" :aria-labelledby="activeTabId" tabindex="0">
        <p v-if="sectionRefreshing" class="teacher-loading-inline" role="status">{{ t('teacher.loading') }}</p>
        <KeepAlive>
          <TeacherStudentProfileTasks
            v-if="section === 'tasks'"
            key="student-tasks"
            :profile="tabProfile"
            :format-when="formatWhen"
            :focus-task-id="resolvedFocusTaskId"
            :initial-filter="taskFocus && taskFocus.filter ? taskFocus.filter : ''"
            :ready="!sectionRefreshing"
            @assign-revision="$emit('assign-revision', $event)"
            @refresh="$emit('refresh')"
            @edit-task="$emit('edit-task', $event)"
            @remove="$emit('remove', $event)"
            @open-plan="$emit('open-plans', profile.student && profile.student.id)"
            @unsent-change="unsent.tasks = $event"
          />
        </KeepAlive>
        <div v-if="section === 'recitations' && !sectionRefreshing" class="teacher-stack teacher-profile-progress">
            <header class="teacher-profile-progress__head">
              <h2 class="teacher-profile-progress__title">{{ t('teacher.tab_recitations') }}</h2>
            </header>
            <div class="teacher-profile-progress__body card">
              <div class="card-body">
                <TeacherStudentProfileAi
                  :profile="tabProfile"
                  :issue-label="issueLabel"
                  :format-when="formatWhen"
                  :focus-attempt-id="taskFocus && taskFocus.attemptId ? taskFocus.attemptId : null"
                  @assign-revision="$emit('assign-revision', $event)"
                  @clear-focus="$emit('clear-focus')"
                  @reviewed="$emit('refresh')"
                />
              </div>
            </div>
          </div>
          <div
            v-if="section === 'memorisation' && !sectionRefreshing"
            class="teacher-profile-progress teacher-profile-progress--tab"
          >
            <TeacherHifzProgress
              profile-layout
              :student-id="profile.student.id"
              :learner-name="profileLearnerFirstName"
              :student-name="profile.student.name"
              :group-name="profileGroupName"
              :avatar-url="profile.student.avatar_url || ''"
              :avatar-initials="profile.student.avatar_initials || ''"
              :time-zone="viewerTimeZone"
              :hifz="profileHifz"
              :learning-status="profileLearningStatus"
              :last-teacher-assessment="profileLastTeacherAssessment"
              :format-when="formatWhen"
              @assign="$emit('prefill-recommendation', $event)"
              @review="$emit('review-attempt', $event)"
            >
              <template #beta-tip><BetaTeacherTip section="progress" /></template>
            </TeacherHifzProgress>
          </div>
          <div v-if="section === 'plans' && !sectionRefreshing" class="teacher-stack teacher-profile-plans">
            <TeacherStudentProfilePlan
              :student-id="profile.student.id"
              :student-name="profile.student.name"
              :hifz="profileHifz"
              :profile="profile"
              :format-when="formatWhen"
              :include-progress="false"
              @open-task="openPlanTask"
              @assign-next="$emit('prefill-recommendation', $event)"
              @updated="$emit('refresh')"
            />
          </div>
          <TeacherStudentProfileAttendance
            v-if="section === 'attendance' && !sectionRefreshing && !mobileShell"
            :profile="tabProfile"
            :format-when="formatWhen"
          />
          <TeacherStudentProfileDetails
            v-if="section === 'details' && !sectionRefreshing"
            :profile="profile"
            :format-when="formatWhen"
            :teacher-beta="teacherBeta"
          />
      </div>
    </template>

    <TeacherFeedback
      v-else-if="error"
      :message="error"
      retry
      :busy="loading"
      @retry="$emit('retry')"
    />
    <TeacherEmpty v-else :message="t('teacher.student_unavailable')" />

  </section>
</template>

<script>
import BetaTeacherTip from './BetaTeacherTip.vue'
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import { resolveTaskLifecycle, TASK_LIFECYCLE, taskIsOverdue } from '../../scripts/teacher/taskState'
import TeacherEmpty from './TeacherEmpty.vue'
import TeacherFeedback from './TeacherFeedback.vue'
import TeacherStudentProfileAi from './profile/TeacherStudentProfileAi.vue'
import TeacherStudentProfileAttendance from './profile/TeacherStudentProfileAttendance.vue'
import TeacherStudentProfileDetails from './profile/TeacherStudentProfileDetails.vue'
import TeacherStudentProfileTasks from './profile/TeacherStudentProfileTasks.vue'
import TeacherHifzProgress from './profile/TeacherHifzProgress.vue'
import TeacherStudentProfilePlan from './profile/TeacherStudentProfilePlan.vue'
import TeacherWorkspaceSkeleton from './TeacherWorkspaceSkeleton.vue'
import { setMobileRefreshGuard } from '../../scripts/mobile/mobileRefreshGuards'

export default {
  name: 'TeacherStudentProfileSection',
  components: { BetaTeacherTip,
    ProfileAvatar,
    TeacherEmpty,
    TeacherFeedback,
    TeacherStudentProfileAi,
    TeacherStudentProfileAttendance,
    TeacherStudentProfileDetails,
    TeacherStudentProfileTasks,
    TeacherHifzProgress,
    TeacherStudentProfilePlan,
    TeacherWorkspaceSkeleton,
  },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    teacherBeta: { type: Boolean, default: false },
    viewerTimeZone: { type: String, default: '' },
    profile: { type: Object, default: null },
    section: { type: String, required: true },
    learningSubview: { type: String, default: 'memorisation' },
    tabs: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    error: { type: String, default: '' },
    metric: { type: Function, required: true },
    practiceTime: { type: String, required: true },
    comparisons: { type: Array, default: () => [] },
    studentInitial: { type: Function, required: true },
    sessionLabel: { type: Function, required: true },
    issueLabel: { type: Function, required: true },
    formatWhen: { type: Function, required: true },
    memorisationUrl: { type: String, default: '/memorisation' },
    taskFocus: { type: Object, default: null },
    runArchiveStudent: { type: Function, default: null },
    runRestoreStudent: { type: Function, default: null },
  },
  emits: ['message-student','back', 'change-section', 'assign-revision', 'mark-reviewed', 'refresh', 'retry', 'edit-task', 'remove', 'clear-focus', 'set-monitor-period', 'open-plans', 'archive-student', 'restore-student', 'prefill-recommendation', 'review-attempt'],
  data() {
    const uid = Math.random().toString(36).slice(2, 9)
    return {
      tabsId: `teacher-profile-tabs-${uid}`,
      panelId: `teacher-profile-panel-${uid}`,
      tabPrefix: `teacher-profile-tab-${uid}`,
      focusTaskId: null,
      unsent: { tasks: false },
      rosterBusy: false,
      rosterError: '',
    }
  },
  computed: {
    studentArchived() {
      return this.profile?.student?.is_archived === true
    },
    sectionRefreshing() {
      return this.profile?.section !== this.section && !this.profile?.sectionPayloads?.[this.section]
    },
    activeTabId() {
      return this.tabs.some((tab) => tab.id === this.section) ? this.tabId(this.section) : undefined
    },
    tabProfile() {
      if (!this.profile) return null
      const payload = this.profile.section === this.section
        ? this.profile.payload
        : (this.profile.sectionPayloads?.[this.section] || this.profile.payload)
      return { ...this.profile, payload }
    },
    profileLearnerFirstName() {
      const name = String(this.profile?.student?.name || '').trim()
      return name.split(/\s+/)[0] || ''
    },
    profileGroupName() {
      const groups = Array.isArray(this.profile?.student?.groups) ? this.profile.student.groups : []
      return groups.map((group) => String(group?.name || '').trim()).filter(Boolean).join(', ')
    },
    profileHifz() {
      return this.profile?.meta?.hifz || null
    },
    profileLearningStatus() {
      return this.profile?.meta?.learning_status || null
    },
    profileLastTeacherAssessment() {
      return this.profile?.meta?.last_teacher_assessment || null
    },
    resolvedFocusTaskId() {
      return this.taskFocus?.taskId || this.focusTaskId
    },
    taskAttentionCount() {
      const tasks = this.profile?.sectionPayloads?.tasks?.assignments
      if (Array.isArray(tasks)) {
        return tasks.filter((item) => {
          const lifecycle = resolveTaskLifecycle(item)
          return lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW
            || lifecycle === TASK_LIFECYCLE.SUBMITTED
            || taskIsOverdue(item)
        }).length
      }
      return Number(this.profile?.meta?.assignments_needs_review || 0) + Number(this.profile?.meta?.assignments_overdue || 0)
    },
  },
  beforeUnmount() {
    setMobileRefreshGuard('teacher-profile-unsent', false)
    setMobileRefreshGuard('teacher-profile-leave-confirm', false)
  },
  watch: {
    unsent: {
      deep: true,
      immediate: true,
      handler(next) {
        setMobileRefreshGuard('teacher-profile-unsent', Boolean(next?.tasks))
      },
    },
    section() {
      this.$nextTick(this.revealActiveTab)
    },
    profile() {
      this.$nextTick(this.revealActiveTab)
    },
  },
  methods: {
    tabCount(id) {
      if (id === 'tasks') return this.taskAttentionCount
      return 0
    },
    openPlanTask(payload) {
      this.focusTaskId = payload?.assignmentId || null
      this.$emit('change-section', 'tasks')
    },
    tabId(id) {
      return `${this.tabPrefix}-${id}`
    },
    onTabKeydown(event, id) {
      const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End']
      if (!keys.includes(event.key)) return
      event.preventDefault()
      const current = this.tabs.findIndex((tab) => tab.id === id)
      if (current < 0) return
      let next = current
      if (event.key === 'ArrowLeft') next = (current - 1 + this.tabs.length) % this.tabs.length
      if (event.key === 'ArrowRight') next = (current + 1) % this.tabs.length
      if (event.key === 'Home') next = 0
      if (event.key === 'End') next = this.tabs.length - 1
      const nextTab = this.tabs[next]
      if (!nextTab) return
      this.selectTab(nextTab.id, true)
    },
    selectTab(id, focus = false) {
      this.$emit('change-section', id)
      this.$nextTick(() => {
        this.revealActiveTab(id)
        if (focus) document.getElementById(this.tabId(id))?.focus({ preventScroll: true })
      })
    },
    revealActiveTab(id = this.section) {
      const strip = this.$refs.tabStrip
      const tab = document.getElementById(this.tabId(id))
      if (!strip || !tab) return
      const container = strip.getBoundingClientRect()
      const target = tab.getBoundingClientRect()
      const inset = 8
      if (target.left < container.left + inset) strip.scrollLeft += target.left - container.left - inset
      else if (target.right > container.right - inset) strip.scrollLeft += target.right - container.right + inset
    },
    async confirmRestore() {
      const studentId = Number(this.profile?.student?.id)
      if (!studentId || this.rosterBusy) return
      this.rosterBusy = true
      try {
        if (typeof this.runRestoreStudent === 'function') {
          await this.runRestoreStudent(studentId)
        } else {
          this.$emit('restore-student', studentId)
        }
      } catch {
        /* Parent composable sets dashboard error state. */
      } finally {
        this.rosterBusy = false
      }
    },
  },
}
</script>
