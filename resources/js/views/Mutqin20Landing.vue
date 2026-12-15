<template>
  <div
    ref="pageRoot"
    class="m20 homepage homepage--preview"
    :data-theme="currentTheme"
  >
    <header class="m20-header" :class="{ 'is-scrolled': headerScrolled }">
      <div class="m20-header__inner">
        <div class="m20-header__left">
          <a class="m20-brand" href="/preview" aria-label="Mutqin">
            <span class="m20-brand__mark" aria-hidden="true"></span>
            <span class="m20-brand__name">Mutqin</span>
          </a>
          <nav class="m20-nav" :aria-label="t('homepage.preview.m20.nav.jump')">
            <a
              v-for="link in sectionLinks"
              :key="link.id"
              :href="`#${link.id}`"
              :class="{ 'is-current': currentSection === link.id }"
              @click.prevent="scrollTo(link.id)"
            >{{ link.label }}</a>
          </nav>
        </div>

        <div class="m20-header__actions">
          <button
            type="button"
            class="m20-theme"
            :aria-label="currentTheme === 'dark' ? t('homepage.preview.m20.nav.themeToLight') : t('homepage.preview.m20.nav.themeToDark')"
            @click="toggleTheme"
          >
            <i class="bi" :class="currentTheme === 'dark' ? 'bi-sun' : 'bi-moon'" aria-hidden="true"></i>
          </button>
          <a class="m20-header__signin" href="/login">{{ t('common.login') }}</a>
          <a class="m20-btn m20-btn--solid" :href="registerHref" data-public-register="1">
            {{ t('homepage.preview.m20.nav.start') }}
          </a>
        </div>
      </div>

      <nav class="m20-jump" :aria-label="t('homepage.preview.m20.nav.jump')">
        <a
          v-for="link in sectionLinks"
          :key="`jump-${link.id}`"
          :href="`#${link.id}`"
          :class="{ 'is-current': currentSection === link.id }"
          @click.prevent="scrollTo(link.id)"
        >{{ link.label }}</a>
      </nav>
    </header>

    <main id="main-content">
      <section class="m20-hero" aria-labelledby="m20-hero-title">
        <div class="m20-wrap m20-hero__grid">
          <div class="m20-hero__copy">
            <h1 id="m20-hero-title" class="m20-hero__title">
              <span>{{ t('homepage.preview.m20.hero.line1') }}</span>
              <span>{{ t('homepage.preview.m20.hero.line2') }}</span>
            </h1>
            <p class="m20-hero__sub">{{ t('homepage.preview.m20.hero.subtitle') }}</p>
            <div class="m20-hero__actions">
              <a
                class="m20-btn m20-btn--solid"
                :href="registerHref"
                data-public-register="1"
                @click="onPrimaryCta"
              >
                {{ t('homepage.preview.hero.startFree') }}
              </a>
              <a class="m20-btn m20-btn--outline" href="#features" @click.prevent="scrollTo('features')">
                {{ t('homepage.preview.m20.hero.chip') }}
              </a>
            </div>
          </div>
          <div class="m20-hero__art" aria-hidden="true">
            <div class="m20-hero__preview">
              <role-placeholder variant="teacher" showcase />
            </div>
          </div>
        </div>
        <div class="m20-wrap">
          <nav class="m20-metrics" :aria-label="t('homepage.preview.m20.hero.stripLabel')">
            <a
              v-for="role in stripRoles"
              :key="role.id"
              class="m20-metrics__item"
              :href="`#${role.id}`"
              @click.prevent="scrollTo(role.id)"
            >
              <strong>{{ role.label }}</strong>
            </a>
          </nav>
        </div>
      </section>

      <section id="features" class="m20-section m20-features" aria-labelledby="m20-features-title">
        <div class="m20-wrap">
          <header class="m20-section__head m20-section__head--compact">
            <p class="m20-kicker">{{ t('homepage.preview.m20.features.kicker') }}</p>
            <h2 id="m20-features-title">{{ t('homepage.preview.m20.features.title') }}</h2>
          </header>
          <div class="m20-features__grid">
            <article
              v-for="item in featureCards"
              :key="item.id"
              class="m20-features__card"
              :class="`m20-features__card--${item.id}`"
            >
              <div class="m20-features__visual" aria-hidden="true">
                <role-placeholder :variant="item.variant" :detail="item.detail" />
              </div>
              <p class="m20-features__title"><strong>{{ item.title }}</strong></p>
              <p class="m20-features__body">{{ item.body }}</p>
            </article>
          </div>
        </div>
      </section>

      <section id="how" class="m20-section m20-band m20-speed" aria-labelledby="m20-how-title">
        <div class="m20-wrap">
          <header class="m20-section__head m20-section__head--compact">
            <p class="m20-kicker">{{ t('homepage.preview.m20.flow.kicker') }}</p>
            <h2 id="m20-how-title">{{ t('homepage.preview.m20.flow.title') }}</h2>
          </header>
          <ol class="m20-steps">
            <li v-for="(step, index) in flowSteps" :key="step.title">
              <div class="m20-steps__visual" aria-hidden="true">
                <role-placeholder :variant="step.variant" :detail="step.detail" />
              </div>
              <p class="m20-steps__title">
                <strong>{{ String(index + 1).padStart(2, '0') }}. {{ step.title }}</strong>
              </p>
              <p class="m20-steps__body">{{ step.body }}</p>
            </li>
          </ol>
        </div>
      </section>

      <section class="m20-section m20-pair" :aria-label="t('homepage.preview.m20.nav.jump')">
        <div class="m20-wrap m20-pair__grid">
          <article id="teachers" class="m20-panel">
            <role-placeholder variant="teacher" />
            <p class="m20-panel__kicker">{{ t('homepage.preview.m20.teachers.kicker') }}</p>
            <h2>{{ t('homepage.preview.m20.teachers.title') }}</h2>
            <p>{{ t('homepage.preview.m20.teachers.body') }}</p>
            <ul class="m20-points">
              <li v-for="point in teacherPoints" :key="point">{{ point }}</li>
            </ul>
          </article>

          <article id="students" class="m20-panel">
            <role-placeholder variant="student" />
            <p class="m20-panel__kicker">{{ t('homepage.preview.m20.students.kicker') }}</p>
            <h2>{{ t('homepage.preview.m20.students.title') }}</h2>
            <p>{{ t('homepage.preview.m20.students.body') }}</p>
            <ul class="m20-points">
              <li v-for="point in studentPoints" :key="point">{{ point }}</li>
            </ul>
          </article>

          <article id="parents" class="m20-panel">
            <role-placeholder variant="parent" />
            <p class="m20-panel__kicker">{{ t('homepage.preview.m20.parents.kicker') }}</p>
            <h2>{{ t('homepage.preview.m20.parents.title') }}</h2>
            <p>{{ t('homepage.preview.m20.parents.body') }}</p>
            <ul class="m20-points">
              <li v-for="point in parentPoints" :key="point">{{ point }}</li>
            </ul>
          </article>

          <article id="individual" class="m20-panel">
            <role-placeholder variant="learn" />
            <p class="m20-panel__kicker">{{ t('homepage.preview.m20.individual.kicker') }}</p>
            <h2>{{ t('homepage.preview.m20.individual.title') }}</h2>
            <p>{{ t('homepage.preview.m20.individual.body') }}</p>
            <ul class="m20-points">
              <li v-for="point in individualPoints" :key="point">{{ point }}</li>
            </ul>
          </article>
        </div>
      </section>

      <pricing-page embedded :landing-preview="true" />

      <section id="faq" class="m20-section" aria-labelledby="m20-faq-title">
        <div class="m20-wrap m20-wrap--narrow">
          <header class="m20-section__head m20-section__head--compact">
            <h2 id="m20-faq-title">{{ t('homepage.preview.m20.faq.title') }}</h2>
          </header>
          <div class="m20-faq">
            <details v-for="(item, idx) in faqItems" :key="item.id" class="m20-faq__item" :open="idx === 0">
              <summary>{{ item.question }}</summary>
              <p>{{ item.answer }}</p>
            </details>
          </div>
        </div>
      </section>

    </main>

    <footer class="m20-footer">
      <div class="m20-wrap m20-footer__grid">
        <div>
          <div class="m20-brand m20-brand--footer" aria-label="Mutqin">
            <span class="m20-brand__mark" aria-hidden="true"></span>
            <span class="m20-brand__name">Mutqin</span>
          </div>
          <p>{{ t('homepage.preview.m20.footer.blurb') }}</p>
        </div>
        <div>
          <h3>{{ t('homepage.footer.product') }}</h3>
          <a href="#teachers" @click.prevent="scrollTo('teachers')">{{ t('homepage.preview.m20.nav.teachers') }}</a>
          <a href="#students" @click.prevent="scrollTo('students')">{{ t('homepage.preview.m20.nav.students') }}</a>
          <a href="#parents" @click.prevent="scrollTo('parents')">{{ t('homepage.preview.m20.nav.parents') }}</a>
          <a href="#individual" @click.prevent="scrollTo('individual')">{{ t('homepage.preview.m20.nav.individual') }}</a>
          <a href="#pricing" @click.prevent="scrollTo('pricing')">{{ t('homepage.preview.m20.nav.pricing') }}</a>
        </div>
        <div>
          <h3>{{ t('homepage.footer.company') }}</h3>
          <a href="/about">{{ t('homepage.footer.aboutUs') }}</a>
          <a href="/privacy">{{ t('homepage.footer.privacy') }}</a>
        </div>
        <div>
          <h3>{{ t('homepage.footer.connect') }}</h3>
          <a href="/login">{{ t('common.login') }}</a>
          <a :href="registerHref" data-public-register="1">{{ t('homepage.preview.m20.nav.start') }}</a>
        </div>
      </div>
      <div class="m20-wrap m20-footer__bottom">
        <p>{{ t('homepage.preview.footer.tagline') }}</p>
        <span>{{ t('homepage.all_rights_reserved') }}</span>
      </div>
    </footer>
  </div>
</template>

<script>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import RolePlaceholder from '../components/preview/RolePlaceholder.vue';
import PricingPage from './PricingPage.vue';
import { getSavedTheme, setGlobalTheme } from '../utils/theme';
import { trackSeoCtaClick, trackSeoLandingView } from '../scripts/seoTools/track.js';
import { publicRegisterHref } from '../scripts/analytics/registerLinks.js';

export default {
  name: 'Mutqin20Landing',
  components: {
    RolePlaceholder,
    PricingPage,
  },
  setup() {
    const { t, locale } = useI18n();
    const pageRoot = ref(null);
    const currentTheme = ref(getSavedTheme());
    const currentSection = ref('');
    const headerScrolled = ref(false);
    const registerHref = publicRegisterHref({ intent: 'first' });
    let sectionObserver;
    let revealObserver;
    let onScrollHandler;

    const pointList = (group, ids) => ids.slice(0, 3).map((id) => t(`homepage.preview.m20.${group}.points.${id}`));

    const audienceCards = computed(() => {
      void locale.value;
      return [
        { id: 'teachers', variant: 'teacher', title: t('homepage.preview.m20.nav.teachers'), body: t('homepage.preview.m20.audiences.teacher') },
        { id: 'students', variant: 'student', title: t('homepage.preview.m20.nav.students'), body: t('homepage.preview.m20.audiences.student') },
        { id: 'parents', variant: 'parent', title: t('homepage.preview.m20.nav.parents'), body: t('homepage.preview.m20.audiences.parent') },
        { id: 'individual', variant: 'learn', title: t('homepage.preview.m20.nav.individual'), body: t('homepage.preview.m20.audiences.individual') },
      ];
    });

    const sectionLinks = computed(() => {
      void locale.value;
      return [
        ...audienceCards.value
          .filter((role) => role.id !== 'individual')
          .map((role) => ({ id: role.id, label: role.title })),
        { id: 'pricing', label: t('homepage.preview.m20.nav.pricing') },
      ];
    });

    const featureCards = computed(() => {
      void locale.value;
      const specs = [
        { id: 'classroom', variant: 'teacher' },
        { id: 'assign', variant: 'teacher', detail: true },
        { id: 'parent', variant: 'parent' },
      ];
      return specs.map((spec) => ({
        ...spec,
        detail: Boolean(spec.detail),
        title: t(`homepage.preview.m20.features.items.${spec.id}.title`),
        body: t(`homepage.preview.m20.features.items.${spec.id}.body`),
      }));
    });

    const stripRoles = computed(() => {
      void locale.value;
      return [
        { id: 'teachers', label: t('homepage.preview.m20.nav.teachers') },
        { id: 'students', label: t('homepage.preview.m20.nav.students') },
        { id: 'parents', label: t('homepage.preview.m20.nav.parents') },
        { id: 'individual', label: t('homepage.preview.m20.nav.individual') },
      ];
    });

    const teacherPoints = computed(() => {
      void locale.value;
      return pointList('teachers', ['see', 'assign', 'review', 'invite']);
    });

    const studentPoints = computed(() => {
      void locale.value;
      return pointList('students', ['open', 'practise', 'feedback', 'memorise']);
    });

    const parentPoints = computed(() => {
      void locale.value;
      return pointList('parents', ['invite', 'progress', 'message', 'context']);
    });

    const individualPoints = computed(() => {
      void locale.value;
      return pointList('individual', ['range', 'revise', 'check', 'join']);
    });

    const flowSteps = computed(() => {
      void locale.value;
      const specs = {
        assign: { variant: 'teacher' },
        receive: { variant: 'student' },
        review: { variant: 'teacher', detail: true },
        share: { variant: 'parent' },
      };
      return Object.keys(specs).map((id) => ({
        variant: specs[id].variant,
        detail: Boolean(specs[id].detail),
        title: t(`homepage.preview.m20.flow.steps.${id}.title`),
        body: t(`homepage.preview.m20.flow.steps.${id}.body`),
      }));
    });

    const faqItems = computed(() => {
      void locale.value;
      return ['what', 'alone', 'free', 'parent'].map((id) => ({
        id,
        question: t(`homepage.preview.m20.faq.items.${id}.question`),
        answer: t(`homepage.preview.m20.faq.items.${id}.answer`),
      }));
    });

    const scrollTo = (id) => {
      const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      document.getElementById(id)?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
    };

    const bindMotion = () => {
      const root = pageRoot.value;
      if (!root) return;

      const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

      onScrollHandler = () => {
        headerScrolled.value = window.scrollY > 8;
      };
      onScrollHandler();
      window.addEventListener('scroll', onScrollHandler, { passive: true });

      const sections = root.querySelectorAll('#teachers, #students, #parents, #pricing');
      sectionObserver = new IntersectionObserver((entries) => {
        const hit = entries
          .filter((entry) => entry.isIntersecting)
          .sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];
        if (hit?.target?.id) currentSection.value = hit.target.id;
      }, { rootMargin: '-18% 0px -72% 0px', threshold: [0, 0.15, 0.4] });
      sections.forEach((section) => sectionObserver.observe(section));

      if (reduce) return;

      root.querySelectorAll('.m20-section').forEach((node) => {
        node.classList.add('m20-reveal');
      });
      revealObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
          if (!entry.isIntersecting) return;
          entry.target.classList.add('is-in');
          revealObserver.unobserve(entry.target);
        });
      }, { threshold: 0.16 });
      root.querySelectorAll('.m20-reveal').forEach((node) => revealObserver.observe(node));
    };

    const onPrimaryCta = () => {
      trackSeoCtaClick('registration', registerHref, t('homepage.preview.hero.startFree'));
    };

    const onThemeChange = (event) => {
      currentTheme.value = event?.detail?.theme || getSavedTheme();
    };

    const toggleTheme = () => {
      const next = currentTheme.value === 'dark' ? 'light' : 'dark';
      currentTheme.value = setGlobalTheme(next);
    };

    onMounted(() => {
      currentTheme.value = getSavedTheme();
      setGlobalTheme(currentTheme.value, { dispatchEvent: false, persist: false });
      window.addEventListener('mutqin:theme-change', onThemeChange);
      trackSeoLandingView({ path: '/preview', surface: 'mutqin20-landing' });
      nextTick(bindMotion);
    });

    onUnmounted(() => {
      window.removeEventListener('mutqin:theme-change', onThemeChange);
      if (onScrollHandler) window.removeEventListener('scroll', onScrollHandler);
      sectionObserver?.disconnect();
      revealObserver?.disconnect();
    });

    return {
      t,
      pageRoot,
      currentTheme,
      currentSection,
      headerScrolled,
      registerHref,
      sectionLinks,
      stripRoles,
      featureCards,
      teacherPoints,
      studentPoints,
      parentPoints,
      individualPoints,
      flowSteps,
      faqItems,
      scrollTo,
      onPrimaryCta,
      toggleTheme,
    };
  },
};
</script>

<style src="../styles/preview-editorial-tokens.css"></style>
<style src="./Mutqin20Landing.css"></style>
