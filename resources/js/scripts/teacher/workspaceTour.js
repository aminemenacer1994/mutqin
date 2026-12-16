export const TEACHER_TOUR_VERSION = 2

/**
 * One pass through every teacher workspace area.
 * Anchors prefer the visible navigation control, then the section itself.
 * `sheet` opens the mobile More menu so Plans, Attendance, and Account can be highlighted.
 */
export const TEACHER_TOUR_STEPS = [
  {
    id: 'overview',
    view: 'overview',
    sheet: false,
    selectors: ['[data-tour="teacher-overview"]', '[data-teacher-nav="overview"]'],
    compactSelectors: ['[data-teacher-nav="overview"]', '[data-tour="teacher-overview"]'],
    titleKey: 'teacher.beta_tour_overview_title',
    bodyKey: 'teacher.beta_tour_overview_body',
  },
  {
    id: 'students',
    view: 'students',
    sheet: false,
    selectors: ['[data-teacher-nav="students"]', '[data-tour="teacher-students"]'],
    titleKey: 'teacher.beta_tour_students_title',
    bodyKey: 'teacher.beta_tour_students_body',
  },
  {
    id: 'assignments',
    view: 'assignments',
    sheet: false,
    selectors: ['[data-teacher-nav="assignments"]', '[data-tour="teacher-new-assignment"]', '[data-tour="teacher-assignments"]'],
    titleKey: 'teacher.beta_tour_assignments_title',
    bodyKey: 'teacher.beta_tour_assignments_body',
  },
  {
    id: 'plans',
    view: 'plans',
    sheet: true,
    selectors: ['[data-teacher-nav="plans"]', '[data-tour="teacher-plans"]'],
    titleKey: 'teacher.beta_tour_plans_title',
    bodyKey: 'teacher.beta_tour_plans_body',
  },
  {
    id: 'messages',
    view: 'messages',
    sheet: false,
    selectors: ['[data-teacher-nav="messages"]', '[data-tour="teacher-messages"]'],
    titleKey: 'teacher.beta_tour_messages_title',
    bodyKey: 'teacher.beta_tour_messages_body',
  },
  {
    id: 'attendance',
    view: 'attendance',
    sheet: true,
    selectors: ['[data-teacher-nav="attendance"]', '[data-tour="teacher-attendance"]'],
    titleKey: 'teacher.beta_tour_attendance_title',
    bodyKey: 'teacher.beta_tour_attendance_body',
  },
  {
    id: 'settings',
    view: 'settings',
    sheet: true,
    selectors: ['[data-teacher-nav="settings"]', '[data-tour="teacher-settings"]'],
    titleKey: 'teacher.beta_tour_settings_title',
    bodyKey: 'teacher.beta_tour_settings_body',
  },
]

export function visibleTourTarget(selectors) {
  const list = Array.isArray(selectors) ? selectors : []
  for (const selector of list) {
    const nodes = document.querySelectorAll(selector)
    for (const node of nodes) {
      if (!(node instanceof HTMLElement)) continue
      const style = window.getComputedStyle(node)
      if (style.display === 'none' || style.visibility === 'hidden') continue
      const rect = node.getBoundingClientRect()
      if (rect.width < 8 || rect.height < 8) continue
      return node
    }
  }
  return null
}
