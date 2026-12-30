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

export function intervalFromPlanKey(plan) {
  const key = String(plan || '').toLowerCase()
  if (key.includes('year')) return 'annual'
  if (key.includes('lifetime')) return 'lifetime'
  if (key.includes('month')) return 'monthly'
  return ''
}

export function canOfferPremiumPlusTrial({
  publicCheckoutEnabled = true,
  billingCycle = 'monthly',
  superAdmin = false,
  authenticated = false,
  currentCard = '',
  trialUsed = false,
  trialEligible = false,
  trialOperational = false,
} = {}) {
  return publicCheckoutEnabled
    && trialOperational
    && trialEligible
    && billingCycle !== 'lifetime'
    && !superAdmin
    && authenticated
    && currentCard === 'free'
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
  trialOperational = false,
  checkoutPlanKey = '',
  currentPlanKey = '',
  billingCycle = 'monthly',
  labels = {},
  checkoutFormId = '',
  btnClass = '',
} = {}) {
  const currentCard = authenticated ? cardIdFromTier(currentTier) : ''
  const scheduledCard = scheduledPlan ? cardIdFromPlanKey(scheduledPlan) : ''
  const isCurrent = Boolean(currentCard) && cardId === currentCard
  const isScheduled = Boolean(scheduledCard) && scheduledCard === cardId && !isCurrent
  const currentInterval = intervalFromPlanKey(currentPlanKey)
  const selectedInterval = billingCycle === 'annual' ? 'annual' : (billingCycle === 'lifetime' ? 'lifetime' : 'monthly')
  const cadenceChange = isCurrent && currentCard !== 'free' && currentInterval && currentInterval !== selectedInterval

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

  if (cadenceChange && checkoutPlanKey && publicCheckoutEnabled) {
    return {
      ctaType: 'link',
      ctaHref: `/billing/checkout-preview?plan=${encodeURIComponent(checkoutPlanKey)}`,
      ctaLabel: labels.changeInterval || labels.manage || '',
      ctaClass: btnClass,
      isCurrent: true,
      isScheduled: false,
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

  if (cardId === 'free' && authenticated && currentCard && currentCard !== 'free') {
    return {
      ctaType: 'link',
      ctaHref: '/progress?tab=profile&section=subscription',
      ctaLabel: labels.managePlan || labels.manage || '',
      ctaClass: btnClass,
      isCurrent: false,
      isScheduled: false,
    }
  }

  if (!publicCheckoutEnabled) {
    return { ctaType: 'none', isCurrent: false, isScheduled: false }
  }

  const rankDelta = (RANK[cardId] ?? 0) - (RANK[currentCard || 'free'] ?? 0)
  const plusTrial = canOfferPremiumPlusTrial({
    publicCheckoutEnabled,
    billingCycle,
    superAdmin,
    authenticated,
    currentCard,
    trialUsed,
    trialEligible,
    trialOperational,
  })
  const plusLabel = plusTrial
    ? (labels.startTrial || '')
    : (authenticated && currentCard !== 'free' ? (labels.upgradePlus || '') : (labels.unlockPlus || labels.choose || ''))

  if (!authenticated) {
    const label = cardId === 'free'
      ? (labels.getStartedFree || '')
      : (cardId === 'premium' ? (labels.unlockPremium || labels.choose || '') : plusLabel)
    return {
      ctaType: 'link',
      ctaHref: cardId === 'free' ? '/register' : `/register?plan=${checkoutPlanKey}`,
      ctaLabel: label,
      ctaClass: btnClass,
      isCurrent: false,
      isScheduled: false,
    }
  }

  let label = labels.choose || labels.manage || ''
  if (rankDelta > 0) {
    label = cardId === 'premium' ? (labels.unlockPremium || labels.upgrade || '') : plusLabel
  } else if (rankDelta < 0) {
    label = labels.downgrade || ''
  }

  if (rankDelta !== 0 && checkoutPlanKey) {
    return {
      ctaType: 'link',
      ctaHref: `/billing/checkout-preview?plan=${encodeURIComponent(checkoutPlanKey)}`,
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
      ctaLabel: labels.manage || '',
      ctaClass: btnClass,
      isCurrent: false,
      isScheduled: false,
    }
  }

  return { ctaType: 'none', isCurrent: false, isScheduled: false }
}
