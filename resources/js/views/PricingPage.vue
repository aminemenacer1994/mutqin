<template>
  <div
    ref="pageRoot"
    class="pricing-page"
    :class="{
      'pricing-page--preview': landingPreview,
      'pricing-page--embedded': embedded,
    }"
    :data-theme="currentTheme"
  >
    <section id="pricing" class="pricing-intro">
      <div class="wrap">
        <header class="section-head" data-reveal>
          <p v-if="!embedded" class="section-kicker">{{ t('homepage.pricing.kicker') }}</p>
          <component :is="embedded ? 'h2' : 'h1'" class="pricing-title">{{ embedded ? t('homepage.preview.m20.plans.title') : pricingT('title') }}</component>
          <p class="section-sub">{{ embedded ? t('homepage.preview.m20.plans.subtitle') : pricingT('subtitle') }}</p>
        </header>

        <div v-if="showBillingSwitch && !embedded" class="pricing-toolbar" data-reveal>
          <div class="pricing-switch" :class="{ 'pricing-switch--three': lifetimeEnabled && annualEnabled }" role="group" :aria-label="t('pricingPage.billingToggleLabel')">
            <button
              type="button"
              :class="{ 'is-active': billingCycle === 'monthly' }"
              :aria-pressed="billingCycle === 'monthly' ? 'true' : 'false'"
              @click="billingCycle = 'monthly'"
            >
              {{ t('homepage.pricing.monthly') }}
            </button>
            <button
              v-if="annualEnabled"
              type="button"
              :class="{ 'is-active': billingCycle === 'annual' }"
              :aria-pressed="billingCycle === 'annual' ? 'true' : 'false'"
              @click="billingCycle = 'annual'"
            >
              <span>{{ t('homepage.pricing.yearly') }}</span>
              <span class="pricing-switch-save">{{ annualSavingsLabel }}</span>
            </button>
            <button
              v-if="lifetimeEnabled"
              type="button"
              :class="{ 'is-active': billingCycle === 'lifetime' }"
              :aria-pressed="billingCycle === 'lifetime' ? 'true' : 'false'"
              @click="billingCycle = 'lifetime'"
            >
              <span>{{ t('homepage.pricing.lifetime') }}</span>
              <span class="pricing-switch-save">{{ t('pricingPage.lifetimeSavings') }}</span>
            </button>
          </div>
        </div>

        <div v-if="embedded" class="pricing-audience-shell" data-reveal>
          <p class="pricing-audience__compare">{{ t('homepage.preview.m20.plans.compareLabel') }}</p>
          <div class="pricing-audience row g-3 g-lg-4">
            <div
              v-for="plan in audiencePlans"
              :key="plan.id"
              class="col-12 col-md-4 d-flex"
            >
            <article
              class="pricing-audience__plan"
              :class="`pricing-audience__plan--${plan.id}`"
            >
              <p class="pricing-audience__audience">{{ plan.audience }}</p>
              <h3 class="pricing-audience__name">{{ plan.name }}</h3>
              <p v-if="plan.priceLabel" class="pricing-audience__eyebrow">{{ plan.priceLabel }}</p>
              <div class="pricing-audience__price">
                <span class="pricing-audience__currency">{{ currencySymbol }}</span>
                <span class="pricing-audience__amount">{{ plan.amount }}</span>
                <span v-if="plan.period" class="pricing-audience__period">{{ plan.period }}</span>
              </div>
              <p class="pricing-audience__blurb">{{ plan.blurb }}</p>
              <a
                :href="plan.href"
                class="pricing-audience__cta"
                :class="{ 'is-solid': plan.solid }"
                :data-public-register="teacherBetaPreview ? null : '1'"
              >{{ plan.cta }}</a>
              <ul v-if="plan.features.length" class="pricing-audience__features pricing-audience__features--compact">
                <li v-for="feature in plan.features" :key="feature">{{ feature }}</li>
              </ul>
              <a v-if="plan.secondaryHref" class="pricing-audience__more" :href="plan.secondaryHref">{{ plan.secondary }}</a>
            </article>
            </div>
          </div>
        </div>

        <div v-else class="pricing-grid">
          <article
            v-for="plan in plans"
            :key="plan.id"
            class="pricing-card"
            :class="[plan.cardClass, { 'is-current': plan.isCurrent, 'is-scheduled': plan.isScheduled }]"
            :aria-current="plan.isCurrent ? 'true' : undefined"
            data-reveal
          >
            <div class="pricing-card-top">
              <h2 class="pricing-plan-name">{{ plan.name }}</h2>
              <div v-if="plan.badge || plan.isCurrent" class="pricing-card-badges">
                <span
                  v-if="plan.badge"
                  class="pricing-badge"
                  :class="plan.badgeClass"
                >{{ plan.badge }}</span>
                <span v-if="plan.isCurrent" class="pricing-badge pricing-badge--current">{{ plan.ctaLabel === t('pricingPage.fullAccess') ? plan.ctaLabel : t('pricingPage.currentPlan') }}</span>
              </div>
              <p v-if="plan.blurb" class="pricing-plan-blurb">{{ plan.blurb }}</p>
            </div>
            <div class="pricing-price-block">
              <div class="pricing-price">
                <span class="pricing-price-currency">{{ currencySymbol }}</span>
                <span class="pricing-price-amount">{{ plan.amount }}</span>
                <span v-if="plan.period" class="pricing-price-period">{{ plan.period }}</span>
              </div>
              <p class="pricing-price-hint" :class="{ 'is-empty': !plan.priceHint }">{{ plan.priceHint }}</p>
            </div>
            <div class="pricing-card-action">
              <span v-if="plan.ctaType === 'current'" class="btn btn--secondary" aria-current="true">
                {{ plan.ctaLabel }}
              </span>
              <span v-else-if="plan.ctaType === 'none'"></span>
              <a
                v-else-if="plan.ctaType === 'link'"
                :href="plan.ctaHref"
                class="btn"
                :class="plan.ctaClass"
                @click="onUpgradeClick"
              >
                {{ plan.ctaLabel }}
              </a>
              <form v-else-if="plan.ctaType === 'portal'" method="POST" action="/billing/portal" @submit="onBillingSubmit">
                <input type="hidden" name="_token" :value="csrfToken">
                <button type="submit" class="btn" :class="plan.ctaClass" :disabled="billingBusy">
                  {{ billingBusy ? t('pricingPage.submitting') : plan.ctaLabel }}
                </button>
              </form>
              <form
                v-else
                :id="plan.checkoutFormId || undefined"
                method="POST"
                :action="checkoutFormAction"
                @submit="onBillingSubmit"
              >
                <input type="hidden" name="_token" :value="csrfToken">
                <input type="hidden" name="plan" :value="plan.checkoutPlan">
                <input type="hidden" name="confirm" value="1">
                <button type="submit" class="btn" :class="plan.ctaClass" :disabled="billingBusy">
                  {{ billingBusy ? t('pricingPage.submitting') : plan.ctaLabel }}
                </button>
              </form>
            </div>
            <ul class="pricing-features" :aria-label="plan.name">
              <li
                v-for="(feature, idx) in plan.features.filter((item) => item.included)"
                :key="`${plan.id}-${idx}`"
                class="is-included"
                :class="{ 'is-summary': feature.summary }"
              >
                <span class="pricing-feature-main">
                  <i class="bi bi-check2" aria-hidden="true"></i>
                  <span class="pricing-feature-name">{{ feature.summary ? feature.name : (feature.value ? `${feature.name}: ${feature.value}` : feature.name) }}</span>
                </span>
              </li>
            </ul>
          </article>
        </div>

        <details v-if="!embedded" class="pricing-compare" data-reveal>
          <summary>{{ t('pricingPage.compareFeatures') }}</summary>
          <div class="pricing-compare__groups">
            <section v-for="group in compareGroups" :key="group.id" class="pricing-compare__group">
              <h2>{{ group.title }}</h2>
              <ul>
                <li v-for="item in group.items" :key="item">{{ item }}</li>
              </ul>
            </section>
          </div>
        </details>

        <p v-if="!publicCheckoutEnabled" class="pricing-assurance" data-reveal>{{ t('pricingPage.checkoutPaused') }}</p>
        <p class="pricing-assurance" data-reveal>
          <span class="pricing-assurance__item">
            <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
            {{ t('pricingPage.trustCancel') }}
          </span>
          <span class="pricing-assurance__sep" aria-hidden="true">·</span>
          <span class="pricing-assurance__item">
            <i class="bi bi-shield-check" aria-hidden="true"></i>
            {{ t('pricingPage.trustSecure') }}
          </span>
        </p>

        <div v-if="landingPreview && !embedded" class="pricing-preview-notes wrap" data-reveal>
          <p class="pricing-preview-notes__lead">{{ pricingT('disclaimer') }}</p>
          <ul class="pricing-preview-notes__list">
            <li>{{ pricingT('limitsNote') }}</li>
            <li>{{ pricingT('teacherNote') }}</li>
            <li>{{ pricingT('institutionNote') }}</li>
            <li>{{ pricingT('pdfMismatchNote') }}</li>
          </ul>
        </div>
      </div>
    </section>
  </div>
</template>

<script>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { getSavedTheme, setGlobalTheme } from '../utils/theme';
import { trackEvent as trackAckeeEvent, ACKEE_EVENTS } from '../scripts/analytics/ackee.js';
import { bindRevealObserver, mountPreviewPageEnter } from '../composables/usePreviewMotion.js';
import { canOfferPremiumPlusTrial, cardIdFromTier, resolvePricingCta } from '../utils/subscriptionCta.js';
import { publicRegisterHref } from '../scripts/analytics/registerLinks.js';
import {
  catalogueAllowance,
  catalogueAmount,
  catalogueFeature,
  catalogueReady,
  catalogueSavingsPercent,
  catalogueYearlyEquivalent,
} from '../utils/catalogueDisplay.js';

function readBillingDisplay() {
  const billing = window.mutqinBilling || {};
  const ready = catalogueReady();
  return {
    ready,
    currencySymbol: billing.currencySymbol || billing.catalogue?.currency_symbol || '',
    premiumMonthly: catalogueAmount('premium', 'monthly'),
    premiumYearlyTotal: catalogueAmount('premium', 'annual'),
    premiumYearlyMonthly: catalogueYearlyEquivalent('premium'),
    premiumLifetime: String(billing.premiumLifetime || ''),
    premiumPlusMonthly: catalogueAmount('premium_plus', 'monthly'),
    premiumPlusYearlyTotal: catalogueAmount('premium_plus', 'annual'),
    premiumPlusYearlyMonthly: catalogueYearlyEquivalent('premium_plus'),
    premiumPlusLifetime: String(billing.premiumPlusLifetime || ''),
    annualEnabled: billing.annualEnabled !== false && billing.catalogue?.annual_enabled !== false,
    lifetimeEnabled: billing.lifetimeEnabled === true,
    publicCheckoutEnabled: billing.publicCheckoutEnabled !== false,
    trialOperational: billing.trialOperational === true,
    freeChecks: catalogueAllowance('free', 'ai_checks_per_day'),
    premiumChecks: catalogueAllowance('premium', 'ai_checks_per_day'),
    freeSaved: catalogueAllowance('free', 'saved_sessions'),
    premiumSaved: catalogueAllowance('premium', 'saved_sessions'),
    freeFindAyah: catalogueAllowance('free', 'ayah_searches_per_day'),
    premiumFindAyah: catalogueAllowance('premium', 'ayah_searches_per_day'),
    annualDiscountPercent: catalogueSavingsPercent(),
    plusOffline: catalogueFeature('premium_plus', 'offline_audio') === true,
  };
}

function featureRow(name, value, included = true, highlight = false, summary = false) {
  return {
    name,
    value,
    included: !!included,
    highlight: !!highlight,
    summary: !!summary,
  };
}

export default {
  name: 'PricingPage',
  props: {
    landingPreview: {
      type: Boolean,
      default: false,
    },
    embedded: {
      type: Boolean,
      default: false,
    },
  },
  setup(props) {
    const { t, te, locale } = useI18n();
    const landingPreview = computed(() => {
      if (props.landingPreview) {
        return true;
      }

      return typeof window !== 'undefined' && window.mutqinLandingPreview === true;
    });
    const pricingT = (key) => {
      if (landingPreview.value) {
        const previewKey = `pricingPage.preview.${key}`;
        if (te(previewKey)) {
          return t(previewKey);
        }
      }

      return t(`pricingPage.${key}`);
    };
    const billingDisplay = readBillingDisplay();
    const currencySymbol = billingDisplay.currencySymbol;
    const annualEnabled = billingDisplay.annualEnabled;
    const lifetimeEnabled = billingDisplay.lifetimeEnabled;
    const annualDiscountPercent = billingDisplay.annualDiscountPercent;
    const publicCheckoutEnabled = billingDisplay.publicCheckoutEnabled;
    const showBillingSwitch = annualEnabled || lifetimeEnabled;
    const billingCycle = ref(initialBillingCycle());
    const csrfToken = ref(document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
    const isAuthenticated = ref(!!window.mutqinAuthCheck);
    const currentTheme = ref(getSavedTheme());
    const billingBusy = ref(false);
    const checkoutFormAction = computed(() => {
      if (typeof window === 'undefined') {
        return '/checkout';
      }

      return new URL('/checkout', window.location.href).href;
    });
    const pageRoot = ref(null);
    let disconnectReveals = () => {};
    let cleanupPageEnter = () => {};
    const subscriptionTier = computed(() => String(window.mutqinSubscriptionTier || 'free').toLowerCase());
    const hasPaidAccess = computed(() => !!window.mutqinHasPaidAccess);
    const canManageBilling = computed(() => !!window.mutqinCanManageBilling);

    onMounted(() => {
      setGlobalTheme(getSavedTheme(), { dispatchEvent: false, persist: false });
      currentTheme.value = getSavedTheme();
      window.addEventListener('mutqin:theme-change', handleThemeChange);
      if (landingPreview.value) {
        cleanupPageEnter = mountPreviewPageEnter(pageRoot.value);
      }
      disconnectReveals = bindRevealObserver({
        root: pageRoot.value || document,
        selector: '[data-reveal]',
        threshold: 0.08,
        rootMargin: '0px 0px -4% 0px',
      });
      startCheckoutIfRequested();
      trackAckeeEvent(ACKEE_EVENTS.PRICING_VIEWED);
    });

    onUnmounted(() => {
      window.removeEventListener('mutqin:theme-change', handleThemeChange);
      disconnectReveals();
      cleanupPageEnter();
    });

    function handleThemeChange() {
      currentTheme.value = getSavedTheme();
      setGlobalTheme(currentTheme.value, { dispatchEvent: false, persist: false });
    }

    function onUpgradeClick() {
      trackAckeeEvent(ACKEE_EVENTS.UPGRADE_CLICKED);
    }

    function postCheckout(plan) {
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = checkoutFormAction.value;
      const token = document.createElement('input');
      token.type = 'hidden';
      token.name = '_token';
      token.value = csrfToken.value;
      const planInput = document.createElement('input');
      planInput.type = 'hidden';
      planInput.name = 'plan';
      planInput.value = plan;
      const confirmInput = document.createElement('input');
      confirmInput.type = 'hidden';
      confirmInput.name = 'confirm';
      confirmInput.value = '1';
      form.append(token, planInput, confirmInput);
      document.body.appendChild(form);
      form.submit();
    }

    function onBillingSubmit(event) {
      if (event?.target?.getAttribute('action')?.endsWith('/checkout')) {
        trackAckeeEvent(ACKEE_EVENTS.UPGRADE_CLICKED);
      }
      if (billingBusy.value) {
        event.preventDefault();
        return;
      }
      billingBusy.value = true;
    }

    function initialBillingCycle() {
      const plan = new URLSearchParams(window.location.search).get('plan');
      if (plan?.includes('yearly') && billingDisplay.annualEnabled) return 'annual';
      if (plan?.includes('lifetime') && billingDisplay.lifetimeEnabled) return 'lifetime';
      return billingDisplay.annualEnabled ? 'annual' : 'monthly';
    }

    function checkoutPlan(prefix) {
      if (billingCycle.value === 'annual' && annualEnabled) return `${prefix}_yearly`;
      if (billingCycle.value === 'lifetime' && lifetimeEnabled) return `${prefix}_lifetime`;
      return `${prefix}_monthly`;
    }

    function startCheckoutIfRequested() {
      if (!publicCheckoutEnabled) {
        return;
      }
      const params = new URLSearchParams(window.location.search);
      if (params.get('checkout') !== '1' || !isAuthenticated.value || hasPaidAccess.value) {
        return;
      }
      params.delete('checkout');
      const next = `${window.location.pathname}${params.toString() ? `?${params}` : ''}${window.location.hash}`;
      window.history.replaceState({}, '', next);
      window.setTimeout(() => {
        const plan = checkoutPlan('premium');
        trackAckeeEvent(ACKEE_EVENTS.UPGRADE_CLICKED);
        postCheckout(plan);
      }, 0);
    }

    function tierPrice(prefix, amounts) {
      if (billingCycle.value === 'annual' && annualEnabled) {
        return {
          amount: amounts.yearlyTotal,
          period: t('pricingPage.billedYearlyPeriod'),
          priceHint: amounts.yearlyMonthly
            ? t('pricingPage.yearlyEquivalent', {
              symbol: currencySymbol,
              amount: amounts.yearlyMonthly,
            })
            : '',
        };
      }
      if (billingCycle.value === 'lifetime' && lifetimeEnabled) {
        return {
          amount: amounts.lifetime,
          period: t('homepage.pricing.once'),
          priceHint: t('pricingPage.billedOnce'),
        };
      }
      return {
        amount: amounts.monthly,
        period: t('homepage.pricing.perMonth'),
        priceHint: '',
      };
    }

    const isSuperAdmin = computed(() => {
      if (typeof window === 'undefined') return false;
      return window.mutqinSubscription?.super_admin === true
        || window.mutqinEntitlements?.override === 'super_admin';
    });

    const showSuperAdminPricingCta = computed(() => {
      if (!isSuperAdmin.value || typeof window === 'undefined') return false;
      const env = String(window.mutqinAppEnv || 'production').toLowerCase();
      return env === 'local' || env === 'testing';
    });

    function ctaLabels() {
      return {
        current: t('pricingPage.currentPlan'),
        unlockPremium: t('pricingPage.choosePlan'),
        unlockPlus: t('pricingPage.choosePlan'),
        upgradePlus: t('pricingPage.upgradePlan'),
        startTrial: t('pricingPage.startFreeTrial'),
        manage: t('pricingPage.manageBilling'),
        managePlan: t('pricingPage.manageBilling'),
        changeInterval: t('pricingPage.changeInterval'),
        choose: t('pricingPage.choosePlan'),
        upgrade: t('pricingPage.upgradePlan'),
        downgrade: t('pricingPage.downgrade'),
        scheduled: t('pricingPage.scheduledChange'),
        fullAccess: t('pricingPage.fullAccess'),
        getStartedFree: t('pricingPage.simple.getStartedFree'),
      };
    }

    function buildCta({ checkoutPlanKey, btnClass, checkoutFormId, cardId }) {
      const subscription = typeof window !== 'undefined' ? (window.mutqinSubscription || {}) : {};
      return resolvePricingCta({
        cardId,
        currentTier: subscriptionTier.value,
        authenticated: isAuthenticated.value,
        hasPaidAccess: hasPaidAccess.value,
        canManageBilling: canManageBilling.value,
        publicCheckoutEnabled,
        superAdmin: showSuperAdminPricingCta.value,
        scheduledPlan: subscription.scheduled_plan || '',
        trialEligible: subscription.trial_eligible === true,
        trialUsed: subscription.trial_used === true,
        trialOperational: billingDisplay.trialOperational,
        currentPlanKey: subscription.plan || '',
        billingCycle: billingCycle.value,
        checkoutPlanKey,
        labels: ctaLabels(),
        checkoutFormId,
        btnClass,
      });
    }

    const annualSavingsLabel = computed(() => (
      annualDiscountPercent == null
        ? ''
        : t('pricingPage.annualSavings', { percent: annualDiscountPercent })
    ));

    const audienceFeatureList = (id) => ['a', 'b', 'c'].map((key) => t(`homepage.preview.m20.plans.${id}.features.${key}`));

    const teacherBetaPreview = computed(() => typeof window !== 'undefined' && window.mutqinTeacherBetaPreview === true);
    const audiencePlans = computed(() => {
      if (!props.embedded) return [];
      void locale.value;
      const freePeriod = t('homepage.preview.m20.plans.freePeriod');
      const register = (intent) => (teacherBetaPreview.value ? '/teacher' : publicRegisterHref({ intent }));
      const freePlan = (id) => ({
        id,
        name: t(`homepage.preview.m20.plans.${id}.name`),
        audience: t(`homepage.preview.m20.plans.${id}.audience`),
        amount: '0',
        period: freePeriod,
        blurb: t(`homepage.preview.m20.plans.${id}.blurb`),
        summary: t(`homepage.preview.m20.plans.${id}.summary`),
        cta: t(`homepage.preview.m20.plans.${id}.cta`),
        href: register(id),
        features: audienceFeatureList(id),
        solid: id === 'teacher',
        hint: '',
        priceLabel: '',
        secondary: '',
        secondaryHref: '',
      });

      return [
        freePlan('teacher'),
        freePlan('parent'),
        {
          id: 'individual',
          name: t('homepage.preview.m20.plans.individual.name'),
          audience: t('homepage.preview.m20.plans.individual.audience'),
          amount: billingDisplay.premiumYearlyTotal || billingDisplay.premiumMonthly,
          period: billingDisplay.annualEnabled ? t('homepage.pricing.perYear') : t('homepage.pricing.perMonth'),
          blurb: t('homepage.preview.m20.plans.individual.blurb'),
          summary: t('homepage.preview.m20.plans.individual.summary'),
          cta: t('homepage.preview.m20.plans.individual.cta'),
          href: register('individual'),
          features: audienceFeatureList('individual'),
          solid: false,
          priceLabel: t('homepage.preview.m20.plans.individual.priceLabel'),
          hint: t('homepage.preview.m20.plans.individual.hint'),
          secondary: t('homepage.preview.m20.plans.individual.secondary'),
          secondaryHref: teacherBetaPreview.value ? '#pricing' : '/pricing',
        },
      ];
    });

    const compareGroups = computed(() => [
      {
        id: 'essential',
        title: t('pricingPage.compare.essentialTitle'),
        items: [
          t('pricingPage.compare.essentialReading'),
          t('pricingPage.compare.essentialPlayback'),
          t('pricingPage.compare.essentialHide'),
        ],
      },
      {
        id: 'advanced-practice',
        title: t('pricingPage.compare.advancedPracticeTitle'),
        items: [
          t('pricingPage.compare.advancedHiding'),
          t('pricingPage.compare.advancedCues'),
          t('pricingPage.compare.advancedJoin'),
        ],
      },
      {
        id: 'results',
        title: t('pricingPage.compare.resultsTitle'),
        items: [
          t('pricingPage.compare.resultsPlayback'),
          t('pricingPage.compare.resultsScore'),
          t('pricingPage.compare.resultsHighlights'),
        ],
      },
      {
        id: 'basic-analytics',
        title: t('pricingPage.compare.basicAnalyticsTitle'),
        items: [
          t('pricingPage.compare.basicTotals'),
          t('pricingPage.compare.basicHistory'),
        ],
      },
      {
        id: 'advanced-analytics',
        title: t('pricingPage.compare.advancedAnalyticsTitle'),
        items: [
          t('pricingPage.compare.advancedCharts'),
          t('pricingPage.compare.advancedWeak'),
          t('pricingPage.compare.advancedExports'),
        ],
      },
      {
        id: 'plus',
        title: t('pricingPage.compare.plusTitle'),
        items: [
          t('pricingPage.compare.plusUnlimited'),
          t('pricingPage.compare.plusOffline'),
        ],
      },
    ]);

    const plans = computed(() => {
      const included = t('pricingPage.comparisonValues.included');
      const unlimited = t('pricingPage.comparisonValues.unlimited');
      const perDay = (count) => (count == null ? '' : t('pricingPage.comparisonValues.perDay', { count }));

      const locked = t('pricingPage.comparisonValues.locked');
      const freeFeatures = [
        featureRow(t('pricingPage.comparisonRows.aiChecks'), perDay(billingDisplay.freeChecks), true),
        featureRow(t('pricingPage.comparisonRows.memorisationTools'), t('pricingPage.comparisonValues.essential'), true),
        featureRow(t('pricingPage.comparisonRows.savedSessions'), billingDisplay.freeSaved == null ? '' : String(billingDisplay.freeSaved), true),
        featureRow(t('pricingPage.comparisonRows.findAyah'), perDay(billingDisplay.freeFindAyah), true),
        featureRow(t('pricingPage.comparisonRows.translation'), included, true),
        featureRow(t('pricingPage.comparisonRows.analytics'), t('pricingPage.comparisonValues.basic'), true),
        featureRow(t('pricingPage.comparisonRows.wordByWord'), locked, false),
        featureRow(t('pricingPage.comparisonRows.identifyWeakAyahs'), locked, false),
        featureRow(t('pricingPage.comparisonRows.offlineAudio'), locked, false),
      ];

      const premiumFeatures = [
        featureRow(t('pricingPage.everythingInFree'), '', true, false, true),
        featureRow(t('pricingPage.comparisonRows.aiChecks'), perDay(billingDisplay.premiumChecks), true),
        featureRow(t('pricingPage.comparisonRows.memorisationTools'), t('pricingPage.comparisonValues.advanced'), true),
        featureRow(t('pricingPage.comparisonRows.savedSessions'), billingDisplay.premiumSaved == null ? '' : String(billingDisplay.premiumSaved), true),
        featureRow(t('pricingPage.comparisonRows.findAyah'), perDay(billingDisplay.premiumFindAyah), true),
        featureRow(t('pricingPage.comparisonRows.wordByWord'), included, true),
        featureRow(t('pricingPage.comparisonRows.analytics'), t('pricingPage.comparisonValues.advanced'), true),
        featureRow(t('pricingPage.comparisonRows.identifyWeakAyahs'), included, true),
        featureRow(t('pricingPage.comparisonRows.offlineAudio'), locked, false),
        featureRow(t('pricingPage.comparisonRows.achievements'), t('pricingPage.comparisonValues.basic'), true),
      ];

      const plusFeatures = [
        featureRow(t('pricingPage.everythingInPremium'), '', true, false, true),
        featureRow(t('pricingPage.comparisonRows.aiChecks'), unlimited, true),
        featureRow(t('pricingPage.comparisonRows.savedSessions'), unlimited, true),
        featureRow(t('pricingPage.comparisonRows.findAyah'), unlimited, true),
        featureRow(t('pricingPage.comparisonRows.offlineAudio'), included, billingDisplay.plusOffline),
        featureRow(t('pricingPage.comparisonRows.achievements'), t('pricingPage.comparisonValues.allLevels'), true),
      ];

      const premiumCheckout = checkoutPlan('premium');
      const plusCheckout = checkoutPlan('premium_plus');
      const subscription = typeof window !== 'undefined' ? (window.mutqinSubscription || {}) : {};
      const currentPricingCard = isAuthenticated.value ? cardIdFromTier(subscriptionTier.value) : '';
      const plusTrialEligible = canOfferPremiumPlusTrial({
        publicCheckoutEnabled,
        billingCycle: billingCycle.value,
        superAdmin: isSuperAdmin.value,
        authenticated: isAuthenticated.value,
        currentCard: currentPricingCard,
        trialUsed: subscription.trial_used === true,
        trialEligible: subscription.trial_eligible === true,
        trialOperational: billingDisplay.trialOperational,
      });

      return [
        {
          id: 'free',
          name: t('homepage.free'),
          blurb: t('pricingPage.planBlurbs.free'),
          cardClass: 'pricing-card--neutral',
          amount: '0',
          period: t('pricingPage.freeForever'),
          priceHint: '',
          features: freeFeatures,
          ...buildCta({
            cardId: 'free',
            // Free is an entitlement state, never a Stripe checkout product.
            checkoutPlanKey: '',
            btnClass: 'btn--secondary',
          }),
        },
        {
          id: 'premium',
          name: t('pricingPage.premium'),
          blurb: t('pricingPage.planBlurbs.premium'),
          cardClass: 'pricing-card--featured',
          badge: currentPricingCard === 'premium' ? null : t('pricingPage.recommended'),
          badgeClass: '',
          ...tierPrice('premium', {
            monthly: billingDisplay.premiumMonthly,
            yearlyTotal: billingDisplay.premiumYearlyTotal,
            yearlyMonthly: billingDisplay.premiumYearlyMonthly,
            lifetime: billingDisplay.premiumLifetime,
          }),
          features: premiumFeatures,
          ...buildCta({
            cardId: 'premium',
            checkoutPlanKey: premiumCheckout,
            btnClass: 'btn--primary btn--premium',
            checkoutFormId: 'pricing-checkout-form-premium',
          }),
        },
        {
          id: 'premium_plus',
          name: t('pricingPage.premiumPlus'),
          blurb: t('pricingPage.planBlurbs.premiumPlus'),
          cardClass: 'pricing-card--plus',
          badge: plusTrialEligible ? t('pricingPage.trialBadge') : null,
          badgeClass: 'pricing-badge--trial',
          ...tierPrice('premium_plus', {
            monthly: billingDisplay.premiumPlusMonthly,
            yearlyTotal: billingDisplay.premiumPlusYearlyTotal,
            yearlyMonthly: billingDisplay.premiumPlusYearlyMonthly,
            lifetime: billingDisplay.premiumPlusLifetime,
          }),
          features: plusFeatures,
          ...buildCta({
            cardId: 'premium_plus',
            checkoutPlanKey: plusCheckout,
            btnClass: 'btn--primary btn--plus',
          }),
        },
      ];
    });

    return {
      t,
      landingPreview,
      teacherBetaPreview,
      pageRoot,
      pricingT,
      annualEnabled,
      annualSavingsLabel,
      lifetimeEnabled,
      publicCheckoutEnabled,
      showBillingSwitch,
      billingCycle,
      checkoutFormAction,
      csrfToken,
      billingBusy,
      currentTheme,
      currencySymbol,
      audiencePlans,
      plans,
      compareGroups,
      onBillingSubmit,
      onUpgradeClick,
    };
  },
};
</script>

<style src="../styles/pricing-page.css"></style>
<style src="./Homepage.css"></style>
<style src="../styles/preview-motion.css"></style>
<style src="../styles/preview-editorial-tokens.css"></style>
