import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { unwrapLocale } from '../../utils/i18nFormat.js'
import { learningApi } from '../api/learning'
import { recordTeacherActivity } from '../teacher/activity'
import { classifyRequestFailure } from '../../utils/networkStatus'
import { pushAppToast } from '../../utils/appToast'
import {
  TEACHER_ADMIN_NAV,
  TEACHER_CHART_DAY_OPTIONS,
  TEACHER_NAV,
  TEACHER_PROFILE_TABS,
  TEACHER_VIEWS,
  canonicalTeacherProfileSection,
  teacherProfileFetchSection,
  defaultAssignmentForm,
  defaultTeacherDueDate,
  defaultStudentFilters,
} from '../teacher/constants'
import { productTerm } from '../mutqin/productGlossary'
import {
  sanitizeTeacherAssignmentSessionSettings,
  sessionSettingsFromAssignment,
} from '../teacher/assignmentListeningSettings'
import {
  assignmentLabel,
  formatTeacherWhen,
  isTeacherNavActive,
  issueLabel,
  practiceMinutes,
  revisionLabel,
  sessionLabel,
  studentInitial,
  weakLabel,
} from '../teacher/formatters'
import { applyStudentLessonContext, lessonPayloadForStudent } from '../teacher/lessonContext.js'
import {
  loadReviewSuggestion,
  suggestionAssignmentDraft,
  suggestionStateAfterDismiss,
} from '../teacher/assignmentSuggestion.js'
import {
  patchRecipientInAssignmentRows,
  patchRecipientInProfileAssignments,
} from '../teacher/assignmentRecipientStateSync.js'
import { applyTeacherTaskType, defaultAyahRange, isTajweedTeacherTask, resolveTeacherTaskType } from '../teacher/taskTypes'
import { teacherErrorMessage } from '../teacher/errors'
import { markTeacherSessionExpiredUi } from '../teacher/sessionExpiredUi'
import {
  loadRecentStudents,
  materializeRecentStudents,
  pruneRecentStudents,
  pushRecentStudent,
} from '../teacher/recentStudents'
import { createResourceCache } from '../navigation/resourceCache.js'
import { filterStudentDirectory, normalizeStudentSearchQuery } from '../teacher/studentDirectory'

export function useTeacherDashboard(authRef) {
  const { t, locale } = useI18n()
  const formatterLocale = computed(() => unwrapLocale(locale.value ?? locale))

  const view = ref('overview')
  const loading = ref(view.value === 'overview')
  const error = ref(false)
  const failureKind = ref('failure')
  const sessionExpired = ref(
    typeof document !== 'undefined'
      && document.documentElement?.dataset?.teacherSessionExpired === '1',
  )
  const formError = ref('')
  const overview = ref(null)
  const chartDays = ref(30)
  const overviewRefreshing = ref(false)
  const overviewError = ref('')
  const students = ref([])
  const assignmentRoster = ref([])
  const studentsLoading = ref(false)
  const studentsLoaded = ref(false)
  const studentsRefreshing = ref(false)
  const studentsLoadingMore = ref(false)
  const studentMeta = ref({ current_page: 1, last_page: 1, total: 0 })
  const filters = ref(defaultStudentFilters())
  const searchTimer = ref(null)
  const profile = ref(null)
  const profileLoadStudentId = ref(null)
  const profileSection = ref('tasks')
  const monitorPeriod = ref('week')
  const profileLearningSubview = ref('recite')
  const profileLoading = ref(false)
  const profileSectionPayloads = ref({})
  const profileFocus = ref(null)
  const assignmentRows = ref([])
  const assignmentsSnapshotReady = ref(false)
  const assignmentEntryFilter = ref('all')
  const plansStudentId = ref('')
  const assignmentsLoading = ref(false)
  const assignmentsSettled = ref(false)
  const assignmentSaving = ref(false)
  const assignment = ref(defaultAssignmentForm())
  const assignmentFormOpen = ref(false)
  const assignmentEntryFocus = ref('default')
  const assignmentSuggestionNote = ref('')
  const reviewSuggestion = ref(null)
  const reviewSuggestionError = ref('')
  const reviewSuggestionBusy = ref(false)
  const suggestionPinned = ref(false)
  let suggestionToken = 0
  const editingAssignmentId = ref(null)
  const formSuccess = ref('')
  let successTimer = null
  watch(formSuccess, (message) => {
    if (successTimer) clearTimeout(successTimer)
    successTimer = message ? setTimeout(() => { formSuccess.value = '' }, 3000) : null
  })

  watch([formSuccess, formError], ([success, error]) => {
    const successText = String(success || '').trim()
    const errorText = String(error || '').trim()
    if (!successText && !errorText) return
    if (errorText && successText) {
      pushAppToast({
        kind: 'info',
        message: `${successText} ${errorText}`.trim(),
      })
      return
    }
    if (errorText && !assignmentFormOpen.value && !sessionExpired.value) pushAppToast({ kind: 'info', message: errorText })
    else if (successText) pushAppToast({ kind: 'success', message: successText })
  })
  const attentionPreview = ref([])
  const teacherGroups = ref([])
  let profileRequestId = 0
  let studentRequestId = 0
  let navigationEpoch = 0
  let overviewRequestId = 0
  let overviewPromise = null
  let rosterPromise = null
  let assignmentRequestId = 0
  const navCache = createResourceCache()

  const teacherUserId = computed(() => Number(authRef?.id) || 0)
  const recentStudentEntries = ref([])

  function refreshRecentStudentsFromStorage() {
    const id = teacherUserId.value
    recentStudentEntries.value = id ? loadRecentStudents(id) : []
  }

  function recordRecentStudentView(student) {
    const teacherId = teacherUserId.value
    if (!teacherId) return
    recentStudentEntries.value = pushRecentStudent(teacherId, student)
    void recordTeacherActivity('navigation')
  }

  function reconcileRecentStudents() {
    const teacherId = teacherUserId.value
    if (!teacherId || !assignmentRoster.value.length) return
    const accessible = assignmentRoster.value
      .map((row) => Number(row?.id))
      .filter((id) => id > 0)
    if (!accessible.length) return
    recentStudentEntries.value = pruneRecentStudents(teacherId, accessible)
  }

  const recentStudents = computed(() => {
    const rosterLoaded = assignmentRoster.value.length > 0
    const byId = new Map()
    const add = (row) => {
      const id = Number(row?.id)
      if (id > 0) byId.set(id, row)
    }
    if (rosterLoaded) assignmentRoster.value.forEach(add)
    else students.value.forEach(add)
    return materializeRecentStudents(recentStudentEntries.value, byId, {
      authoritative: rosterLoaded,
    })
  })

  const directoryStudents = computed(() => (
    assignmentRoster.value.length ? assignmentRoster.value : students.value
  ))

  function noteNavigation() {
    navigationEpoch += 1
  }

  const featuresEnabled = computed(() => authRef?.teacher_features_enabled === true)

  const firstName = computed(() => {
    return String(authRef?.name || '').split(/\s+/)[0] || t('teacher.teacher')
  })

  const practiceUrl = computed(() => authRef?.practice_url || '/dashboard')
  const profileUrl = computed(() => authRef?.profile_url || '/profile')

  const surahs = computed(() => overview.value?.surahs || [])

  const kpiCards = computed(() => {
    const kpis = overview.value?.kpis || {}
    return [
      {
        key: 'students',
        label: t('teacher.kpi_students'),
        description: t('teacher.kpi_students_help'),
        value: kpis.authorised_students ?? '—',
        icon: 'bi bi-people',
        tone: 'teal',
        action: t('teacher.kpi_open_students'),
      },
      {
        key: 'active',
        label: t('teacher.kpi_active_30d'),
        description: t('teacher.kpi_active_30d_help'),
        value: kpis.active_30_days ?? '—',
        icon: 'bi bi-calendar3',
        tone: 'teal',
        action: t('teacher.kpi_open_students'),
      },
      {
        key: 'tasks',
        label: t('teacher.kpi_open_tasks'),
        description: t('teacher.kpi_open_tasks_help'),
        value: kpis.outstanding_assignments ?? '—',
        icon: 'bi bi-list-check',
        tone: 'teal',
        action: t('teacher.kpi_open_tasks_action'),
      },
      {
        key: 'attention',
        label: t('teacher.kpi_need_support'),
        description: t('teacher.kpi_support_help'),
        value: kpis.needs_attention ?? '—',
        icon: 'bi bi-exclamation-circle',
        tone: 'teal',
        action: t('teacher.kpi_open_help'),
      },
    ]
  })

  const practiceTime = computed(() => {
    const seconds = profile.value?.payload?.metrics?.practice_seconds
    const minutes = practiceMinutes(seconds)
    if (minutes === null) return t('teacher.unavailable')
    return t('teacher.minutes', { n: minutes })
  })

  const comparisons = computed(() => (
    (profile.value?.payload?.assignments || []).filter((item) => item.assignment)
  ))

  function syncUrl(pushHistory = false) {
    const params = new URLSearchParams()
    if (view.value !== 'overview') params.set('view', view.value)
    if (view.value === 'assignments' && assignmentEntryFilter.value && assignmentEntryFilter.value !== 'all') {
      params.set('assignment_status', assignmentEntryFilter.value)
    }
    if (chartDays.value !== 30) params.set('days', String(chartDays.value))
    Object.entries(filters.value || {}).forEach(([key, value]) => {
      if (value) params.set(key, String(value))
    })
    if (view.value === 'plans' && plansStudentId.value) {
      params.set('student', String(plansStudentId.value))
    }
    if (view.value === 'student' && profile.value?.student?.id) {
      params.set('student', String(profile.value.student.id))
      params.set('section', profileSection.value)
      if (profileFocus.value?.taskId) params.set('task', String(profileFocus.value.taskId))
      if (profileFocus.value?.attemptId) params.set('attempt', String(profileFocus.value.attemptId))
      if (profileFocus.value?.filter) params.set('task_filter', String(profileFocus.value.filter))
    }
    const query = params.toString()
    const nextUrl = `${window.location.pathname}${query ? `?${query}` : ''}`
    const currentUrl = `${window.location.pathname}${window.location.search}`
    if (nextUrl === currentUrl) return
    window.history[pushHistory ? 'pushState' : 'replaceState']({}, '', nextUrl)
  }

  async function loadAttentionPreview() {
    const needsAttention = Number(overview.value?.kpis?.needs_attention || 0) > 0
    if (!needsAttention) {
      attentionPreview.value = []
      return
    }
    const embedded = overview.value?.attention_preview
    if (Array.isArray(embedded)) {
      attentionPreview.value = embedded
      return
    }
    try {
      const payload = await learningApi.getTeacherStudents({ attention: '1', page: 1, per_page: 100 })
      attentionPreview.value = payload.data || []
    } catch (err) {
      if (!sessionExpired.value) pushAppToast({ kind: 'info', message: teacherErrorMessage(err, t, { purpose: 'load' }) })
    }
  }

  async function loadTeacherGroups() {
    try {
      const payload = await learningApi.getTeacherGroups()
      teacherGroups.value = Array.isArray(payload) ? payload : (payload.data || [])
      navCache.touch('groups')
    } catch (err) {
      if (!sessionExpired.value) pushAppToast({ kind: 'info', message: teacherErrorMessage(err, t, { purpose: 'load' }) })
    }
  }

  function maybeLoadTeacherGroups(force = false) {
    if (!force && teacherGroups.value.length && navCache.fresh('groups')) return
    loadTeacherGroups()
  }

  function loadOverview(options = {}) {
    if (!teacherUserId.value || sessionExpired.value) return Promise.resolve()
    if (overviewPromise) return overviewPromise
    overviewPromise = fetchOverview(options).finally(() => { overviewPromise = null })
    return overviewPromise
  }

  async function fetchOverview(options = {}) {
    const quiet = options.quiet === true
    // A polling tick must not invalidate an initial load or another refresh.
    // After an initial failure, leave recovery to the visible Retry action.
    if (quiet && (!overview.value || overviewRefreshing.value)) return
    const requestId = ++overviewRequestId
    overviewRefreshing.value = true
    if (!quiet && view.value === 'overview') {
      loading.value = !overview.value
      overviewError.value = ''
      error.value = false
    }
    try {
      const payload = await learningApi.getTeacherOverview(chartDays.value)
      if (requestId !== overviewRequestId || sessionExpired.value) return
      overview.value = payload
      navCache.touch(`overview:${chartDays.value}`)
      void loadAttentionPreview()
      if (quiet) overviewError.value = ''
      error.value = false
    } catch (err) {
      if (requestId !== overviewRequestId) return
      const status = Number(err?.response?.status || 0)
      if (status === 401) {
        markTeacherSessionExpiredUi()
        sessionExpired.value = true
      }
      error.value = !overview.value && !sessionExpired.value
      failureKind.value = classifyRequestFailure(err)
      overviewError.value = teacherErrorMessage(err, t, { purpose: 'load' })
      if (overview.value && status !== 401) pushAppToast({ kind: 'info', message: overviewError.value })
    } finally {
      if (requestId === overviewRequestId) {
        loading.value = false
        overviewRefreshing.value = false
      }
    }
  }

  function setDays(days) {
    if (!TEACHER_CHART_DAY_OPTIONS.includes(days) || chartDays.value === days || overviewRefreshing.value) return
    chartDays.value = days
    syncUrl()
    loadOverview()
  }

  function openView(nextView, options = {}) {
    if (sessionExpired.value) return
    const forceRefresh = options.force === true
    const fromReviews = nextView === 'reviews'
    if (fromReviews) nextView = 'assignments'
    if (
      !forceRefresh
      && !fromReviews
      && !options.assignmentStatus
      && view.value === nextView
    ) return
    noteNavigation()
    if (nextView !== 'assignments') {
      assignmentEntryFilter.value = 'all'
    } else if (fromReviews) {
      assignmentEntryFilter.value = 'submitted'
    } else if (options.assignmentStatus) {
      assignmentEntryFilter.value = options.assignmentStatus
    }
    if (nextView === 'plans') {
      if (!options.keepPlanStudent) plansStudentId.value = ''
    }
    if (nextView !== 'student') profileRequestId += 1
    const changed = view.value !== nextView
    view.value = nextView
    formError.value = ''
    formSuccess.value = ''
    syncUrl(changed)
    if (nextView === 'students') {
      maybeLoadStudents(1, forceRefresh)
      maybeLoadTeacherGroups(forceRefresh)
    }
    if (nextView === 'assignments') {
      maybeLoadAssignments(forceRefresh)
      maybeLoadAssignmentRoster(forceRefresh)
    }
    if (nextView === 'overview' && (forceRefresh || !navCache.fresh(`overview:${chartDays.value}`))) loadOverview()
    if (nextView === 'attendance') maybeLoadTeacherGroups(forceRefresh)
    if (nextView === 'messages') maybeLoadAssignmentRoster(forceRefresh)
    if (nextView === 'plans') maybeLoadAssignmentRoster(forceRefresh)
    if (nextView === 'settings') maybeLoadTeacherGroups(forceRefresh)
    if (changed && TEACHER_VIEWS.includes(nextView)) void recordTeacherActivity('navigation')
  }

  function openStudentsFromKpi(key) {
    if (key === 'tasks') {
      assignmentEntryFilter.value = 'all'
      openView('assignments')
      return
    }
    filters.value = {
      ...defaultStudentFilters(),
      attention: key === 'attention' ? '1' : '',
      activity: key === 'active' ? 'active_7' : '',
      performance: key === 'strong' ? 'strong' : key === 'developing' ? 'developing' : '',
    }
    openView('students')
  }

  function openStudentsByLearningStatus(status) {
    filters.value = {
      ...defaultStudentFilters(),
      learning_status: status || '',
      sort: status ? 'learning_status' : 'name',
    }
    openView('students')
  }

  function openStudentsByProgressJudgement(status) {
    filters.value = {
      ...defaultStudentFilters(),
      progress_judgement: status || '',
      days: chartDays.value,
    }
    openView('students')
  }

  const classPerformanceSummary = computed(() => (
    studentMeta.value?.class_performance
    || overview.value?.class_performance
    || null
  ))

  const stageDistribution = computed(() => (
    studentMeta.value?.stage_distribution
    || overview.value?.stage_distribution
    || null
  ))

  async function markReviewReviewed({ id, studentId }) {
    try {
      await learningApi.completeTeacherReview(studentId, id)
      formSuccess.value = t('teacher.review_marked')
      await publishTeacherWork([studentId])
    } catch (err) {
      formError.value = teacherErrorMessage(err, t)
    }
  }

  function prefillAssignmentFromStudent(student) {
    if (student?.lesson_context) {
      assignment.value = applyStudentLessonContext({
        ...defaultAssignmentForm(surahs.value),
        student_id: student?.id ? String(student.id) : '',
      }, student)
      return
    }
    const taskType = student?.weak_example ? 'revision' : 'new_memorisation'
    let next = applyTeacherTaskType({
      ...defaultAssignmentForm(surahs.value),
      student_id: student?.id ? String(student.id) : '',
    }, taskType)
    const weak = student?.weak_example
    if (weak?.surah_number) {
      const surahNumber = String(weak.surah_number)
      const start = Number(weak.ayah_start || weak.ayah_number) || 1
      const end = Number(weak.ayah_end || weak.ayah_number) || start
      next = {
        ...next,
        surah_number: surahNumber,
        ayah_start: start,
        ayah_end: end,
      }
    }
    assignment.value = next
  }

  function rememberRosterStudent(student) {
    if (!student?.id) return
    if (assignmentRoster.value.some((row) => String(row.id) === String(student.id))) return
    assignmentRoster.value = [...assignmentRoster.value, student]
  }

  function ensureAssignmentContext() {
    if (!assignmentRoster.value.length) loadAssignmentRoster()
    if (!assignmentRows.value.length && !assignmentsLoading.value) loadAssignments()
  }

  function openAssignRevision(student) {
    clearSuggestionEntry()
    editingAssignmentId.value = null
    rememberRosterStudent(student)
    ensureAssignmentContext()
    prefillAssignmentFromStudent(student)
    formError.value = ''
    formSuccess.value = ''
    assignmentFormOpen.value = true
  }


  function studentSearchUsesDirectoryOnly() {
    const filterState = filters.value || {}
    return (
      assignmentRoster.value.length > 0
      && (filterState.roster || 'active') === 'active'
      && !filterState.activity
      && !filterState.learning_status
      && (filterState.period || 'week') === 'week'
      && (filterState.sort || 'name') === 'name'
    )
  }

  function applyDirectoryStudentSearch() {
    const query = normalizeStudentSearchQuery(filters.value?.q)
    if (!query) {
      loadStudents(1, false, { soft: true })
      return
    }
    const matches = filterStudentDirectory(assignmentRoster.value, query, { limit: 500 })
    students.value = matches
    studentsLoaded.value = true
    studentMeta.value = {
      current_page: 1,
      last_page: 1,
      total: matches.length,
    }
    navCache.touch(navCache.studentsKey(filters.value))
  }

  function queueStudentSearch() {
    if (searchTimer.value) clearTimeout(searchTimer.value)
    searchTimer.value = null
    if (studentSearchUsesDirectoryOnly()) {
      applyDirectoryStudentSearch()
      return
    }
    loadStudents(1, false, { soft: true })
  }

  watch(
    () => filters.value?.q,
    (query, previous) => {
      if (previous === undefined) return
      if (!studentSearchUsesDirectoryOnly()) return
      applyDirectoryStudentSearch()
    },
  )

  async function archiveStudent(studentId) {
    try {
      await learningApi.archiveTeacherStudent(studentId)
    } catch (err) {
      formError.value = teacherErrorMessage(err, t)
      throw err
    }
    if (teacherUserId.value) {
      const keepIds = students.value
        .map((row) => Number(row.id))
        .filter((id) => id > 0 && id !== Number(studentId))
      recentStudentEntries.value = pruneRecentStudents(teacherUserId.value, keepIds)
    }
    await Promise.all([loadStudents(studentMeta.value?.current_page || 1), loadAssignmentRoster()])
    if (Number(profile.value?.student?.id) === Number(studentId)) await loadProfile(studentId, profileSection.value)
    await loadOverview()
  }

  async function restoreStudent(studentId) {
    try {
      await learningApi.restoreTeacherStudent(studentId)
    } catch (err) {
      formError.value = teacherErrorMessage(err, t)
      throw err
    }
    await Promise.all([loadStudents(studentMeta.value?.current_page || 1), loadAssignmentRoster()])
    if (Number(profile.value?.student?.id) === Number(studentId)) await loadProfile(studentId, profileSection.value)
    await loadOverview()
  }

  async function loadStudents(page = 1, append = false, options = {}) {
    const requestId = ++studentRequestId
    if (append) studentsLoadingMore.value = true
    else if (students.value.length > 0) studentsRefreshing.value = true
    else studentsLoading.value = true
    try {
      const { roster, ...query } = filters.value || {}
      const params = { ...query, page, per_page: 24 }
      if (roster === 'archived') params.archived = '1'
      const payload = await learningApi.getTeacherStudents(params)
      if (requestId !== studentRequestId) return
      const next = payload.data || []
      students.value = append ? [...students.value, ...next] : next
      studentMeta.value = payload.meta || { current_page: 1, last_page: 1, total: 0 }
      if (!append) navCache.touch(navCache.studentsKey(filters.value))
    } catch (err) {
      if (requestId !== studentRequestId) return
      formError.value = teacherErrorMessage(err, t)

    } finally {
      if (requestId === studentRequestId) {
        studentsLoaded.value = true
        studentsLoading.value = false
        studentsRefreshing.value = false
        studentsLoadingMore.value = false
      }
    }
  }

  async function fetchAssignmentRoster() {
    try {
      const roster = []
      const first = await learningApi.getTeacherStudents({ page: 1, per_page: 50 })
      roster.push(...(first.data || []))
      assignmentRoster.value = roster
      reconcileRecentStudents()
      if (!studentsLoaded.value && roster.length && (view.value === 'messages' || view.value === 'assignments')) {
        studentsLoaded.value = true
      }
      const lastPage = Number(first.meta?.last_page || 1)
      if (lastPage > 1) {
        const pages = await Promise.all(
          Array.from({ length: lastPage - 1 }, (_, index) => (
            learningApi.getTeacherStudents({ page: index + 2, per_page: 50 })
          )),
        )
        pages.forEach((payload) => roster.push(...(payload.data || [])))
        assignmentRoster.value = roster
        reconcileRecentStudents()
      }
      navCache.touch('roster')
    } catch (err) {
      if (!sessionExpired.value) pushAppToast({ kind: 'info', message: teacherErrorMessage(err, t, { purpose: 'load' }) })
      // The currently loaded student list remains available if the roster refresh fails.
      if (!assignmentRoster.value.length) assignmentRoster.value = students.value
      reconcileRecentStudents()
    }
  }

  function loadAssignmentRoster() {
    if (rosterPromise) return rosterPromise
    rosterPromise = fetchAssignmentRoster().finally(() => { rosterPromise = null })
    return rosterPromise
  }

  function maybeLoadAssignmentRoster(force = false) {
    if (!force && navCache.fresh('roster')) return
    loadAssignmentRoster()
  }

  function maybeLoadStudents(page = 1, force = false) {
    const key = navCache.studentsKey(filters.value)
    const samePage = Number(studentMeta.value?.current_page || 1) === Number(page)
    if (!force && samePage && navCache.fresh(key)) return
    loadStudents(page)
  }

  function maybeLoadAssignments(force = false) {
    if (!force && assignmentsSnapshotReady.value && navCache.fresh('assignments')) return
    loadAssignments()
  }

  function loadMoreStudents() {
    if (studentsLoading.value || studentsLoadingMore.value) return
    return loadStudents(Number(studentMeta.value.current_page || 1) + 1, true)
  }

  async function loadAssignments(options = {}) {
    const quiet = options.quiet === true
    const requestId = ++assignmentRequestId
    if (!quiet) assignmentsLoading.value = !assignmentsSnapshotReady.value
    try {
      const payload = await learningApi.getTeacherAssignments()
      if (requestId !== assignmentRequestId) return
      assignmentRows.value = (payload.data || []).filter((row) => !isTajweedTeacherTask(row?.assignment || row))
      assignmentsSnapshotReady.value = true
      navCache.touch('assignments')
    } catch (err) {
      if (requestId !== assignmentRequestId) return
      if (!quiet || assignmentRows.value.length === 0) {
        formError.value = teacherErrorMessage(err, t)
      }
    } finally {
      if (requestId === assignmentRequestId) {
        assignmentsSettled.value = true
        assignmentsLoading.value = false
      }
    }
  }

  function canonicalProfileSection(section) {
    return canonicalTeacherProfileSection(section)
  }

  function learningSubviewFor(section) {
    if (section === 'recitations') return 'recite'
    if (section === 'memorisation') return 'memorisation'
    return 'memorisation'
  }

  function resolveProfileSection(section) {
    const canonical = canonicalProfileSection(section)
    profileLearningSubview.value = learningSubviewFor(canonical)
    return canonical
  }

  function profileFetchSection(section) {
    return teacherProfileFetchSection(section)
  }

  function openPlans(studentId = '') {
    plansStudentId.value = studentId ? String(studentId) : ''
    openView('plans', { keepPlanStudent: true })
  }

  async function openStudent(id, section = 'tasks', focus = null) {
    noteNavigation()
    profileFocus.value = focus && typeof focus === 'object' ? focus : null
    view.value = 'student'
    await loadProfile(id, section, true, { force: Boolean(profileFocus.value) })
  }

  async function loadProfile(id, section = 'tasks', pushHistory = false, options = {}) {
    const epoch = navigationEpoch
    const requestId = ++profileRequestId
    const resolved = resolveProfileSection(section)
    const studentKey = String(id)
    profileLoadStudentId.value = Number(id) || null
    const quiet = options.quiet === true
    const sameStudent = profile.value?.student?.id === Number(id)
    const cached = profileSectionPayloads.value[studentKey]?.[resolved]
    if (quiet && (!sameStudent || !profile.value)) return
    if (sameStudent && cached && !options.force && !quiet) {
      profileSection.value = resolved
      profile.value = {
        ...profile.value,
        section: resolved,
        payload: cached,
        sectionPayloads: profileSectionPayloads.value[studentKey],
      }
      view.value = 'student'
      recordRecentStudentView(profile.value?.student)
      syncUrl(pushHistory)
      return
    }
    profileLoading.value = quiet ? false : !sameStudent
    profileSection.value = resolved
    if (!sameStudent) {
      profileSectionPayloads.value = {}
    }
    if (!quiet) formError.value = ''
    try {
      const period = options.period === 'month' || options.period === 'week' ? options.period : monitorPeriod.value
      monitorPeriod.value = period
      const apiSection = profileFetchSection(resolved)
      if (apiSection === null) {
        if (requestId !== profileRequestId || epoch !== navigationEpoch) return
        let base = sameStudent && profile.value?.student ? profile.value : null
        if (!base) {
          base = await learningApi.getTeacherStudent(id, 'tasks', { period })
          if (requestId !== profileRequestId || epoch !== navigationEpoch) return
        }
        const tasksKey = resolveProfileSection('tasks')
        const payloads = {
          ...(profileSectionPayloads.value[studentKey] || {}),
          ...(base.payload ? { [tasksKey]: profileSectionPayloads.value[studentKey]?.[tasksKey] || base.payload } : {}),
          [resolved]: profileSectionPayloads.value[studentKey]?.[resolved] || {},
        }
        profileSectionPayloads.value = {
          ...profileSectionPayloads.value,
          [studentKey]: payloads,
        }
        profile.value = {
          ...base,
          section: resolved,
          payload: payloads[resolved],
          sectionPayloads: payloads,
        }
        view.value = 'student'
        if (!quiet) {
          recordRecentStudentView(profile.value?.student)
          syncUrl(pushHistory)
        }
        return
      }
      const nextProfile = await learningApi.getTeacherStudent(id, apiSection, { period })
      if (requestId !== profileRequestId || epoch !== navigationEpoch) return
      const payloads = {
        ...(profileSectionPayloads.value[studentKey] || {}),
        [resolved]: nextProfile.payload,
      }
      profileSectionPayloads.value = {
        ...profileSectionPayloads.value,
        [studentKey]: payloads,
      }
      profile.value = {
        ...nextProfile,
        section: resolved,
        sectionPayloads: payloads,
      }
      view.value = 'student'
      if (!quiet) {
        recordRecentStudentView(profile.value?.student)
        syncUrl(pushHistory)
      }
      if (quiet) formError.value = ''
    } catch (err) {
      if (requestId !== profileRequestId || epoch !== navigationEpoch) return
      if (quiet && profile.value) return
      if (!sameStudent) profile.value = null
      else {
        profileSection.value = profile.value.section
        syncUrl()
      }
      formError.value = teacherErrorMessage(err, t)
    } finally {
      if (requestId === profileRequestId) profileLoading.value = false
    }
  }

  function retryProfileLoad() {
    const id = profileLoadStudentId.value || profile.value?.student?.id
    if (!id) return
    return loadProfile(id, profileSection.value || 'tasks', false, { force: true })
  }

  function metric(key) {
    const value = profile.value?.payload?.metrics?.[key]
    return value === null || value === undefined ? t('teacher.unavailable') : value
  }

  function clearSuggestionEntry() {
    assignmentEntryFocus.value = 'default'
    assignmentSuggestionNote.value = ''
  }

  function closeAssignmentForm() {
    assignmentFormOpen.value = false
    clearSuggestionEntry()
  }

  function pinReviewSuggestion(pinned) {
    suggestionPinned.value = Boolean(pinned)
  }

  async function offerReviewSuggestion(studentId, recipientId) {
    const token = ++suggestionToken
    reviewSuggestion.value = null
    reviewSuggestionError.value = ''
    const suggestion = await loadReviewSuggestion(studentId, {
      recipientId,
      openAssignments: assignmentRows.value,
    }, (id) => learningApi.getTeacherAssignmentSuggestions(id))
    if (token !== suggestionToken) return null
    reviewSuggestion.value = suggestion
    return suggestion
  }

  function prefillRevisionRecommendation(row) {
    const student = profile.value?.student
    if (!student?.id || !row?.surah_number) return
    editingAssignmentId.value = null
    rememberRosterStudent(student)
    ensureAssignmentContext()
    assignment.value = applyTeacherTaskType({
      ...defaultAssignmentForm(surahs.value),
      student_id: String(student.id),
      surah_number: String(row.surah_number),
      ayah_start: Number(row.ayah_start) || 1,
      ayah_end: Number(row.ayah_end) || Number(row.ayah_start) || 1,
      due_at: row.due_on || defaultTeacherDueDate(),
      feedback: row.instructions || '',
      lesson_fields_edited: true,
    }, 'revision')
    formError.value = ''
    formSuccess.value = ''
    assignmentFormOpen.value = true
  }

  function beginSuggestedAssignment(suggestion, mode = 'use') {
    const draft = suggestionAssignmentDraft(suggestion, defaultAssignmentForm(surahs.value), mode)
    if (!draft.form) return draft
    editingAssignmentId.value = null
    clearSuggestionEntry()
    assignmentEntryFocus.value = draft.focus
    assignmentSuggestionNote.value = String(suggestion?.reason || '')
    assignment.value = draft.form
    formError.value = ''
    formSuccess.value = ''
    ensureAssignmentContext()
    assignmentFormOpen.value = true
    return draft
  }

  async function dismissSuggestedAssignment(suggestion) {
    const row = suggestion || reviewSuggestion.value
    if (!row?.id || reviewSuggestionBusy.value) return { dismissed: false, createdAssignment: false }
    reviewSuggestionBusy.value = true
    reviewSuggestionError.value = ''
    try {
      await learningApi.dismissTeacherAssignmentSuggestion(row.id)
      const next = suggestionStateAfterDismiss(reviewSuggestion.value, { ok: true, id: row.id })
      reviewSuggestion.value = next.suggestion
      return { dismissed: true, createdAssignment: false }
    } catch (error) {
      reviewSuggestionError.value = teacherErrorMessage(error, t) || t('teacher.suggestion_dismiss_failed')
      const next = suggestionStateAfterDismiss(reviewSuggestion.value, { ok: false, id: row.id })
      reviewSuggestion.value = next.suggestion
      return { dismissed: false, createdAssignment: false }
    } finally {
      reviewSuggestionBusy.value = false
    }
  }

  async function releaseAcceptedSuggestion(suggestionId) {
    const next = suggestionStateAfterDismiss(reviewSuggestion.value, { ok: true, id: suggestionId })
    reviewSuggestion.value = next.suggestion
    reviewSuggestionError.value = ''
    try {
      await learningApi.dismissTeacherAssignmentSuggestion(suggestionId)
    } catch {
      /* The assignment is already published. Hiding the card is enough. */
    }
  }

  async function beginCreateAssignment(studentId = null) {
    clearSuggestionEntry()
    const id = Number(studentId)
    if (id > 0 && !assignmentRoster.value.length) await loadAssignmentRoster()
    else ensureAssignmentContext()
    editingAssignmentId.value = null
    const base = defaultAssignmentForm(surahs.value)
    if (id > 0) {
      const student = assignmentRoster.value.find((row) => Number(row.id) === id)
        || students.value.find((row) => Number(row.id) === id)
      assignment.value = student
        ? applyStudentLessonContext({ ...base, student_id: String(id) }, student)
        : { ...base, student_id: String(id) }
    } else {
      assignment.value = base
    }
    formError.value = ''
    formSuccess.value = ''
    assignmentFormOpen.value = true
  }

  async function dismissGuidance() {
    const previous = overview.value?.guidance ?? null
    if (!previous || !overview.value) return
    overview.value = { ...overview.value, guidance: null }
    try {
      await learningApi.dismissTeacherGuidance()
    } catch (err) {
      overview.value = { ...overview.value, guidance: previous }
      formError.value = teacherErrorMessage(err, t)
    }
  }

  function beginEditStudentTask(recipient) {
    clearSuggestionEntry()
    const source = recipient?.assignment
    const studentId = recipient?.student_id || profile.value?.student?.id
    if (!source || !studentId) return
    editingAssignmentId.value = source.id
    assignment.value = {
      task_type: resolveTeacherTaskType(source.kind, source.hifz_category, source.activity),
      activity: source.activity || null,
      kind: source.kind,
      hifz_category: source.hifz_category || 'sabaq',
      recording_required: Boolean(source.recording_required),
      student_id: String(studentId),
      surah_number: String(source.surah_number),
      ayah_start: source.ayah_start,
      ayah_end: source.ayah_end,
      repetition_target: source.repetition_target || 1,
      due_at: source.due_at ? String(source.due_at).slice(0, 10) : '',
      priority: source.priority || 'normal',
      feedback: source.feedback || '',
      session_settings: sessionSettingsFromAssignment(source),
    }
    formError.value = ''
    formSuccess.value = ''
    rememberRosterStudent(profile.value?.student)
    ensureAssignmentContext()
    assignmentFormOpen.value = true
  }

  function forgetStudentCache(studentIds = []) {
    const ids = [...new Set((studentIds || []).map((id) => String(id)).filter((id) => Number(id) > 0))]
    if (!ids.length) return
    const next = { ...profileSectionPayloads.value }
    ids.forEach((id) => { delete next[id] })
    profileSectionPayloads.value = next
  }

  async function publishTeacherWork(studentIds = []) {
    const ids = [...new Set((studentIds || []).map((id) => Number(id)).filter((id) => id > 0))]
    forgetStudentCache(ids)
    navCache.invalidate()
    assignmentsSnapshotReady.value = false
    const openId = Number(profile.value?.student?.id || 0)
    const affectsOpen = openId > 0 && (!ids.length || ids.includes(openId))
    const jobs = [loadOverview()]
    if (students.value.length || view.value === 'students') {
      jobs.push(loadStudents(Number(studentMeta.value.current_page || 1)))
    }
    if (assignmentRoster.value.length) {
      jobs.push(loadAssignmentRoster())
    }
    if (affectsOpen && view.value === 'student') {
      jobs.push(loadProfile(openId, profileSection.value, false, { force: true }))
    }
    await Promise.all(jobs)
  }

  function studentIdsForAssignment(id) {
    const row = assignmentRows.value.find((item) => Number(item.assignment?.id || item.id) === Number(id))
    return (row?.recipients || []).map((recipient) => recipient.student_id).filter((studentId) => Number(studentId) > 0)
  }

  function studentIdForRecipient(recipientId) {
    for (const row of assignmentRows.value) {
      const match = (row.recipients || []).find((recipient) => Number(recipient.id) === Number(recipientId))
      if (Number(match?.student_id) > 0) return match.student_id
    }
    return null
  }

  /** Optimistic reconcile after return, reopen, approve, and related review mutations. */
  function reconcileAssignmentRecipient(recipientId, recipient) {
    const id = Number(recipientId)
    if (!id || !recipient || typeof recipient !== 'object') return false
    let patched = patchRecipientInAssignmentRows(assignmentRows.value, id, recipient)
    const studentId = Number(recipient.student_id) || Number(studentIdForRecipient(id))
    if (studentId > 0) {
      const studentKey = String(studentId)
      const cached = profileSectionPayloads.value[studentKey]
      if (cached?.tasks?.assignments) {
        patched = patchRecipientInProfileAssignments(cached.tasks.assignments, id, recipient) || patched
      }
      if (Number(profile.value?.student?.id) === studentId) {
        if (profileSection.value === 'tasks' && profile.value.payload?.assignments) {
          patched = patchRecipientInProfileAssignments(profile.value.payload.assignments, id, recipient) || patched
        }
        const sectionPayload = profile.value.sectionPayloads?.tasks
        if (sectionPayload?.assignments) {
          patched = patchRecipientInProfileAssignments(sectionPayload.assignments, id, recipient) || patched
        }
      }
    }
    return patched
  }

  function setMonitorPeriod(period) {
    const next = period === 'month' ? 'month' : 'week'
    const id = profile.value?.student?.id
    if (!id || (next === monitorPeriod.value && profile.value?.monitoring?.period === next)) return
    monitorPeriod.value = next
    return loadProfile(id, profileSection.value, false, { force: true, period: next })
  }

  function refreshStudentProfile() {
    const id = profile.value?.student?.id
    return publishTeacherWork(id ? [id] : [])
  }

  function beginEditAssignment(row) {
    clearSuggestionEntry()
    const source = row?.assignment
    const recipient = row?.recipients?.[0]
    if (!row?.can_manage || !source || !recipient) return
    editingAssignmentId.value = source.id
    assignment.value = {
      task_type: resolveTeacherTaskType(source.kind, source.hifz_category, source.activity),
      activity: source.activity || null,
      kind: source.kind,
      hifz_category: source.hifz_category || 'sabaq',
      recording_required: Boolean(source.recording_required),
      student_id: String(recipient.student_id),
      surah_number: String(source.surah_number),
      ayah_start: source.ayah_start,
      ayah_end: source.ayah_end,
      repetition_target: source.repetition_target || 1,
      due_at: source.due_at ? source.due_at.slice(0, 10) : '',
      priority: source.priority || 'normal',
      feedback: source.feedback || '',
      voice_instructions: source.voice_instructions || null,
      session_settings: sessionSettingsFromAssignment(source),
    }
    formError.value = ''
    formSuccess.value = ''
    assignmentFormOpen.value = true
  }

  async function saveAssignment(voiceDraft = {}) {
    if (assignmentSaving.value) return
    assignmentSaving.value = true
    formError.value = ''
    const acceptedSuggestionId = editingAssignmentId.value ? 0 : Number(assignment.value?.suggestion_id || 0)
    const payload = {
      kind: assignment.value.kind,
      hifz_category: assignment.value.hifz_category || 'sabaq',
      activity: assignment.value.activity || null,
      recording_required: Boolean(assignment.value.recording_required),
      surah_number: Number(assignment.value.surah_number),
      ayah_start: Number(assignment.value.ayah_start),
      ayah_end: Number(assignment.value.ayah_end),
      repetition_target: assignment.value.repetition_target ? Number(assignment.value.repetition_target) : null,
      due_at: assignment.value.due_at || defaultTeacherDueDate(),
      priority: assignment.value.priority || 'normal',
      feedback: assignment.value.feedback || null,
      session_settings: sanitizeTeacherAssignmentSessionSettings(assignment.value.session_settings),
      repeat: assignment.value.repeat || 'never',
      repeat_weekdays: Array.isArray(assignment.value.repeat_weekdays) ? assignment.value.repeat_weekdays : [],
      repeat_ends_on: assignment.value.repeat_ends_on || null,
    }
    const studentIds = !editingAssignmentId.value && Array.isArray(assignment.value.student_ids) && assignment.value.student_ids.length
      ? [...new Set(assignment.value.student_ids.map((id) => Number(id)).filter((id) => id > 0))]
      : [Number(assignment.value.student_id)]
    try {
      const recordings = {
        instruction: voiceDraft.instruction || null,
        recitationDemo: voiceDraft.recitationDemo || null,
        clearInstruction: Boolean(voiceDraft.clearInstruction),
        clearRecitationDemo: Boolean(voiceDraft.clearRecitationDemo),
      }
      if (editingAssignmentId.value) {
        await learningApi.updateTeacherAssignment(editingAssignmentId.value, payload, recordings)
      } else if (payload.repeat && payload.repeat !== 'never') {
        await learningApi.createTeacherAssignment({
          ...payload,
          student_id: studentIds[0],
          student_ids: studentIds,
        }, recordings)
        if (acceptedSuggestionId > 0) await releaseAcceptedSuggestion(acceptedSuggestionId)
        formSuccess.value = studentIds.length > 1 ? t('teacher.task_bulk_done', { n: studentIds.length }) : t('teacher.assign_success')
      } else {
        const failures = []
        let created = 0
        let skippedDuplicates = 0
        for (const studentId of studentIds) {
          const student = assignmentRoster.value.find((row) => Number(row.id) === studentId)
            || students.value.find((row) => Number(row.id) === studentId)
          const name = student?.name || String(studentId)
          const studentLesson = lessonPayloadForStudent(assignment.value, student)
          const studentPayload = {
            ...payload,
            kind: studentLesson.kind,
            hifz_category: studentLesson.hifz_category,
            activity: studentLesson.activity,
            recording_required: studentLesson.recording_required,
            surah_number: studentLesson.surah_number,
            ayah_start: studentLesson.ayah_start,
            ayah_end: studentLesson.ayah_end,
          }
          const duplicate = assignmentRows.value.some((row) => {
            const source = row.assignment || {}
            return source.kind === studentPayload.kind
              && Number(source.surah_number) === studentPayload.surah_number
              && Number(source.ayah_start) === studentPayload.ayah_start
              && Number(source.ayah_end) === studentPayload.ayah_end
              && (row.recipients || []).some((recipient) => Number(recipient.student_id) === studentId && recipient.status !== 'completed')
          })
          if (duplicate) {
            skippedDuplicates += 1
            continue
          }
          try {
            await learningApi.createTeacherAssignment({ ...studentPayload, student_id: studentId }, recordings)
            created += 1
          } catch (err) {
            failures.push(teacherErrorMessage(err, t) || t('teacher.task_bulk_failed', { name }))
          }
        }
        if (!created) {
          if (failures.length) {
            formError.value = failures.join(' ')
          } else if (skippedDuplicates > 0) {
            formError.value = t('teacher.task_bulk_none_created')
          }
          return
        }
        if (acceptedSuggestionId > 0) await releaseAcceptedSuggestion(acceptedSuggestionId)
        formSuccess.value = studentIds.length > 1 ? t('teacher.task_bulk_done', { n: created }) : t('teacher.assign_success')
        if (failures.length) formError.value = failures.join(' ')
      }
      const wasEditing = Boolean(editingAssignmentId.value)
      editingAssignmentId.value = null
      assignment.value = defaultAssignmentForm(surahs.value)
      closeAssignmentForm()
      if (wasEditing) formSuccess.value = t('teacher.task_updated')
      await loadAssignments()
      await publishTeacherWork(studentIds)
    } catch (err) {
      formError.value = teacherErrorMessage(err, t)
    } finally {
      assignmentSaving.value = false
    }
  }

  function beginAssignStudents(ids = []) {
    const unique = [...new Set((ids || []).map((id) => String(id)).filter(Boolean))]
    if (!unique.length) return
    beginCreateAssignment()
    assignment.value = { ...assignment.value, student_id: unique[0], student_ids: unique }
  }

  async function exportStudentProgress() {
    const rows = []
    let page = 1
    let lastPage = 1
    do {
      const payload = await learningApi.getTeacherStudents({ page, per_page: 50 })
      rows.push(...(payload.data || []))
      lastPage = Number(payload.meta?.last_page || 1)
      page += 1
    } while (page <= lastPage)
    const lines = [[
      'Name',
      'Memorised ayahs',
      'Ayahs still in progress',
      productTerm(t, 'wording_match'),
      'Wording checks',
      'Overdue tasks',
      `${productTerm(t, 'review')} queue`,
      'Last activity',
    ].join(',')]
    rows.forEach((student) => {
      const cells = [
        student.name || '',
        student.memorised_ayahs ?? 0,
        student.learning_ayahs ?? 0,
        student.ai_success_rate ?? '',
        student.ai_attempts ?? '',
        student.assignments?.overdue ?? 0,
        student.assignments?.awaiting_confirmation ?? 0,
        student.last_activity_at || '',
      ].map((value) => `"${String(value).replaceAll('"', '""')}"`)
      lines.push(cells.join(','))
    })
    const url = URL.createObjectURL(new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' }))
    const link = document.createElement('a')
    link.href = url
    link.download = 'mutqin-student-progress.csv'
    link.click()
    URL.revokeObjectURL(url)
  }

  async function removeAssignment(id) {
    if (assignmentSaving.value) return
    assignmentSaving.value = true
    formError.value = ''
    formSuccess.value = ''
    try {
      const studentIds = studentIdsForAssignment(id)
      await learningApi.deleteTeacherAssignment(id)
      formSuccess.value = t('teacher.task_removed')
      await loadAssignments()
      await publishTeacherWork(studentIds)
    } catch (err) {
      formError.value = teacherErrorMessage(err, t)
    } finally {
      assignmentSaving.value = false
    }
  }

  async function sendTeacherMessage(recipientId, body, recording = null) {
    const payload = await learningApi.sendTeacherAssignmentMessage(recipientId, body, recording)
    const studentId = studentIdForRecipient(recipientId)
    if (studentId) await publishTeacherWork([studentId])
    return payload?.message || null
  }

  function bootstrapFromUrl() {
    const params = new URLSearchParams(window.location.search)
    const urlView = params.get('view') || 'overview'
    const urlSection = params.get('section') || ''
    if (urlView === 'reviews') {
      view.value = 'assignments'
      assignmentEntryFilter.value = 'submitted'
    } else if (urlView === 'plans' || ((urlSection === 'plan' || urlSection === 'plans') && urlView !== 'student')) {
      view.value = 'plans'
      plansStudentId.value = params.get('student') || ''
    } else {
      view.value = TEACHER_VIEWS.includes(urlView) ? urlView : 'overview'
      if (view.value === 'plans') plansStudentId.value = params.get('student') || ''
      if (view.value === 'assignments') {
        const status = params.get('assignment_status') || ''
        if (['submitted', 'progress', 'overdue', 'done'].includes(status)) assignmentEntryFilter.value = status
      }
    }
    profileSection.value = resolveProfileSection(urlSection || 'tasks')
    const taskId = Number(params.get('task') || 0)
    const attemptId = Number(params.get('attempt') || 0)
    const taskFilter = params.get('task_filter') || ''
    profileFocus.value = (taskId || attemptId || taskFilter)
      ? { taskId: taskId || null, attemptId: attemptId || null, filter: taskFilter }
      : null
    const days = Number(params.get('days'))
    chartDays.value = TEACHER_CHART_DAY_OPTIONS.includes(days) ? days : 30
    const defaults = defaultStudentFilters()
    filters.value = Object.fromEntries(
      Object.keys(defaults).map((key) => {
        const value = params.get(key)
        return [key, value != null && value !== '' ? value : defaults[key]]
      }),
    )
  }

  function bootstrapLoadsForView(currentView) {
    const jobs = []
    if (!navCache.fresh(`overview:${chartDays.value}`)) jobs.push(loadOverview())
    if (currentView === 'students') {
      jobs.push(loadStudents(1))
      if (!navCache.fresh('roster')) jobs.push(loadAssignmentRoster())
    } else if (currentView === 'assignments') {
      jobs.push(loadAssignments())
      jobs.push(loadAssignmentRoster())
    } else if (currentView === 'messages') {
      jobs.push(loadAssignmentRoster())
    } else if (currentView === 'settings') {
      jobs.push(loadTeacherGroups())
    }
    return jobs
  }

  async function bootstrapData() {
    const epoch = navigationEpoch
    const jobs = bootstrapLoadsForView(view.value)
    if (jobs.length) await Promise.all(jobs)
    if (sessionExpired.value || epoch !== navigationEpoch) return
    const params = new URLSearchParams(window.location.search)
    if (sessionExpired.value || epoch !== navigationEpoch) return
    if (view.value === 'student' && params.get('student')) {
      await loadProfile(params.get('student'), params.get('section') || 'tasks', false, { force: Boolean(profileFocus.value) })
    }
  }

  // Resolve direct section URLs before Vue paints the initial overview shell.
  if (typeof window !== 'undefined') bootstrapFromUrl()

  onMounted(() => {
    refreshRecentStudentsFromStorage()
    if (!featuresEnabled.value || !teacherUserId.value) {
      loading.value = false
      return
    }
    bootstrapData()
    window.addEventListener('popstate', onHistoryNavigation)
  })

  onUnmounted(() => {
    window.removeEventListener('popstate', onHistoryNavigation)
    clearTimeout(searchTimer.value)
    if (successTimer) clearTimeout(successTimer)
  })

  function onHistoryNavigation() {
    void recordTeacherActivity('navigation')
    noteNavigation()
    profileRequestId += 1
    bootstrapFromUrl()
    bootstrapData()
  }

  return {
    t,
    TEACHER_ADMIN_NAV,
    TEACHER_NAV,
    TEACHER_PROFILE_TABS,
    TEACHER_CHART_DAY_OPTIONS,
    view,
    loading,
    error,
    failureKind,
    sessionExpired,
    formError,
    overview,
    chartDays,
    overviewRefreshing,
    overviewError,
    students,
    assignmentRoster,
    studentsLoading,
    studentsLoaded,
    studentsRefreshing,
    studentsLoadingMore,
    studentMeta,
    filters,
    profile,
    profileLoadStudentId,
    profileSection,
    profileLearningSubview,
    profileLoading,
    profileFocus,
    assignmentRows,
    assignmentsSnapshotReady,
    assignmentEntryFilter,
    plansStudentId,
    openPlans,
    assignmentsLoading,
    assignmentsSettled,
    assignmentSaving,
    assignment,
    assignmentFormOpen,
    assignmentEntryFocus,
    assignmentSuggestionNote,
    reviewSuggestion,
    reviewSuggestionError,
    reviewSuggestionBusy,
    suggestionPinned,
    editingAssignmentId,
    formSuccess,
    attentionPreview,
    teacherGroups,
    featuresEnabled,
    firstName,
    practiceUrl,
    profileUrl,
    surahs,
    kpiCards,
    practiceTime,
    comparisons,
    loadOverview,
    setDays,
    noteNavigation,
    syncUrl,
    openView,
    openStudentsFromKpi,
    openStudentsByLearningStatus,
    openStudentsByProgressJudgement,
    classPerformanceSummary,
    stageDistribution,
    markReviewReviewed,
    queueStudentSearch,
    loadStudents,
    loadMoreStudents,
    openStudent,
    loadProfile,
    retryProfileLoad,
    setMonitorPeriod,
    metric,
    beginCreateAssignment,
    closeAssignmentForm,
    beginSuggestedAssignment,
    prefillRevisionRecommendation,
    dismissSuggestedAssignment,
    offerReviewSuggestion,
    pinReviewSuggestion,
    dismissGuidance,
    beginAssignStudents,
    exportStudentProgress,
    beginEditAssignment,
    beginEditStudentTask,
    refreshStudentProfile,
    reconcileAssignmentRecipient,
    archiveStudent,
    restoreStudent,
    publishTeacherWork,
    saveAssignment,
    removeAssignment,
    sendTeacherMessage,
    loadAssignments,
    openAssignRevision,
    prefillAssignmentFromStudent,
    isNavActive: (id) => isTeacherNavActive(view.value, id),
    formatWhen: formatTeacherWhen,
    studentInitial,
    weakLabel: (student) => weakLabel(student, t),
    revisionLabel: (student) => revisionLabel(student, t),
    assignmentLabel: (counts) => assignmentLabel(counts, t),
    sessionLabel: (session) => sessionLabel(session, t),
    issueLabel: (issues) => issueLabel(issues, t, formatterLocale.value),
    loadTeacherGroups,
    loadAssignmentRoster,
    recentStudents,
    directoryStudents,
  }
}
