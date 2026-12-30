/**
 * Client-side subscription helpers.
 * Access comes from the server entitlement snapshot. Loading is not Free.
 */

function snapshot() {
  if (typeof window === 'undefined') return null
  const value = window.mutqinEntitlements
  return value && typeof value === 'object' ? value : null
}

export function entitlementsReady() {
  return snapshot() !== null
}

function isUnrestricted() {
  if (typeof window === 'undefined') return false
  return window.mutqinUnrestrictedSubscription === true
}

function isAdmin(auth = {}) {
  return !!auth?.is_admin
}

function isPaid(auth = {}) {
  if (isAdmin(auth) || auth?.has_paid_access === true) {
    return true
  }

  const status = String(auth?.subscription_status || '').toLowerCase()

  return status === 'trialing' || status === 'active' || status === 'lifetime'
}

export function resolveSubscriptionTier(auth = {}) {
  const current = snapshot()
  if (current) {
    if (current.override === 'super_admin') return 'pro'
    const plan = String(current.access?.effective_plan || current.plan || '').toLowerCase()
    if (plan === 'premium_plus' || current.tier === 'pro') return 'pro'
    if (plan === 'premium' || current.tier === 'premium') return 'premium'
    if (plan === 'free' || current.tier === 'free') return 'free'
  }

  if (!entitlementsReady()) {
    return null
  }

  if (isAdmin(auth)) {
    return 'pro'
  }

  const tier = String(auth?.subscription_tier || 'free').toLowerCase()

  if (!isPaid(auth)) {
    return 'free'
  }

  if (tier === 'premium' || tier === 'pro') {
    return tier
  }

  return 'free'
}

export function hasActiveSubscription(auth = {}) {
  return isPaid(auth)
}

export function hasPremiumAccess(auth = {}) {
  const current = snapshot()
  if (current) {
    if (current.override === 'super_admin' || isUnrestricted()) return true
    const features = current.features || {}
    if (features.memorisation === 'advanced' || features.analytics === 'advanced') return true
    const plan = String(current.access?.effective_plan || current.plan || '').toLowerCase()
    return plan === 'premium' || plan === 'premium_plus' || current.tier === 'premium' || current.tier === 'pro'
  }

  if (!entitlementsReady()) {
    return false
  }

  if (isUnrestricted() || auth?.has_premium_access === true || isAdmin(auth)) {
    return true
  }

  const tier = resolveSubscriptionTier(auth)

  return tier === 'premium' || tier === 'pro'
}

export function isSuperAdminOverride() {
  const current = snapshot()
  return current?.override === 'super_admin' || isUnrestricted()
}

export function entitlementFeatures() {
  const current = snapshot()
  return current?.features && typeof current.features === 'object' ? current.features : null
}

export function canUseMemorisationAdvanced() {
  if (isSuperAdminOverride()) return true
  const features = entitlementFeatures()
  if (features && Object.prototype.hasOwnProperty.call(features, 'memorisation')) {
    return features.memorisation === 'advanced'
  }
  return entitlementsReady() && hasPremiumAccess()
}

export function canUseWordByWord() {
  if (isSuperAdminOverride()) return true
  const features = entitlementFeatures()
  if (features && Object.prototype.hasOwnProperty.call(features, 'word_by_word')) {
    return features.word_by_word === true
  }
  return entitlementsReady() && hasPremiumAccess()
}

export function canUseAdvancedAnalytics() {
  if (isSuperAdminOverride()) return true
  const features = entitlementFeatures()
  if (features && Object.prototype.hasOwnProperty.call(features, 'analytics')) {
    return features.analytics === 'advanced'
  }
  return features?.weak_ayahs === true
}

export function canUseOfflineAudio() {
  if (isSuperAdminOverride()) return true
  const features = entitlementFeatures()
  return !!features && features.offline_audio === true
}

export function canUseAdaptiveAssessment() {
  if (isSuperAdminOverride()) return true
  const features = entitlementFeatures()
  if (features && Object.prototype.hasOwnProperty.call(features, 'adaptive_assessment')) {
    return features.adaptive_assessment === true
  }
  return canUseMemorisationAdvanced()
}

export function canUsePracticePlanRetest() {
  if (isSuperAdminOverride()) return true
  const features = entitlementFeatures()
  if (features && Object.prototype.hasOwnProperty.call(features, 'practice_plan_retest')) {
    return features.practice_plan_retest === true
  }
  return entitlementsReady() && hasProAccess()
}

export function canUseHifzPlanWrite() {
  if (isSuperAdminOverride()) return true
  const features = entitlementFeatures()
  if (features && Object.prototype.hasOwnProperty.call(features, 'hifz_plan_write')) {
    return features.hifz_plan_write === true
  }
  return canUseMemorisationAdvanced()
}

export function canExportAdvancedReports() {
  if (isSuperAdminOverride()) return true
  const reports = entitlementFeatures()?.reports
  if (reports && typeof reports === 'object') {
    return reports.advanced_pdf === true || reports.complete_progress === true
  }
  return canUseAdvancedAnalytics()
}

export function hasProAccess(auth = {}) {
  const current = snapshot()
  if (current) {
    if (current.override === 'super_admin' || isUnrestricted()) return true
    if (current.features && Object.prototype.hasOwnProperty.call(current.features, 'offline_audio')) {
      return current.features.offline_audio === true
    }
    const plan = String(current.access?.effective_plan || current.plan || '').toLowerCase()
    return plan === 'premium_plus' || current.tier === 'pro'
  }

  if (!entitlementsReady()) {
    return false
  }

  if (isUnrestricted() || auth?.has_pro_access === true || isAdmin(auth)) {
    return true
  }

  return resolveSubscriptionTier(auth) === 'pro'
}

export function freeSavedSessionsLimit() {
  if (typeof window === 'undefined') {
    return 5
  }

  const configured = Number(window.mutqinBilling?.freeSavedSessions)

  return Number.isFinite(configured) && configured >= 0 ? configured : 5
}

export function premiumSavedSessionsLimit() {
  if (typeof window === 'undefined') {
    return 10
  }

  const configured = Number(window.mutqinBilling?.premiumSavedSessions)

  return Number.isFinite(configured) && configured >= 0 ? configured : 10
}

function serverAllowance(key) {
  const current = snapshot()
  if (!current) {
    return undefined
  }

  const allowances = current.allowances
  if (!allowances || !Object.prototype.hasOwnProperty.call(allowances, key)) {
    return undefined
  }

  return allowances[key]
}

export function maxSavedSessionsForTier(auth = {}) {
  const allowance = serverAllowance('saved_sessions')
  if (allowance !== undefined) {
    return allowance === null ? Number.POSITIVE_INFINITY : allowance
  }

  if (!entitlementsReady()) {
    return null
  }

  if (isUnrestricted()) {
    return Number.POSITIVE_INFINITY
  }

  const tier = resolveSubscriptionTier(auth)

  if (tier === 'pro') {
    return Number.POSITIVE_INFINITY
  }

  if (tier === 'premium') {
    return premiumSavedSessionsLimit()
  }

  if (tier === 'free') {
    return freeSavedSessionsLimit()
  }

  return null
}
