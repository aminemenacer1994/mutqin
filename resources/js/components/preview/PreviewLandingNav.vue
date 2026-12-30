<template>
  <header class="preview-landing-nav">
    <nav class="wrap preview-landing-nav__inner" :aria-label="t('homepage.preview.nav.aria')">
      <a class="preview-landing-nav__brand" href="/preview">
        <i class="bi bi-moon-stars" aria-hidden="true"></i>
        <span>Mutqin</span>
      </a>

      <button
        type="button"
        class="preview-landing-nav__menu-toggle"
        :aria-expanded="menuOpen ? 'true' : 'false'"
        aria-controls="preview-landing-nav-panel"
        @click="menuOpen = !menuOpen"
      >
        <span class="visually-hidden">{{ menuOpen ? t('homepage.preview.nav.closeMenu') : t('homepage.preview.nav.openMenu') }}</span>
        <i class="bi" :class="menuOpen ? 'bi-x-lg' : 'bi-list'" aria-hidden="true"></i>
      </button>

      <div
        id="preview-landing-nav-panel"
        class="preview-landing-nav__panel"
        :class="{ 'is-open': menuOpen }"
      >
        <a
          v-for="link in scrollLinks"
          :key="link.id"
          class="preview-landing-nav__link"
          :href="link.href"
          @click="onAnchorClick"
        >
          {{ link.label }}
        </a>
        <span class="preview-landing-nav__divider" aria-hidden="true"></span>
        <a
          v-for="link in audienceLinks"
          :key="link.id"
          class="preview-landing-nav__pill"
          :href="link.href"
        >
          {{ link.label }}
        </a>
        <span class="preview-landing-nav__divider preview-landing-nav__divider--end" aria-hidden="true"></span>
        <a class="preview-landing-nav__ghost" href="/login">{{ t('common.login') }}</a>
        <a
          class="btn btn--primary preview-landing-nav__cta"
          :href="registerHref"
          data-public-register="1"
        >
          {{ t('homepage.preview.hero.startFree') }}
        </a>
      </div>
    </nav>
  </header>
</template>

<script>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { publicRegisterHref } from '../../scripts/analytics/registerLinks.js';

export default {
  name: 'PreviewLandingNav',
  setup() {
    const { t } = useI18n();
    const menuOpen = ref(false);
    const registerHref = publicRegisterHref({ intent: 'first' });

    const scrollLinks = computed(() => [
      { id: 'product', href: '#product-explorer', label: t('homepage.preview.nav.product') },
      { id: 'demo', href: '#sandbox', label: t('homepage.preview.nav.demo') },
      { id: 'how', href: '/features', label: t('homepage.footer.howItWorks') },
      { id: 'pricing', href: '#pricing', label: t('homepage.footer.pricing') },
      { id: 'faq', href: '#faq', label: t('homepage.footer.faq') },
    ]);

    const audienceLinks = computed(() => [
      { id: 'teachers', href: '/preview/teachers', label: t('homepage.preview.ecosystem.roles.teacher.title') },
      { id: 'students', href: '/preview/students', label: t('homepage.preview.ecosystem.roles.student.title') },
      { id: 'parents', href: '/preview/parents', label: t('homepage.preview.ecosystem.roles.parent.title') },
      { id: 'learning', href: '/preview/learning', label: t('homepage.preview.ecosystem.roles.personal.title') },
    ]);

    const onAnchorClick = (event) => {
      const href = event.currentTarget?.getAttribute('href');
      if (!href?.startsWith('#')) {
        return;
      }

      event.preventDefault();
      menuOpen.value = false;
      document.getElementById(href.slice(1))?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    return {
      t,
      menuOpen,
      registerHref,
      scrollLinks,
      audienceLinks,
      onAnchorClick,
    };
  },
};
</script>