import { reactive, readonly } from 'vue'
import { classifyRequestFailure, sanitizeUserFacingError } from './networkStatus.js'

/** @typedef {'success'|'warning'|'error'|'info'} ToastKind */

export const APP_TOAST_EVENT = 'mutqin:app-toast'

const DEDUPE_MS = 1400
const DEFAULT_TTLS = {
  success: 3400,
  info: 3600,
  warning: 5200,
  error: 7200,
}

const recentKeys = new Map()

export const appToastState = reactive({
  current: null,
  timer: null,
})

/**
 * @param {ToastKind} kind
 */
function normaliseKind(kind) {
  const value = String(kind || 'info').toLowerCase()
  if (value === 'success' || value === 'warning' || value === 'error' || value === 'info') return value
  return 'info'
}

/**
 * @param {ToastKind} kind
 * @param {string} message
 */
function dedupeKey(kind, message) {
  return `${kind}::${String(message || '').trim()}`
}

/**
 * @param {string} key
 * @param {{ force?: boolean }} [opts]
 */
function isDuplicate(key, opts = {}) {
  if (opts.force) return false
  const at = recentKeys.get(key)
  if (!at) return false
  if (Date.now() - at < DEDUPE_MS) return true
  recentKeys.delete(key)
  return false
}

function rememberKey(key) {
  recentKeys.set(key, Date.now())
  if (recentKeys.size > 24) {
    const cutoff = Date.now() - DEDUPE_MS * 4
    for (const [k, ts] of recentKeys) {
      if (ts < cutoff) recentKeys.delete(k)
    }
  }
}

function clearToastTimer() {
  if (appToastState.timer) {
    clearTimeout(appToastState.timer)
    appToastState.timer = null
  }
}

export function dismissAppToast() {
  clearToastTimer()
  appToastState.current = null
}

/**
 * @param {{
 *   message: string,
 *   kind?: ToastKind,
 *   durationMs?: number,
 *   force?: boolean,
 *   action?: { key?: string, label?: string, payload?: unknown } | null,
 *   important?: boolean,
 * }} options
 */
export function pushAppToast(options = {}) {
  const message = String(options.message || '').trim()
  if (!message) return false

  const kind = normaliseKind(options.kind)
  const key = dedupeKey(kind, message)
  if (isDuplicate(key, options)) return false
  rememberKey(key)

  clearToastTimer()
  appToastState.current = {
    message,
    kind,
    at: Date.now(),
    actionKey: options.action?.key || '',
    actionLabel: String(options.action?.label || '').trim(),
    actionPayload: options.action?.payload ?? null,
    important: !!options.important || kind === 'error',
  }

  const ttl = Number(options.durationMs) || DEFAULT_TTLS[kind] || 3500
  const shownAt = appToastState.current.at
  if (ttl > 0) {
    appToastState.timer = setTimeout(() => {
      if (appToastState.current?.at === shownAt) {
        dismissAppToast()
      }
    }, ttl + 40)
  }

  if (typeof window !== 'undefined') {
    try {
      window.dispatchEvent(new CustomEvent(APP_TOAST_EVENT, {
        detail: { kind, message },
      }))
    } catch (_) { /* ignore */ }
  }

  return true
}

/**
 * Map an HTTP / axios failure to concise UI copy.
 * @param {unknown} error
 * @param {{ t?: (key: string, params?: object) => string, fallback?: string }} [options]
 */
export function messageFromRequestError(error, options = {}) {
  const t = typeof options.t === 'function' ? options.t : (key) => key
  const fallback = sanitizeUserFacingError(
    options.fallback || t('common.status.errorDesc') || 'Please try again in a moment.',
    t('common.status.errorDesc') || 'Please try again in a moment.',
  )

  if (!error) return fallback

  const kind = classifyRequestFailure(error)
  if (kind === 'offline') {
    return t('common.status.networkDesc') || t('common.status.offlineDesc') || fallback
  }

  const status = Number(error?.response?.status || 0)
  const errors = error?.response?.data?.errors
  if (errors && typeof errors === 'object') {
    const first = Object.values(errors).flat()[0]
    if (first) return sanitizeUserFacingError(first, fallback)
  }

  const serverMessage = error?.response?.data?.message
  if (serverMessage) return sanitizeUserFacingError(serverMessage, fallback)

  if (status === 403) return sanitizeUserFacingError(t('teacher.access_forbidden'), fallback)
  if (status === 404) return sanitizeUserFacingError(t('teacher.student_unavailable'), fallback)
  if (status >= 500) return fallback

  return sanitizeUserFacingError(error?.message, fallback)
}

/**
 * Show feedback from an async action. Skips success when the outcome failed or was partial.
 * @param {{
 *   ok?: boolean,
 *   error?: unknown,
 *   data?: { success?: boolean, ok?: boolean, message?: string } | null,
 *   successMessage?: string,
 *   errorMessage?: string,
 *   warningMessage?: string,
 *   partial?: boolean,
 *   t?: (key: string, params?: object) => string,
 * }} options
 */
export function notifyRequestOutcome(options = {}) {
  const t = typeof options.t === 'function' ? options.t : (key) => key
  const explicitError = String(options.errorMessage || '').trim()
  const explicitWarn = String(options.warningMessage || '').trim()
  const successMessage = String(options.successMessage || '').trim()

  const data = options.data && typeof options.data === 'object' ? options.data : null
  const dataRejected = data && (data.success === false || data.ok === false)

  const failed = options.ok === false || !!options.error || dataRejected
  const partial = !!options.partial

  if (partial && explicitWarn) {
    return pushAppToast({ kind: 'warning', message: explicitWarn })
  }

  if (partial && successMessage && explicitError) {
    return pushAppToast({
      kind: 'warning',
      message: `${successMessage} ${explicitError}`.trim(),
    })
  }

  if (failed) {
    const resolved = explicitError
      || (options.error ? messageFromRequestError(options.error, { t }) : '')
      || (data?.message ? sanitizeUserFacingError(data.message, t('common.status.errorDesc')) : '')
      || t('common.status.errorDesc')
    return pushAppToast({ kind: 'error', message: resolved })
  }

  if (successMessage) {
    return pushAppToast({ kind: 'success', message: successMessage })
  }

  return false
}

export function runAppToastAction() {
  const current = appToastState.current
  if (!current?.actionKey) return null
  const payload = {
    key: current.actionKey,
    payload: current.actionPayload,
  }
  dismissAppToast()
  return payload
}

export const readOnlyAppToastState = readonly(appToastState)