export const TEACHER_TOUR_VERSION = 3

// Optional, short guidance for the three everyday teaching tasks.
export const TEACHER_TOUR_STEPS = [
  {
    id: 'students', view: 'students', sheet: false,
    selectors: ['[data-tour="teacher-add-student"]', '[data-tour="teacher-students"]'],
    titleKey: 'beta_setup.checklist.students.title',
    bodyKey: 'beta_setup.checklist.students.body',
  },
  {
    id: 'assignments', view: 'assignments', sheet: false,
    selectors: ['[data-tour="teacher-new-assignment"]', '[data-tour="teacher-assignments"]'],
    titleKey: 'beta_setup.checklist.assignments.title',
    bodyKey: 'beta_setup.checklist.assignments.body',
  },
  {
    id: 'reviews', view: 'reviews', sheet: false,
    selectors: ['[data-sandbox-tour="nav-assignments-review"]', '[data-tour="teacher-assignments"]'],
    titleKey: 'beta_setup.checklist.reviews.title',
    bodyKey: 'beta_setup.checklist.reviews.body',
  },
]

export function resumeTeacherTourStep(tour = {}) {
  if (tour.status === 'completed') return 0
  const step = Number(tour.step) || 0
  // Older tours started with Overview and included unrelated destinations.
  const current = Number(tour.version) === TEACHER_TOUR_VERSION ? step : (step <= 1 ? 0 : step === 2 ? 1 : 2)
  return Math.max(0, Math.min(TEACHER_TOUR_STEPS.length - 1, current))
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
