<template>
  <div
    ref="pageRoot"
    class="m20 homepage homepage--preview"
    :data-theme="currentTheme"
  >
    <header class="m20-header" :class="{ 'is-scrolled': headerScrolled }">
      <div class="m20-header__inner">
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

        <div class="m20-header__actions">
          <button
            type="button"
            class="m20-theme"
            :aria-label="currentTheme === 'dark' ? t('homepage.preview.m20.nav.themeToLight') : t('homepage.preview.m20.nav.themeToDark')"
            @click="toggleTheme"
          >
            <i class="bi" :class="currentTheme === 'dark' ? 'bi-sun' : 'bi-moon'" aria-hidden="true"></i>
          </button>
          <a class="m20-link" href="/login">{{ t('common.login') }}</a>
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
        <div class="m20-wrap m20-hero__copy">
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
            <a class="m20-btn m20-btn--quiet" href="#roles" @click.prevent="scrollTo('roles')">
              {{ t('homepage.preview.m20.power.cta') }}
            </a>
          </div>
        </div>

        <div class="m20-stage">
          <div class="m20-peek m20-peek--left" aria-hidden="true">
            <div class="m20-peek__float">
              <article class="m20-mini">
                <p class="m20-mini__kicker">{{ t('homepage.preview.m20.boards.due') }}</p>
                <strong>{{ t('homepage.preview.m20.boards.lessons.mulk') }}</strong>
                <span class="m20-mini__meter"><i></i></span>
                <em>{{ t('homepage.preview.m20.boards.learnMeta') }}</em>
              </article>
            </div>
          </div>

          <div class="m20-window">
            <role-placeholder variant="teacher" showcase />
          </div>

          <div class="m20-peek m20-peek--right" aria-hidden="true">
            <div class="m20-peek__float">
              <article class="m20-mini">
                <p class="m20-mini__kicker">{{ t('homepage.preview.m20.boards.parentTitle') }}</p>
                <strong>{{ t('homepage.preview.m20.boards.child') }}</strong>
                <em>{{ t('homepage.preview.m20.boards.complete') }}</em>
                <p>{{ t('homepage.preview.m20.boards.parentNote') }}</p>
              </article>
            </div>
          </div>
        </div>
      </section>

      <section id="features" class="m20-section m20-features" aria-labelledby="m20-features-title">
        <div class="m20-wrap">
          <header class="m20-section__head">
            <p class="m20-kicker">{{ t('homepage.preview.m20.features.kicker') }}</p>
            <h2 id="m20-features-title">{{ t('homepage.preview.m20.features.title') }}</h2>
            <p>{{ t('homepage.preview.m20.features.subtitle') }}</p>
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

      <section id="showcase" class="m20-section m20-showcase" aria-labelledby="m20-showcase-title">
        <div class="m20-wrap">
          <header class="m20-section__head">
            <p class="m20-kicker">{{ t('homepage.preview.m20.showcase.kicker') }}</p>
            <h2 id="m20-showcase-title">{{ t('homepage.preview.m20.showcase.title') }}</h2>
            <p>{{ t('homepage.preview.m20.showcase.subtitle') }}</p>
          </header>
          <div
            class="m20-showcase__roles"
            role="tablist"
            :aria-label="t('homepage.preview.m20.showcase.rolesLabel')"
          >
            <button
              v-for="tile in showcaseTiles"
              :id="`m20-showcase-tab-${tile.id}`"
              :key="tile.id"
              type="button"
              role="tab"
              class="m20-showcase__role"
              :class="{ 'is-active': showcaseRole === tile.id }"
              :aria-selected="showcaseRole === tile.id ? 'true' : 'false'"
              :aria-controls="`m20-showcase-panel-${tile.id}`"
              @click="showcaseRole = tile.id"
            >
              {{ tile.label }}
            </button>
          </div>
          <div
            v-for="tile in showcaseTiles"
            v-show="showcaseRole === tile.id"
            :id="`m20-showcase-panel-${tile.id}`"
            :key="`panel-${tile.id}`"
            class="m20-showcase__copy"
            role="tabpanel"
            :aria-labelledby="`m20-showcase-tab-${tile.id}`"
          >
            <p class="m20-showcase__tile-title"><strong>{{ tile.title }}</strong></p>
            <p class="m20-showcase__tile-body">{{ tile.body }}</p>
          </div>
          <div class="m20-showcase__frame">
            <role-placeholder :variant="showcaseRole" showcase />
          </div>
        </div>
      </section>

      <section id="roles" class="m20-section m20-power" aria-labelledby="m20-power-title">
        <div class="m20-wrap m20-power__grid">
          <div class="m20-copy">
            <h2 id="m20-power-title">{{ t('homepage.preview.m20.power.title') }}</h2>
            <p>{{ t('homepage.preview.m20.power.body') }}</p>
            <a class="m20-pill" href="#teachers" @click.prevent="scrollTo('teachers')">
              {{ t('homepage.preview.m20.power.cta') }}
              <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </a>
          </div>

          <div class="m20-orbit">
            <svg class="m20-orbit__svg" viewBox="0 0 480 480" aria-hidden="true">
              <circle class="m20-orbit__ring" cx="240" cy="240" r="78" />
              <circle class="m20-orbit__ring" cx="240" cy="240" r="132" />
              <circle class="m20-orbit__ring" cx="240" cy="240" r="186" />
            </svg>
            <span class="m20-orbit__core"><span>Mutqin</span></span>
            <a
              v-for="node in orbitNodes"
              :key="node.id"
              class="m20-orbit__node"
              :class="`m20-orbit__node--${node.id}`"
              :href="`#${node.id}`"
              @click.prevent="scrollTo(node.id)"
            >
              <span>{{ node.label }}</span>
            </a>
          </div>
        </div>
      </section>

      <section id="how" class="m20-section m20-band m20-speed" aria-labelledby="m20-how-title">
        <div class="m20-wrap">
          <header class="m20-section__head">
            <p class="m20-kicker">{{ t('homepage.preview.m20.flow.kicker') }}</p>
            <h2 id="m20-how-title">{{ t('homepage.preview.m20.flow.title') }}</h2>
            <p>{{ t('homepage.preview.m20.flow.subtitle') }}</p>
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
          <div class="m20-how__roles">
            <h3 class="m20-how__roles-title">{{ t('homepage.preview.m20.flow.rolesTitle') }}</h3>
            <div class="m20-how__roles-grid">
              <article
                v-for="role in howRoleCards"
                :key="role.id"
                class="m20-how__role"
                :class="`m20-how__role--${role.id}`"
              >
                <h4>{{ role.title }}</h4>
                <p>{{ role.body }}</p>
                <a class="m20-link-inline" :href="role.href" @click.prevent="scrollTo(role.scrollId)">{{ role.linkLabel }}</a>
              </article>
            </div>
          </div>
        </div>
      </section>

      <section class="m20-section m20-pair" :aria-label="t('homepage.preview.m20.nav.jump')">
        <div class="m20-wrap m20-pair__grid">
          <article id="teachers" class="m20-panel">
            <role-placeholder variant="teacher" />
            <p class="m20-panel__kicker">{{ t('homepage.preview.m20.teachers.kicker') }}</p>
            <h2>{{ t('homepage.preview.m20.teachers.title') }}</h2>
            <p>{{ t('homepage.preview.m20.teachers.body') }}</p>
            <p class="m20-panel__outcome">{{ t('homepage.preview.m20.teachers.outcome') }}</p>
            <ul class="m20-points">
              <li v-for="point in teacherPoints" :key="point">{{ point }}</li>
            </ul>
          </article>

          <article id="students" class="m20-panel">
            <role-placeholder variant="student" />
            <p class="m20-panel__kicker">{{ t('homepage.preview.m20.students.kicker') }}</p>
            <h2>{{ t('homepage.preview.m20.students.title') }}</h2>
            <p>{{ t('homepage.preview.m20.students.body') }}</p>
            <p class="m20-panel__outcome">{{ t('homepage.preview.m20.students.outcome') }}</p>
            <ul class="m20-points">
              <li v-for="point in studentPoints" :key="point">{{ point }}</li>
            </ul>
          </article>

          <article id="parents" class="m20-panel">
            <role-placeholder variant="parent" />
            <p class="m20-panel__kicker">{{ t('homepage.preview.m20.parents.kicker') }}</p>
            <h2>{{ t('homepage.preview.m20.parents.title') }}</h2>
            <p>{{ t('homepage.preview.m20.parents.body') }}</p>
            <p class="m20-panel__outcome">{{ t('homepage.preview.m20.parents.outcome') }}</p>
            <ul class="m20-points">
              <li v-for="point in parentPoints" :key="point">{{ point }}</li>
            </ul>
          </article>

          <article id="individual" class="m20-panel">
            <role-placeholder variant="learn" />
            <p class="m20-panel__kicker">{{ t('homepage.preview.m20.individual.kicker') }}</p>
            <h2>{{ t('homepage.preview.m20.individual.title') }}</h2>
            <p>{{ t('homepage.preview.m20.individual.body') }}</p>
            <p class="m20-panel__outcome">{{ t('homepage.preview.m20.individual.outcome') }}</p>
            <ul class="m20-points">
              <li v-for="point in individualPoints" :key="point">{{ point }}</li>
            </ul>
            <a class="m20-pill" href="#pricing" @click.prevent="scrollTo('pricing')">
              {{ t('homepage.preview.m20.closing.secondary') }}
              <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </a>
          </article>
        </div>
      </section>

      <section class="m20-section m20-trust" aria-labelledby="m20-trust-title">
        <div class="m20-wrap">
          <header class="m20-section__head">
            <h2 id="m20-trust-title">{{ t('homepage.preview.m20.trust.title') }}</h2>
          </header>
          <div
            ref="tabList"
            class="m20-tabs"
            role="tablist"
            :aria-label="t('homepage.preview.m20.trust.label')"
            @mouseenter="pauseTabs"
            @mouseleave="resumeTabs"
            @focusin="pauseTabs"
            @focusout="resumeTabs"
            @keydown="onTabKey"
          >
            <button
              v-for="(role, index) in audienceCards"
              :id="`m20-tab-${role.id}`"
              :key="role.id"
              type="button"
              role="tab"
              :aria-selected="activeRole === index ? 'true' : 'false'"
              :aria-controls="`m20-tabpanel-${role.id}`"
              :tabindex="activeRole === index ? 0 : -1"
              :class="{ 'is-active': activeRole === index }"
              @click="selectRole(index)"
            >
              {{ role.title }}
            </button>
            <span class="m20-tabs__bar" :style="tabBarStyle" aria-hidden="true"></span>
          </div>
          <div class="m20-trust__stage">
            <transition name="m20-swap">
              <div
                :id="`m20-tabpanel-${activeCard.id}`"
                :key="activeCard.id"
                class="m20-trust__panel"
                role="tabpanel"
                :aria-labelledby="`m20-tab-${activeCard.id}`"
              >
                <role-placeholder :variant="activeCard.variant" />
                <p>{{ activeCard.body }}</p>
                <a class="m20-pill" :href="`#${activeCard.id}`" @click.prevent="scrollTo(activeCard.id)">
                  {{ activeCard.title }}
                  <i class="bi bi-arrow-right" aria-hidden="true"></i>
                </a>
              </div>
            </transition>
          </div>
        </div>
      </section>

      <pricing-page embedded :landing-preview="true" />

      <section id="faq" class="m20-section" aria-labelledby="m20-faq-title">
        <div class="m20-wrap m20-wrap--narrow">
          <header class="m20-section__head">
            <h2 id="m20-faq-title">{{ t('homepage.preview.m20.faq.title') }}</h2>
            <p>{{ t('homepage.preview.m20.faq.subtitle') }}</p>
          </header>
          <div class="m20-faq">
            <details v-for="(item, idx) in faqItems" :key="item.id" class="m20-faq__item" :open="idx === 0">
              <summary>{{ item.question }}</summary>
              <p>{{ item.answer }}</p>
            </details>
          </div>
        </div>
      </section>

      <section class="m20-closing" aria-labelledby="m20-closing-title">
        <div class="m20-wrap">
          <h2 id="m20-closing-title">{{ t('homepage.preview.m20.closing.title') }}</h2>
          <a class="m20-btn m20-btn--solid" :href="registerHref" data-public-register="1">
            {{ t('homepage.preview.m20.closing.primary') }}
          </a>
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
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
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
    const tabList = ref(null);
    const currentTheme = ref(getSavedTheme());
    const activeRole = ref(0);
    const currentSection = ref('');
    const headerScrolled = ref(false);
    const tabBar = ref({ left: 0, width: 0 });
    const registerHref = publicRegisterHref({ intent: 'first' });
    let sectionObserver;
    let revealObserver;
    let onScrollHandler;
    let onResizeHandler;
    let tabTimer;
    let tabPaused = false;
    let tabLocked = false;

    const pointList = (group, ids) => ids.map((id) => t(`homepage.preview.m20.${group}.points.${id}`));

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
      return audienceCards.value
        .filter((role) => role.id !== 'individual')
        .map((role) => ({ id: role.id, label: role.title }));
    });

    const showcaseRole = ref('teacher');

    const showcaseTiles = computed(() => {
      void locale.value;
      const roles = [
        { id: 'teacher', label: t('homepage.preview.m20.nav.teachers') },
        { id: 'student', label: t('homepage.preview.m20.nav.students') },
        { id: 'parent', label: t('homepage.preview.m20.nav.parents') },
      ];
      return roles.map((role) => ({
        ...role,
        title: t(`homepage.preview.m20.showcase.tiles.${role.id}.title`),
        body: t(`homepage.preview.m20.showcase.tiles.${role.id}.body`),
      }));
    });

    const featureCards = computed(() => {
      void locale.value;
      const specs = [
        { id: 'classroom', variant: 'teacher' },
        { id: 'assign', variant: 'teacher', detail: true },
        { id: 'review', variant: 'student', detail: true },
        { id: 'parent', variant: 'parent' },
        { id: 'memorise', variant: 'learn' },
        { id: 'check', variant: 'student' },
      ];
      return specs.map((spec) => ({
        ...spec,
        detail: Boolean(spec.detail),
        title: t(`homepage.preview.m20.features.items.${spec.id}.title`),
        body: t(`homepage.preview.m20.features.items.${spec.id}.body`),
      }));
    });

    const howRoleCards = computed(() => {
      void locale.value;
      const roles = ['teacher', 'student', 'parent', 'individual'];
      const scrollMap = {
        teacher: 'teachers',
        student: 'students',
        parent: 'parents',
        individual: 'individual',
      };
      return roles.map((id) => ({
        id,
        scrollId: scrollMap[id],
        title: t(`homepage.preview.m20.flow.roles.${id}.title`),
        body: t(`homepage.preview.m20.flow.roles.${id}.body`),
        linkLabel: t(`homepage.preview.m20.nav.${id === 'teacher' ? 'teachers' : id === 'student' ? 'students' : id === 'parent' ? 'parents' : 'individual'}`),
        href: `#${scrollMap[id]}`,
      }));
    });

    const orbitNodes = computed(() => {
      void locale.value;
      return [
        { id: 'teachers', label: t('homepage.preview.m20.nav.teachers') },
        { id: 'students', label: t('homepage.preview.m20.nav.students') },
        { id: 'parents', label: t('homepage.preview.m20.nav.parents') },
        { id: 'how', label: t('homepage.preview.m20.flow.kicker') },
      ];
    });

    const activeCard = computed(() => audienceCards.value[activeRole.value] || audienceCards.value[0]);

    const tabBarStyle = computed(() => ({
      width: `${tabBar.value.width}px`,
      transform: `translateX(${tabBar.value.left}px)`,
    }));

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
      return ['what', 'alone', 'free', 'check', 'account', 'parent'].map((id) => ({
        id,
        question: t(`homepage.preview.m20.faq.items.${id}.question`),
        answer: t(`homepage.preview.m20.faq.items.${id}.answer`),
      }));
    });

    const scrollTo = (id) => {
      const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      document.getElementById(id)?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
    };

    const moveBar = () => {
      const list = tabList.value;
      if (!list) return;
      const btn = list.querySelectorAll('[role="tab"]')[activeRole.value];
      if (!btn) return;
      const listRect = list.getBoundingClientRect();
      const btnRect = btn.getBoundingClientRect();
      tabBar.value = { left: btnRect.left - listRect.left, width: btnRect.width };
    };

    const selectRole = (index) => {
      tabLocked = true;
      activeRole.value = index;
    };

    const pauseTabs = () => {
      tabPaused = true;
    };

    const resumeTabs = () => {
      tabPaused = false;
    };

    const onTabKey = (event) => {
      const key = event.key;
      if (key !== 'ArrowRight' && key !== 'ArrowLeft' && key !== 'Home' && key !== 'End') return;
      event.preventDefault();
      const last = audienceCards.value.length - 1;
      if (key === 'Home') selectRole(0);
      else if (key === 'End') selectRole(last);
      else {
        const dir = key === 'ArrowRight' ? 1 : -1;
        selectRole((activeRole.value + dir + audienceCards.value.length) % audienceCards.value.length);
      }
      nextTick(() => {
        tabList.value?.querySelectorAll('[role="tab"]')[activeRole.value]?.focus();
      });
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

      onResizeHandler = () => moveBar();
      window.addEventListener('resize', onResizeHandler);
      moveBar();

      const sections = root.querySelectorAll('#teachers, #students, #parents');
      sectionObserver = new IntersectionObserver((entries) => {
        const hit = entries
          .filter((entry) => entry.isIntersecting)
          .sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];
        if (hit?.target?.id) currentSection.value = hit.target.id;
      }, { rootMargin: '-18% 0px -72% 0px', threshold: [0, 0.15, 0.4] });
      sections.forEach((section) => sectionObserver.observe(section));

      if (reduce) return;

      root.querySelectorAll('.m20-section, .m20-closing').forEach((node) => {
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

      tabTimer = window.setInterval(() => {
        if (tabPaused || tabLocked || document.hidden) return;
        const trust = root.querySelector('.m20-trust');
        if (!trust) return;
        const rect = trust.getBoundingClientRect();
        if (rect.bottom < 0 || rect.top > window.innerHeight) return;
        activeRole.value = (activeRole.value + 1) % audienceCards.value.length;
      }, 4600);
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

    watch(activeRole, () => nextTick(moveBar));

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
      if (onResizeHandler) window.removeEventListener('resize', onResizeHandler);
      sectionObserver?.disconnect();
      revealObserver?.disconnect();
      if (tabTimer) window.clearInterval(tabTimer);
    });

    return {
      t,
      pageRoot,
      tabList,
      currentTheme,
      activeRole,
      currentSection,
      headerScrolled,
      registerHref,
      audienceCards,
      sectionLinks,
      showcaseRole,
      showcaseTiles,
      orbitNodes,
      activeCard,
      tabBarStyle,
      featureCards,
      howRoleCards,
      teacherPoints,
      studentPoints,
      parentPoints,
      individualPoints,
      flowSteps,
      faqItems,
      scrollTo,
      selectRole,
      pauseTabs,
      resumeTabs,
      onTabKey,
      onPrimaryCta,
      toggleTheme,
    };
  },
};
</script>

<style src="../styles/preview-editorial-tokens.css"></style>
<style src="./Mutqin20Landing.css"></style>
