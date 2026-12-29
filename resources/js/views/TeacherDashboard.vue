<template>
  <div
    v-if="featuresEnabled && !sessionExpired"
    class="user-dashboard teacher-dashboard"
    :class="teacherViewport === 'mobile' ? 'teacher-dashboard--mobile' : 'teacher-dashboard--desktop'"
    data-teacher-ui="2026-11-15-unified-workspace"
    data-platform-shell="teacher"
    :data-teacher-viewport="teacherViewport"
    tabindex="-1"
  >
    <div class="container user-dashboard__shell teacher-dashboard__shell">
        <div class="teacher-dashboard__layout">
          <TeacherNav
            variant="desktop"
            :items="teacherNavItems"
            :admin-items="teacherVisibleAdminNav()"
            :counts="deskCounts"
            :badges="navBadges"
            :active-view="view"
            :show-account="true"
            :show-feedback="teacherBeta"
            :logout-url="auth.logout_url || ''"
            :csrf-token="auth.csrf_token || ''"
            :spotlight-nav="tourSpotlight"
            style="--dash-delay: 40ms"
            @select="openView"
          />

          <div class="teacher-dashboard__main dash-reveal" data-mobile-ptr-root style="--dash-delay: 80ms">
            <TeacherAssignmentSuggestion
              v-if="reviewSuggestion && !suggestionPinned && !assignmentFormOpen"
              class="teacher-suggestion--page"
              :suggestion="reviewSuggestion"
              :busy="reviewSuggestionBusy"
              :error="reviewSuggestionError"
              @use="beginSuggestedAssignment(reviewSuggestion, 'use')"
              @edit="beginSuggestedAssignment(reviewSuggestion, 'edit')"
              @dismiss="dismissSuggestedAssignment(reviewSuggestion)"
            />

              <div class="teacher-view-stage">
            <div v-if="paneMounted('overview')" v-show="paneVisible('overview')" class="teacher-overview-pane">
            <NetworkFallback
              v-if="error && !overview"
              class="teacher-overview-error"
              :kind="failureKind"
              :description="overviewError"
              :show-home="false"
              :fill="false"
              compact
              size="sm"
              :auto-retry-on-reconnect="false"
              @retry="loadOverview"
            />

            <TeacherHero
              :first-name="firstName"
              :teacher-beta="teacherBeta"
              :ai-usage="auth?.ai_recite_usage || null"
              :organisation-name="overview?.teacher?.organisation?.name || ''"
              :student-count="Number(overview?.kpis?.authorised_students || 0)"
              :support-count="Number(overview?.kpis?.needs_attention || 0)"
              @open-students="openView('students')"
              @open-attention="openStudentsFromKpi('attention')"
              @create-assignment="startAssignment"
              @open-attendance="openView('attendance')"
            />
            <BetaTeacherChecklist
              v-if="overview && showGettingStarted"
              :initial="gettingStarted"
              @navigate="openChecklistStep"
            />

            <TeacherWorkspaceSkeleton
              v-if="loading && !overview && !error && !sessionExpired"
              variant="overview"
              label-key="teacher.loading"
            />

            <TeacherOverviewSection
              v-if="overview"
              :overview="teacherBeta ? { ...overview, guidance: null } : overview"
              :kpi-cards="kpiCards"
              :attention-preview="attentionPreview"
              :format-when="formatWhen"
              @open-student="openStudent"
              @select-kpi="openStudentsFromKpi"
              @assign-revision="openAssignRevision"
              @open-assignments="openAssignments"
              @open-plans="openPlans"
              @open-attendance="openView('attendance')"
              @open-messages="openView('messages')"
              @create-assignment="startAssignment"
              @import-students="openStudentImport()"
              @open-settings="openView('settings')"
              @review-recitation="reviewRecitation"
              @review-homework="openHomeworkReview"
              @dismiss-guidance="dismissGuidance"
              @filter-progress="openStudentsByProgressJudgement"
            />
            </div>

            <TeacherStudentsSection
              v-if="paneMounted('students')"
              v-show="paneVisible('students')"
              :filters="filters"
              :groups="teacherGroups"
              :students="students"
              :meta="studentMeta"
              :loading="studentsLoading || !studentsLoaded"
              :refreshing="studentsRefreshing"
              :loading-more="studentsLoadingMore"
              :format-when="formatWhen"
              :directory-students="directoryStudents"
              :hide-import="false"
              @update:filters="updateFilters"
              @search="loadStudents(1, false, { soft: true })"
              @queue-search="queueStudentSearch"
              @page="loadStudents"
              @open-student="(id, section) => openStudent(id, section || 'tasks')"
              @add-student="studentAddOpen = true; loadTeacherGroups()"
              @assign-selected="beginAssignStudents"
              @assign-revision="openAssignRevision"
              @import-students="openStudentImport"
              @open-messages="openView('messages')"
              @restore-student="onRestoreStudent"
            />

            <TeacherPlansView v-if="view === 'plans'" :initial-student-id="plansStudentId" />

            <TeacherAttendanceSection v-if="view === 'attendance' && isMobileShell" :refresh-key="rosterRefreshKey" />

            <TeacherMessagesSection
              v-if="paneMounted('messages')"
              v-show="paneVisible('messages')"
              :students="assignmentRoster.length ? assignmentRoster : students"
              :loading="studentsLoading || !studentsLoaded"
              :format-when="formatWhen"
              :teacher-beta="teacherBeta"
              :initial-student-id="messageStudentId"
              @focus-change="focusedConversation = $event"
            />

            <TeacherStudentProfileSection
              v-if="view === 'student'"
              :teacher-beta="teacherBeta"
              :viewer-time-zone="overview?.teacher?.viewer_timezone || ''"
              :profile="profile"
              :section="profileSection"
              :learning-subview="profileLearningSubview"
              :task-focus="profileFocus"
              :tabs="teacherProfileTabs"
              :loading="profileLoading"
              :error="formError"
              :metric="metric"
              :practice-time="practiceTime"
              :comparisons="comparisons"
              :student-initial="studentInitial"
              :session-label="sessionLabel"
              :issue-label="issueLabel"
              :format-when="formatWhen"
              :memorisation-url="memorisationUrl"
              @message-student="messageStudentId = $event; openView('messages')"
              @back="openView('students')"
              @change-section="onProfileSection"
              @clear-focus="profileFocus = null"
              @assign-revision="openAssignRevision"
              @mark-reviewed="markReviewReviewed"
              @refresh="refreshStudentProfile"
              @retry="retryProfileLoad"
              @set-monitor-period="setMonitorPeriod"
              @edit-task="beginEditStudentTask"
              @remove="removeAssignment"
              @open-plans="openPlans"
              :run-archive-student="onArchiveStudent"
              :run-restore-student="onRestoreStudent"
              @prefill-recommendation="prefillRevisionRecommendation"
              @review-attempt="reviewProgressAttempt"
            />

            <TeacherAssignmentsSection
              v-if="paneMounted('assignments')"
              v-show="paneVisible('assignments')"
              :viewer-timezone="overview?.teacher?.viewer_timezone || ''"
              :form="assignment"
              :form-open="assignmentFormOpen"
              :editing="Boolean(editingAssignmentId)"
              :saving="assignmentSaving"
              :success="formSuccess"
              :error="formError"
              :rows="assignmentRows"
              :initial-status-filter="assignmentEntryFilter"
              :loading="assignmentsLoading || !assignmentsSettled"
              :students="assignmentRoster.length ? assignmentRoster : students"
              :surahs="surahs"
              :on-send-message="sendTeacherMessage"
              @update:form="assignment = $event"
              @update:form-open="assignmentFormOpen = $event"
              @new="beginCreateAssignment"
              @edit="beginEditAssignment"
              @save="saveAssignment"
              @remove="removeAssignment"
              @refresh="refreshAssignments"
              @open-student="openStudent"
              @import-students="openStudentImport()"
            />

            <div v-if="paneMounted('settings')" v-show="paneVisible('settings')">
            <TeacherSettingsSection
              :teacher="overview?.teacher"
              :teacher-beta="teacherBeta"
              :teacher-name="overview?.teacher?.name || firstName"
              :student-initial="studentInitial"
              :profile-url="profileUrl"
              :groups="teacherGroups"
              @export="exportStudentProgress"
              @refresh-classes="loadTeacherGroups"
              @navigate="openView"
            />
            </div>
              </div>
          </div>
        </div>

        <TeacherNav
          v-show="!assignmentFormOpen && !focusedConversation && !studentAddOpen && !studentImportOpen"
          variant="mobile"
          :items="teacherMobilePrimary"
          :admin-items="[]"
          admin-label-key="teacher.nav_more"
          admin-icon="bi bi-person"
          :counts="deskCounts"
          :badges="navBadges"
          :active-view="view"
          :show-account="false"
          :show-feedback="teacherBeta"
          :logout-url="auth.logout_url || ''"
          :csrf-token="auth.csrf_token || ''"
          :spotlight-nav="tourSpotlight"
          @select="openView"
        />

        <TeacherAddStudent
          :open="studentAddOpen"
          :teacher-id="auth?.id"
          :practice-emails="teacherBeta && auth?.beta_real_student_imports === false"
          :groups="teacherGroups.filter(group => group.teaches !== false)"
          @close="studentAddOpen = false"
          @created="onStudentImportFinished"
          @import="openStudentImport"
        />
        <TeacherStudentImportWizard
          :open="studentImportOpen"
          :groups="teacherGroups"
          :default-group-id="defaultImportGroupId"
          :resume-batch-id="studentImportResumeId"
          @close="closeStudentImport"
          @finished="onStudentImportFinished"
          @view-students="openView('students')"
        />

        <TeacherTaskSheet
          :open="assignmentFormOpen"
          :editing="Boolean(editingAssignmentId)"
          :form="assignment"
          :saving="assignmentSaving"
          :error="formError"
          :students="assignmentRoster.length ? assignmentRoster : students"
          :surahs="surahs"
          :memorisation-url="memorisationUrl"
          :entry-focus="assignmentEntryFocus"
          :suggestion-note="assignmentSuggestionNote"
          :viewer-timezone="overview?.teacher?.viewer_timezone || ''"
          @close="closeAssignmentForm"
          @submit="saveAssignment"
          @update:form="assignment = $event"
        />
        <TeacherWorkspaceTour
          v-if="teacherBeta"
          :key="tourRun"
          :open="tourOpen"
          :view="view"
          :initial-step="tourStep"
          @go="openView"
          @close="closeTour"
          @saved="tourState = $event.tour"
          @spotlight="tourSpotlight = $event"
        />
    </div>
  </div>
<main v-else-if="!featuresEnabled" class="teacher-sign-in-state" role="alert">
  <h1>{{ t('common.status.bootErrorTitle') }}</h1>
  <p class="teacher-sign-in-state__lead">{{ t('common.status.bootErrorDesc') }}</p>
  <button type="button" class="btn btn-primary" @click="reloadWorkspace">{{ t('common.status.retry') }}</button>
</main>
<TeacherSignInState v-if="sessionExpired" />
</template>

<script>
import { http } from '../scripts/api/learning'
import { pushAppToast } from '../utils/appToast'
import { useI18n } from 'vue-i18n'
import { computed, onMounted, onUnmounted, provide, ref, watch } from 'vue'
import { installMobileWorkspaceRefresh } from '../scripts/mobile/mobileWorkspaceRefresh'
import {
  runTeacherMobileRefresh,
  syncTeacherMobileRefreshGuards,
  teacherMobileRefreshBlocked,
} from '../scripts/mobile/teacherMobileRefresh'
import NetworkFallback from '../components/NetworkFallback.vue'
import TeacherAttendanceSection from '../components/teacher/TeacherAttendanceSection.vue'
import TeacherMessagesSection from '../components/teacher/TeacherMessagesSection.vue'
import TeacherAssignmentSuggestion from '../components/teacher/TeacherAssignmentSuggestion.vue'
import TeacherAssignmentsSection from '../components/teacher/TeacherAssignmentsSection.vue'
import TeacherPlansView from '../components/teacher/TeacherPlansView.vue'
import TeacherAddStudent from '../components/teacher/TeacherAddStudent.vue'
import BetaTeacherChecklist from '../components/teacher/BetaTeacherChecklist.vue'
import TeacherHero from '../components/teacher/TeacherHero.vue'
import TeacherNav from '../components/teacher/TeacherNav.vue'
import TeacherOverviewSection from '../components/teacher/TeacherOverviewSection.vue'
import TeacherSettingsSection from '../components/teacher/TeacherSettingsSection.vue'
import TeacherStudentProfileSection from '../components/teacher/TeacherStudentProfileSection.vue'
import TeacherStudentImportWizard from '../components/teacher/TeacherStudentImportWizard.vue'
import TeacherStudentsSection from '../components/teacher/TeacherStudentsSection.vue'
import TeacherSignInState from '../components/teacher/TeacherSignInState.vue'
import TeacherWorkspaceSkeleton from '../components/teacher/TeacherWorkspaceSkeleton.vue'
import TeacherTaskSheet from '../components/teacher/TeacherTaskSheet.vue'
import { useTeacherDashboard } from '../scripts/composables/useTeacherDashboard'
import { startVisiblePoll } from '../scripts/teacher/pollWhenVisible'
import { TEACHER_NAV, teacherMobileMoreNav, teacherMobilePrimaryNav, teacherProfileTabsForViewport, teacherVisibleAdminNav } from '../scripts/teacher/constants'
import { teacherDeskCounts } from '../scripts/teacher/formatters'
import { teacherAssignmentsNavCount } from '../scripts/teacher/taskState'
import { useTeacherViewport } from '../scripts/teacher/viewport'
import { createResourceCache } from '../scripts/navigation/resourceCache'
import TeacherWorkspaceTour from '../components/teacher/TeacherWorkspaceTour.vue'
import { resumeTeacherTourStep } from '../scripts/teacher/workspaceTour'
import { markTeacherSessionExpiredUi } from '../scripts/teacher/sessionExpiredUi'

export default {
  name: 'TeacherDashboard',
  components: {
    TeacherWorkspaceTour,
    NetworkFallback,
    TeacherAttendanceSection,
    TeacherMessagesSection,
    TeacherAssignmentSuggestion,
    TeacherAssignmentsSection,
    TeacherPlansView,
    TeacherAddStudent,
    BetaTeacherChecklist,
    TeacherHero,
    TeacherNav,
    TeacherOverviewSection,
    TeacherSettingsSection,
    TeacherStudentProfileSection,
    TeacherStudentImportWizard,
    TeacherStudentsSection,
    TeacherTaskSheet,
    TeacherWorkspaceSkeleton,
    TeacherSignInState,
  },
  props: {
    auth: { type: Object, default: () => ({}) },
  },
  setup(props) {
    const teacherBeta = computed(() => Boolean(props.auth?.teacher_beta))
    const memorisationUrl = computed(() => {
      const url = props.auth?.memorisation_url
      if (typeof url === 'string' && url.trim() !== '') return url
      return teacherBeta.value ? '' : '/memorisation'
    })
    const { t } = useI18n()
    const dismissed = ref(props.auth?.beta_onboarding?.dismissed || [])
    if (teacherBeta.value) provide('betaTeacherGuidance', {
      dismissed,
      async dismiss(section) {
        const { data } = await http.patch('/teacher/onboarding', { action: 'dismiss', section })
        dismissed.value = data.state.dismissed
      },
    })
    const dashboard = useTeacherDashboard(props.auth)
    // Snapshots belong to this authenticated workspace, never browser storage.
    // Components still unmount normally, releasing dialogs and microphone tracks.
    const sectionSnapshots = createResourceCache(Infinity)
    provide('teacherWorkspaceState', {
      read: (key) => dashboard.sessionExpired.value ? null : sectionSnapshots.read(key),
      write: (key, value) => { if (!dashboard.sessionExpired.value) sectionSnapshots.write(key, value) },
      invalidate: (key = '') => sectionSnapshots.invalidate(key),
    })
    const { isMobileShell, viewport: teacherViewport } = useTeacherViewport()
    provide('teacherIsMobileShell', isMobileShell)
    const deskCounts = computed(() => teacherDeskCounts(dashboard.overview.value))
    const navBadges = computed(() => {
      const badges = {
        messages: Number(deskCounts.value.unread || 0),
      }
      const assignments = teacherAssignmentsNavCount(
        deskCounts.value,
        dashboard.assignmentRows.value,
        dashboard.assignmentsSnapshotReady.value,
      )
      if (assignments > 0) badges.assignments = assignments
      return badges
    })
    const tourOpen = ref(false)
    const tourStep = ref(0)
    const tourRun = ref(0)
    const tourSpotlight = ref('')
    const tourState = ref(props.auth?.beta_onboarding?.tour || {})
    const tourAutoStarted = ref(false)
    function beginTour(step = resumeTeacherTourStep(tourState.value)) {
      tourSpotlight.value = ''
      tourStep.value = Math.max(0, Number(step) || 0)
      tourRun.value += 1
      tourOpen.value = true
    }
    function closeTour() {
      tourOpen.value = false
      tourSpotlight.value = ''
    }
    function maybeAutoStartBetaTour() {
      // Getting started is a dismissible checklist. The spotlight tour stays
      // available from the checklist restore path, but it does not block the workspace.
    }
    const gettingStarted = computed(() => dashboard.overview.value?.getting_started || props.auth?.getting_started || props.auth?.beta_onboarding || {})
    const showGettingStarted = computed(() => {
      if (typeof window === 'undefined') return true
      const host = String(window.location.hostname || '').toLowerCase()
      return host !== 'localhost' && host !== '127.0.0.1' && host !== '::1'
    })
    function openChecklistStep(item) {
      if (item === 'students') openStudentAdd()
      else if (item === 'assignments') dashboard.startAssignment()
      else if (item === 'reviews') dashboard.openView('assignments')
    }
    const studentAddOpen = ref(false)
    const focusedConversation = ref(false)
    const messageStudentId = ref(null)
    const studentImportOpen = ref(false)
    const studentImportResumeId = ref(null)
    const rosterRefreshKey = ref(0)
    const defaultImportGroupId = computed(() => {
      const groups = dashboard.teacherGroups.value || []
      const taught = groups.find((group) => group.teaches)
      return taught?.id || groups[0]?.id || null
    })
    function openStudentAdd() {
      studentAddOpen.value = true
      if (!dashboard.teacherGroups.value?.length) dashboard.loadTeacherGroups()
    }
    function openStudentImport() {
      studentAddOpen.value = false
      studentImportOpen.value = true
      if (!dashboard.teacherGroups.value?.length) dashboard.loadTeacherGroups()
    }
    function closeStudentImport() {
      studentImportOpen.value = false
      studentImportResumeId.value = null
    }
    async function onStudentImportFinished() {
      sectionSnapshots.invalidate()
      rosterRefreshKey.value += 1
      await Promise.all([
        dashboard.loadStudents(1),
        dashboard.loadAssignmentRoster(),
        dashboard.loadOverview(),
      ])
      if (dashboard.view.value === 'assignments') {
        await dashboard.loadAssignments()
      }
    }
    let stopMobileRefresh = null
    let stopLiveRefresh = null

    watch(
      [
        () => dashboard.assignmentFormOpen.value,
        () => dashboard.assignmentSaving.value,
        studentImportOpen,
      ],
      () => {
        syncTeacherMobileRefreshGuards({
          assignmentFormOpen: dashboard.assignmentFormOpen.value,
          assignmentSaving: dashboard.assignmentSaving.value,
          studentImportOpen: studentImportOpen.value,
        })
      },
      { immediate: true },
    )

    function reloadWorkspace() {
      window.location.reload()
    }
    const onSessionExpired = () => {
      markTeacherSessionExpiredUi()
      dashboard.sessionExpired.value = true
      sectionSnapshots.invalidate()
      dashboard.loading.value = false
    }
    onMounted(() => {
      window.addEventListener('mutqin:teacher-session-expired', onSessionExpired)
      const params = new URLSearchParams(window.location.search)
      if (params.get('import') === '1') {
        openStudentImport()
        dashboard.openView('students')
      }
      maybeAutoStartBetaTour()
      stopMobileRefresh = installMobileWorkspaceRefresh({
        enabled: () => isMobileShell.value,
        isBlocked: () => teacherMobileRefreshBlocked({
          assignmentFormOpen: dashboard.assignmentFormOpen.value,
          assignmentSaving: dashboard.assignmentSaving.value,
          studentImportOpen: studentImportOpen.value,
        }),
        refresh: () => runTeacherMobileRefresh(dashboard),
        onNativeReloadRestore: () => runTeacherMobileRefresh(dashboard),
      })
      stopLiveRefresh = startVisiblePoll(() => {
        if (dashboard.sessionExpired.value) return
        if (teacherMobileRefreshBlocked({
          assignmentFormOpen: dashboard.assignmentFormOpen.value,
          assignmentSaving: dashboard.assignmentSaving.value,
          studentImportOpen: studentImportOpen.value,
        })) return
        const current = dashboard.view.value
        if (current === 'assignments') {
          dashboard.loadAssignments({ quiet: true })
        } else if (current === 'overview') {
          dashboard.loadOverview({ quiet: true })
        } else if (current === 'student') {
          const studentId = dashboard.profile.value?.student?.id
          if (studentId) dashboard.loadProfile(studentId, dashboard.profileSection.value || 'tasks', false, { quiet: true })
        }
      }, 30000)
    })

    onUnmounted(() => {
      window.removeEventListener('mutqin:teacher-session-expired', onSessionExpired)
      stopMobileRefresh?.()
      stopMobileRefresh = null
      stopLiveRefresh?.()
      stopLiveRefresh = null
    })
    provide('teacherSurahs', dashboard.surahs)
    provide('openTeacherStudent', dashboard.openStudent)
    provide('reviewSuggestion', dashboard.reviewSuggestion)
    provide('reviewSuggestionError', dashboard.reviewSuggestionError)
    provide('reviewSuggestionBusy', dashboard.reviewSuggestionBusy)
    provide('offerReviewSuggestion', dashboard.offerReviewSuggestion)
    provide('openSuggestedAssignment', dashboard.beginSuggestedAssignment)
    provide('dismissSuggestedAssignment', dashboard.dismissSuggestedAssignment)
    provide('pinReviewSuggestion', dashboard.pinReviewSuggestion)
    provide('reconcileAssignmentRecipient', dashboard.reconcileAssignmentRecipient)
    function updateFilters(next) {
      dashboard.filters.value = next
      dashboard.syncUrl()
    }
    function onProfileSection(tab) {
      if (!dashboard.profile.value?.student?.id) return
      if (tab === 'attendance') return
      dashboard.noteNavigation()
      dashboard.profileFocus.value = null
      dashboard.loadProfile(dashboard.profile.value.student.id, tab, true)
    }
    function reviewProgressAttempt(row) {
      const studentId = dashboard.profile.value?.student?.id
      const attemptId = Number(row?.attempt_id || 0)
      if (!studentId || !attemptId) return
      dashboard.openStudent(studentId, 'recitations', { attemptId })
    }
    function openAssignments(filter = 'all') {
      dashboard.assignmentEntryFilter.value = typeof filter === 'string' && filter ? filter : 'all'
      dashboard.openView('assignments')
    }
    function refreshAssignments(studentId = null) {
      const ids = Number(studentId) > 0 ? [studentId] : []
      dashboard.loadAssignments()
      dashboard.publishTeacherWork(ids)
    }
    function startAssignment(studentId = null) {
      const id = typeof studentId === 'number' || typeof studentId === 'string' ? studentId : null
      dashboard.beginCreateAssignment(id)
    }
    function openHomeworkReview() {
      dashboard.openView('assignments', { assignmentStatus: 'submitted' })
    }
    function reviewRecitation(focus = {}) {
      const studentId = Number(focus?.studentId)
      if (!studentId) return
      dashboard.openStudent(studentId, 'ai', focus.attemptId ? { attemptId: focus.attemptId } : null)
    }
    async function onArchiveStudent(studentId) {
      try {
        await dashboard.archiveStudent(studentId)
      } catch {
        /* formError is set in the composable. */
      }
    }
    async function onRestoreStudent(studentId) {
      try {
        await dashboard.restoreStudent(studentId)
      } catch {
        /* formError is set in the composable. */
      }
    }
    const teacherNavItems = computed(() => TEACHER_NAV)
    const teacherMobilePrimary = computed(() => teacherMobilePrimaryNav())
    const teacherMobileMore = teacherMobileMoreNav()
    const teacherProfileTabs = computed(() => teacherProfileTabsForViewport())
    const keptViews = new Set(['overview', 'students', 'assignments', 'messages', 'settings'])
    const visitedViews = ref(new Set([dashboard.view.value]))
    function paneMounted(id) {
      return dashboard.view.value === id || visitedViews.value.has(id)
    }
    function paneVisible(id) {
      return dashboard.view.value === id
    }
    watch(
      () => dashboard.view.value,
      (currentView) => {
        if (keptViews.has(currentView)) {
          visitedViews.value = new Set([...visitedViews.value, currentView])
        }
        if (!isMobileShell.value && currentView === 'attendance') {
          dashboard.openView('overview')
        }
      },
    )
    watch(
      () => dashboard.profileSection.value,
      (section) => {
        if (section !== 'attendance') return
        if (!dashboard.profile.value?.student?.id) return
        dashboard.loadProfile(dashboard.profile.value.student.id, 'tasks', true)
      },
    )
    watch(
      () => [teacherBeta.value, dashboard.loading.value, dashboard.sessionExpired.value],
      () => maybeAutoStartBetaTour(),
    )
    return {
      ...dashboard,
      teacherBeta,
      teacherNavItems,
      memorisationUrl,
      teacherViewport,
      isMobileShell,
      deskCounts,
      navBadges,
      teacherMobilePrimary,
      teacherMobileMore,
      teacherProfileTabs,
      teacherVisibleAdminNav,
      paneMounted,
      paneVisible,
      updateFilters,
      onProfileSection,
      reviewProgressAttempt,
      openAssignments,
      refreshAssignments,
      startAssignment,
      reviewRecitation,
      openHomeworkReview,
      dismissGuidance: dashboard.dismissGuidance,
      studentImportOpen,
      studentImportResumeId,
      rosterRefreshKey,
      defaultImportGroupId,
      studentAddOpen, focusedConversation, messageStudentId,
      gettingStarted,
      showGettingStarted,
      openChecklistStep,
      openStudentAdd,
      openStudentImport,
      closeStudentImport,
      tourState,
      tourOpen,
      tourStep,
      tourRun,
      tourSpotlight,
      beginTour,
      closeTour,
      onStudentImportFinished,
      onArchiveStudent,
      onRestoreStudent,
      reloadWorkspace,
    }
  },
}
</script>
