import { applyTeacherTaskType, defaultAyahRange } from './taskTypes'
import { defaultAssignmentSessionSettings } from './assignmentListeningSettings'

export const TEACHER_VIEWS = ['overview', 'students', 'student', 'plans', 'assignments', 'attendance', 'messages', 'settings']

export const TEACHER_CHART_DAY_OPTIONS = [7, 30, 90]

export const TEACHER_MOBILE_PRIMARY_NAV_IDS = Object.freeze(['overview', 'students', 'assignments', 'messages', 'settings'])

export const TEACHER_NAV = [
  { id: 'overview', label: 'teacher.nav_overview', mobileLabel: 'teacher.nav_home', icon: 'bi bi-house' },
  { id: 'students', label: 'teacher.nav_students', icon: 'bi bi-people' },
  {
    id: 'assignments',
    label: 'teacher.nav_assignments_desk',
    shortLabel: 'teacher.nav_assignments_short',
    mobileLabel: 'teacher.nav_assignments_short',
    icon: 'bi bi-journal-text',
  },
  { id: 'plans', label: 'teacher.nav_plans', shortLabel: 'teacher.nav_plans_short', icon: 'bi bi-calendar-week', mobile: false },
  { id: 'messages', label: 'teacher.messages', icon: 'bi bi-chat-dots' },
]

/** Administrative destinations grouped at the bottom of the teacher sidebar. Account sits with Log out. */
export const TEACHER_ADMIN_NAV = [
  { id: 'attendance', label: 'teacher.nav_attendance', icon: 'bi bi-calendar-check' },
]

/** Attendance is intentionally omitted from the live sidebar and phone More sheet. */
export function teacherVisibleAdminNav() {
  return []
}

/** Bottom bar on viewports under 992px — five destinations including Account. */
export function teacherMobilePrimaryNav() {
  const primary = TEACHER_NAV.filter((item) => TEACHER_MOBILE_PRIMARY_NAV_IDS.includes(item.id))
  return [
    ...primary,
    { id: 'settings', label: 'teacher.nav_settings', icon: 'bi bi-person' },
  ]
}

/** Plans stay reachable from Account on mobile; attendance is hidden on phone. */
export function teacherMobileMoreNav() {
  return TEACHER_NAV.filter((item) => item.id === 'plans')
}

/** Profile sections. Older links still resolve through canonicalTeacherProfileSection. */
export const TEACHER_PROFILE_TABS = [
  { id: 'tasks', label: 'teacher.tab_homework', icon: 'bi bi-clipboard-check' },
  { id: 'recitations', label: 'teacher.tab_recitations', icon: 'bi bi-stars' },
  { id: 'memorisation', label: 'teacher.tab_progress', icon: 'bi bi-graph-up' },
  { id: 'plans', label: 'teacher.nav_plans', icon: 'bi bi-calendar-week' },
  { id: 'attendance', label: 'teacher.nav_attendance', icon: 'bi bi-calendar-check' },
]

/** Progress and attendance tabs are desktop-only; phone profiles stay on homework, recitations and plans. */
export function teacherProfileTabsForViewport(mobileShell) {
  if (!mobileShell) return TEACHER_PROFILE_TABS
  return TEACHER_PROFILE_TABS.filter((tab) => tab.id !== 'memorisation' && tab.id !== 'attendance')
}

export { canonicalTeacherProfileSection, teacherProfileFetchSection } from './profileSections.js'

export const TEACHER_ACCOUNT_TABS = [
  { id: 'profile', label: 'teacher.tab_profile', icon: 'bi bi-person' },
  { id: 'preferences', label: 'dashboard.settings_preferences_tab', icon: 'bi bi-sliders' },
  { id: 'classes', label: 'teacher.account_classes', icon: 'bi bi-people' },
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
  return applyTeacherTaskType({
    student_id: '',
    student_ids: [],
    surah_number: surahNumber,
    ayah_start: range.ayah_start,
    ayah_end: range.ayah_end,
    repetition_target: 3,
    due_at: defaultTeacherDueDate(),
    priority: 'normal',
    feedback: '',
    session_settings: defaultAssignmentSessionSettings(),
  }, 'hifz')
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
    progress_judgement: '',
    days: '',
    sort: 'newest',
  }
}
