import { setMobileRefreshGuard } from './mobileRefreshGuards.js'
import { runMobileRefreshHandler } from './mobileRefreshHub.js'

export function teacherMobileRefreshBlocked({
  assignmentFormOpen = false,
  assignmentSaving = false,
  studentImportOpen = false,
} = {}) {
  return Boolean(assignmentFormOpen || assignmentSaving || studentImportOpen)
}

export function syncTeacherMobileRefreshGuards({
  assignmentFormOpen,
  assignmentSaving,
  studentImportOpen,
}) {
  setMobileRefreshGuard('teacher-assignment-form', Boolean(assignmentFormOpen || assignmentSaving))
  setMobileRefreshGuard('teacher-student-import', Boolean(studentImportOpen))
}

export async function runTeacherMobileRefresh(dashboard) {
  if (!dashboard) return
  const view = dashboard.view?.value ?? dashboard.view

  switch (view) {
    case 'overview':
      await dashboard.loadOverview()
      return
    case 'students':
      await dashboard.loadStudents(Number(dashboard.studentMeta?.value?.current_page || dashboard.studentMeta?.current_page || 1), false, { soft: true })
      await dashboard.loadOverview()
      return
    case 'assignments':
      await Promise.all([
        dashboard.loadAssignments(),
        dashboard.loadAssignmentRoster(),
        dashboard.loadOverview(),
      ])
      return
    case 'messages':
      await dashboard.loadStudents(1, false, { soft: true })
      await runMobileRefreshHandler('teacher-messages')
      return
    case 'attendance':
      await runMobileRefreshHandler('teacher-attendance')
      return
    case 'student':
      await dashboard.refreshStudentProfile?.()
      return
    case 'plans':
      await dashboard.loadOverview()
      return
    case 'settings':
      await Promise.all([dashboard.loadOverview(), dashboard.loadTeacherGroups?.()])
      return
    default:
      await dashboard.loadOverview()
  }
}