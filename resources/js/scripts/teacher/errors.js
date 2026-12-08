export function teacherErrorMessage(error, t, context = {}) {
  const status = Number(error?.response?.status || 0)
  if (status === 401) return t('teacher.session_expired')
  if (status === 403) return t('teacher.access_forbidden')
  if (status === 404) return t('teacher.student_unavailable')
  const errors = error?.response?.data?.errors
  if (errors && typeof errors === 'object') {
    const first = Object.values(errors).flat()[0]
    if (first) return String(first)
  }
  const method = String(context.method || error?.config?.method || '').toLowerCase()
  const loading = context.purpose === 'load' || method === 'get'
  if (loading) {
    return t('teacher.load_failed')
  }
  if (status >= 500) return t('teacher.action_failed')
  return error?.response?.data?.message || t('teacher.action_failed')
}
