<template>
  <div
    ref="pageRoot"
    class="m20 homepage homepage--preview"
    :class="{ 'm20--motion-ready': motionReady, 'm20--reduce': motionReduce }"
    :data-theme="currentTheme"
    :style="heroMotionStyle"
  >
    <div
      class="m20-scroll-progress"
      role="presentation"
      aria-hidden="true"
    >
      <span :style="{ transform: `scaleX(${scrollProgress})` }"></span>
    </div>
    <div class="m20-cursor" aria-hidden="true"></div>

    <header class="m20-header" :class="{ 'is-scrolled': headerScrolled }">
      <div class="m20-header__inner">
        <a class="m20-brand" href="/preview" aria-label="Mutqin">
          <span class="m20-brand__mark" aria-hidden="true"></span>
          <span class="m20-brand__name">Mutqin</span>
        </a>

        <nav class="m20-nav m20-nav--center" :aria-label="t('homepage.preview.m20.nav.jump')">
          <a
            v-for="link in sectionLinks"
            :key="link.id"
            :href="`#${link.id}`"
            :class="{ 'is-current': currentSection === link.id }"
            @click.prevent="scrollTo(link.id)"
          >{{ link.label }}</a>
        </nav>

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
          <a
            class="m20-btn m20-btn--solid"
            :href="registerHref"
            :data-public-register="teacherBetaPreview ? null : '1'"
          >
            {{ primaryCtaLabel }}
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
        <div class="m20-hero__ambient" aria-hidden="true">
          <span class="m20-hero__orb m20-hero__orb--near"></span>
          <span class="m20-hero__orb m20-hero__orb--far"></span>
          <span class="m20-hero__grid-lines"></span>
        </div>
        <div class="m20-wrap m20-hero__grid">
          <div class="m20-hero__copy">
            <h1 id="m20-hero-title" class="m20-hero__title">
              <span
                v-for="(line, lineIndex) in heroLines"
                :key="`hero-line-${lineIndex}`"
                class="m20-hero__line"
              >
                <span
                  v-for="(word, wordIndex) in line"
                  :key="`hero-word-${lineIndex}-${wordIndex}`"
                  class="m20-hero__word"
                  :style="{ '--word-i': lineIndex * 8 + wordIndex }"
                >{{ word }}</span>
              </span>
            </h1>
            <p class="m20-hero__sub">{{ t('homepage.preview.m20.hero.subtitle') }}</p>
            <div class="m20-hero__actions">
              <a
                class="m20-btn m20-btn--solid"
                :href="registerHref"
                data-public-register="1"
                @click="onPrimaryCta"
              >
                {{ primaryCtaLabel }}
              </a>
              <a class="m20-btn m20-btn--outline" href="#features" @click.prevent="scrollTo('features')">
                {{ t('homepage.preview.m20.hero.chip') }}
              </a>
            </div>
          </div>
          <div class="m20-hero__art" aria-hidden="true">
            <div
              ref="heroPreview"
              class="m20-hero__preview"
              @pointermove="onHeroPointerMove"
              @pointerleave="onHeroPointerLeave"
            >
              <role-placeholder variant="teacher" showcase />
            </div>
          </div>
        </div>
        <div class="m20-wrap m20-hero__foot">
          <button
            type="button"
            class="m20-scroll-cue"
            @click="scrollTo('features')"
          >
            <span>{{ t('homepage.preview.m20.nav.features') }}</span>
            <i class="bi bi-arrow-down" aria-hidden="true"></i>
          </button>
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
              class="m20-features__card m20-tilt"
              :class="`m20-features__card--${item.id}`"
              @pointermove="onCardPointerMove($event)"
              @pointerleave="onCardPointerLeave($event)"
            >
              <div class="m20-features__visual" aria-hidden="true">
                <span class="m20-sheen"></span>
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
            <li v-for="(step, index) in flowSteps" :key="step.title" :style="{ '--step-i': index }">
              <span class="m20-steps__index" aria-hidden="true">{{ String(index + 1).padStart(2, '0') }}</span>
              <span class="m20-steps__rail" aria-hidden="true"></span>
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
import { computed, nextTick, onMounted, onUnmounted, ref, shallowRef } from 'vue';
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
    const heroPreview = ref(null);
    const currentTheme = ref(getSavedTheme());
    const currentSection = ref('');
    const headerScrolled = ref(false);
    const scrollProgress = ref(0);
    const motionReady = ref(false);
    const motionReduce = ref(false);
    const heroParallax = shallowRef({ x: 0, y: 0 });
    const heroTilt = shallowRef({ x: 0, y: 0 });
    const teacherBetaPreview = Boolean(typeof window !== 'undefined' && window.mutqinTeacherBetaPreview);
    const registerHref = teacherBetaPreview ? '/register' : publicRegisterHref({ intent: 'first' });
    const primaryCtaLabel = computed(() => {
      void locale.value;
      return teacherBetaPreview
        ? t('homepage.preview.m20.nav.betaStart')
        : t('homepage.preview.hero.startFree');
    });
    let sectionObserver;
    let revealObserver;
    let onScrollHandler;
    let onPointerMoveHandler;
    let onMagnetMove;
    let onMagnetLeave;
    let scrollProgressRaf = 0;
    const smoothDocClass = 'm20-smooth-doc';

    const heroMotionStyle = computed(() => ({
      '--m20-scroll-y': `${heroParallax.value.y}px`,
      '--m20-hero-tilt-x': `${heroTilt.value.x}`,
      '--m20-hero-tilt-y': `${heroTilt.value.y}`,
    }));

    const splitWords = (value) => String(value || '').trim().split(/\s+/).filter(Boolean);

    const heroLines = computed(() => {
      void locale.value;
      return [
        splitWords(t('homepage.preview.m20.hero.line1')),
        splitWords(t('homepage.preview.m20.hero.line2')),
      ];
    });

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
        { id: 'features', label: t('homepage.preview.m20.nav.features') },
        { id: 'how', label: t('homepage.preview.m20.nav.how') },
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

    const headerScrollOffset = () => {
      const root = pageRoot.value;
      const raw = root
        ? getComputedStyle(root).getPropertyValue('--m20-header-offset').trim()
        : '';
      const parsed = parseFloat(raw);
      return Number.isFinite(parsed) ? parsed : 92;
    };

    const scrollTo = (id) => {
      const target = document.getElementById(id);
      if (!target) return;
      const reduce = motionReduce.value;
      const top = target.getBoundingClientRect().top + window.scrollY - headerScrollOffset() + 2;
      window.scrollTo({ top: Math.max(0, top), behavior: reduce ? 'auto' : 'smooth' });
    };

    const scheduleScrollProgress = () => {
      if (scrollProgressRaf) return;
      scrollProgressRaf = requestAnimationFrame(() => {
        scrollProgressRaf = 0;
        const doc = document.documentElement;
        const scrollable = doc.scrollHeight - doc.clientHeight;
        scrollProgress.value = scrollable > 0 ? Math.min(1, window.scrollY / scrollable) : 0;
        if (!motionReduce.value) {
          const y = Math.min(window.scrollY * 0.14, 72);
          heroParallax.value = { x: 0, y };
        }
      });
    };

    const setCardTilt = (event, reset = false) => {
      const card = event.currentTarget;
      if (!(card instanceof HTMLElement) || motionReduce.value) return;
      if (reset) {
        card.style.removeProperty('--card-tilt-x');
        card.style.removeProperty('--card-tilt-y');
        return;
      }
      const rect = card.getBoundingClientRect();
      const nx = (event.clientX - rect.left) / rect.width - 0.5;
      const ny = (event.clientY - rect.top) / rect.height - 0.5;
      card.style.setProperty('--card-tilt-x', String(nx));
      card.style.setProperty('--card-tilt-y', String(ny));
    };

    const onCardPointerMove = (event) => setCardTilt(event, false);
    const onCardPointerLeave = (event) => setCardTilt(event, true);

    const onHeroPointerMove = (event) => {
      if (motionReduce.value) return;
      const el = heroPreview.value;
      if (!el) return;
      const rect = el.getBoundingClientRect();
      const nx = (event.clientX - rect.left) / rect.width - 0.5;
      const ny = (event.clientY - rect.top) / rect.height - 0.5;
      heroTilt.value = {
        x: nx * 0.65,
        y: ny * 0.65,
      };
    };

    const onHeroPointerLeave = () => {
      heroTilt.value = { x: 0, y: 0 };
    };

    const bindMotion = () => {
      const root = pageRoot.value;
      if (!root) return;

      motionReduce.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      if (!motionReduce.value) {
        document.documentElement.classList.add(smoothDocClass);
      }

      onScrollHandler = () => {
        headerScrolled.value = window.scrollY > 8;
        scheduleScrollProgress();
      };
      onScrollHandler();
      window.addEventListener('scroll', onScrollHandler, { passive: true });

      if (!motionReduce.value) {
        onPointerMoveHandler = (event) => {
          const rect = root.getBoundingClientRect();
          const nx = (event.clientX - rect.left) / rect.width - 0.5;
          const ny = (event.clientY - rect.top) / rect.height - 0.5;
          root.style.setProperty('--m20-pointer-x', nx.toFixed(4));
          root.style.setProperty('--m20-pointer-y', ny.toFixed(4));
          root.style.setProperty('--m20-cursor-x', `${event.clientX}px`);
          root.style.setProperty('--m20-cursor-y', `${event.clientY}px`);
        };
        window.addEventListener('pointermove', onPointerMoveHandler, { passive: true });
      }

      const sections = root.querySelectorAll('#features, #how, #teachers, #students, #parents, #individual, #pricing, #faq');
      sectionObserver = new IntersectionObserver((entries) => {
        const hit = entries
          .filter((entry) => entry.isIntersecting)
          .sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];
        if (hit?.target?.id) currentSection.value = hit.target.id;
      }, { rootMargin: '-18% 0px -72% 0px', threshold: [0, 0.15, 0.4] });
      sections.forEach((section) => sectionObserver.observe(section));

      const revealGroups = [
        ['.m20-section__head', 0],
        ['.m20-features__card', 110],
        ['.m20-steps li', 130],
        ['.m20-panel', 140],
        ['.m20-faq__item', 80],
        ['.m20-metrics__item', 70],
        ['.m20-footer__grid > div', 90],
        ['.m20-hero__foot', 0],
      ];
      const revealTargets = [];
      revealGroups.forEach(([selector, step]) => {
        root.querySelectorAll(selector).forEach((node, index) => {
          node.style.setProperty('--reveal-delay', `${index * step}ms`);
          revealTargets.push(node);
        });
      });
      if (motionReduce.value) {
        revealTargets.forEach((node) => node.classList.add('is-in'));
      } else {
        revealTargets.forEach((node) => node.classList.add('m20-reveal'));
        revealObserver = new IntersectionObserver((entries) => {
          entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('is-in');
            revealObserver.unobserve(entry.target);
          });
        }, { threshold: 0.18, rootMargin: '0px 0px -4% 0px' });
        root.querySelectorAll('.m20-reveal').forEach((node) => revealObserver.observe(node));

        onMagnetMove = (event) => {
          const button = event.target.closest?.('.m20-btn');
          root.querySelectorAll('.m20-btn.is-magnet').forEach((node) => {
            if (node !== button) {
              node.classList.remove('is-magnet');
              node.style.removeProperty('--magnet-x');
              node.style.removeProperty('--magnet-y');
            }
          });
          if (!(button instanceof HTMLElement) || !root.contains(button)) return;
          const rect = button.getBoundingClientRect();
          const nx = (event.clientX - rect.left) / rect.width - 0.5;
          const ny = (event.clientY - rect.top) / rect.height - 0.5;
          button.classList.add('is-magnet');
          button.style.setProperty('--magnet-x', nx.toFixed(3));
          button.style.setProperty('--magnet-y', ny.toFixed(3));
        };
        onMagnetLeave = () => {
          root.querySelectorAll('.m20-btn.is-magnet').forEach((node) => {
            node.classList.remove('is-magnet');
            node.style.removeProperty('--magnet-x');
            node.style.removeProperty('--magnet-y');
          });
        };
        root.addEventListener('pointermove', onMagnetMove);
        root.addEventListener('pointerleave', onMagnetLeave);
      }

      requestAnimationFrame(() => {
        motionReady.value = true;
      });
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
      if (onPointerMoveHandler) window.removeEventListener('pointermove', onPointerMoveHandler);
      if (onMagnetMove && pageRoot.value) pageRoot.value.removeEventListener('pointermove', onMagnetMove);
      if (onMagnetLeave && pageRoot.value) pageRoot.value.removeEventListener('pointerleave', onMagnetLeave);
      if (scrollProgressRaf) cancelAnimationFrame(scrollProgressRaf);
      document.documentElement.classList.remove(smoothDocClass);
      sectionObserver?.disconnect();
      revealObserver?.disconnect();
    });

    return {
      t,
      pageRoot,
      heroPreview,
      currentTheme,
      currentSection,
      headerScrolled,
      scrollProgress,
      motionReady,
      motionReduce,
      heroMotionStyle,
      registerHref,
      teacherBetaPreview,
      primaryCtaLabel,
      sectionLinks,
      stripRoles,
      featureCards,
      heroLines,
      teacherPoints,
      studentPoints,
      parentPoints,
      individualPoints,
      flowSteps,
      faqItems,
      scrollTo,
      onPrimaryCta,
      toggleTheme,
      onCardPointerMove,
      onCardPointerLeave,
      onHeroPointerMove,
      onHeroPointerLeave,
    };
  },
};
</script>

<style src="../styles/preview-editorial-tokens.css"></style>
<style src="./Mutqin20Landing.css"></style>
