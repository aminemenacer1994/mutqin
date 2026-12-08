<template>
  <div
    v-if="featuresEnabled"
    class="user-dashboard teacher-dashboard"
    :class="teacherViewport === 'mobile' ? 'teacher-dashboard--mobile' : 'teacher-dashboard--desktop'"
    data-teacher-ui="2026-11-15-unified-workspace"
    data-platform-shell="teacher"
    :data-teacher-viewport="teacherViewport"
    tabindex="-1"
  >
    <div class="container user-dashboard__shell teacher-dashboard__shell">
      <TeacherWorkspaceSkeleton v-if="loading && !overview && !error" variant="overview" label-key="teacher.loading" />

      <template v-else>
        <div class="teacher-dashboard__layout">
          <TeacherNav
            variant="desktop"
            :items="TEACHER_NAV"
            :admin-items="TEACHER_ADMIN_NAV"
            :counts="deskCounts"
            :badges="navBadges"
            :active-view="view"
            :show-account="true"
            :show-feedback="teacherBeta"
            :logout-url="auth.logout_url || ''"
            :csrf-token="auth.csrf_token || ''"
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

              <div :key="view" class="teacher-view-stage">
            <div v-if="view === 'overview' && sessionExpired" class="alert alert-warning teacher-session-alert" role="alert">
              <p>{{ overviewError }}</p>
              <a class="btn btn-primary" href="/login">{{ $t('teacher.session_expired_title') }}</a>
            </div>
            <NetworkFallback
              v-else-if="view === 'overview' && error && !overview"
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

            <TeacherBetaGuide
              v-if="view === 'overview' && teacherBeta"
              :checklist="betaChecklist"
              :teacher-name="firstName"
              @open="openView"
              @import="openStudentImport"
              @tour="startWorkspaceTour"
              @update="betaChecklist = $event"
            />

            <TeacherHero
              v-if="view === 'overview'"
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

            <TeacherOverviewSection
              v-if="view === 'overview' && overview"
              :overview="overview"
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
              @import-students="openStudentImport"
              @open-settings="openView('settings')"
              @review-recitation="reviewRecitation"
              @dismiss-guidance="dismissGuidance"
            />

            <TeacherStudentsSection
              v-else-if="view === 'students'"
              :filters="filters"
              :groups="teacherGroups"
              :students="students"
              :meta="studentMeta"
              :loading="studentsLoading"
              :refreshing="studentsRefreshing"
              :loading-more="studentsLoadingMore"
              :format-when="formatWhen"
              :directory-students="directoryStudents"
              @update:filters="updateFilters"
              @search="loadStudents(1, false, { soft: true })"
              @queue-search="queueStudentSearch"
              @page="loadStudents"
              @open-student="(id, section) => openStudent(id, section || 'tasks')"
              @assign-selected="beginAssignStudents"
              @assign-revision="openAssignRevision"
              @import-students="openStudentImport"
              @open-messages="openView('messages')"
              @restore-student="onRestoreStudent"
            />

            <TeacherPlansView v-else-if="view === 'plans'" :initial-student-id="plansStudentId" />

            <TeacherAttendanceSection v-else-if="view === 'attendance'" :refresh-key="rosterRefreshKey" />

            <TeacherMessagesSection
              v-else-if="view === 'messages'"
              :students="assignmentRoster.length ? assignmentRoster : students"
              :loading="studentsLoading"
              :format-when="formatWhen"
              :teacher-beta="teacherBeta"
            />

            <TeacherStudentProfileSection
              v-else-if="view === 'student'"
              :teacher-beta="teacherBeta"
              :profile="profile"
              :section="profileSection"
              :learning-subview="profileLearningSubview"
              :task-focus="profileFocus"
              :tabs="TEACHER_PROFILE_TABS"
              :loading="profileLoading"
              :metric="metric"
              :practice-time="practiceTime"
              :comparisons="comparisons"
              :student-initial="studentInitial"
              :session-label="sessionLabel"
              :issue-label="issueLabel"
              :format-when="formatWhen"
              :memorisation-url="memorisationUrl"
              @back="openView('students')"
              @change-section="onProfileSection"
              @clear-focus="profileFocus = null"
              @assign-revision="openAssignRevision"
              @mark-reviewed="markReviewReviewed"
              @refresh="refreshStudentProfile"
              @set-monitor-period="setMonitorPeriod"
              @edit-task="beginEditStudentTask"
              @open-plans="openPlans"
              :run-archive-student="onArchiveStudent"
              :run-restore-student="onRestoreStudent"
              @prefill-recommendation="prefillRevisionRecommendation"
            />

            <TeacherAssignmentsSection
              v-else-if="view === 'assignments'"
              :viewer-timezone="overview?.teacher?.viewer_timezone || ''"
              :form="assignment"
              :form-open="assignmentFormOpen"
              :editing="Boolean(editingAssignmentId)"
              :saving="assignmentSaving"
              :success="formSuccess"
              :error="formError"
              :rows="assignmentRows"
              :initial-status-filter="assignmentEntryFilter"
              :loading="assignmentsLoading"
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
              @import-students="openStudentImport"
            />

            <template v-else-if="view === 'settings'">
            <TeacherSettingsSection
              :teacher="overview?.teacher"
              :teacher-beta="teacherBeta"
              :teacher-name="overview?.teacher?.name || firstName"
              :student-initial="studentInitial"
              :profile-url="profileUrl"
              :groups="teacherGroups"
              @export="exportStudentProgress"
              @refresh-classes="loadTeacherGroups"
            />
            </template>
              </div>
          </div>
        </div>

        <TeacherNav
          variant="mobile"
          :items="teacherMobilePrimary"
          :admin-items="teacherMobileMore"
          admin-label-key="teacher.nav_more"
          admin-icon="bi bi-three-dots"
          :counts="deskCounts"
          :badges="navBadges"
          :active-view="view"
          :show-account="false"
          :show-feedback="teacherBeta"
          :logout-url="auth.logout_url || ''"
          :csrf-token="auth.csrf_token || ''"
          @select="openView"
        />

        <TeacherStudentImportWizard
          :open="studentImportOpen"
          :groups="teacherGroups"
          :default-group-id="defaultImportGroupId"
          :resume-batch-id="studentImportResumeId"
          :real-imports="betaChecklist?.real_student_imports !== false"
          @close="closeStudentImport"
          @finished="onStudentImportFinished"
          @view-students="openView('students')"
        />

        <TeacherWorkspaceTour
          v-if="teacherBeta"
          :open="tourOpen"
          :view="view"
          :initial-step="Number(betaChecklist?.tour?.step || 0)"
          @go="openView"
          @close="tourOpen = false"
          @saved="betaChecklist = $event"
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
          @close="closeAssignmentForm"
          @submit="saveAssignment"
          @update:form="assignment = $event"
        />
      </template>
    </div>
  </div>
</template>

<script>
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
import TeacherBetaGuide from '../components/teacher/TeacherBetaGuide.vue'
import TeacherWorkspaceTour from '../components/teacher/TeacherWorkspaceTour.vue'
import TeacherHero from '../components/teacher/TeacherHero.vue'
import TeacherNav from '../components/teacher/TeacherNav.vue'
import TeacherOverviewSection from '../components/teacher/TeacherOverviewSection.vue'
import TeacherSettingsSection from '../components/teacher/TeacherSettingsSection.vue'
import TeacherStudentProfileSection from '../components/teacher/TeacherStudentProfileSection.vue'
import TeacherStudentImportWizard from '../components/teacher/TeacherStudentImportWizard.vue'
import TeacherStudentsSection from '../components/teacher/TeacherStudentsSection.vue'
import TeacherWorkspaceSkeleton from '../components/teacher/TeacherWorkspaceSkeleton.vue'
import TeacherTaskSheet from '../components/teacher/TeacherTaskSheet.vue'
import { useTeacherDashboard } from '../scripts/composables/useTeacherDashboard'
import { startVisiblePoll } from '../scripts/teacher/pollWhenVisible'
import { teacherMobileMoreNav, teacherMobilePrimaryNav } from '../scripts/teacher/constants'
import { teacherDeskCounts } from '../scripts/teacher/formatters'
import { teacherAssignmentsNavCount } from '../scripts/teacher/taskState'
import { useTeacherViewport } from '../scripts/teacher/viewport'

export default {
  name: 'TeacherDashboard',
  components: {
    NetworkFallback,
    TeacherAttendanceSection,
    TeacherMessagesSection,
    TeacherAssignmentSuggestion,
    TeacherAssignmentsSection,
    TeacherPlansView,
    TeacherBetaGuide,
    TeacherWorkspaceTour,
    TeacherHero,
    TeacherNav,
    TeacherOverviewSection,
    TeacherSettingsSection,
    TeacherStudentProfileSection,
    TeacherStudentImportWizard,
    TeacherStudentsSection,
    TeacherTaskSheet,
    TeacherWorkspaceSkeleton,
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
    const dashboard = useTeacherDashboard(props.auth)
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
    const betaChecklist = ref(props.auth?.beta_checklist || null)
    const tourOpen = ref(false)
    const studentImportOpen = ref(false)
    const studentImportResumeId = ref(null)
    const rosterRefreshKey = ref(0)
    const defaultImportGroupId = computed(() => {
      const groups = dashboard.teacherGroups.value || []
      const taught = groups.find((group) => group.teaches)
      return taught?.id || groups[0]?.id || null
    })
    function startWorkspaceTour() {
      tourOpen.value = true
    }
    function openStudentImport() {
      studentImportOpen.value = true
      if (!dashboard.teacherGroups.value?.length) dashboard.loadTeacherGroups()
    }
    function closeStudentImport() {
      studentImportOpen.value = false
      studentImportResumeId.value = null
    }
    async function onStudentImportFinished() {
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

    onMounted(() => {
      const params = new URLSearchParams(window.location.search)
      if (params.get('import') === '1') {
        openStudentImport()
        dashboard.openView('students')
      }
      if (props.auth?.beta_checklist?.tour?.status === 'active') {
        tourOpen.value = true
      }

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
        if (dashboard.sessionExpired.value || tourOpen.value) return
        if (teacherMobileRefreshBlocked({
          assignmentFormOpen: dashboard.assignmentFormOpen.value,
          assignmentSaving: dashboard.assignmentSaving.value,
          studentImportOpen: studentImportOpen.value,
        })) return
        const current = dashboard.view.value
        if (current === 'assignments') {
          dashboard.loadAssignments({ quiet: true })
          dashboard.loadOverview({ quiet: true })
        } else if (current === 'overview') {
          dashboard.loadOverview({ quiet: true })
        } else if (current === 'student') {
          const studentId = dashboard.profile.value?.student?.id
          if (studentId) dashboard.loadProfile(studentId, dashboard.profileSection.value || 'tasks', false, { quiet: true })
        }
      }, 15000)
    })

    onUnmounted(() => {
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
    function updateFilters(next) {
      dashboard.filters.value = next
      dashboard.syncUrl()
    }
    function onProfileSection(tab) {
      if (!dashboard.profile.value?.student?.id) return
      dashboard.noteNavigation()
      dashboard.profileFocus.value = null
      dashboard.loadProfile(dashboard.profile.value.student.id, tab, true)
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
    const teacherMobilePrimary = teacherMobilePrimaryNav()
    const teacherMobileMore = teacherMobileMoreNav()
    return {
      ...dashboard,
      teacherBeta,
      memorisationUrl,
      teacherViewport,
      isMobileShell,
      deskCounts,
      navBadges,
      teacherMobilePrimary,
      teacherMobileMore,
      updateFilters,
      onProfileSection,
      openAssignments,
      refreshAssignments,
      startAssignment,
      reviewRecitation,
      dismissGuidance: dashboard.dismissGuidance,
      betaChecklist,
      tourOpen,
      startWorkspaceTour,
      studentImportOpen,
      studentImportResumeId,
      rosterRefreshKey,
      defaultImportGroupId,
      openStudentImport,
      closeStudentImport,
      onStudentImportFinished,
      onArchiveStudent,
      onRestoreStudent,
    }
  },
}
</script>
