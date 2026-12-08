export const TEACHER_TOUR_VERSION = 1

export const TEACHER_TOUR_STEPS = [
  {
    id: 'students',
    view: 'students',
    anchor: '[data-tour="teacher-import-students"]',
    fallback: '[data-tour="teacher-students"]',
    titleKey: 'teacher.beta_tour_students_title',
    bodyKey: 'teacher.beta_tour_students_body',
  },
  {
    id: 'assignments',
    view: 'assignments',
    anchor: '[data-tour="teacher-new-assignment"]',
    fallback: '[data-tour="teacher-assignments"]',
    titleKey: 'teacher.beta_tour_assignments_title',
    bodyKey: 'teacher.beta_tour_assignments_body',
  },
  {
    id: 'plans',
    view: 'plans',
    anchor: '[data-tour="teacher-create-plan"]',
    fallback: '[data-tour="teacher-plans"]',
    titleKey: 'teacher.beta_tour_plans_title',
    bodyKey: 'teacher.beta_tour_plans_body',
  },
  {
    id: 'attendance',
    view: 'attendance',
    anchor: '[data-tour="teacher-attendance"]',
    fallback: '[data-tour="teacher-attendance"]',
    titleKey: 'teacher.beta_tour_attendance_title',
    bodyKey: 'teacher.beta_tour_attendance_body',
  },
  {
    id: 'messages',
    view: 'messages',
    anchor: '[data-tour="teacher-messages"]',
    fallback: '[data-tour="teacher-messages"]',
    titleKey: 'teacher.beta_tour_messages_title',
    bodyKey: 'teacher.beta_tour_messages_body',
  },
]
