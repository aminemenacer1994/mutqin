<template>
  <section class="teacher-stack learner-settings" aria-labelledby="learner-settings-heading">
    <header class="teacher-page-header learner-settings__header">
      <div>
        <h1 id="learner-settings-heading" class="teacher-page-header__title">{{ t('dashboard.jump_profile') }}</h1>
        <p class="teacher-page-header__hint">{{ t('dashboard.profile_page_hint') }}</p>
      </div>
    </header>

    <nav class="nav nav-tabs teacher-tabs teacher-tabs--scroll" :aria-label="t('dashboard.jump_profile')">
      <button v-for="tab in settingsTabs" :key="tab.id" type="button" class="nav-link teacher-tabs__tab" :class="{ 'is-active': selectedSection === tab.id }" :aria-pressed="selectedSection === tab.id" @click="selectSection(tab.id)">{{ tab.label }}</button>
    </nav>
    <div class="teacher-account__grid learner-settings__grid">
      <section v-show="selectedSection === 'profile'" class="card teacher-account learner-settings__card learner-settings__card--profile" :aria-labelledby="`${uid}-profile`">
        <h2 :id="`${uid}-profile`" class="visually-hidden">{{ t('dashboard.settings_profile_tab') }}</h2>
        <ProfileAvatarSettings :display-name="account.name || name" :heading-id="`${uid}-photo`" />
        <p v-if="accountError" class="teacher-account__error" role="alert">{{ accountError }}</p>
        <form v-if="accountLoaded" class="learner-settings__form" @submit.prevent="saveAccount">
          <label :for="`${uid}-name`">{{ t('dashboard.student_settings_name') }}</label>
          <input :id="`${uid}-name`" v-model.trim="profileDraft.name" class="form-control" type="text" maxlength="255" autocomplete="name" required :aria-invalid="Boolean(accountErrors.name)" :disabled="accountSaving">
          <p v-if="accountErrors.name" class="teacher-account__error" role="alert">{{ accountErrors.name }}</p>
          <label :for="`${uid}-email`">{{ t('dashboard.student_settings_email') }}</label>
          <input :id="`${uid}-email`" v-model.trim="profileDraft.email" class="form-control" type="email" maxlength="255" autocomplete="email" required :aria-invalid="Boolean(accountErrors.email)" :disabled="accountSaving">
          <p v-if="accountErrors.email" class="teacher-account__error" role="alert">{{ accountErrors.email }}</p>
          <p v-if="account.pending_email" class="teacher-meta">{{ t('dashboard.student_settings_pending_email', { email: account.pending_email }) }}</p>
          <p v-else-if="account.verification_required && !account.email_verified" class="teacher-meta">{{ t('dashboard.student_settings_unverified') }}</p>
          <p v-if="accountNotice" class="learner-settings__status" role="status">{{ accountNotice }}</p>
          <button type="submit" class="btn btn-primary btn-sm" :disabled="accountSaving || !profileChanged || !profileDraft.name || !profileDraft.email">{{ accountSaving ? t('teacher.saving') : t('dashboard.student_settings_save_profile') }}</button>
        </form>
        <div class="learner-settings__divider"></div>
        <h3 class="learner-settings__subhead">{{ t('dashboard.settings_security_tab') }}</h3>
        <form v-if="accountLoaded" class="learner-settings__form" @submit.prevent="savePassword">
          <template v-if="account.has_password"><label :for="`${uid}-current-password`">{{ t('dashboard.student_settings_current_password') }}</label><input :id="`${uid}-current-password`" v-model="passwordDraft.current_password" type="password" class="form-control" autocomplete="current-password" required :disabled="passwordSaving"></template>
          <label :for="`${uid}-new-password`">{{ t('dashboard.student_settings_new_password') }}</label><input :id="`${uid}-new-password`" v-model="passwordDraft.password" type="password" class="form-control" autocomplete="new-password" minlength="8" required :disabled="passwordSaving">
          <label :for="`${uid}-confirm-password`">{{ t('dashboard.student_settings_confirm_password') }}</label><input :id="`${uid}-confirm-password`" v-model="passwordDraft.password_confirmation" type="password" class="form-control" autocomplete="new-password" minlength="8" required :disabled="passwordSaving">
          <p v-if="passwordError" class="teacher-account__error" role="alert">{{ passwordError }}</p>
          <p v-if="passwordNotice" class="learner-settings__status" role="status">{{ passwordNotice }}</p>
          <button type="submit" class="btn btn-primary btn-sm" :disabled="passwordSaving || !passwordDraft.password || passwordDraft.password !== passwordDraft.password_confirmation">{{ passwordSaving ? t('teacher.saving') : t('dashboard.student_settings_update_password') }}</button>
        </form>
        <div class="learner-settings__account-links">
          <a href="/profile#subscription" class="dash-text-link">{{ t('dashboard.student_settings_subscription') }}</a>
          <a v-if="account.pending_email" href="/profile#personal-details" class="dash-text-link">{{ t('dashboard.student_settings_email_actions') }}</a>
          <a href="/profile#sign-in-methods" class="dash-text-link">{{ t('dashboard.student_settings_sign_in') }}</a>
          <a href="/profile#delete-account" class="dash-text-link">{{ t('dashboard.student_settings_delete_account') }}</a>
        </div>
      </section>

      <section
        v-if="teacherSectionEnabled"
        v-show="selectedSection === 'teachers'"
        id="learner-settings-connections"
        class="card teacher-account learner-settings__card learner-settings__card--connections"
        :aria-labelledby="`${uid}-connections`"
      >
        <div class="teacher-account__section-head">
          <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-people"></i></span>
          <div>
            <h2 :id="`${uid}-connections`">{{ t('dashboard.settings_teachers_title') }}</h2>
            <p>{{ t('dashboard.settings_teachers_hint') }}</p>
          </div>
        </div>
        <p v-if="connectionStatus" class="learner-settings__status" :class="`is-${connectionPhase}`">{{ connectionStatus }}</p>
        <div v-if="circleLoading && !circle" class="learner-home__skeleton" role="status"><span></span><span></span></div>
        <p v-else-if="circleError" class="teacher-account__error" role="alert">{{ circleError }}</p>
        <LearnerCirclePanel
          v-else
          hub
          hide-guardians
          :circle="circle"
          @message="$emit('message', $event)"
          @learning="$emit('learning')"
          @updated="$emit('circle-updated', $event)"
        />
      </section>

      <section v-show="selectedSection === 'preferences'" class="card teacher-account learner-settings__card learner-settings__card--prefs" :aria-labelledby="`${uid}-prefs`">
        <div class="teacher-account__section-head">
          <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-sliders"></i></span>
          <div>
            <h2 :id="`${uid}-prefs`">{{ t('dashboard.settings_preferences_tab') }}</h2>
            <p>{{ t('dashboard.settings_preferences_hint') }}</p>
          </div>
        </div>
        <p v-if="accountError" class="teacher-account__error" role="alert">{{ accountError }}</p>
        <form v-if="accountLoaded" class="learner-settings__form" @submit.prevent="savePreferences">
          <label :for="`${uid}-locale`">{{ t('parent.settings_language_label') }}</label>
          <select :id="`${uid}-locale`" v-model="preferencesDraft.locale" class="form-select" :disabled="preferencesSaving"><option v-for="locale in locales" :key="locale.code" :value="locale.code">{{ locale.label }}</option></select>
          <label :for="`${uid}-theme`">{{ t('parent.settings_theme_label') }}</label>
          <select :id="`${uid}-theme`" v-model="preferencesDraft.theme" class="form-select" :disabled="preferencesSaving"><option v-for="mode in themes" :key="mode.id" :value="mode.id">{{ mode.label }}</option></select>
          <p v-if="preferencesNotice" class="learner-settings__status" role="status">{{ preferencesNotice }}</p>
          <p v-if="preferencesError" class="teacher-account__error" role="alert">{{ preferencesError }}</p>
          <button type="submit" class="btn btn-primary btn-sm" :disabled="preferencesSaving || !preferencesChanged">{{ preferencesSaving ? t('teacher.saving') : t('parent.settings_save_workspace') }}</button>
        </form>
      </section>

      <section
        v-show="selectedSection === 'profile'"
        v-if="platformSwitchOptions.length && platformSwitchUrl"
        class="card teacher-account learner-settings__card learner-settings__card--platform"
        :aria-labelledby="`${uid}-switch`"
      >
        <div class="teacher-account__section-head">
          <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-arrow-left-right"></i></span>
          <div>
            <h2 :id="`${uid}-switch`">{{ t('parent.platform_switch_title') }}</h2>
            <p>{{ t('parent.platform_switch_hint') }}</p>
          </div>
        </div>
        <ParentPlatformSwitch
          :platforms="platformSwitchOptions"
          :switch-url="platformSwitchUrl"
          :csrf-token="csrfToken"
        />
      </section>
    </div>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { learnerConnectionPhase } from '../../scripts/dashboard/learnerConnection'
import LearnerCirclePanel from './LearnerCirclePanel.vue'
import ParentPlatformSwitch from '../parent/ParentPlatformSwitch.vue'
import ProfileAvatarSettings from '../shared/ProfileAvatarSettings.vue'
import { learningApi } from '../../scripts/api/learning'
import { setGlobalTheme } from '../../utils/theme'

export default {
  name: 'LearnerSettingsSection',
  components: { LearnerCirclePanel, ParentPlatformSwitch, ProfileAvatarSettings },
  mixins: [i18nMixin],
  props: {
    name: { type: String, default: '' },
    email: { type: String, default: '' },
    teacherSectionEnabled: { type: Boolean, default: false },
    parentFeaturesEnabled: { type: Boolean, default: false },
    circle: { type: Object, default: null },
    circleLoading: { type: Boolean, default: false },
    circleError: { type: String, default: '' },
    platformSwitchOptions: { type: Array, default: () => [] },
    platformSwitchUrl: { type: String, default: '' },
    csrfToken: { type: String, default: '' },
  },
  emits: ['message', 'learning', 'circle-updated', 'profile-updated'],
  data() {
    return {
      selectedSection: 'profile',
      uid: `learner-settings-${Math.random().toString(36).slice(2, 9)}`,
      account: {}, accountLoaded: false, profileDraft: { name: this.name, email: this.email }, accountSaving: false, accountError: '', accountErrors: {}, accountNotice: '',
      preferencesDraft: { locale: 'en', theme: 'light' }, preferencesSaved: { locale: 'en', theme: 'light' }, preferencesSaving: false, preferencesError: '', preferencesNotice: '',
      passwordDraft: { current_password: '', password: '', password_confirmation: '' }, passwordSaving: false, passwordError: '', passwordNotice: '',
    }
  },
  mounted() {
    this.syncLocation()
    window.addEventListener('popstate', this.syncLocation)
    this.loadAccount()
  },
  beforeUnmount() { window.removeEventListener('popstate', this.syncLocation) },
  methods: {
    errorMessage(error) { return Object.values(error?.response?.data?.errors || {}).flat().find(Boolean) || error?.response?.data?.message || this.t('teacher.action_failed') },
    syncLocation() {
      const aliases = { security: 'profile', photo: 'profile', guardians: 'profile', notifications: 'profile', widgets: 'profile' }
      const url = new URL(window.location.href)
      const requested = url.searchParams.get('settings_section')
      const id = aliases[requested] || requested
      const next = this.settingsTabs.some(tab => tab.id === id) ? id : 'profile'
      this.selectedSection = next
      if (requested && requested !== next) {
        url.searchParams.set('settings_section', next)
        window.history.replaceState(window.history.state, '', `${url.pathname}${url.search}${url.hash}`)
      }
    },
    selectSection(id) {
      if (!this.settingsTabs.some(tab => tab.id === id)) return
      this.selectedSection = id
      const url = new URL(window.location.href)
      url.searchParams.set('settings_section', id)
      window.history.replaceState(window.history.state, '', `${url.pathname}${url.search}${url.hash}`)
    },
    async loadAccount() {
      try {
        const account = await learningApi.getProfileAccount()
        this.account = account
        this.accountLoaded = true
        this.profileDraft = { name: account.name || '', email: account.email || '' }
        const prefs = { locale: account.locale || 'en', theme: account.theme || 'light' }
        this.preferencesDraft = { ...prefs }
        this.preferencesSaved = { ...prefs }
      } catch (error) { this.accountError = this.errorMessage(error) }
    },
    async saveAccount() {
      if (this.accountSaving || !this.profileChanged) return
      this.accountSaving = true; this.accountError = ''; this.accountErrors = {}; this.accountNotice = ''
      try {
        const result = await learningApi.updateProfileAccount(this.profileDraft)
        this.account = result.account
        this.profileDraft = { name: result.account.name, email: result.account.email }
        this.accountNotice = result.status
        this.$emit('profile-updated', result.account)
      } catch (error) {
        this.accountErrors = Object.fromEntries(Object.entries(error?.response?.data?.errors || {}).map(([key, values]) => [key, values?.[0]]))
        this.accountError = this.errorMessage(error)
      } finally { this.accountSaving = false }
    },
    async savePreferences() {
      if (this.preferencesSaving || !this.preferencesChanged) return
      this.preferencesSaving = true; this.preferencesError = ''; this.preferencesNotice = ''
      try {
        const previous = { ...this.preferencesSaved }
        if (this.preferencesDraft.theme !== previous.theme) {
          await learningApi.updateProfileTheme(this.preferencesDraft.theme)
          setGlobalTheme(this.preferencesDraft.theme, { persist: false })
          this.preferencesSaved.theme = this.preferencesDraft.theme
        }
        if (this.preferencesDraft.locale !== previous.locale) {
          await learningApi.updateProfileLocale(this.preferencesDraft.locale)
          this.preferencesSaved.locale = this.preferencesDraft.locale
          window.location.reload()
          return
        }
        this.preferencesNotice = this.t('parent.settings_workspace_saved')
      } catch (error) { this.preferencesError = this.errorMessage(error) }
      finally { this.preferencesSaving = false }
    },
    async savePassword() {
      if (this.passwordSaving || !this.passwordDraft.password || this.passwordDraft.password !== this.passwordDraft.password_confirmation) return
      this.passwordSaving = true; this.passwordError = ''; this.passwordNotice = ''
      try {
        const result = await learningApi.updateProfilePassword(this.passwordDraft)
        this.passwordNotice = result.status
        this.passwordDraft = { current_password: '', password: '', password_confirmation: '' }
        this.account = { ...this.account, has_password: true }
      } catch (error) { this.passwordError = this.errorMessage(error) }
      finally { this.passwordSaving = false }
    },
  },
  computed: {
    profileChanged() { return this.profileDraft.name !== (this.account.name || this.name) || this.profileDraft.email !== (this.account.email || this.email) },
    preferencesChanged() { return ['locale', 'theme'].some((key) => this.preferencesDraft[key] !== this.preferencesSaved[key]) },
    locales() { return [
      { code: 'en', label: 'English' }, { code: 'ar', label: 'العربية' }, { code: 'fr', label: 'Français' },
      { code: 'id', label: 'Bahasa Indonesia' }, { code: 'tr', label: 'Türkçe' }, { code: 'es', label: 'Español' }, { code: 'ur', label: 'اردو' },
    ] },
    themes() { return [
      { id: 'light', label: this.t('parent.settings_theme_light') },
      { id: 'sepia', label: this.t('parent.settings_theme_sepia') },
      { id: 'dark', label: this.t('parent.settings_theme_dark') },
    ] },
    settingsTabs() {
      return [
        { id: 'profile', label: this.t('dashboard.settings_profile_tab') },
        ...(this.teacherSectionEnabled ? [{ id: 'teachers', label: this.t('dashboard.settings_teachers_title') }] : []),
        { id: 'preferences', label: this.t('dashboard.settings_preferences_tab') },
      ]
    },
    connectionPhase() {
      return learnerConnectionPhase(this.circle)
    },
    connectionStatus() {
      const phase = this.connectionPhase
      if (phase === 'connected') return this.t('ui.connections_status_connected')
      if (phase === 'pending') return this.t('ui.connections_status_partial')
      if (this.teacherSectionEnabled) return this.t('ui.connections_status_none')
      return ''
    },
  },
}
</script>
