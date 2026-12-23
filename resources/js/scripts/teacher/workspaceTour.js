export const TEACHER_TOUR_VERSION = 4

/** Spotlight steps for the private beta teacher workspace (no getting-started checklist). */
export const TEACHER_TOUR_STEPS = [
  {
    id: 'students',
    view: 'students',
    sheet: false,
    selectors: ['[data-tour="teacher-add-student"]', '[data-tour="teacher-students"]'],
    titleKey: 'teacher.beta_tour_students_title',
    bodyKey: 'teacher.beta_tour_students_body',
  },
  {
    id: 'assignments',
    view: 'assignments',
    sheet: false,
    selectors: ['[data-tour="teacher-new-assignment"]', '[data-tour="teacher-assignments"]'],
    titleKey: 'teacher.beta_tour_assignments_title',
    bodyKey: 'teacher.beta_tour_assignments_body',
  },
  {
    id: 'reviews',
    view: 'reviews',
    sheet: false,
    selectors: ['[data-sandbox-tour="nav-assignments-review"]', '[data-tour="teacher-assignments"]'],
    titleKey: 'beta_setup.checklist.reviews.title',
    bodyKey: 'beta_setup.checklist.reviews.body',
  },
  {
    id: 'plans',
    view: 'plans',
    sheet: false,
    selectors: ['[data-tour="teacher-create-plan"]', '[data-tour="teacher-plans"]'],
    titleKey: 'teacher.beta_tour_plans_title',
    bodyKey: 'teacher.beta_tour_plans_body',
  },
  {
    id: 'messages',
    view: 'messages',
    sheet: false,
    selectors: ['[data-tour="teacher-messages"]'],
    titleKey: 'teacher.beta_tour_messages_title',
    bodyKey: 'teacher.beta_tour_messages_body',
  },
  {
    id: 'attendance',
    view: 'attendance',
    sheet: false,
    selectors: ['[data-tour="teacher-attendance"]'],
    titleKey: 'teacher.beta_tour_attendance_title',
    bodyKey: 'teacher.beta_tour_attendance_body',
  },
  {
    id: 'settings',
    view: 'settings',
    sheet: false,
    selectors: ['[data-tour="teacher-settings"]'],
    titleKey: 'teacher.beta_tour_settings_title',
    bodyKey: 'teacher.beta_tour_settings_body',
  },
]

export function resumeTeacherTourStep(tour = {}) {
  if (tour.status === 'completed') return 0
  const step = Number(tour.step) || 0
  const max = TEACHER_TOUR_STEPS.length - 1
  if (Number(tour.version) === TEACHER_TOUR_VERSION) {
    return Math.max(0, Math.min(max, step))
  }
  // Older tours started with Overview and included unrelated destinations.
  const legacy = step <= 1 ? 0 : step === 2 ? 1 : step === 3 ? 2 : step >= 5 ? max : 3
  return Math.max(0, Math.min(max, legacy))
}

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