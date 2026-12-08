<template>
  <div class="profile-plan">
    <div v-if="superAdmin" class="profile-plan__current">
      <span>{{ t('pricingPage.currentPlan') }}</span>
      <strong>{{ t('pricingPage.fullAccess') }}</strong>
    </div>
    <div v-else class="profile-plan__current">
      <div class="profile-plan__current-copy">
        <span>{{ t('pricingPage.currentPlan') }}</span>
        <strong>{{ currentPlanName }}</strong>
      </div>
      <form v-if="canManageBilling" method="POST" action="/billing/portal" @submit="onSubmit">
        <input type="hidden" name="_token" :value="token">
        <button type="submit" class="btn btn-outline-secondary" :disabled="busy">{{ busy ? t('pricingPage.submitting') : t('pricingPage.manageBilling') }}</button>
      </form>
    </div>

    <div v-if="upgradeOffer && showBillingSwitch" class="profile-plan__switch" role="group" :aria-label="t('pricingPage.billingToggleLabel')">
      <button type="button" :class="{ 'is-active': billingCycle === 'monthly' }" :aria-pressed="billingCycle === 'monthly' ? 'true' : 'false'" @click="billingCycle = 'monthly'">{{ t('homepage.pricing.monthly') }}</button>
      <button v-if="annualEnabled" type="button" :class="{ 'is-active': billingCycle === 'annual' }" :aria-pressed="billingCycle === 'annual' ? 'true' : 'false'" @click="billingCycle = 'annual'">{{ t('homepage.pricing.yearly') }} <span v-if="billing.annualDiscountPercent > 0" class="profile-plan__saving">{{ t('pricingPage.annualSavings', { percent: billing.annualDiscountPercent }) }}</span></button>
      <button v-if="lifetimeEnabled" type="button" :class="{ 'is-active': billingCycle === 'lifetime' }" :aria-pressed="billingCycle === 'lifetime' ? 'true' : 'false'" @click="billingCycle = 'lifetime'">{{ t('homepage.pricing.lifetime') }}</button>
    </div>

    <article v-if="upgradeOffer" class="profile-plan__offer">
      <div class="profile-plan__offer-copy">
        <span v-if="upgradeOffer.id === 'premium'" class="profile-plan__eyebrow">{{ t('pricingPage.simple.proAll') }}</span>
        <h3>{{ upgradeOffer.name }}</h3>
        <p class="profile-plan__description">{{ t('pricingPage.simple.proDescription') }}</p>
      </div>
      <div class="profile-plan__offer-price">
        <p class="profile-plan__price">
          <span>{{ currencySymbol }}{{ upgradeOffer.amount }}</span>
          <small v-if="upgradeOffer.period">{{ upgradeOffer.period }}</small>
        </p>
        <p v-if="upgradeOffer.priceHint" class="profile-plan__hint">{{ upgradeOffer.priceHint }}</p>
      </div>
      <ul class="profile-plan__features">
        <li v-for="feature in upgradeOffer.features" :key="feature"><i class="bi bi-check2" aria-hidden="true"></i><span>{{ feature }}</span></li>
      </ul>
      <form v-if="upgradeOffer.ctaType === 'portal'" method="POST" action="/billing/portal" @submit="onSubmit">
        <input type="hidden" name="_token" :value="token">
        <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">{{ busy ? t('pricingPage.submitting') : upgradeOffer.ctaLabel }}</button>
      </form>
      <form v-else-if="upgradeOffer.ctaType === 'checkout'" method="POST" action="/checkout" @submit="onSubmit">
        <input type="hidden" name="_token" :value="token">
        <input type="hidden" name="plan" :value="upgradeOffer.checkoutPlan">
        <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">{{ busy ? t('pricingPage.submitting') : upgradeOffer.ctaLabel }}</button>
      </form>
      <span v-else class="btn btn-outline-secondary btn-sm" aria-current="true">{{ upgradeOffer.ctaLabel }}</span>
    </article>
    <p v-if="trialDisclosure" class="profile-plan__note">{{ trialDisclosure }}</p>
    <p v-if="upgradeOffer && billingCycle !== 'lifetime'" class="profile-plan__note"><i class="bi bi-shield-check" aria-hidden="true"></i> {{ t('pricingPage.trustCancel') }}</p>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { resolvePricingCta } from '../../utils/subscriptionCta'

function billingDisplay() {
  const billing = typeof window === 'undefined' ? {} : (window.mutqinBilling || {})
  return {
    currencySymbol: billing.currencySymbol || '£',
    premiumMonthly: String(billing.premiumMonthly || billing.proMonthly || '2.99'),
    premiumYearlyTotal: String(billing.premiumYearlyTotal || billing.proYearlyTotal || '26.91'),
    premiumYearlyMonthly: String(billing.premiumYearlyMonthly || billing.proYearlyMonthly || '2.24'),
    premiumLifetime: String(billing.premiumLifetime || billing.proLifetime || '53.82'),
    premiumPlusMonthly: String(billing.premiumPlusMonthly || '4.99'),
    premiumPlusYearlyTotal: String(billing.premiumPlusYearlyTotal || '44.91'),
    premiumPlusYearlyMonthly: String(billing.premiumPlusYearlyMonthly || '3.74'),
    premiumPlusLifetime: String(billing.premiumPlusLifetime || '89.82'),
    annualEnabled: billing.annualEnabled !== false,
    lifetimeEnabled: billing.lifetimeEnabled === true,
    publicCheckoutEnabled: billing.publicCheckoutEnabled !== false,
    freeChecks: Number(billing.freeAiAssessmentsPerDay || 5),
    premiumChecks: Number(billing.premiumAiAssessmentsPerDay || 20),
    annualDiscountPercent: Number(billing.annualDiscountPercent || 25),
  }
}

export default {
  name: 'ProfilePlanPicker',
  mixins: [i18nMixin],
  props: {
    csrfToken: { type: String, default: '' },
  },
  data() {
    const billing = billingDisplay()
    return {
      billing,
      billingCycle: 'monthly',
      busy: false,
    }
  },
  computed: {
    token() {
      if (this.csrfToken) return this.csrfToken
      if (typeof document === 'undefined') return ''
      return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
    },
    annualEnabled() { return this.billing.annualEnabled },
    lifetimeEnabled() { return this.billing.lifetimeEnabled },
    showBillingSwitch() { return this.annualEnabled || this.lifetimeEnabled },
    currencySymbol() { return this.billing.currencySymbol },
    subscription() {
      return typeof window === 'undefined' ? {} : (window.mutqinSubscription || {})
    },
    superAdmin() {
      return this.subscription.super_admin === true
        || (typeof window !== 'undefined' && window.mutqinEntitlements?.override === 'super_admin')
    },
    canManageBilling() {
      return typeof window !== 'undefined' && window.mutqinCanManageBilling === true
    },
    currentTier() {
      return String((typeof window !== 'undefined' && window.mutqinSubscriptionTier) || 'free').toLowerCase()
    },
    currentPlanName() {
      if (this.currentTier === 'pro' || this.currentTier === 'premium_plus') return this.t('pricingPage.premiumPlus')
      if (this.currentTier === 'premium') return this.t('pricingPage.premium')
      return this.t('homepage.free')
    },
    trialDisclosure() {
      if (this.superAdmin || !this.billing.publicCheckoutEnabled || this.billingCycle === 'lifetime') return ''
      if (this.upgradeOffer?.id !== 'premium_plus') return ''
      const yearly = this.billingCycle === 'annual' && this.annualEnabled
      return this.t('pricingPage.trialChargeDisclosure', {
        days: 7,
        symbol: this.currencySymbol,
        amount: yearly ? this.billing.premiumPlusYearlyTotal : this.billing.premiumPlusMonthly,
        interval: yearly ? this.t('homepage.pricing.perYear') : this.t('homepage.pricing.perMonth'),
      })
    },
    upgradeOffer() {
      const rank = { free: 0, premium: 1, premium_plus: 2, pro: 2 }
      const current = rank[this.currentTier] ?? 0
      return this.plans.find((plan) => {
        const level = rank[plan.id] ?? 0
        return level > current && plan.ctaType && plan.ctaType !== 'current' && plan.ctaType !== 'none'
      }) || null
    },
    plans() {
      const billing = this.billing
      const price = (amounts) => {
        if (this.billingCycle === 'annual' && this.annualEnabled) {
          return {
            amount: amounts.yearlyTotal,
            period: this.t('homepage.pricing.perYear'),
            priceHint: this.t('pricingPage.yearlyEquivalent', { symbol: this.currencySymbol, amount: amounts.yearlyMonthly }),
          }
        }
        if (this.billingCycle === 'lifetime' && this.lifetimeEnabled) {
          return { amount: amounts.lifetime, period: this.t('homepage.pricing.once'), priceHint: this.t('pricingPage.billedOnce') }
        }
        return { amount: amounts.monthly, period: this.t('homepage.pricing.perMonth'), priceHint: '' }
      }
      const checkoutKey = (prefix) => {
        if (this.billingCycle === 'annual' && this.annualEnabled) return `${prefix}_yearly`
        if (this.billingCycle === 'lifetime' && this.lifetimeEnabled) return `${prefix}_lifetime`
        return `${prefix}_monthly`
      }
      const labels = {
        current: this.t('pricingPage.currentPlan'),
        unlockPremium: this.t('pricingPage.simple.unlockPremium'),
        unlockPlus: this.t('pricingPage.simple.unlockPremiumPlus'),
        upgradePlus: this.t('pricingPage.upgradeToPremiumPlus'),
        startTrial: this.t('pricingPage.startFreeTrial'),
        manage: this.t('pricingPage.manageSubscription'),
        downgrade: this.t('pricingPage.downgrade'),
        scheduled: this.t('pricingPage.scheduledChange'),
        fullAccess: this.t('pricingPage.fullAccess'),
        getStartedFree: this.t('pricingPage.simple.getStartedFree'),
      }
      const cta = (cardId, checkoutPlanKey) => resolvePricingCta({
        cardId,
        currentTier: this.currentTier,
        authenticated: true,
        hasPaidAccess: typeof window !== 'undefined' && !!window.mutqinHasPaidAccess,
        canManageBilling: typeof window !== 'undefined' && !!window.mutqinCanManageBilling,
        publicCheckoutEnabled: billing.publicCheckoutEnabled,
        superAdmin: this.superAdmin,
        scheduledPlan: this.subscription.scheduled_plan || '',
        trialEligible: billing.publicCheckoutEnabled && this.billingCycle !== 'lifetime',
        trialUsed: this.subscription.trial_used === true,
        checkoutPlanKey,
        labels,
      })
      const perDay = (count) => this.t('pricingPage.comparisonValues.perDay', { count })
      return [
        {
          id: 'free',
          name: this.t('homepage.free'),
          amount: '0',
          period: this.t('pricingPage.freeForever'),
          priceHint: '',
          features: [
            perDay(billing.freeChecks),
            this.t('pricingPage.comparisonRows.memorisationTools'),
            this.t('pricingPage.comparisonRows.translation'),
          ],
          ...cta('free', 'premium_monthly'),
        },
        {
          id: 'premium',
          name: this.t('pricingPage.premium'),
          ...price({
            monthly: billing.premiumMonthly,
            yearlyTotal: billing.premiumYearlyTotal,
            yearlyMonthly: billing.premiumYearlyMonthly,
            lifetime: billing.premiumLifetime,
          }),
          features: [
            this.t('pricingPage.simple.freeChecks', { count: billing.premiumChecks }),
            this.t('pricingPage.comparisonRows.analytics'),
            this.t('pricingPage.comparisonRows.identifyWeakAyahs'),
          ],
          ...cta('premium', checkoutKey('premium')),
        },
        {
          id: 'premium_plus',
          name: this.t('pricingPage.premiumPlus'),
          ...price({
            monthly: billing.premiumPlusMonthly,
            yearlyTotal: billing.premiumPlusYearlyTotal,
            yearlyMonthly: billing.premiumPlusYearlyMonthly,
            lifetime: billing.premiumPlusLifetime,
          }),
          features: [
            this.t('pricingPage.simple.proChecks'),
            this.t('pricingPage.comparisonRows.offlineAudio'),
          ],
          ...cta('premium_plus', checkoutKey('premium_plus')),
        },
      ]
    },
  },
  methods: {
    onSubmit(event) {
      if (this.busy) {
        event.preventDefault()
        return
      }
      this.busy = true
    },
  },
}
</script>
