import assert from 'node:assert/strict'
import { canOfferPremiumPlusTrial, cardIdFromPlanKey, cardIdFromTier, resolvePricingCta } from '../../resources/js/utils/subscriptionCta.js'

const labels = {
  current: 'Current plan',
  unlockPremium: 'Unlock Premium',
  unlockPlus: 'Unlock Premium Plus',
  upgradePlus: 'Upgrade to Premium Plus',
  startTrial: 'Start free trial',
  manage: 'Manage subscription',
  managePlan: 'Manage plan',
  downgrade: 'Downgrade',
  scheduled: 'Scheduled plan change',
  fullAccess: 'Super Admin — Full Access',
  getStartedFree: 'Get started free',
}

assert.equal(cardIdFromTier('pro'), 'premium_plus')
assert.equal(cardIdFromPlanKey('premium_plus_yearly'), 'premium_plus')
assert.equal(cardIdFromPlanKey('premium_monthly'), 'premium')

assert.equal(canOfferPremiumPlusTrial({ authenticated: false, trialEligible: true, trialOperational: true }), false)
assert.equal(canOfferPremiumPlusTrial({ authenticated: true, currentCard: 'free', trialEligible: true, trialOperational: true }), true)
assert.equal(canOfferPremiumPlusTrial({ authenticated: true, currentCard: 'premium_plus', trialEligible: true, trialOperational: true }), false)
assert.equal(canOfferPremiumPlusTrial({ authenticated: true, currentCard: 'premium', trialEligible: true, trialOperational: true }), false)
assert.equal(canOfferPremiumPlusTrial({ authenticated: true, currentCard: 'free', trialUsed: true, trialEligible: true, trialOperational: true }), false)

const guestPremium = resolvePricingCta({
  cardId: 'premium',
  authenticated: false,
  checkoutPlanKey: 'premium_monthly',
  labels,
  btnClass: 'btn--primary',
})
assert.equal(guestPremium.ctaType, 'link')
assert.equal(guestPremium.ctaLabel, 'Unlock Premium')
assert.equal(guestPremium.ctaHref, '/register?plan=premium_monthly')

const freeCurrent = resolvePricingCta({
  cardId: 'free',
  currentTier: 'free',
  authenticated: true,
  labels,
})
assert.equal(freeCurrent.ctaType, 'current')
assert.equal(freeCurrent.ctaLabel, 'Current plan')
assert.equal(freeCurrent.isCurrent, true)

const freeToPlus = resolvePricingCta({
  cardId: 'premium_plus',
  currentTier: 'free',
  authenticated: true,
  trialEligible: true,
  trialOperational: true,
  trialUsed: false,
  checkoutPlanKey: 'premium_plus_monthly',
  labels,
})
assert.equal(freeToPlus.ctaType, 'checkout')
assert.equal(freeToPlus.ctaLabel, 'Start free trial')

const premiumUpgrade = resolvePricingCta({
  cardId: 'premium_plus',
  currentTier: 'premium',
  authenticated: true,
  hasPaidAccess: true,
  canManageBilling: true,
  trialEligible: true,
  trialUsed: false,
  checkoutPlanKey: 'premium_plus_monthly',
  labels,
})
assert.equal(premiumUpgrade.ctaType, 'checkout')
assert.equal(premiumUpgrade.checkoutPlan, 'premium_plus_monthly')
assert.equal(premiumUpgrade.ctaLabel, 'Upgrade to Premium Plus')

const downgrade = resolvePricingCta({
  cardId: 'premium',
  currentTier: 'pro',
  authenticated: true,
  hasPaidAccess: true,
  canManageBilling: true,
  checkoutPlanKey: 'premium_monthly',
  labels,
})
assert.equal(downgrade.ctaLabel, 'Downgrade')
assert.equal(downgrade.ctaType, 'checkout')
assert.equal(downgrade.checkoutPlan, 'premium_monthly')

const plusToFree = resolvePricingCta({
  cardId: 'free',
  currentTier: 'premium_plus',
  authenticated: true,
  hasPaidAccess: true,
  canManageBilling: true,
  checkoutPlanKey: '',
  labels,
})
assert.equal(plusToFree.ctaType, 'link')
assert.equal(plusToFree.ctaHref, '/progress?tab=profile&section=subscription')
assert.equal(plusToFree.ctaLabel, 'Manage plan')
assert.equal(plusToFree.checkoutPlan, undefined)

const plusToPremium = resolvePricingCta({
  cardId: 'premium',
  currentTier: 'premium_plus',
  authenticated: true,
  hasPaidAccess: true,
  canManageBilling: true,
  checkoutPlanKey: 'premium_monthly',
  labels,
})
assert.equal(plusToPremium.ctaType, 'checkout')
assert.equal(plusToPremium.ctaLabel, 'Downgrade')
assert.equal(plusToPremium.checkoutPlan, 'premium_monthly')

const scheduled = resolvePricingCta({
  cardId: 'premium',
  currentTier: 'pro',
  authenticated: true,
  hasPaidAccess: true,
  canManageBilling: true,
  scheduledPlan: 'premium_monthly',
  labels,
})
assert.equal(scheduled.ctaLabel, 'Scheduled plan change')
assert.equal(scheduled.isScheduled, true)

const admin = resolvePricingCta({
  cardId: 'premium_plus',
  superAdmin: true,
  labels,
})
assert.equal(admin.ctaLabel, 'Super Admin — Full Access')
assert.equal(resolvePricingCta({ cardId: 'free', superAdmin: true, labels }).ctaType, 'none')

const manage = resolvePricingCta({
  cardId: 'premium',
  currentTier: 'premium',
  authenticated: true,
  canManageBilling: true,
  labels,
})
assert.equal(manage.ctaType, 'portal')
assert.equal(manage.ctaLabel, 'Manage subscription')

console.log('subscription cta tests passed')
