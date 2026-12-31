<template>
  <aside :class="shellClass" :style="navStyle">
    <nav
      class="teacher-nav nav nav-pills flex-column gap-1"
      :class="[navClass, { 'teacher-nav--with-admin': hasAdminFooter }]"
      :aria-label="navLabel"
    >
      <template v-for="item in visibleItems" :key="`${variant}-${item.id}`">
        <a
          v-if="item.href"
          class="teacher-nav__link nav-link d-flex align-items-center gap-2 text-start"
          :class="[linkClass, { 'is-active': isActive(item.id) }]"
          :href="item.href"
          :aria-label="navText(item)"
          :aria-current="isActive(item.id) ? 'page' : null"
        >
          <i :class="item.icon" aria-hidden="true"></i>
          <span class="teacher-nav__label">{{ navText(item) }}</span>
        </a>
        <button
          v-else
          type="button"
          class="teacher-nav__link nav-link d-flex align-items-center gap-2 text-start"
          :class="[linkClass, { 'is-active': isActive(item.id) }]"
          :data-sandbox-tour="`nav-${item.id}`"
          :data-teacher-nav="item.id"
          :aria-label="navText(item)"
          :aria-current="isActive(item.id) ? 'page' : null"
          @click="$emit('select', item.id)"
        >
          <i :class="item.icon" aria-hidden="true"></i>
          <span class="teacher-nav__label">{{ navText(item) }}</span>
          <span v-if="countFor(item.id)" class="teacher-nav__badge" :title="countTitle(item.id)" :aria-label="countTitle(item.id)">{{ countFor(item.id) }}</span>
        </button>
      </template>

      <button
        v-if="showAccount && !hasAdminFooter"
        type="button"
        class="teacher-nav__link teacher-nav__account nav-link d-flex align-items-center gap-2 text-start"
        :class="[linkClass, { 'is-active': isActive('settings') }]"
        data-teacher-nav="settings"
        :aria-current="isActive('settings') ? 'page' : null"
        @click="$emit('select', 'settings')"
      >
        <i class="bi bi-person" aria-hidden="true"></i>
        <span class="teacher-nav__label">{{ t(settingsLabelKey) }}</span>
      </button>
      <button
        v-if="showFeedback && !hasAdminFooter && variant === 'desktop'"
        type="button"
        class="teacher-nav__link teacher-nav__feedback nav-link d-flex align-items-center gap-2 text-start"
        :class="linkClass"
        data-feedback-trigger="teacher-nav"
        @click="openFeedback"
      >
        <i class="bi bi-chat-left-text" aria-hidden="true"></i>
        <span class="teacher-nav__label">{{ t('ui.share_feedback') }}</span>
      </button>
      <form
        v-if="showLogout && !hasAdminFooter && variant !== 'mobile'"
        method="POST"
        :action="logoutUrl"
        class="teacher-nav__logout-form"
        :class="{ 'teacher-nav__logout-form--bar': variant === 'mobile' }"
        @submit="onLogoutSubmit"
      >
        <input type="hidden" name="_token" :value="csrfToken" />
        <button type="submit" class="teacher-nav__link teacher-nav__logout nav-link d-flex align-items-center gap-2 text-start" :class="linkClass">
          <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
          <span class="teacher-nav__label">{{ t(logoutLabelKey) }}</span>
        </button>
      </form>

      <template v-if="hasAdminFooter">
        <div
          v-if="variant === 'mobile' && adminMobileOpen"
          ref="adminMobileSheet"
          id="teacher-mobile-more"
          class="teacher-nav__admin-sheet"
          role="dialog"
          aria-modal="true"
          :aria-label="t(adminLabelKey)"
          tabindex="-1"
          @keydown="onAdminSheetKeydown"
        >
          <button
            v-for="item in adminItems"
            :key="`admin-mobile-${item.id}`"
            type="button"
            class="teacher-nav__link teacher-nav__admin-child nav-link d-flex align-items-center gap-2 text-start"
            :class="[linkClass, { 'is-active': isActive(item.id) }]"
            :data-teacher-nav="item.id"
            :aria-current="isActive(item.id) ? 'page' : null"
            @click="selectAdmin(item.id)"
          >
            <i :class="item.icon" aria-hidden="true"></i>
            <span class="teacher-nav__label">{{ navText(item) }}</span>
            <span v-if="countFor(item.id)" class="teacher-nav__badge" :title="countTitle(item.id)" :aria-label="countTitle(item.id)">{{ countFor(item.id) }}</span>
          </button>
          <button
            v-if="showFeedback"
            type="button"
            class="teacher-nav__link teacher-nav__feedback nav-link d-flex align-items-center gap-2 text-start"
            :class="linkClass"
            data-feedback-trigger="teacher-nav"
            @click="openFeedback"
          >
            <i class="bi bi-chat-left-text" aria-hidden="true"></i>
            <span class="teacher-nav__label">{{ t('ui.share_feedback') }}</span>
          </button>
          <form
            v-if="showLogout"
            method="POST"
            :action="logoutUrl"
            class="teacher-nav__logout-form teacher-nav__logout-form--sheet"
            @submit="onLogoutSubmit"
          >
            <input type="hidden" name="_token" :value="csrfToken" />
            <button type="submit" class="teacher-nav__link teacher-nav__logout nav-link d-flex align-items-center gap-2 text-start" :class="linkClass">
              <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
              <span class="teacher-nav__label">{{ t(logoutLabelKey) }}</span>
            </button>
          </form>
          <button
            type="button"
            class="teacher-nav__sheet-close"
            @click="adminMobileOpen = false"
          >
            {{ t('common.close') }}
          </button>
        </div>

        <div class="teacher-nav__footer">
            <div class="teacher-nav__admin">
              <button
                type="button"
                class="teacher-nav__link teacher-nav__admin-toggle nav-link d-flex align-items-center gap-2 text-start"
                :class="[linkClass, { 'is-active': adminSectionActive, 'is-open': adminOpen }]"
                data-teacher-nav="more"
                :aria-label="t(adminLabelKey)"
                :aria-expanded="(variant === 'mobile' ? adminMobileOpen : adminExpanded) ? 'true' : 'false'"
                :aria-controls="variant === 'mobile' ? 'teacher-mobile-more' : 'teacher-nav-admin-children'"
                @click="toggleAdmin"
              >
                <i :class="adminIcon" aria-hidden="true"></i>
                <span class="teacher-nav__label">{{ t(adminLabelKey) }}</span>
                <span v-if="adminBadgeTotal" class="teacher-nav__badge" :aria-label="t('teacher.nav_count', { n: adminBadgeTotal })">{{ adminBadgeTotal }}</span>
                <i v-if="variant !== 'mobile'" class="bi bi-chevron-down teacher-nav__chevron" :class="{ 'is-collapsed': !adminOpen }" aria-hidden="true"></i>
              </button>
              <div
                v-if="variant === 'desktop'"
                v-show="adminOpen"
                id="teacher-nav-admin-children"
                class="teacher-nav__admin-children"
              >
                <button
                  v-for="item in adminItems"
                  :key="`admin-${item.id}`"
                  type="button"
                  class="teacher-nav__link teacher-nav__admin-child nav-link d-flex align-items-center gap-2 text-start"
                  :class="[linkClass, { 'is-active': isActive(item.id) }]"
                  :data-sandbox-tour="`nav-${item.id}`"
                  :data-teacher-nav="item.id"
                  :aria-current="isActive(item.id) ? 'page' : null"
                  @click="selectAdmin(item.id)"
                >
                  <i :class="item.icon" aria-hidden="true"></i>
                  <span class="teacher-nav__label">{{ navText(item) }}</span>
                  <span v-if="countFor(item.id)" class="teacher-nav__badge" :title="countTitle(item.id)" :aria-label="countTitle(item.id)">{{ countFor(item.id) }}</span>
                </button>
              </div>
            </div>
            <hr v-if="(showLogout || (showAccount && hasAdminFooter)) && variant !== 'mobile'" class="teacher-nav__divider" aria-hidden="true" />
            <button
              v-if="showAccount && hasAdminFooter && variant !== 'mobile'"
              type="button"
              class="teacher-nav__link teacher-nav__account nav-link d-flex align-items-center gap-2 text-start"
              :class="[linkClass, { 'is-active': isActive('settings') }]"
              data-teacher-nav="settings"
              :aria-current="isActive('settings') ? 'page' : null"
              @click="$emit('select', 'settings')"
            >
              <i class="bi bi-person" aria-hidden="true"></i>
              <span class="teacher-nav__label">{{ t(settingsLabelKey) }}</span>
            </button>
            <button
              v-if="showFeedback && variant !== 'mobile'"
              type="button"
              class="teacher-nav__link teacher-nav__feedback nav-link d-flex align-items-center gap-2 text-start"
              :class="linkClass"
              data-feedback-trigger="teacher-nav"
              @click="openFeedback"
            >
              <i class="bi bi-chat-left-text" aria-hidden="true"></i>
              <span class="teacher-nav__label">{{ t('ui.share_feedback') }}</span>
            </button>
            <form
              v-if="showLogout && variant !== 'mobile'"
              method="POST"
              :action="logoutUrl"
              class="teacher-nav__logout-form"
              @submit="onLogoutSubmit"
            >
              <input type="hidden" name="_token" :value="csrfToken" />
              <button type="submit" class="teacher-nav__link teacher-nav__logout nav-link d-flex align-items-center gap-2 text-start" :class="linkClass">
                <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                <span class="teacher-nav__label">{{ t(logoutLabelKey) }}</span>
              </button>
            </form>
        </div>
      </template>
    </nav>
  </aside>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { clearSharedMutqinBrowserResidue } from '../../utils/mutqinStorageKeys'
import { resetPostHogOnLogout } from '../../scripts/analytics/posthog'
import { handleModalKeydown } from '../../utils/modalFocus.js'

export default {
  name: 'TeacherNav',
  mixins: [i18nMixin],
  props: {
    variant: {
      type: String,
      default: 'desktop',
      validator: (value) => ['desktop', 'mobile'].includes(value),
    },
    items: { type: Array, default: () => [] },
    adminItems: { type: Array, default: () => [] },
    activeView: { type: String, required: true },
    counts: { type: Object, default: () => ({}) },
    badges: { type: Object, default: () => ({}) },
    navLabelKey: { type: String, default: 'teacher.nav_label' },
    settingsLabelKey: { type: String, default: 'teacher.nav_settings' },
    adminLabelKey: { type: String, default: 'teacher.nav_admin' },
    adminIcon: { type: String, default: 'bi bi-sliders' },
    logoutLabelKey: { type: String, default: 'teacher.nav_logout' },
    showAccount: { type: Boolean, default: true },
    showFeedback: { type: Boolean, default: false },
    logoutUrl: { type: String, default: '' },
    csrfToken: { type: String, default: '' },
    navClass: { type: String, default: '' },
    linkClass: { type: String, default: '' },
    storageKey: { type: String, default: 'mutqin.teacher.adminNavExpanded' },
    spotlightNav: { type: String, default: '' },
    neutralCounts: { type: Boolean, default: false },
    countLabelKey: { type: String, default: 'teacher.nav_count' },
  },
  emits: ['select'],
  data() {
    return {
      adminExpanded: this.readStoredExpanded(),
      adminMobileOpen: false,
    }
  },
  computed: {
    navLabel() {
      return this.t(this.navLabelKey)
    },
    shellClass() {
      return this.variant === 'desktop'
        ? 'teacher-nav-shell teacher-nav-shell--desktop dash-reveal'
        : 'teacher-nav-shell teacher-nav-shell--mobile'
    },
    visibleItems() {
      if (this.variant !== 'mobile') return this.items
      return this.items.filter((item) => item.mobile !== false)
    },
    hasAdminFooter() {
      return this.adminItems.length > 0
    },
    showLogout() {
      return Boolean(this.logoutUrl && this.csrfToken)
    },
    adminOpen() {
      return this.variant === 'mobile' ? this.adminMobileOpen : this.adminExpanded
    },
    adminSectionActive() {
      return this.adminItems.some((item) => this.isActive(item.id))
    },
    adminBadgeTotal() {
      return this.adminItems.reduce((sum, item) => sum + this.countFor(item.id), 0)
    },
    navStyle() {
      if (this.variant !== 'mobile') return null
      let count = this.visibleItems.length
      if (this.hasAdminFooter) count += 1
      else if (this.showAccount) count += 1
      return { '--teacher-nav-count': String(Math.max(count, 1)) }
    },
  },
  watch: {
    activeView: {
      immediate: true,
      handler(view) {
        if (this.adminItems.some((item) => item.id === view)) {
          this.adminExpanded = true
          this.persistStoredExpanded(true)
        }
      },
    },
    adminMobileOpen(open) {
      if (this.spotlightNav) return
      if (!open) { this.$nextTick(() => this.$el.querySelector('.teacher-nav__admin-toggle')?.focus({ preventScroll: true })); return }
      this.$nextTick(() => this.$refs.adminMobileSheet?.focus?.({ preventScroll: true }))
    },
    spotlightNav: {
      immediate: true,
      handler(id) {
        this.syncSpotlight(id)
      },
    },
  },
  mounted() {
    const shell = this.$el.closest('[data-platform-shell="teacher"], [data-platform-shell="parent"]')
    if (this.variant !== 'mobile' || !shell || !window.ResizeObserver) return
    this.navResize = new ResizeObserver(() => {
      const root = this.$el.closest('[data-platform-shell="teacher"], [data-platform-shell="parent"]')
      const height = this.$el.getBoundingClientRect().height
      if (height > 0 && window.innerWidth < 992) root?.style.setProperty('--teacher-mobile-nav-offset', `${Math.ceil(height)}px`)
    })
    this.navResize.observe(this.$el)
  },
  beforeUnmount() { this.navResize?.disconnect() },
  methods: {
    onAdminSheetKeydown(event) {
      handleModalKeydown(event, {
        container: this.$refs.adminMobileSheet,
        open: this.adminMobileOpen,
        onEscape: () => { this.adminMobileOpen = false },
      })
    },
    navText(item) {
      if (this.variant === 'mobile' && item.mobileLabel) return this.t(item.mobileLabel)
      return this.t(item.shortLabel || item.label)
    },
    countFor(id) {
      if (Object.prototype.hasOwnProperty.call(this.badges, id)) return Number(this.badges[id] || 0)
      if (id === 'assignments') return Number(this.counts.outstanding ?? 0)
      if (id === 'messages') return Number(this.counts.unread || 0)
      return 0
    },
    countTitle(id) {
      const n = this.countFor(id)
      if (this.neutralCounts) return this.t(this.countLabelKey, { n, count: n })
      if (id === 'assignments' && n) return this.t('teacher.nav_count', { n })
      if (id === 'messages' && n) return this.t('teacher.today_chip_messages_label', { count: n })
      return this.t('teacher.nav_count', { n })
    },
    isActive(id) {
      if (id === 'students') return this.activeView === 'students' || this.activeView === 'student'
      return this.activeView === id
    },
    syncSpotlight(id) {
      const target = typeof id === 'string' ? id : ''
      const inMore = this.adminItems.some((item) => item.id === target)
      if (this.variant === 'mobile') {
        this.adminMobileOpen = Boolean(target && inMore)
        return
      }
      if (inMore) {
        this.adminExpanded = true
        this.persistStoredExpanded(true)
      }
    },
    toggleAdmin() {
      if (this.variant === 'mobile') {
        this.adminMobileOpen = !this.adminMobileOpen
        return
      }
      this.adminExpanded = !this.adminExpanded
      this.persistStoredExpanded(this.adminExpanded)
    },
    readStoredExpanded() {
      try {
        const value = localStorage.getItem(this.storageKey)
        if (value === '0' || value === 'false') return false
        return true
      } catch {
        return true
      }
    },
    persistStoredExpanded(value) {
      try {
        localStorage.setItem(this.storageKey, value ? '1' : '0')
      } catch {
        /* storage unavailable */
      }
    },
    selectAdmin(id) {
      this.$emit('select', id)
      if (this.variant === 'mobile') this.adminMobileOpen = false
    },
    onLogoutSubmit() {
      resetPostHogOnLogout()
      clearSharedMutqinBrowserResidue()
    },
    openFeedback() {
      if (typeof window.mutqinRequestFeedback === 'function') {
        window.mutqinRequestFeedback({ source: 'teacher-nav' })
      }
      if (this.variant === 'mobile') this.adminMobileOpen = false
    },
  },
}
</script>
