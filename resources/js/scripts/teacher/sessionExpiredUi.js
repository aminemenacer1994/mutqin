/** Marks the page so blade chrome matches the teacher session-expired UI. */
export function markTeacherSessionExpiredUi() {
  if (typeof document === 'undefined') return
  document.documentElement.dataset.teacherSessionExpired = '1'
}