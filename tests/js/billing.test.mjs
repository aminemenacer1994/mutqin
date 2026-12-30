import assert from 'node:assert/strict'
import {
  canExportAdvancedReports,
  canUseAdaptiveAssessment,
  canUseAdvancedAnalytics,
  canUseOfflineAudio,
  canUsePracticePlanRetest,
  entitlementsReady,
  hasActiveSubscription,
  hasPremiumAccess,
  hasProAccess,
  isSuperAdminOverride,
  maxSavedSessionsForTier,
  resolveSubscriptionTier,
} from '../../resources/js/utils/billing.js'
import {
  catalogueAmount,
  catalogueReady,
  catalogueSavingsPercent,
} from '../../resources/js/utils/catalogueDisplay.js'
import { canOfferPremiumPlusTrial, resolvePricingCta } from '../../resources/js/utils/subscriptionCta.js'

assert.equal(entitlementsReady(), false)
assert.equal(resolveSubscriptionTier({ subscription_tier: 'free' }), null)
assert.equal(hasPremiumAccess({ subscription_tier: 'premium', subscription_status: 'active' }), false)
assert.equal(hasProAccess({ subscription_tier: 'pro', subscription_status: 'active' }), false)
assert.equal(maxSavedSessionsForTier({ subscription_tier: 'free' }), null)

assert.equal(hasActiveSubscription({ subscription_status: 'trialing' }), true)
assert.equal(hasActiveSubscription({ subscription_status: 'free' }), false)
assert.equal(hasActiveSubscription({ has_paid_access: true }), true)

globalThis.window = {
  mutqinUnrestrictedSubscription: false,
  mutqinEntitlements: {
    plan: 'premium',
    tier: 'premium',
    access: { effective_plan: 'premium' },
    features: { memorisation: 'advanced', analytics: 'advanced', offline_audio: false, word_by_word: true },
    allowances: { saved_sessions: 10 },
  },
}

assert.equal(entitlementsReady(), true)
assert.equal(resolveSubscriptionTier({ subscription_tier: 'free' }), 'premium')
assert.equal(hasPremiumAccess({ subscription_tier: 'free' }), true)
assert.equal(hasProAccess({ subscription_tier: 'free' }), false)
assert.equal(maxSavedSessionsForTier({ subscription_tier: 'free' }), 10)
assert.equal(canUseAdvancedAnalytics(), true)
assert.equal(canUseOfflineAudio(), false)
assert.equal(canUseAdaptiveAssessment(), true)
assert.equal(canUsePracticePlanRetest(), false)
assert.equal(canExportAdvancedReports(), true)

window.mutqinEntitlements = {
  tier: 'pro',
  override: 'super_admin',
  upgrade_prompt: false,
  allowances: { saved_sessions: null },
}

assert.equal(maxSavedSessionsForTier({ subscription_tier: 'free', subscription_status: 'free' }), Number.POSITIVE_INFINITY)
assert.equal(hasProAccess({ subscription_tier: 'free' }), true)
assert.equal(isSuperAdminOverride(), true)
assert.equal(canUseOfflineAudio(), true)
assert.equal(canUsePracticePlanRetest(), true)
assert.equal(canUseAdvancedAnalytics(), true)

window.mutqinEntitlements = {
  plan: 'premium_plus',
  tier: 'pro',
  access: { effective_plan: 'premium_plus' },
  features: { memorisation: 'advanced', analytics: 'advanced', offline_audio: true },
  allowances: { saved_sessions: null },
}

assert.equal(resolveSubscriptionTier({}), 'pro')
assert.equal(hasProAccess({}), true)
assert.equal(maxSavedSessionsForTier({}), Number.POSITIVE_INFINITY)
assert.equal(canUseOfflineAudio(), true)
assert.equal(canUsePracticePlanRetest(), true)

assert.equal(catalogueReady(), false)
assert.equal(catalogueAmount('premium', 'annual'), '')

window.mutqinBilling = {
  catalogue: {
    version: 2,
    annual_savings_percent: 25,
    plans: {
      premium: {
        prices: { month: { display: '2.99' }, year: { display: '26.91' } },
        yearly_monthly_equivalent: { display: '2.24' },
      },
    },
  },
}
assert.equal(catalogueReady(), true)
assert.equal(catalogueAmount('premium', 'annual'), '26.91')
assert.equal(catalogueSavingsPercent(), 25)

assert.equal(canOfferPremiumPlusTrial({
  authenticated: false,
  trialEligible: true,
  trialOperational: true,
}), false)
assert.equal(canOfferPremiumPlusTrial({
  authenticated: true,
  currentCard: 'free',
  trialEligible: true,
  trialOperational: true,
}), true)

const cadence = resolvePricingCta({
  cardId: 'premium',
  currentTier: 'premium',
  authenticated: true,
  hasPaidAccess: true,
  canManageBilling: true,
  currentPlanKey: 'premium_monthly',
  billingCycle: 'annual',
  checkoutPlanKey: 'premium_yearly',
  labels: { changeInterval: 'Change billing interval', manage: 'Manage billing', current: 'Current plan' },
})
assert.equal(cadence.ctaLabel, 'Change billing interval')
assert.equal(cadence.ctaType, 'checkout')
assert.equal(cadence.checkoutPlan, 'premium_yearly')

console.log('billing tests passed')
