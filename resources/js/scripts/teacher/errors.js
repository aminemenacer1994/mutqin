import { sanitizeUserFacingError } from '../../utils/networkStatus.js'

export function teacherErrorMessage(error, t, context = {}) {
  const status = Number(error?.response?.status || 0)
  if (status === 401) return t('teacher.session_expired')
  if (status === 403) return t('teacher.access_forbidden')
  if (status === 404) return t('teacher.student_unavailable')
  const errors = error?.response?.data?.errors
  if (status === 422 && errors && typeof errors === 'object') {
    const first = Object.values(errors).flat()[0]
    if (first) return sanitizeUserFacingError(String(first), t('teacher.action_failed'))
  }
  if (status === 422 && error?.response?.data?.message) {
    return sanitizeUserFacingError(error.response.data.message, t('teacher.action_failed'))
  }
  const method = String(context.method || error?.config?.method || '').toLowerCase()
  const loading = context.purpose === 'load' || method === 'get'
  if (loading) {
    return t('teacher.load_failed')
  }
  return t('teacher.action_failed')
}
