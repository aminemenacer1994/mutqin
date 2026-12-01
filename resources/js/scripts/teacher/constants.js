import { defaultAyahRange } from './taskTypes'
import { defaultAssignmentSessionSettings } from './assignmentListeningSettings'

export const TEACHER_VIEWS = ['overview', 'students', 'student', 'plans', 'assignments', 'attendance', 'messages', 'settings']

export const TEACHER_CHART_DAY_OPTIONS = [7, 30, 90]

export const TEACHER_MOBILE_PRIMARY_NAV_IDS = Object.freeze(['overview', 'students', 'assignments', 'messages'])

export const TEACHER_NAV = [
  { id: 'overview', label: 'teacher.nav_overview', mobileLabel: 'teacher.nav_home', icon: 'bi bi-house' },
  { id: 'students', label: 'teacher.nav_students', icon: 'bi bi-people' },
  {
    id: 'assignments',
    label: 'teacher.nav_assignments_desk',
    shortLabel: 'teacher.nav_assignments_short',
    mobileLabel: 'teacher.nav_tasks_short',
    icon: 'bi bi-journal-text',
  },
  { id: 'plans', label: 'teacher.nav_plans', shortLabel: 'teacher.nav_plans_short', icon: 'bi bi-calendar-week', mobile: false },
  { id: 'messages', label: 'teacher.messages', icon: 'bi bi-chat-dots' },
]

/** Administrative destinations grouped at the bottom of the teacher sidebar. Account sits with Log out. */
export const TEACHER_ADMIN_NAV = [
  { id: 'attendance', label: 'teacher.nav_attendance', icon: 'bi bi-calendar-check' },
]

/** Bottom bar on viewports under 992px — five destinations including More. */
export function teacherMobilePrimaryNav() {
  return TEACHER_NAV.filter((item) => TEACHER_MOBILE_PRIMARY_NAV_IDS.includes(item.id))
}

/** Plans, attendance, and account live under More on mobile; desktop sidebar unchanged. */
export function teacherMobileMoreNav() {
  const secondary = TEACHER_NAV.filter((item) => item.id === 'plans')
  return [
    ...secondary,
    ...TEACHER_ADMIN_NAV,
    { id: 'settings', label: 'teacher.nav_settings', icon: 'bi bi-person' },
  ]
}

/** Profile sections. Older links still resolve through canonicalTeacherProfileSection. */
export const TEACHER_PROFILE_TABS = [
  { id: 'overview', label: 'teacher.tab_overview', icon: 'bi bi-grid' },
  { id: 'tasks', label: 'teacher.tab_homework', icon: 'bi bi-clipboard-check' },
  { id: 'progress', label: 'teacher.tab_progress', icon: 'bi bi-graph-up' },
  { id: 'attendance', label: 'teacher.nav_attendance', icon: 'bi bi-calendar-check' },
  { id: 'details', label: 'teacher.tab_details', icon: 'bi bi-person-lines-fill' },
]

export { canonicalTeacherProfileSection, teacherProfileFetchSection } from './profileSections.js'

export const TEACHER_ACCOUNT_TABS = [
  { id: 'profile', label: 'teacher.tab_profile', icon: 'bi bi-person' },
  { id: 'classes', label: 'teacher.account_classes', icon: 'bi bi-people' },
  { id: 'suggestions', label: 'teacher.tab_suggestions', icon: 'bi bi-lightbulb' },
  { id: 'export', label: 'teacher.account_export', icon: 'bi bi-file-earmark-arrow-down' },
  { id: 'connections', label: 'ui.connections_my_title', icon: 'bi bi-diagram-3' },
  { id: 'photo', label: 'dashboard.settings_photo_tab', icon: 'bi bi-camera' },
]

/** Views inside the Learning tab. Recite covers the old Recitation tab. */
export const TEACHER_LEARNING_SUBVIEWS = [
  { id: 'memorisation', label: 'teacher.learning_memorisation' },
  { id: 'recite', label: 'teacher.learning_recite' },
  { id: 'revision', label: 'teacher.learning_revision' },
]

export function defaultTeacherDueDate() {
  const today = new Date()
  return `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`
}

export function defaultAssignmentForm(surahs = []) {
  const surahNumber = '1'
  const range = defaultAyahRange(surahs, surahNumber)
  return {
    task_type: 'nazra',
    activity: 'nazra',
    kind: 'practice',
    hifz_category: 'sabqi',
    recording_required: false,
    student_id: '',
    surah_number: surahNumber,
    ayah_start: range.ayah_start,
    ayah_end: range.ayah_end,
    repetition_target: 1,
    due_at: defaultTeacherDueDate(),
    priority: 'normal',
    feedback: '',
    session_settings: defaultAssignmentSessionSettings(),
  }
}

export function defaultStudentFilters() {
  return {
    q: '',
    group_id: '',
    activity: '',
    performance: '',
    learning_status: '',
    track: '',
    attention: '',
    roster: 'active',
    period: 'week',
    homework: '',
    sort: 'name',
  }
}
