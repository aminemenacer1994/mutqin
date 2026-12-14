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
              @click="confirmRestore"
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

      <div class="teacher-profile-shortcuts">
        <button type="button" class="btn btn-outline-secondary" @click="$emit('open-plans', profile.student.id)"><i class="bi bi-calendar-week" aria-hidden="true"></i>{{ t('teacher.nav_plans') }}</button>
        <button type="button" class="btn btn-outline-secondary" @click="$emit('message-student', profile.student.id)"><i class="bi bi-chat-dots" aria-hidden="true"></i>{{ t('teacher.messages') }}</button>
      </div>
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
        <div v-if="section === 'progress' && !sectionRefreshing" class="teacher-stack">
            <header class="teacher-student-tasks__head">
              <div class="teacher-student-tasks__intro">
                <h2>{{ t('teacher.tab_progress') }}<BetaTeacherTip section="progress" /></h2>
              </div>
              <button
                v-if="profile.student"
                type="button"
                class="btn btn-outline-secondary btn-sm"
                :aria-expanded="reportsOpen ? 'true' : 'false'"
                @click="reportsOpen = !reportsOpen"
              >
                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                {{ t('teacher.progress_reports_title') }}
              </button>
            </header>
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
              v-if="reportsOpen && profile.student"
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
            :teacher-beta="teacherBeta"
          />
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

    <TeacherConsequentialConfirm
      :open="archiveConfirm"
      size="md"
      :title="t('teacher.student_archive_title')"
      :lead="t('teacher.student_archive_lead')"
      :bullets="archiveEffectLines"
      :footnote="t('teacher.student_archive_safe')"
      :confirm-label="t('teacher.student_archive')"
      :cancel-label="t('teacher.cancel')"
      :destructive="false"
      :busy="rosterBusy"
      @cancel="archiveConfirm = false"
      @close="archiveConfirm = false"
      @confirm="confirmArchive"
    />
  </section>
</template>

<script>
import BetaTeacherTip from './BetaTeacherTip.vue'
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { resolveTaskLifecycle, TASK_LIFECYCLE, taskIsOverdue } from '../../scripts/teacher/taskState'
import TeacherDialog from './TeacherDialog.vue'
import TeacherConsequentialConfirm from '../shared/TeacherConsequentialConfirm.vue'
import TeacherEmpty from './TeacherEmpty.vue'
import TeacherStudentProfileAi from './profile/TeacherStudentProfileAi.vue'
import TeacherStudentProfileAttendance from './profile/TeacherStudentProfileAttendance.vue'
import TeacherStudentProfileDetails from './profile/TeacherStudentProfileDetails.vue'
import TeacherStudentProfileReports from './profile/TeacherStudentProfileReports.vue'
import TeacherStudentProfileTasks from './profile/TeacherStudentProfileTasks.vue'
import TeacherWorkspaceSkeleton from './TeacherWorkspaceSkeleton.vue'
import { setMobileRefreshGuard } from '../../scripts/mobile/mobileRefreshGuards'

export default {
  name: 'TeacherStudentProfileSection',
  components: { BetaTeacherTip,
    ProfileAvatar,
    TeacherDialog,
    TeacherConsequentialConfirm,
    TeacherEmpty,
    TeacherStudentProfileAi,
    TeacherStudentProfileAttendance,
    TeacherStudentProfileDetails,
    TeacherStudentProfileReports,
    TeacherStudentProfileTasks,
    TeacherWorkspaceSkeleton,
  },
  mixins: [i18nMixin],
  props: {
    teacherBeta: { type: Boolean, default: false },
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
    runArchiveStudent: { type: Function, default: null },
    runRestoreStudent: { type: Function, default: null },
  },
  emits: ['message-student','back', 'change-section', 'assign-revision', 'mark-reviewed', 'refresh', 'edit-task', 'remove', 'clear-focus', 'set-monitor-period', 'open-plans', 'archive-student', 'restore-student', 'prefill-recommendation'],
  data() {
    const uid = Math.random().toString(36).slice(2, 9)
    return {
      tabsId: `teacher-profile-tabs-${uid}`,
      panelId: `teacher-profile-panel-${uid}`,
      tabPrefix: `teacher-profile-tab-${uid}`,
      leaveConfirm: false,
      focusTaskId: null,
      unsent: { tasks: false },
      reportsOpen: false,
      menuOpen: false,
      archiveConfirm: false,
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
  },
  mounted() {
    document.addEventListener('click', this.closeMenu)
  },
  beforeUnmount() {
    document.removeEventListener('click', this.closeMenu)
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
    leaveConfirm(open) {
      setMobileRefreshGuard('teacher-profile-leave-confirm', Boolean(open))
    },
    section() {
      this.menuOpen = false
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
    requestBack() {
      if (this.unsent.tasks) {
        this.leaveConfirm = true
        return
      }
      this.$emit('back')
    },
    confirmLeave() {
      this.leaveConfirm = false
      this.unsent = { tasks: false }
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
    openArchiveConfirm() {
      this.archiveConfirm = true
    },
    async confirmArchive() {
      const studentId = Number(this.profile?.student?.id)
      if (!studentId || this.rosterBusy) return
      this.rosterBusy = true
      this.rosterError = ''
      try {
        if (typeof this.runArchiveStudent === 'function') {
          await this.runArchiveStudent(studentId)
        } else {
          this.$emit('archive-student', studentId)
        }
        this.archiveConfirm = false
      } catch {
        /* Parent composable sets dashboard error state. */
      } finally {
        this.rosterBusy = false
      }
    },
    async confirmRestore() {
      const studentId = Number(this.profile?.student?.id)
      if (!studentId || this.rosterBusy) return
      this.menuOpen = false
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
