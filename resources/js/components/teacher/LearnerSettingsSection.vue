<template>
  <section class="teacher-stack learner-settings" aria-labelledby="learner-settings-heading">
    <header class="teacher-page-header learner-settings__header">
      <div>
        <h1 id="learner-settings-heading" class="teacher-page-header__title">{{ settingsHeading }}</h1>
        <p class="teacher-page-header__hint">{{ settingsHint }}</p>
      </div>
    </header>

    <nav v-if="!focused" class="learner-settings__tabs" role="tablist" :aria-label="t('dashboard.jump_profile')">
      <button
        v-for="tab in settingsTabs"
        :key="tab.id"
        type="button"
        class="learner-settings__tab"
        role="tab"
        :class="{ 'is-active': selectedSection === tab.id }"
        :aria-selected="selectedSection === tab.id ? 'true' : 'false'"
        @click="selectSection(tab.id)"
      >{{ tab.label }}</button>
    </nav>
    <div class="learner-settings__panels">
      <div v-show="selectedSection === 'profile'" class="learner-settings__panel">
      <section class="card teacher-account learner-settings__card learner-settings__card--profile" :aria-labelledby="`${uid}-profile`">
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
      </section>
      <section class="card teacher-account learner-settings__card learner-settings__card--security" :aria-labelledby="`${uid}-security`">
        <div class="teacher-account__section-head">
          <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
          <div>
            <h2 :id="`${uid}-security`">{{ t('dashboard.settings_security_tab') }}</h2>
            <p>{{ t('dashboard.student_settings_security_hint') }}</p>
          </div>
        </div>
        <form v-if="accountLoaded" class="learner-settings__form" @submit.prevent="savePassword">
          <template v-if="account.has_password"><label :for="`${uid}-current-password`">{{ t('dashboard.student_settings_current_password') }}</label><input :id="`${uid}-current-password`" v-model="passwordDraft.current_password" type="password" class="form-control" autocomplete="current-password" required :disabled="passwordSaving"></template>
          <label :for="`${uid}-new-password`">{{ t('dashboard.student_settings_new_password') }}</label><input :id="`${uid}-new-password`" v-model="passwordDraft.password" type="password" class="form-control" autocomplete="new-password" minlength="8" required :disabled="passwordSaving">
          <label :for="`${uid}-confirm-password`">{{ t('dashboard.student_settings_confirm_password') }}</label><input :id="`${uid}-confirm-password`" v-model="passwordDraft.password_confirmation" type="password" class="form-control" autocomplete="new-password" minlength="8" required :disabled="passwordSaving">
          <p v-if="passwordError" class="teacher-account__error" role="alert">{{ passwordError }}</p>
          <p v-if="passwordNotice" class="learner-settings__status" role="status">{{ passwordNotice }}</p>
          <button type="submit" class="btn btn-primary btn-sm" :disabled="passwordSaving || !passwordDraft.password || passwordDraft.password !== passwordDraft.password_confirmation">{{ passwordSaving ? t('teacher.saving') : t('dashboard.student_settings_update_password') }}</button>
        </form>
        <div class="learner-settings__account-links">
          <button type="button" class="btn btn-link dash-text-link" @click="selectSection('plan')">{{ t('dashboard.student_settings_subscription') }}</button>
          <a v-if="account.pending_email" href="/profile#personal-details" class="dash-text-link">{{ t('dashboard.student_settings_email_actions') }}</a>
          <a href="/profile#sign-in-methods" class="dash-text-link">{{ t('dashboard.student_settings_sign_in') }}</a>
          <a href="/profile#delete-account" class="dash-text-link">{{ t('dashboard.student_settings_delete_account') }}</a>
        </div>
      </section>
      </div>

      <section v-show="selectedSection === 'plan'" class="card teacher-account learner-settings__card learner-settings__card--plan" :aria-labelledby="`${uid}-plan`">
        <div class="teacher-account__section-head" :class="{ 'visually-hidden': focused }">
          <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-credit-card"></i></span>
          <div>
            <h2 :id="`${uid}-plan`">{{ t('nav.subscription') }}</h2>
            <p>{{ t('dashboard.student_settings_plan_hint') }}</p>
          </div>
        </div>
        <ProfilePlanPicker :csrf-token="csrfToken" />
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

      <section v-show="selectedSection === 'downloads'" class="card teacher-account learner-settings__card" :aria-labelledby="`${uid}-downloads`">
        <div class="teacher-account__section-head" :class="{ 'visually-hidden': focused }">
          <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-cloud-arrow-down"></i></span>
          <div>
            <h2 :id="`${uid}-downloads`">{{ t('memorisation.offlineDownload.manageTitle') }}</h2>
            <p>{{ t('memorisation.offlineDownload.manageHint') }}</p>
          </div>
        </div>
        <p v-if="downloadGrace" class="teacher-meta">{{ downloadGrace }}</p>
        <p v-if="!downloadPacks.length" class="teacher-meta">{{ t('memorisation.offlineDownload.empty') }}</p>
        <ul v-else class="learner-downloads">
          <li v-for="pack in downloadPacks" :key="pack.id" class="learner-downloads__row">
            <div>
              <strong>{{ pack.surahName }}</strong>
              <p class="teacher-meta">{{ pack.reciterName || pack.reciter }} · {{ downloadStateLabel(pack) }} · {{ formatDownloadBytes(pack.bytes) }}</p>
            </div>
            <div class="learner-downloads__actions">
              <button v-if="pack.status === 'downloading'" type="button" class="btn btn-outline-secondary btn-sm" @click="pauseDownloadPack(pack)">{{ t('common.pause') }}</button>
              <button v-else-if="pack.status === 'failed' || pack.status === 'paused' || pack.status === 'evicted'" type="button" class="btn btn-outline-secondary btn-sm" @click="retryDownloadPack(pack)">{{ t('common.retry') }}</button>
              <button type="button" class="btn btn-outline-secondary btn-sm" @click="removeDownloadPack(pack)">{{ t('common.delete') }}</button>
            </div>
          </li>
        </ul>
        <OfflineAudioUpgradeModal :open="downloadUpgradeOpen" @close="downloadUpgradeOpen = false" />
      </section>

      <section v-show="selectedSection === 'preferences'" class="card teacher-account learner-settings__card learner-settings__card--prefs" :aria-labelledby="`${uid}-prefs`">
        <div class="teacher-account__section-head" :class="{ 'visually-hidden': focused }">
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
import OfflineAudioUpgradeModal from '../audio/OfflineAudioUpgradeModal.vue'
import {
  currentDecision,
  deletePack,
  downloadPack,
  formatBytes,
  listPacks,
  pauseDownload,
} from '../../scripts/audio/offlineAudioLibrary.js'
import { learnerConnectionPhase } from '../../scripts/dashboard/learnerConnection'
import LearnerCirclePanel from './LearnerCirclePanel.vue'
import ParentPlatformSwitch from '../parent/ParentPlatformSwitch.vue'
import ProfileAvatarSettings from '../shared/ProfileAvatarSettings.vue'
import ProfilePlanPicker from '../account/ProfilePlanPicker.vue'
import { learningApi } from '../../scripts/api/learning'
import { setGlobalTheme } from '../../utils/theme'
import './learner-settings.css'

export default {
  name: 'LearnerSettingsSection',
  components: { LearnerCirclePanel, ParentPlatformSwitch, ProfileAvatarSettings, ProfilePlanPicker, OfflineAudioUpgradeModal },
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
    focus: { type: String, default: '' },
  },
  emits: ['message', 'learning', 'circle-updated', 'profile-updated', 'open-section'],
  watch: {
    focus() { this.syncLocation() },
  },
  data() {
    return {
      selectedSection: 'profile',
      uid: `learner-settings-${Math.random().toString(36).slice(2, 9)}`,
      account: {}, accountLoaded: false, profileDraft: { name: this.name, email: this.email }, accountSaving: false, accountError: '', accountErrors: {}, accountNotice: '',
      preferencesDraft: { locale: 'en', theme: 'light' }, preferencesSaved: { locale: 'en', theme: 'light' }, preferencesSaving: false, preferencesError: '', preferencesNotice: '',
      passwordDraft: { current_password: '', password: '', password_confirmation: '' }, passwordSaving: false, passwordError: '', passwordNotice: '',
      downloadPacks: [], downloadDecision: null, downloadUpgradeOpen: false,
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
      if (this.focused) {
        this.selectedSection = this.focus
        if (this.focus === 'downloads') this.loadDownloads()
        return
      }
      const aliases = { security: 'profile', photo: 'profile', guardians: 'profile', notifications: 'profile', widgets: 'profile', subscription: 'plan', billing: 'plan' }
      const url = new URL(window.location.href)
      const requested = url.searchParams.get('settings_section')
      const id = aliases[requested] || requested
      const next = this.settingsTabs.some(tab => tab.id === id) ? id : 'profile'
      this.selectedSection = next
      if (requested && requested !== next) {
        url.searchParams.set('settings_section', next)
        window.history.replaceState(window.history.state, '', `${url.pathname}${url.search}${url.hash}`)
      }
      if (next === 'downloads') this.loadDownloads()
    },
    formatDownloadBytes(bytes) { return formatBytes(bytes) },
    downloadStateLabel(pack) {
      const key = `memorisation.offlineDownload.state_${pack?.status || 'idle'}`
      const label = this.t(key)
      return label === key ? (pack?.status || '') : label
    },
    async loadDownloads() {
      this.downloadDecision = await currentDecision().catch(() => null)
      this.downloadPacks = await listPacks().catch(() => [])
    },
    pauseDownloadPack(pack) {
      pauseDownload(pack.id)
      this.loadDownloads()
    },
    async retryDownloadPack(pack) {
      const decision = await currentDecision().catch(() => null)
      if (!decision?.download) {
        this.downloadUpgradeOpen = true
        return
      }
      try {
        await downloadPack({
          reciter: pack.reciter,
          surah: pack.surah,
          surahName: pack.surahName,
          reciterName: pack.reciterName,
          onProgress: () => this.loadDownloads(),
        })
      } catch (error) {
        if (error?.code === 'plan_required') this.downloadUpgradeOpen = true
      }
      await this.loadDownloads()
    },
    async removeDownloadPack(pack) {
      await deletePack(pack.id)
      await this.loadDownloads()
    },
    selectSection(id) {
      if (this.focused) {
        if (id !== this.focus) this.$emit('open-section', id)
        return
      }
      if (!this.settingsTabs.some(tab => tab.id === id)) return
      this.selectedSection = id
      if (id === 'downloads') this.loadDownloads()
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
    focused() {
      return ['profile', 'plan', 'downloads', 'preferences'].includes(this.focus)
    },
    settingsHeading() {
      if (this.focus === 'plan') return this.t('nav.subscription')
      if (this.focus === 'downloads') return this.t('memorisation.offlineDownload.manageTitle')
      if (this.focus === 'preferences') return this.t('dashboard.settings_preferences_tab')
      return this.t('dashboard.jump_profile')
    },
    settingsHint() {
      if (this.focus === 'plan') return this.t('dashboard.student_settings_plan_hint')
      if (this.focus === 'downloads') return this.t('memorisation.offlineDownload.manageHint')
      if (this.focus === 'preferences') return this.t('dashboard.settings_preferences_hint')
      return this.t('dashboard.profile_page_hint')
    },
    settingsTabs() {
      return [
        { id: 'profile', label: this.t('dashboard.settings_profile_tab') },
        { id: 'plan', label: this.t('nav.subscription') },
        ...(this.teacherSectionEnabled ? [{ id: 'teachers', label: this.t('dashboard.settings_teachers_title') }] : []),
        { id: 'downloads', label: this.t('memorisation.offlineDownload.manageTitle') },
        { id: 'preferences', label: this.t('dashboard.settings_preferences_tab') },
      ]
    },
    connectionPhase() {
      return learnerConnectionPhase(this.circle)
    },
    downloadGrace() {
      if (!this.downloadDecision?.graceUntil || this.downloadDecision.download) return ''
      return this.t('memorisation.offlineDownload.grace', { date: String(this.downloadDecision.graceUntil).slice(0, 10) })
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

<style>
.learner-downloads { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.75rem; }
.learner-downloads__row { display: flex; justify-content: space-between; gap: 0.75rem; align-items: center; }
.learner-downloads__actions { display: flex; flex-wrap: wrap; gap: 0.4rem; }
@media (max-width: 640px) {
  .learner-downloads__row { flex-direction: column; align-items: flex-start; }
}
</style>
