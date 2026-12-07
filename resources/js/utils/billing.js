/**
 * Client-side subscription helpers.
 * Mirrors User::effectiveSubscriptionTier / hasPremiumAccess / hasProAccess.
 */

function isUnrestricted() {
  if (typeof window === 'undefined') return false
  return window.mutqinUnrestrictedSubscription !== false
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
  if (isUnrestricted() || auth?.has_premium_access === true || isAdmin(auth)) {
    return true
  }

  const tier = resolveSubscriptionTier(auth)

  return tier === 'premium' || tier === 'pro'
}

export function hasProAccess(auth = {}) {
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

function serverAllowance(key, auth = {}) {
  if (typeof window === 'undefined' || !window.mutqinEntitlements) {
    return undefined
  }

  const snapshot = window.mutqinEntitlements
  const allowances = snapshot.allowances
  if (!allowances || !Object.prototype.hasOwnProperty.call(allowances, key)) {
    return undefined
  }

  if (snapshot.override !== 'super_admin' && resolveSubscriptionTier(auth) !== String(snapshot.tier || 'free')) {
    return undefined
  }

  return allowances[key]
}

export function maxSavedSessionsForTier(auth = {}) {
  const allowance = serverAllowance('saved_sessions', auth)
  if (allowance !== undefined) {
    return allowance === null ? Number.POSITIVE_INFINITY : allowance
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

  return freeSavedSessionsLimit()
}