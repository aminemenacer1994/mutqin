const RANK = { free: 0, premium: 1, premium_plus: 2 }

export function cardIdFromPlanKey(plan) {
  const key = String(plan || '').toLowerCase()
  if (!key || key === 'free' || key === 'none') return 'free'
  if (key.includes('plus') || key.startsWith('pro') || key.includes('legacy')) return 'premium_plus'
  if (key.includes('premium')) return 'premium'
  return 'free'
}

export function cardIdFromTier(tier) {
  const value = String(tier || 'free').toLowerCase()
  if (value === 'pro' || value === 'premium_plus') return 'premium_plus'
  return value === 'premium' ? 'premium' : 'free'
}

export function canOfferPremiumPlusTrial({
  publicCheckoutEnabled = true,
  billingCycle = 'monthly',
  superAdmin = false,
  authenticated = false,
  currentCard = '',
  trialUsed = false,
} = {}) {
  return publicCheckoutEnabled
    && billingCycle !== 'lifetime'
    && !superAdmin
    && (!authenticated || currentCard === 'free')
    && !trialUsed
}

/**
 * Pricing-card action from live billing state.
 * Labels and prices stay with the caller so nothing is hardcoded here.
 */
export function resolvePricingCta({
  cardId,
  currentTier = 'free',
  authenticated = false,
  hasPaidAccess = false,
  canManageBilling = false,
  publicCheckoutEnabled = true,
  superAdmin = false,
  scheduledPlan = '',
  trialEligible = false,
  trialUsed = false,
  checkoutPlanKey = '',
  labels = {},
  checkoutFormId = '',
  btnClass = '',
} = {}) {
  const currentCard = authenticated ? cardIdFromTier(currentTier) : ''
  const scheduledCard = scheduledPlan ? cardIdFromPlanKey(scheduledPlan) : ''
  const isCurrent = Boolean(currentCard) && cardId === currentCard
  const isScheduled = Boolean(scheduledCard) && scheduledCard === cardId && !isCurrent

  if (superAdmin) {
    if (cardId === 'premium_plus') {
      return {
        ctaType: 'current',
        ctaLabel: labels.fullAccess || '',
        isCurrent: true,
        isScheduled: false,
      }
    }
    return { ctaType: 'none', isCurrent: false, isScheduled: false }
  }

  if (isScheduled) {
    return {
      ctaType: 'current',
      ctaLabel: labels.scheduled || '',
      isCurrent: false,
      isScheduled: true,
    }
  }

  if (isCurrent) {
    if (canManageBilling && currentCard !== 'free') {
      return {
        ctaType: 'portal',
        ctaLabel: labels.manage || '',
        ctaClass: btnClass,
        isCurrent: true,
        isScheduled: false,
      }
    }
    return {
      ctaType: 'current',
      ctaLabel: labels.current || '',
      isCurrent: true,
      isScheduled: false,
    }
  }

  // Free is not a Stripe product. For an existing paid subscriber, route to
  // billing management (where cancellation is handled) instead of posting the
  // Free card's placeholder checkout key as a Premium purchase.
  if (cardId === 'free' && authenticated && currentCard && currentCard !== 'free') {
    return canManageBilling
      ? {
          ctaType: 'portal',
          ctaLabel: labels.manage || '',
          ctaClass: btnClass,
          isCurrent: false,
          isScheduled: false,
        }
      : { ctaType: 'none', isCurrent: false, isScheduled: false }
  }

  if (!publicCheckoutEnabled) {
    return { ctaType: 'none', isCurrent: false, isScheduled: false }
  }

  const rankDelta = (RANK[cardId] ?? 0) - (RANK[currentCard || 'free'] ?? 0)
  const plusLabel = trialEligible && !trialUsed && (!authenticated || currentCard === 'free')
    ? (labels.startTrial || '')
    : (authenticated && currentCard !== 'free' ? (labels.upgradePlus || '') : (labels.unlockPlus || ''))

  let label = labels.manage || ''
  if (!authenticated) {
    label = cardId === 'free'
      ? (labels.getStartedFree || '')
      : (cardId === 'premium' ? (labels.unlockPremium || '') : plusLabel)
    return {
      ctaType: 'link',
      ctaHref: cardId === 'free' ? '/register' : `/register?plan=${checkoutPlanKey}`,
      ctaLabel: label,
      ctaClass: btnClass,
      isCurrent: false,
      isScheduled: false,
    }
  }

  if (rankDelta > 0) {
    label = cardId === 'premium' ? (labels.unlockPremium || '') : plusLabel
  } else if (rankDelta < 0) {
    label = labels.downgrade || ''
  }

  if (rankDelta !== 0 && checkoutPlanKey) {
    return {
      ctaType: 'checkout',
      checkoutPlan: checkoutPlanKey,
      checkoutFormId,
      ctaLabel: label,
      ctaClass: btnClass,
      isCurrent: false,
      isScheduled: false,
    }
  }

  if (hasPaidAccess && canManageBilling) {
    return {
      ctaType: 'portal',
      ctaLabel: label,
      ctaClass: btnClass,
      isCurrent: false,
      isScheduled: false,
    }
  }

  if (hasPaidAccess) {
    return { ctaType: 'none', isCurrent: false, isScheduled: false }
  }

  return {
    ctaType: 'checkout',
    checkoutPlan: checkoutPlanKey,
    checkoutFormId,
    ctaLabel: label,
    ctaClass: btnClass,
    isCurrent: false,
    isScheduled: false,
  }
}
