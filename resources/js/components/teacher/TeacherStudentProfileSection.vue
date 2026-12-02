<template>
  <section class="teacher-stack teacher-profile">
    <TeacherWorkspaceSkeleton v-if="loading" variant="profile" />

    <template v-else-if="profile">
      <header class="card teacher-profile-hero teacher-profile-hero--compact">
        <div class="card-body teacher-profile-hero__body">
          <div class="teacher-profile-hero__identity">
            <ProfileAvatar
              class="teacher-profile-hero__avatar"
              :name="profile.student.name"
              :email="profile.student.email"
              :avatar-url="profile.student.avatar_url"
              :initials="profile.student.avatar_initials"
              size="lg"
            />
            <div class="teacher-profile-hero__copy">
              <button type="button" class="teacher-profile-hero__back" @click="requestBack">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> {{ t('teacher.back_to_students') }}
              </button>
              <h2>{{ profile.student.name }}</h2>
              <p class="teacher-profile-hero__line">
                <span v-if="headerCategory">{{ headerCategory }}</span>
                <span v-if="headerClass">{{ headerClass }}</span>
                <span>{{ studentArchived ? t('teacher.profile_status_archived') : t('teacher.profile_status_active') }}</span>
              </p>
            </div>
          </div>
          <div class="teacher-profile-hero__actions">
            <button
              v-if="studentArchived"
              type="button"
              class="btn btn-primary btn-sm teacher-profile-hero__assign"
              :disabled="rosterBusy"
              @click="openRestoreConfirm"
            >
              <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
              {{ t('teacher.student_restore') }}
            </button>
            <button
              v-else
              type="button"
              class="btn btn-primary btn-sm teacher-profile-hero__assign"
              @click="$emit('assign-revision', profile.student)"
            >
              <i class="bi bi-journal-plus" aria-hidden="true"></i>
              {{ t('teacher.profile_assign_homework') }}
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" @click="openMessages()">
              <i class="bi bi-chat-dots" aria-hidden="true"></i>
              {{ t('teacher.profile_message') }}
              <span v-if="messageAttentionCount" class="teacher-nav__badge">{{ messageAttentionCount }}</span>
            </button>
            <div class="teacher-plan-menu teacher-profile-hero__more">
              <button
                type="button"
                class="teacher-plan-menu__toggle"
                :aria-label="t('teacher.profile_more_actions')"
                :aria-expanded="menuOpen ? 'true' : 'false'"
                @click.stop="menuOpen = !menuOpen"
              >
                <i class="bi bi-three-dots" aria-hidden="true"></i>
              </button>
              <div v-if="menuOpen" class="teacher-plan-menu__list teacher-plan-menu__list--actions" role="menu">
                <button type="button" class="teacher-plan-menu__action" role="menuitem" @click="downloadReport">
                  <i class="bi bi-download" aria-hidden="true"></i>
                  <span>{{ t('teacher.profile_download_report') }}</span>
                </button>
                <button v-if="!studentArchived" type="button" class="teacher-plan-menu__action is-danger" role="menuitem" :disabled="rosterBusy" @click="menuOpen = false; openArchiveConfirm()">
                  <i class="bi bi-archive" aria-hidden="true"></i>
                  <span>{{ t('teacher.student_archive') }}</span>
                </button>
              </div>
            </div>
          </div>
          <p v-if="studentArchived" class="teacher-profile-hero__archive-note mb-0" role="status">{{ t('teacher.student_archived_badge') }}</p>
        </div>
      </header>

      <div
        :id="tabsId"
        ref="tabStrip"
        class="nav nav-tabs teacher-tabs teacher-tabs--scroll"
        role="tablist"
        :aria-label="t('teacher.nav_students')"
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
        <TeacherStudentProfileOverview
          v-if="section === 'overview' && !sectionRefreshing"
          :profile="tabProfile"
          :format-when="formatWhen"
          @assign-revision="$emit('assign-revision', $event)"
          @change-section="selectTab"
          @open-plans="$emit('open-plans', $event)"
          @prefill-recommendation="$emit('prefill-recommendation', $event)"
        />
        <KeepAlive>
          <TeacherStudentProfileTasks
            v-if="section === 'tasks'"
            key="student-tasks"
            :profile="tabProfile"
            :format-when="formatWhen"
            :focus-task-id="resolvedFocusTaskId"
            :initial-filter="taskFocus && taskFocus.filter ? taskFocus.filter : ''"
            :ready="!sectionRefreshing"
            :return-to-messages="messageReturn"
            @assign-revision="$emit('assign-revision', $event)"
            @refresh="$emit('refresh')"
            @edit-task="$emit('edit-task', $event)"
            @open-messages="openMessages"
            @open-plan="$emit('open-plans', profile.student && profile.student.id)"
            @return-to-messages="returnToMessages"
            @unsent-change="unsent.tasks = $event"
          />
        </KeepAlive>
        <div v-if="section === 'progress' && !sectionRefreshing" class="teacher-stack">
            <TeacherStudentProfileAi
              :profile="tabProfile"
              :issue-label="issueLabel"
              :format-when="formatWhen"
              :focus-attempt-id="taskFocus && taskFocus.attemptId ? taskFocus.attemptId : null"
              @assign-revision="$emit('assign-revision', $event)"
              @clear-focus="$emit('clear-focus')"
              @reviewed="$emit('refresh')"
            />
            <TeacherStudentProfileReports
              v-if="profile.student"
              :student-id="Number(profile.student.id)"
            />
          </div>
          <TeacherStudentProfileAttendance
            v-if="section === 'attendance' && !sectionRefreshing"
            :profile="tabProfile"
            :format-when="formatWhen"
          />
          <TeacherStudentProfileDetails
            v-if="section === 'details' && !sectionRefreshing"
            :profile="profile"
            :format-when="formatWhen"
          />
          <KeepAlive>
          <div v-if="section === 'messages'" key="student-messages" class="teacher-stack teacher-messages-inbox">
            <button type="button" class="btn btn-outline-secondary btn-sm" @click="selectTab(returnSection)">{{ t('teacher.profile_messages_back') }}</button>
            <div class="teacher-messages-desk__tabs teacher-profile-messages__tabs" role="tablist" :aria-label="t('teacher.messages')">
              <button
                type="button"
                role="tab"
                class="teacher-messages-desk__tab"
                :class="{ 'is-active': messageSubTab === 'student' }"
                :aria-selected="messageSubTab === 'student' ? 'true' : 'false'"
                @click="messageSubTab = 'student'"
              >
                {{ t('teacher.messages_tab_students') }}
                <span v-if="messageUnread" class="teacher-nav__badge">{{ messageUnread }}</span>
              </button>
              <button
                type="button"
                role="tab"
                class="teacher-messages-desk__tab"
                :class="{ 'is-active': messageSubTab === 'parent' }"
                :aria-selected="messageSubTab === 'parent' ? 'true' : 'false'"
                @click="messageSubTab = 'parent'"
              >
                {{ t('teacher.messages_tab_parents') }}
              </button>
            </div>
            <TeacherStudentProfileMessages
              v-show="messageSubTab === 'student'"
              :profile="tabProfile"
              :format-when="formatWhen"
              :task-context="messageContext"
              embedded-in-tabs
              @open-task="openTask"
              @open-tasks="selectTab('tasks')"
              @open-recitations="selectTab('progress')"
              @clear-context="messageContext = null"
              @unsent-change="unsent.messages = $event"
              @unread-change="messageUnread = $event"
              @marked-read="$emit('refresh')"
              @sent="$emit('refresh')"
            />
            <TeacherStudentGuardianThreads
              v-if="messageSubTab === 'parent' && tabProfile && tabProfile.student && tabProfile.student.id"
              :student-id="Number(tabProfile.student.id)"
              :student-name="tabProfile.student.name || ''"
              embedded-in-tabs
            />
          </div>
          </KeepAlive>
      </div>
    </template>

    <TeacherEmpty v-else :message="t('teacher.student_unavailable')" />

    <TeacherDialog
      :open="leaveConfirm"
      size="sm"
      :title="t('teacher.unsaved_changes')"
      :close-label="t('teacher.close')"
      @close="leaveConfirm = false"
    >
      <p class="mb-0">{{ t('teacher.leave_unsaved') }}</p>
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" @click="leaveConfirm = false">{{ t('teacher.keep_editing') }}</button>
        <button type="button" class="btn btn-danger" @click="confirmLeave">{{ t('teacher.leave_anyway') }}</button>
      </template>
    </TeacherDialog>

    <TeacherDialog
      :open="archiveConfirm"
      size="md"
      :title="t('teacher.student_archive_title')"
      :close-label="t('teacher.close')"
      :busy="rosterBusy"
      @close="archiveConfirm = false"
    >
      <p class="mb-2">{{ t('teacher.student_archive_lead') }}</p>
      <ul class="teacher-student-archive-effects mb-2">
        <li v-for="(line, index) in archiveEffectLines" :key="`archive-effect-${index}`">{{ line }}</li>
      </ul>
      <p class="mb-0 text-body-secondary">{{ t('teacher.student_archive_safe') }}</p>
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" :disabled="rosterBusy" @click="archiveConfirm = false">{{ t('teacher.cancel') }}</button>
        <button type="button" class="btn btn-primary" :disabled="rosterBusy" @click="confirmArchive">{{ t('teacher.student_archive') }}</button>
      </template>
    </TeacherDialog>

    <TeacherDialog
      :open="restoreConfirm"
      size="sm"
      :title="t('teacher.student_restore_title')"
      :close-label="t('teacher.close')"
      :busy="rosterBusy"
      @close="restoreConfirm = false"
    >
      <p class="mb-0">{{ t('teacher.student_restore_confirm') }}</p>
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" :disabled="rosterBusy" @click="restoreConfirm = false">{{ t('teacher.cancel') }}</button>
        <button type="button" class="btn btn-primary" :disabled="rosterBusy" @click="confirmRestore">{{ t('teacher.student_restore') }}</button>
      </template>
    </TeacherDialog>

    <TeacherDialog
      :open="Boolean(reviewConfirm)"
      size="sm"
      :title="t('teacher.mark_reviewed')"
      :close-label="t('teacher.close')"
      @close="closeReviewConfirm"
    >
      <p class="mb-0">{{ t('teacher.mark_reviewed_confirm') }}</p>
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" @click="closeReviewConfirm">{{ t('teacher.cancel') }}</button>
        <button type="button" class="btn btn-primary" @click="confirmReview">{{ t('teacher.mark_reviewed') }}</button>
      </template>
    </TeacherDialog>
  </section>
</template>

<script>
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { learningApi } from '../../scripts/api/learning'
import { resolveTaskLifecycle, TASK_LIFECYCLE, taskIsOverdue } from '../../scripts/teacher/taskState'
import TeacherDialog from './TeacherDialog.vue'
import TeacherEmpty from './TeacherEmpty.vue'
import TeacherStudentProfileAi from './profile/TeacherStudentProfileAi.vue'
import TeacherStudentProfileAttendance from './profile/TeacherStudentProfileAttendance.vue'
import TeacherStudentProfileDetails from './profile/TeacherStudentProfileDetails.vue'
import TeacherStudentProfileMessages from './profile/TeacherStudentProfileMessages.vue'
import TeacherStudentProfileOverview from './profile/TeacherStudentProfileOverview.vue'
import TeacherStudentProfileReports from './profile/TeacherStudentProfileReports.vue'
import TeacherStudentProfileTasks from './profile/TeacherStudentProfileTasks.vue'
import TeacherStudentGuardianThreads from './profile/TeacherStudentGuardianThreads.vue'
import TeacherWorkspaceSkeleton from './TeacherWorkspaceSkeleton.vue'

export default {
  name: 'TeacherStudentProfileSection',
  components: {
    ProfileAvatar,
    TeacherDialog,
    TeacherEmpty,
    TeacherStudentProfileAi,
    TeacherStudentProfileAttendance,
    TeacherStudentProfileDetails,
    TeacherStudentProfileMessages,
    TeacherStudentProfileOverview,
    TeacherStudentProfileReports,
    TeacherStudentProfileTasks,
    TeacherStudentGuardianThreads,
    TeacherWorkspaceSkeleton,
  },
  mixins: [i18nMixin],
  props: {
    profile: { type: Object, default: null },
    section: { type: String, required: true },
    learningSubview: { type: String, default: 'memorisation' },
    tabs: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    metric: { type: Function, required: true },
    practiceTime: { type: String, required: true },
    comparisons: { type: Array, default: () => [] },
    studentInitial: { type: Function, required: true },
    sessionLabel: { type: Function, required: true },
    issueLabel: { type: Function, required: true },
    formatWhen: { type: Function, required: true },
    memorisationUrl: { type: String, default: '/memorisation' },
    taskFocus: { type: Object, default: null },
  },
  emits: ['back', 'change-section', 'assign-revision', 'mark-reviewed', 'refresh', 'edit-task', 'clear-focus', 'set-monitor-period', 'open-plans', 'archive-student', 'restore-student', 'prefill-recommendation'],
  data() {
    const uid = Math.random().toString(36).slice(2, 9)
    return {
      tabsId: `teacher-profile-tabs-${uid}`,
      panelId: `teacher-profile-panel-${uid}`,
      tabPrefix: `teacher-profile-tab-${uid}`,
      reviewConfirm: null,
      leaveConfirm: false,
      focusTaskId: null,
      messageContext: null,
      messageReturn: false,
      unsent: { tasks: false, messages: false },
      messageUnread: null,
      messageSubTab: 'student',
      returnSection: 'overview',
      menuOpen: false,
      archiveConfirm: false,
      restoreConfirm: false,
      rosterBusy: false,
      rosterError: '',
    }
  },
  computed: {
    studentArchived() {
      return this.profile?.student?.is_archived === true
    },
    archiveEffectLines() {
      const raw = this.t('teacher.student_archive_effects')
      return String(raw).split('\n').map((line) => line.trim()).filter(Boolean)
    },
    sectionRefreshing() {
      return this.profile?.section !== this.section && !this.profile?.sectionPayloads?.[this.section]
    },
    activeTabId() {
      return this.tabs.some((tab) => tab.id === this.section) ? this.tabId(this.section) : undefined
    },
    headerClass() {
      return (this.profile?.student?.groups || []).map((group) => group.name).filter(Boolean).join(', ')
    },
    headerCategory() {
      const lesson = this.profile?.meta?.hifz?.lessons?.next || this.profile?.meta?.hifz?.next || null
      return this.categoryLabel(lesson?.hifz_category || lesson?.activity)
    },
    tabProfile() {
      if (!this.profile) return null
      const payload = this.profile.section === this.section
        ? this.profile.payload
        : (this.profile.sectionPayloads?.[this.section] || this.profile.payload)
      return { ...this.profile, payload }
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
    messageAttentionCount() {
      if (this.messageUnread !== null) return this.messageUnread
      const messages = this.profile?.sectionPayloads?.messages?.messages
      if (Array.isArray(messages)) {
        return messages.filter((message) => message?.unread && message?.sender !== 'teacher').length
      }
      return Number(this.profile?.meta?.unread_messages || 0)
    },
  },
  mounted() {
    document.addEventListener('click', this.closeMenu)
  },
  beforeUnmount() {
    document.removeEventListener('click', this.closeMenu)
  },
  watch: {
    section(next) {
      this.menuOpen = false
      if (next === 'messages') this.messageSubTab = 'student'
      this.$nextTick(this.revealActiveTab)
    },
    profile(next, previous) {
      if (next?.student?.id !== previous?.student?.id) {
        this.messageUnread = null
        this.messageSubTab = 'student'
      }
      this.$nextTick(this.revealActiveTab)
    },
  },
  methods: {
    tabCount(id) {
      if (id === 'tasks') return this.taskAttentionCount
      if (id === 'messages') return this.messageAttentionCount
      return 0
    },
    requestBack() {
      if (this.unsent.tasks || this.unsent.messages) {
        this.leaveConfirm = true
        return
      }
      this.$emit('back')
    },
    confirmLeave() {
      this.leaveConfirm = false
      this.unsent = { tasks: false, messages: false }
      this.$emit('back')
    },
    closeMenu() {
      this.menuOpen = false
    },
    categoryLabel(value) {
      if (!value) return ''
      const hifz = this.t(`teacher.hifz_${value}`)
      if (hifz && hifz !== `teacher.hifz_${value}`) return hifz
      const activity = this.t(`teacher.activity_${value}`)
      if (activity && activity !== `teacher.activity_${value}`) return activity
      return ''
    },
    async downloadReport() {
      this.menuOpen = false
      const studentId = Number(this.profile?.student?.id)
      if (!studentId) return
      try {
        const data = await learningApi.getTeacherStudentProgressReports(studentId)
        const reports = Array.isArray(data?.reports) ? data.reports : []
        const ready = reports.find((row) => row.status === 'approved' || row.status === 'shared') || reports[0]
        if (ready?.id) {
          window.location.assign(`/api/teacher/progress-reports/${ready.id}/download`)
          return
        }
      } catch {
        /* Progress is where a report is prepared. */
      }
      this.selectTab('progress')
    },
    openMessages(context) {
      if (this.section !== 'messages' && this.tabs.some((tab) => tab.id === this.section)) {
        this.returnSection = this.section
      }
      this.messageContext = context?.title ? context : null
      this.selectTab('messages')
    },
    openTask(context) {
      const fromMessages = this.section === 'messages'
      this.$emit('clear-focus')
      const id = context?.recipientId || context?.assignmentId || null
      this.focusTaskId = null
      this.$nextTick(() => { this.focusTaskId = id })
      this.selectTab('tasks')
      this.messageReturn = fromMessages
    },
    returnToMessages() {
      this.messageReturn = false
      this.selectTab('messages')
    },
    openReviewConfirm(payload) { this.reviewConfirm = payload },
    closeReviewConfirm() { this.reviewConfirm = null },
    confirmReview() {
      if (!this.reviewConfirm) return
      this.$emit('mark-reviewed', this.reviewConfirm)
      this.reviewConfirm = null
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
      if (id !== 'tasks') this.messageReturn = false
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
    openArchiveConfirm() {
      this.archiveConfirm = true
    },
    openRestoreConfirm() {
      this.restoreConfirm = true
    },
    async confirmArchive() {
      const studentId = Number(this.profile?.student?.id)
      if (!studentId || this.rosterBusy) return
      this.rosterBusy = true
      try {
        this.$emit('archive-student', studentId)
        this.archiveConfirm = false
      } finally {
        this.rosterBusy = false
      }
    },
    async confirmRestore() {
      const studentId = Number(this.profile?.student?.id)
      if (!studentId || this.rosterBusy) return
      this.rosterBusy = true
      try {
        this.$emit('restore-student', studentId)
        this.restoreConfirm = false
      } finally {
        this.rosterBusy = false
      }
    },
  },
}
</script>
