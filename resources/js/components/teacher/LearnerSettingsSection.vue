<template>
  <section class="teacher-stack learner-settings" :class="{ 'learner-settings--individual': !studentMode, 'teacher-account-page': studentMode, 'teacher-profile': studentMode, 'is-mobile-panel-open': studentMode && mobileLayout && studentPanelOpen }" aria-labelledby="learner-settings-heading">
    <div v-if="showMobileMenu" class="individual-profile-mobile" data-testid="individual-profile-mobile">
      <header class="individual-profile-mobile__identity">
        <ProfileAvatar
          :name="account.name || name"
          :email="account.email || email"
          :avatar-url="account.avatar_url || ''"
          size="lg"
        />
        <h1 id="learner-settings-heading">{{ account.name || name }}</h1>
        <p>{{ account.email || email }}</p>
      </header>
      <nav class="individual-profile-mobile__rows" :aria-label="t('dashboard.jump_profile')">
        <button v-for="row in mobileProfileRows" :key="row.id" type="button" class="individual-profile-mobile__row" @click="openMobileProfile(row.id)">
          <i class="bi" :class="row.icon" aria-hidden="true"></i>
          <span>
            <strong>{{ row.label }}</strong>
            <small>{{ row.hint }}</small>
          </span>
          <i class="bi bi-chevron-right individual-mobile__chevron" aria-hidden="true"></i>
        </button>
      </nav>
      <form v-if="logoutUrl && csrfToken" method="POST" :action="logoutUrl" class="individual-profile-mobile__logout" @submit="onLogoutSubmit">
        <input type="hidden" name="_token" :value="csrfToken">
        <button type="submit">
          <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
          {{ t('teacher.nav_logout') }}
        </button>
      </form>
    </div>
    <div v-else-if="showMobileDetail" class="individual-profile-mobile__bar">
      <button type="button" class="individual-profile-mobile__back" @click="backMobileProfile">
        <i class="bi bi-chevron-left" aria-hidden="true"></i>
        {{ t('dashboard.individual_progress.mobile_back') }}
      </button>
      <h1 id="learner-settings-heading">{{ mobileDetailTitle }}</h1>
    </div>
    <header v-else class="teacher-page-header learner-settings__header">
      <div>
        <h1 id="learner-settings-heading" class="teacher-page-header__title">{{ settingsHeading }}</h1>
        <p v-if="!studentMode" class="teacher-page-header__hint">{{ settingsHint }}</p>
      </div>
    </header>

    <div v-if="studentMode && mobileLayout" class="teacher-account-hero">
      <ProfileAvatar class="teacher-account-hero__avatar" :name="account.name || name" :email="account.email || email" :avatar-url="account.avatar_url || ''" size="lg" />
      <div class="teacher-account-hero__copy"><h2>{{ account.name || name }}</h2><p class="teacher-account-hero__email">{{ account.email || email }}</p></div>
    </div>
    <nav v-if="showTabs" class="learner-settings__tabs" :class="studentMode ? ['nav', 'nav-tabs', 'teacher-tabs', mobileLayout ? 'teacher-account-tabs--mobile' : 'teacher-tabs--scroll'] : ''" role="tablist" :aria-label="t('dashboard.jump_profile')">
      <button
        v-for="tab in settingsTabs"
        :key="tab.id"
        :id="`${uid}-tab-${tab.id}`"
        type="button"
        class="learner-settings__tab"
        role="tab"
        :class="[studentMode ? 'nav-link teacher-tabs__tab' : '', { 'is-active': selectedSection === tab.id && (!studentMode || !mobileLayout || studentPanelOpen), active: studentMode && selectedSection === tab.id && (!mobileLayout || studentPanelOpen) }]"
        :aria-selected="selectedSection === tab.id && (!studentMode || !mobileLayout || studentPanelOpen) ? 'true' : 'false'"
        :aria-controls="tab.id === 'teachers' ? 'learner-settings-connections' : `${uid}-panel-${tab.id}`"
        :tabindex="selectedSection === tab.id ? 0 : -1"
        @click="selectSection(tab.id)"
        @keydown="onSectionKeydown($event, tab.id)"
      ><i v-if="studentMode" class="bi" :class="tab.id === 'profile' ? 'bi-person' : (tab.id === 'teachers' ? 'bi-people' : 'bi-sliders')" aria-hidden="true"></i><span>{{ tab.label }}</span></button>
    </nav>
    <div v-show="!showMobileMenu && (!studentMode || !mobileLayout || studentPanelOpen)" class="learner-settings__panels" :class="studentMode ? ['teacher-tab-panel', mobileLayout ? 'teacher-account-page__inline-panel' : ''] : ''">
      <button v-if="studentMode && mobileLayout && studentPanelOpen" type="button" class="teacher-account__sheet-close" :aria-label="t('teacher.close')" :title="t('teacher.close')" @click="closeStudentPanel"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
      <div v-show="selectedSection === 'general'" :id="`${uid}-panel-general`" role="tabpanel" :aria-labelledby="showTabs ? `${uid}-tab-general` : undefined" class="learner-settings__panel">
      <section class="card teacher-account learner-settings__card learner-settings__card--profile" :aria-labelledby="`${uid}-profile`">
        <h2 :id="`${uid}-profile`" class="visually-hidden">{{ t('dashboard.settings_profile_tab') }}</h2>
        <ProfileAvatarSettings :compact-actions="studentMode" :display-name="account.name || name" :heading-id="`${uid}-photo`" />
        <p v-if="accountError" class="teacher-account__error" role="alert">{{ accountError }}</p>
        <form v-if="accountLoaded" class="learner-settings__form" @submit.prevent="saveAccount">
          <div class="learner-settings__form-intro">
            <h3>{{ t('dashboard.individual_profile.personal') }}</h3>
            <p>{{ t('dashboard.individual_profile.personal_hint') }}</p>
          </div>
          <label :for="`${uid}-name`">{{ t('dashboard.student_settings_name') }}</label>
          <input :id="`${uid}-name`" v-model.trim="profileDraft.name" class="form-control" type="text" maxlength="255" autocomplete="name" required :aria-invalid="Boolean(accountErrors.name)" :disabled="accountSaving">
          <p v-if="accountErrors.name" class="teacher-account__error" role="alert">{{ accountErrors.name }}</p>
          <label :for="`${uid}-email`">{{ t('dashboard.student_settings_email') }}</label>
          <input :id="`${uid}-email`" v-model.trim="profileDraft.email" class="form-control" type="email" maxlength="255" autocomplete="email" required :aria-invalid="Boolean(accountErrors.email)" :disabled="accountSaving">
          <p v-if="accountErrors.email" class="teacher-account__error" role="alert">{{ accountErrors.email }}</p>
          <p v-if="account.pending_email" class="teacher-meta">{{ t('dashboard.student_settings_pending_email', { email: account.pending_email }) }}</p>
          <p v-else-if="account.verification_required && !account.email_verified" class="teacher-meta">{{ t('dashboard.student_settings_unverified') }}</p>
          <p v-if="accountNotice" class="learner-settings__status" role="status">{{ accountNotice }}</p>
          <div class="learner-settings__form-footer"><button
              :aria-busy="Boolean(accountSaving)"
              type="submit"
              class="student-action btn btn-primary"
              :disabled="accountSaving || !profileChanged || !profileDraft.name || !profileDraft.email"
              :aria-label="accountSaving ? t('teacher.saving') : t('dashboard.student_settings_save_profile')"
              :title="accountSaving ? t('teacher.saving') : t('dashboard.student_settings_save_profile')"
            >
              <i class="bi bi-check2" aria-hidden="true"></i>
              <span class="student-action__label">{{ accountSaving ? t('teacher.saving') : t('dashboard.student_settings_save_profile') }}</span>
            </button></div>
        </form>
        <p v-else-if="!accountError" class="teacher-meta" role="status">{{ t('common.loading') }}</p>
      </section>
      <section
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


      <section
        v-if="teacherSectionEnabled"
        v-show="selectedSection === 'teachers'"
        id="learner-settings-connections"
        role="tabpanel"
        :aria-labelledby="`${uid}-tab-teachers`"
        class="card teacher-account learner-settings__card learner-settings__card--connections"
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

      <section
        v-if="!studentMode"
        v-show="selectedSection === 'subscription'"
        :id="`${uid}-panel-subscription`"
        role="tabpanel"
        class="card teacher-account learner-settings__card"
        :aria-labelledby="showTabs ? `${uid}-tab-subscription` : `${uid}-subscription`"
      >
        <div class="teacher-account__section-head">
          <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-credit-card"></i></span>
          <div>
            <h2 :id="`${uid}-subscription`">{{ t('dashboard.individual_profile.plan_billing') }}</h2>
            <p>{{ t('dashboard.individual_profile.plan_billing_hint') }}</p>
          </div>
        </div>
        <ProfilePlanPicker :csrf-token="csrfToken" />
      </section>

      <section v-show="selectedSection === 'preferences'" :id="`${uid}-panel-preferences`" role="tabpanel" class="card teacher-account learner-settings__card learner-settings__card--prefs" :aria-labelledby="showTabs ? `${uid}-tab-preferences` : `${uid}-prefs`">
        <div class="teacher-account__section-head" :class="{ 'visually-hidden': !showTabs }">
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
          <label :for="`${uid}-weekly-goal`">{{ t('dashboard.student_settings_weekly_goal') }}</label>
          <select :id="`${uid}-weekly-goal`" class="form-select" :disabled="preferencesSaving" :value="preferencesDraft.weekly_practice_days_goal ?? ''" @change="setWeeklyGoal">
            <option value="">{{ t('dashboard.student_settings_no_goal') }}</option>
            <option v-for="day in 7" :key="day" :value="day">{{ t('dashboard.student_settings_goal_days', { n: day }) }}</option>
          </select>
          <p class="teacher-meta">{{ t('dashboard.student_settings_goal_hint') }}</p>
          <p v-if="preferencesNotice" class="learner-settings__status" role="status">{{ preferencesNotice }}</p>
          <p v-if="preferencesError" class="teacher-account__error" role="alert">{{ preferencesError }}</p>
          <button
            :aria-busy="Boolean(preferencesSaving)"
            type="submit"
            class="student-action btn btn-primary btn-sm"
            :disabled="preferencesSaving || !preferencesChanged"
            :aria-label="preferencesSaving ? t('teacher.saving') : t('parent.settings_save_workspace')"
            :title="preferencesSaving ? t('teacher.saving') : t('parent.settings_save_workspace')"
          >
            <i class="bi bi-check2" aria-hidden="true"></i>
            <span class="student-action__label">{{ preferencesSaving ? t('teacher.saving') : t('parent.settings_save_workspace') }}</span>
          </button>
        </form>
      </section>

      <section v-show="selectedSection === 'security'" :id="`${uid}-panel-security`" role="tabpanel" class="card teacher-account learner-settings__card learner-settings__card--security" :aria-labelledby="showTabs ? `${uid}-tab-security` : `${uid}-security`">
        <div class="teacher-account__section-head" :class="{ 'visually-hidden': showMobileDetail }">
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
          <button
            :aria-busy="Boolean(passwordSaving)"
            type="submit"
            class="student-action btn btn-primary btn-sm"
            :disabled="passwordSaving || !passwordDraft.password || passwordDraft.password !== passwordDraft.password_confirmation"
            :aria-label="passwordSaving ? t('teacher.saving') : t('dashboard.student_settings_update_password')"
            :title="passwordSaving ? t('teacher.saving') : t('dashboard.student_settings_update_password')"
          >
            <i class="bi bi-check2" aria-hidden="true"></i>
            <span class="student-action__label">{{ passwordSaving ? t('teacher.saving') : t('dashboard.student_settings_update_password') }}</span>
          </button>
        </form>
        <div class="learner-settings__account-links">
          <a
            href="/auth/google/redirect"
            class="student-action dash-text-link"
            :aria-label="t('dashboard.student_settings_sign_in')"
            :title="t('dashboard.student_settings_sign_in')"
          >
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
            <span class="student-action__label">{{ t('dashboard.student_settings_sign_in') }}</span>
          </a>
          <form method="POST" action="/profile" class="learner-settings__delete-form" @submit="confirmDelete">
            <input type="hidden" name="_token" :value="csrfToken">
            <input type="hidden" name="_method" value="DELETE">
            <input type="hidden" name="confirmation" value="DELETE">
            <button
              type="submit"
              class="student-action btn btn-outline-danger btn-sm"
              :aria-label="t('dashboard.student_settings_delete_action')"
              :title="t('dashboard.student_settings_delete_action')"
            >
              <i class="bi bi-trash3" aria-hidden="true"></i>
              <span class="student-action__label">{{ t('dashboard.student_settings_delete_action') }}</span>
            </button>
          </form>
        </div>
      </section>

      <div v-if="studentMode" v-show="selectedSection === 'profile'" :id="`${uid}-panel-profile`" role="tabpanel" :aria-labelledby="`${uid}-tab-profile`" class="learner-settings__panel">
        <section class="card teacher-account learner-settings__card learner-settings__card--profile" :aria-labelledby="`${uid}-student-profile`">
          <h2 :id="`${uid}-student-profile`" class="visually-hidden">{{ t('dashboard.settings_profile_tab') }}</h2>
          <ProfileAvatarSettings :compact-actions="studentMode" :display-name="account.name || name" :heading-id="`${uid}-student-photo`" />
          <p v-if="accountError" class="teacher-account__error" role="alert">{{ accountError }}</p>
          <form v-if="accountLoaded" class="learner-settings__form" @submit.prevent="saveAccount">
            <label :for="`${uid}-student-name`">{{ t('dashboard.student_settings_name') }}</label>
            <input :id="`${uid}-student-name`" v-model.trim="profileDraft.name" class="form-control" type="text" maxlength="255" autocomplete="name" required :aria-invalid="Boolean(accountErrors.name)" :disabled="accountSaving">
            <p v-if="accountErrors.name" class="teacher-account__error" role="alert">{{ accountErrors.name }}</p>
            <label :for="`${uid}-student-email`">{{ t('dashboard.student_settings_email') }}</label>
            <input :id="`${uid}-student-email`" v-model.trim="profileDraft.email" class="form-control" type="email" maxlength="255" autocomplete="email" required :aria-invalid="Boolean(accountErrors.email)" :disabled="accountSaving">
            <p v-if="accountErrors.email" class="teacher-account__error" role="alert">{{ accountErrors.email }}</p>
            <p v-if="accountNotice" class="learner-settings__status" role="status">{{ accountNotice }}</p>
            <button
              :aria-busy="Boolean(accountSaving)"
              type="submit"
              class="student-action btn btn-primary btn-sm"
              :disabled="accountSaving || !profileChanged || !profileDraft.name || !profileDraft.email"
              :aria-label="accountSaving ? t('teacher.saving') : t('dashboard.student_settings_save_profile')"
              :title="accountSaving ? t('teacher.saving') : t('dashboard.student_settings_save_profile')"
            >
              <i class="bi bi-check2" aria-hidden="true"></i>
              <span class="student-action__label">{{ accountSaving ? t('teacher.saving') : t('dashboard.student_settings_save_profile') }}</span>
            </button>
          </form>
        </section>
        <section class="card teacher-account learner-settings__card learner-settings__card--security" :aria-labelledby="`${uid}-student-security`">
          <div class="teacher-account__section-head">
            <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
            <div>
              <h2 :id="`${uid}-student-security`">{{ t('dashboard.settings_security_tab') }}</h2>
              <p>{{ t('dashboard.student_settings_security_hint') }}</p>
            </div>
          </div>
          <form v-if="accountLoaded" class="learner-settings__form" @submit.prevent="savePassword">
            <template v-if="account.has_password"><label :for="`${uid}-student-current-password`">{{ t('dashboard.student_settings_current_password') }}</label><input :id="`${uid}-student-current-password`" v-model="passwordDraft.current_password" type="password" class="form-control" autocomplete="current-password" required :disabled="passwordSaving"></template>
            <label :for="`${uid}-student-new-password`">{{ t('dashboard.student_settings_new_password') }}</label><input :id="`${uid}-student-new-password`" v-model="passwordDraft.password" type="password" class="form-control" autocomplete="new-password" minlength="8" required :disabled="passwordSaving">
            <label :for="`${uid}-student-confirm-password`">{{ t('dashboard.student_settings_confirm_password') }}</label><input :id="`${uid}-student-confirm-password`" v-model="passwordDraft.password_confirmation" type="password" class="form-control" autocomplete="new-password" minlength="8" required :disabled="passwordSaving">
            <p v-if="passwordError" class="teacher-account__error" role="alert">{{ passwordError }}</p>
            <p v-if="passwordNotice" class="learner-settings__status" role="status">{{ passwordNotice }}</p>
            <button
              :aria-busy="Boolean(passwordSaving)"
              type="submit"
              class="student-action btn btn-primary btn-sm"
              :disabled="passwordSaving || !passwordDraft.password || passwordDraft.password !== passwordDraft.password_confirmation"
              :aria-label="passwordSaving ? t('teacher.saving') : t('dashboard.student_settings_update_password')"
              :title="passwordSaving ? t('teacher.saving') : t('dashboard.student_settings_update_password')"
            >
              <i class="bi bi-check2" aria-hidden="true"></i>
              <span class="student-action__label">{{ passwordSaving ? t('teacher.saving') : t('dashboard.student_settings_update_password') }}</span>
            </button>
          </form>
          <div class="learner-settings__account-links">
            <a
              href="/profile#sign-in-methods"
              class="student-action dash-text-link"
              :aria-label="t('dashboard.student_settings_sign_in')"
              :title="t('dashboard.student_settings_sign_in')"
            >
              <i class="bi bi-arrow-right" aria-hidden="true"></i>
              <span class="student-action__label">{{ t('dashboard.student_settings_sign_in') }}</span>
            </a>
            <a
              href="/profile#delete-account"
              class="student-action dash-text-link"
              :aria-label="t('dashboard.student_settings_delete_account')"
              :title="t('dashboard.student_settings_delete_account')"
            >
              <i class="bi bi-trash3" aria-hidden="true"></i>
              <span class="student-action__label">{{ t('dashboard.student_settings_delete_account') }}</span>
            </a>
          </div>
        </section>
      </div>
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
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import ProfileAvatarSettings from '../shared/ProfileAvatarSettings.vue'
import ProfilePlanPicker from '../account/ProfilePlanPicker.vue'
import { learningApi } from '../../scripts/api/learning'
import { setGlobalTheme } from '../../utils/theme'
import { clearSharedMutqinBrowserResidue } from '../../utils/mutqinStorageKeys'
import { resetPostHogOnLogout } from '../../scripts/analytics/posthog'
import './learner-settings.css'

export default {
  name: 'LearnerSettingsSection',
  components: { LearnerCirclePanel, ParentPlatformSwitch, ProfileAvatar, ProfileAvatarSettings, OfflineAudioUpgradeModal, ProfilePlanPicker },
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
    logoutUrl: { type: String, default: '' },
    focus: { type: String, default: '' },
  },
  emits: ['message', 'learning', 'circle-updated', 'profile-updated', 'open-section'],
  watch: {
    focus() { this.syncLocation() },
  },
  data() {
    return {
      selectedSection: 'general',
      studentPanelOpen: false,
      uid: `learner-settings-${Math.random().toString(36).slice(2, 9)}`,
      account: {}, accountLoaded: false, profileDraft: { name: this.name, email: this.email }, accountSaving: false, accountError: '', accountErrors: {}, accountNotice: '',
      preferencesDraft: { locale: 'en', theme: 'light', weekly_practice_days_goal: null },
      preferencesSaved: { locale: 'en', theme: 'light', weekly_practice_days_goal: null },
      preferencesSaving: false, preferencesError: '', preferencesNotice: '',
      passwordDraft: { current_password: '', password: '', password_confirmation: '' }, passwordSaving: false, passwordError: '', passwordNotice: '',
      downloadPacks: [], downloadDecision: null, downloadUpgradeOpen: false,
      mobileLayout: typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia('(max-width: 991.98px)').matches,
      profileDetail: null,
      profileMedia: null,
    }
  },
  mounted() {
    this.bindProfileLayout()
    this.syncLocation()
    if (this.studentMode && this.mobileLayout) this.studentPanelOpen = new URL(window.location.href).searchParams.has('settings_section')
    window.addEventListener('popstate', this.syncLocation)
    this.loadAccount()
  },
  beforeUnmount() {
    window.removeEventListener('popstate', this.syncLocation)
    this.profileMedia?.removeEventListener?.('change', this.syncProfileLayout)
  },
  methods: {
    onSectionKeydown(event, id) {
      if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return
      event.preventDefault()
      const ids = this.settingsTabs.map(tab => tab.id)
      const direction = document.documentElement.dir === 'rtl' ? -1 : 1
      const delta = event.key === 'ArrowRight' ? direction : -direction
      const index = event.key === 'Home' ? 0 : event.key === 'End' ? ids.length - 1 : (ids.indexOf(id) + delta + ids.length) % ids.length
      this.selectSection(ids[index])
      this.$nextTick(() => document.getElementById(`${this.uid}-tab-${ids[index]}`)?.focus())
    },
    errorMessage(error) { return Object.values(error?.response?.data?.errors || {}).flat().find(Boolean) || error?.response?.data?.message || this.t('teacher.action_failed') },
    syncLocation() {
      if (this.studentMode) {
        const aliases = { security: 'profile', photo: 'profile', guardians: 'profile', notifications: 'profile', widgets: 'profile', subscription: 'profile', billing: 'profile', plan: 'profile', general: 'profile' }
        const url = new URL(window.location.href)
        const requested = url.searchParams.get('settings_section')
        const id = aliases[requested] || requested
        const next = this.settingsTabs.some(tab => tab.id === id) ? id : 'profile'
        this.selectedSection = next
        return
      }
      const aliases = {
        profile: 'general',
        general: 'general',
        photo: 'general',
        plan: 'subscription',
        billing: 'subscription',
        subscription: 'subscription',
        downloads: 'preferences',
        preferences: 'preferences',
        security: 'security',
        password: 'security',
      }
      const requested = this.focus || new URL(window.location.href).searchParams.get('section')
      const id = aliases[requested] || requested
      const next = this.settingsTabs.some(tab => tab.id === id) ? id : 'general'
      this.selectedSection = next
      if (next === 'preferences') this.loadDownloads()
      this.applyMobileProfileFromHistory()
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
    closeStudentPanel() {
      this.studentPanelOpen = false
      this.$nextTick(() => document.getElementById(`${this.uid}-tab-${this.selectedSection}`)?.focus({ preventScroll: true }))
    },
    selectSection(id) {
      if (!this.settingsTabs.some(tab => tab.id === id)) return
      if (!this.studentMode) {
        this.$emit('open-section', id)
        this.selectedSection = id
        if (id === 'preferences') this.loadDownloads()
        return
      }
      this.selectedSection = id
      this.studentPanelOpen = true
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
        const prefs = {
          locale: account.locale || 'en',
          theme: account.theme || 'light',
          weekly_practice_days_goal: account.weekly_practice_days_goal ?? null,
        }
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
    setWeeklyGoal(event) {
      const raw = event?.target?.value
      this.preferencesDraft.weekly_practice_days_goal = raw ? Number(raw) : null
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
        if (this.preferencesDraft.weekly_practice_days_goal !== previous.weekly_practice_days_goal) {
          await learningApi.updateAchievementSettings({
            weekly_practice_days_goal: this.preferencesDraft.weekly_practice_days_goal,
          })
          this.preferencesSaved.weekly_practice_days_goal = this.preferencesDraft.weekly_practice_days_goal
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
    confirmDelete(event) {
      if (!window.confirm(this.t('dashboard.student_settings_delete_confirm'))) {
        event.preventDefault()
      }
    },
    onLogoutSubmit() {
      resetPostHogOnLogout()
      clearSharedMutqinBrowserResidue()
    },
    bindProfileLayout() {
      if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return
      this.profileMedia = window.matchMedia('(max-width: 991.98px)')
      this.syncProfileLayout()
      this.profileMedia.addEventListener('change', this.syncProfileLayout)
    },
    syncProfileLayout() {
      const next = this.profileMedia?.matches === true
      this.mobileLayout = next
      if (!next && this.selectedSection === 'downloads') {
        this.selectedSection = 'preferences'
        this.profileDetail = null
      }
    },
    applyMobileProfileFromHistory() {
      if (!this.mobileLayout || this.studentMode) {
        this.profileDetail = null
        return
      }
      const detail = typeof window !== 'undefined' ? window.history.state?.individualProfileDetail : null
      const allowed = ['general', 'preferences', 'downloads', 'security']
      if (allowed.includes(detail)) {
        this.profileDetail = detail
        this.selectedSection = detail
        if (detail === 'preferences' || detail === 'downloads') this.loadDownloads()
        return
      }
      this.profileDetail = this.selectedSection !== 'general' ? this.selectedSection : null
    },
    openMobileProfile(id) {
      const allowed = ['general', 'preferences', 'downloads', 'security']
      if (!allowed.includes(id)) return
      this.profileDetail = id
      this.selectedSection = id
      if (id === 'preferences' || id === 'downloads') this.loadDownloads()
      if (typeof window === 'undefined' || !window.history) return
      window.history.pushState({
        ...(window.history.state || {}),
        studentDashboardPane: 'profile',
        individualProfileDetail: id,
      }, '', window.location.href)
    },
    backMobileProfile() {
      if (!this.mobileLayout) return
      if (typeof window !== 'undefined' && window.history?.state?.individualProfileDetail) {
        window.history.back()
        return
      }
      this.profileDetail = null
      this.selectedSection = 'general'
    },
  },
  computed: {
    studentMode() {
      return !this.focus
    },
    showTabs() {
      return this.studentMode || !this.mobileLayout
    },
    showMobileMenu() {
      return this.mobileLayout && !this.studentMode && !this.profileDetail
    },
    showMobileDetail() {
      return this.mobileLayout && !this.studentMode && Boolean(this.profileDetail)
    },
    showDownloadsPanel() {
      return false
    },
    mobileProfileRows() {
      return [
        { id: 'general', icon: 'bi-person', label: this.t('dashboard.individual_profile.personal'), hint: this.t('dashboard.individual_profile.personal_hint') },
        { id: 'subscription', icon: 'bi-credit-card', label: this.t('dashboard.individual_profile.plan_billing'), hint: this.t('dashboard.individual_profile.plan_billing_hint') },
        { id: 'preferences', icon: 'bi-sliders', label: this.t('dashboard.settings_preferences_tab'), hint: this.t('dashboard.individual_profile.preferences_hint') },
        { id: 'security', icon: 'bi-shield-lock', label: this.t('dashboard.settings_security_tab'), hint: this.t('dashboard.student_settings_security_hint') },
      ]
    },
    mobileDetailTitle() {
      return this.mobileProfileRows.find((row) => row.id === this.profileDetail)?.label || this.t('dashboard.jump_profile')
    },
    profileChanged() { return this.profileDraft.name !== (this.account.name || this.name) || this.profileDraft.email !== (this.account.email || this.email) },
    preferencesChanged() {
      return ['locale', 'theme', 'weekly_practice_days_goal'].some((key) => this.preferencesDraft[key] !== this.preferencesSaved[key])
    },
    locales() { return [
      { code: 'en', label: 'English' }, { code: 'ar', label: 'العربية' }, { code: 'fr', label: 'Français' },
      { code: 'id', label: 'Bahasa Indonesia' }, { code: 'tr', label: 'Türkçe' }, { code: 'es', label: 'Español' }, { code: 'ur', label: 'اردو' },
    ] },
    themes() { return [
      { id: 'light', label: this.t('parent.settings_theme_light') },
      { id: 'sepia', label: this.t('parent.settings_theme_sepia') },
      { id: 'dark', label: this.t('parent.settings_theme_dark') },
    ] },
    settingsHeading() {
      return this.t('dashboard.jump_profile')
    },
    settingsHint() {
      if (!this.studentMode) return this.t('dashboard.individual_profile.hint')
      return this.t('dashboard.profile_page_hint')
    },
    settingsTabs() {
      if (this.studentMode) {
        return [
          { id: 'profile', label: this.t('dashboard.settings_profile_tab') },
          ...(this.teacherSectionEnabled ? [{ id: 'teachers', label: this.t('dashboard.settings_teachers_title') }] : []),
          { id: 'preferences', label: this.t('dashboard.settings_preferences_tab') },
        ]
      }
      return [
        { id: 'general', label: this.t('dashboard.settings_profile_tab') },
        { id: 'subscription', label: this.t('dashboard.individual_profile.plan_billing') },
        { id: 'preferences', label: this.t('dashboard.settings_preferences_tab') },
        { id: 'security', label: this.t('dashboard.settings_security_tab') },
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
.learner-settings__downloads { margin-top: 1.25rem; display: grid; gap: 0.75rem; }
@media (max-width: 640px) {
  .learner-downloads__row { flex-direction: column; align-items: flex-start; }
}
.individual-profile-mobile,
.individual-profile-mobile__identity,
.individual-profile-mobile__rows,
.individual-profile-mobile__bar { display: grid; gap: 12px; min-width: 0; }
.individual-profile-mobile__identity { grid-template-columns: auto minmax(0, 1fr); align-items: center; }
.individual-profile-mobile__identity h1,
.individual-profile-mobile__bar h1 { margin: 0; font-size: 1.25rem; }
.individual-profile-mobile__identity p { grid-column: 1 / -1; margin: 0; color: var(--teacher-text-soft, var(--dash-muted)); overflow-wrap: anywhere; line-height: 1.35; }
.individual-profile-mobile__row small { margin: 0; color: var(--teacher-text-soft, var(--dash-muted)); }
.individual-profile-mobile__row,
.individual-profile-mobile__logout button,
.individual-profile-mobile__back {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: 44px;
  padding: 10px 12px;
  border: 1px solid var(--teacher-line, var(--dash-border));
  border-radius: 12px;
  background: var(--teacher-surface, var(--dash-card-bg));
  color: inherit;
  text-align: start;
}
.individual-profile-mobile__row span { display: grid; min-width: 0; flex: 1; }
.individual-profile-mobile__logout { margin: 0; }
.individual-profile-mobile__back { width: auto; border: 0; background: transparent; padding-inline: 0; }
.individual-subscription-summary { display: grid; gap: 8px; margin-top: 16px; }
.individual-subscription-summary__meters,
.individual-subscription-summary__invoices { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.individual-subscription-summary__meters li,
.individual-subscription-summary__invoices li {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
  align-items: baseline;
  min-width: 0;
}
[dir="rtl"] .individual-mobile__chevron { transform: scaleX(-1); }
</style>
