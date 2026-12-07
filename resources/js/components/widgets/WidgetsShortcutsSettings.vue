<template>
  <section class="widgets-settings" :aria-labelledby="headingId">
    <header class="teacher-account__section-head">
      <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-grid-3x3-gap"></i></span>
      <div>
        <h2 :id="headingId">{{ copy('widgets.page.title', 'Widgets & Shortcuts') }}</h2>
        <p>{{ subtitle }}</p>
      </div>
    </header>

    <p v-if="!loading && !loadError" class="widgets-settings__notice" role="note">
      {{ copy('widgets.page.search_notice', 'These are in-app previews. A browser shortcut opens the website; it does not add a native widget. Native setup is available only for a connected macOS app.') }}
    </p>

    <p v-if="loadError" class="teacher-account__error" role="alert">{{ loadError }}</p>
    <div v-else-if="loading" class="learner-home__skeleton" role="status"><span></span><span></span></div>

    <template v-else>
      <article v-if="featured" ref="feature" class="widgets-settings__feature">
        <WidgetPreview
          :title="cardTitle(featured.key)"
          :icon="iconFor(featured.key)"
          :size="featureSize"
          :model="previewModel(featured.key)"
          :stale="previewStale(featured.key)"
          :stale-label="copy('widgets.settings.preview_stale', 'This preview may be out of date.')"
          :empty-label="copy('widgets.page.empty', 'Nothing to show yet')"
        />
        <div class="widgets-settings__feature-copy">
          <p class="widgets-settings__kicker">{{ copy('widgets.page.recommended', 'Recommended') }}</p>
          <h3>{{ cardTitle(featured.key) }}</h3>
          <p>{{ cardDescription(featured.key) }}</p>
          <p class="widgets-settings__status" :class="statusClass(featured.key)">
            {{ statusLabel(featured.key) }}
          </p>
          <div class="widgets-settings__feature-actions">
            <div
              v-if="sizesFor(featured.key).length > 1"
              class="teacher-segmented teacher-segmented--compact"
              role="group"
              :aria-label="copy('widgets.page.size_label', 'Preview size')"
            >
              <button
                v-for="size in sizesFor(featured.key)"
                :key="size"
                type="button"
                class="teacher-segmented__btn"
                :class="{ 'is-active': featureSize === size }"
                :aria-pressed="featureSize === size ? 'true' : 'false'"
                @click="featureSize = size"
              >
                {{ sizeLabel(size) }}
              </button>
            </div>
            <button
              v-if="isInstallable(featured.key)"
              type="button"
              class="btn btn-primary btn-sm"
              @click="openSetup(featured.key)"
            >
              {{ copy('widgets.page.setup', 'Set up') }}
            </button>
          </div>
        </div>
      </article>

      <section v-if="gallery.length" class="widgets-settings__more" :aria-labelledby="moreId">
        <h3 :id="moreId">{{ copy('widgets.page.more', 'More widgets') }}</h3>
        <ul class="widgets-settings__gallery" role="list">
          <li v-for="entry in gallery" :key="entry.key">
            <button type="button" class="widgets-settings__gallery-card" @click="selectWidget(entry.key)">
              <WidgetPreview
                compact
                :title="cardTitle(entry.key)"
                :icon="iconFor(entry.key)"
                size="small"
                :model="previewModel(entry.key)"
                :empty-label="copy('widgets.page.empty', 'Nothing to show yet')"
              />
              <span class="widgets-settings__gallery-copy">
                <strong>{{ cardTitle(entry.key) }}</strong>
                <span>{{ cardDescription(entry.key) }}</span>
                <span class="widgets-settings__status" :class="statusClass(entry.key)">
                  {{ statusLabel(entry.key) }}
                </span>
              </span>
            </button>
          </li>
        </ul>
      </section>

      <details class="widgets-settings__privacy">
        <summary>{{ copy('widgets.page.privacy_summary', 'Privacy') }}</summary>
        <div class="widgets-settings__pref">
          <p :id="`${headingId}-offline`">{{ copy('widgets.settings.offline_cache', 'Keep a recent copy on your devices when you are offline') }}</p>
          <TeacherSettingToggle
            :model-value="prefs.offline_cache_enabled"
            :disabled="saving"
            :aria-label="copy('widgets.settings.offline_cache', 'Keep a recent copy on your devices when you are offline')"
            @update:model-value="setPref('offline_cache_enabled', $event)"
          />
        </div>
        <div class="widgets-settings__pref">
          <p :id="`${headingId}-stale`">{{ copy('widgets.settings.stale_indicators', 'Show when a widget may be out of date') }}</p>
          <TeacherSettingToggle
            :model-value="prefs.show_stale_indicators"
            :disabled="saving"
            :aria-label="copy('widgets.settings.stale_indicators', 'Show when a widget may be out of date')"
            @update:model-value="setPref('show_stale_indicators', $event)"
          />
        </div>
        <div v-if="activeRole === 'teacher'" class="widgets-settings__pref">
          <p>{{ copy('widgets.settings.teacher_names', 'Show student names on your teacher widgets') }}</p>
          <TeacherSettingToggle
            :model-value="prefs.show_student_names_on_teacher_device"
            :disabled="saving"
            :aria-label="copy('widgets.settings.teacher_names', 'Show student names on your teacher widgets')"
            @update:model-value="setPref('show_student_names_on_teacher_device', $event)"
          />
        </div>

        <div class="widgets-settings__devices">
          <h3>{{ copy('widgets.settings.devices_title', 'Your devices') }}</h3>
          <p>{{ copy('widgets.settings.devices_hint', 'Remove a phone or computer you no longer use.') }}</p>
          <ul v-if="devices.length" role="list" class="widgets-settings__device-list">
            <li v-for="device in devices" :key="device.device_uuid">
              <span>{{ deviceLabel(device) }}</span>
              <button
                type="button"
                class="btn btn-outline-secondary btn-sm"
                :disabled="revoking === device.device_uuid"
                @click="revoke(device.device_uuid)"
              >
                {{ revoking === device.device_uuid ? copy('widgets.settings.revoking', 'Removing…') : copy('widgets.settings.revoke', 'Remove') }}
              </button>
            </li>
          </ul>
          <p v-else class="widgets-settings__devices-empty">{{ copy('widgets.settings.devices_empty', 'No devices added yet.') }}</p>
        </div>
      </details>
    </template>

    <TeacherDialog
      :open="setupOpen"
      size="md"
      :eyebrow="copy('widgets.page.setup', 'Set up')"
      :title="setupTitle"
      :close-label="copy('common.close', 'Close')"
      @close="setupOpen = false"
    >
      <p class="widgets-settings__setup-hint">{{ copy('widgets.settings.host_app_required', 'Mutqin is missing from widget search until the official Mutqin app is installed. Add to Home Screen or Add to Dock only saves the website—it does not register widgets.') }}</p>
      <div
        v-if="setupGuides.length > 1"
        class="teacher-segmented widgets-settings__devices-switch"
        role="group"
        :aria-label="copy('widgets.page.device_label', 'Your device')"
      >
        <button
          v-for="guide in setupGuides"
          :key="guide.platform"
          type="button"
          class="teacher-segmented__btn"
          :class="{ 'is-active': setupPlatform === guide.platform }"
          :aria-pressed="setupPlatform === guide.platform ? 'true' : 'false'"
          @click="setupPlatform = guide.platform"
        >
          {{ platformLabel(guide) }}
        </button>
      </div>
      <ol class="widgets-settings__steps">
        <li v-for="(step, index) in setupSteps" :key="`${setupPlatform}-${index}`">{{ step }}</li>
      </ol>
    </TeacherDialog>
  </section>
</template>

<script>
import { resolveEnMessage } from '../../i18n.js'
import { i18nMixin } from '../../mixins/i18nMixin'
import { widgetsApi } from '../../scripts/api/widgets'
import TeacherDialog from '../teacher/TeacherDialog.vue'
import TeacherSettingToggle from '../teacher/TeacherSettingToggle.vue'
import WidgetPreview from './WidgetPreview.vue'

const ROLE_WIDGETS = {
  teacher: ['teacher_todays_teaching', 'teacher_attendance', 'teacher_students_needing_attention'],
  learner: ['todays_learning', 'smart_revision', 'continue_learning'],
  parent: ['parent_children_overview', 'parent_todays_homework', 'parent_teacher_updates'],
}

const WIDGET_ICONS = {
  teacher_todays_teaching: 'bi-sun',
  teacher_attendance: 'bi-check2-square',
  teacher_students_needing_attention: 'bi-person-exclamation',
  todays_learning: 'bi-journal-text',
  smart_revision: 'bi-arrow-repeat',
  continue_learning: 'bi-play-circle',
  parent_children_overview: 'bi-people',
  parent_todays_homework: 'bi-pencil-square',
  parent_teacher_updates: 'bi-chat-left-text',
}

const SIZE_ORDER = ['small', 'medium', 'large']
// The macOS host is present in this repository. Other platform directories
// contain widget references but no installable host application.
const SUPPORTED_HOST_PLATFORMS = ['macos']

export default {
  name: 'WidgetsShortcutsSettings',
  components: { TeacherDialog, TeacherSettingToggle, WidgetPreview },
  mixins: [i18nMixin],
  props: {
    role: { type: String, default: '' },
  },
  data() {
    const uid = Math.random().toString(36).slice(2, 9)
    return {
      loading: true,
      loadError: '',
      saving: false,
      revoking: '',
      headingId: `widgets-settings-${uid}`,
      moreId: `widgets-more-${uid}`,
      catalogEntries: [],
      platformGuides: [],
      devices: [],
      prefs: {
        offline_cache_enabled: true,
        show_stale_indicators: true,
        show_student_names_on_teacher_device: true,
        preferred_learning_group_id: null,
        active_role: null,
      },
      preview: null,
      featureKey: '',
      featureSize: 'large',
      setupOpen: false,
      setupPlatform: 'macos',
      setupWidgetKey: '',
    }
  },
  computed: {
    activeRole() {
      const requested = String(this.role || '').toLowerCase()
      if (requested === 'student') return 'learner'
      if (ROLE_WIDGETS[requested]) return requested
      if (typeof document !== 'undefined') {
        const shell = document.querySelector('[data-platform-shell]')?.getAttribute('data-platform-shell')
        if (shell === 'teacher') return 'teacher'
        if (shell === 'parent') return 'parent'
        if (shell === 'student') return 'learner'
      }
      const stored = String(this.prefs.active_role || '').toLowerCase()
      if (stored === 'student') return 'learner'
      if (ROLE_WIDGETS[stored]) return stored
      return 'learner'
    },
    subtitle() {
      const key = `widgets.page.subtitle_${this.activeRole}`
      const fallback = {
        teacher: 'A preview of today’s class for the Mutqin app.',
        learner: 'A preview of today’s learning for the Mutqin app.',
        parent: 'A preview of your children for the Mutqin app.',
      }
      return this.copy(key, fallback[this.activeRole] || fallback.learner)
    },
    catalogByKey() {
      const map = {}
      this.catalogEntries.forEach((entry) => {
        if (entry?.key) map[entry.key] = entry
      })
      return map
    },
    roleWidgets() {
      return (ROLE_WIDGETS[this.activeRole] || ROLE_WIDGETS.learner).map((key) => ({ key }))
    },
    featured() {
      const match = this.roleWidgets.find((entry) => entry.key === this.featureKey)
      return match || this.roleWidgets[0] || null
    },
    gallery() {
      if (!this.featured) return []
      return this.roleWidgets.filter((entry) => entry.key !== this.featured.key)
    },
    setupGuides() {
      const fromApi = this.platformGuides.filter((guide) => SUPPORTED_HOST_PLATFORMS.includes(guide.platform))
      if (fromApi.length) return fromApi
      return SUPPORTED_HOST_PLATFORMS.map((platform) => ({
        platform,
        title_key: `widgets.platform.${platform}.title`,
        steps_key: `widgets.platform.${platform}.steps`,
      }))
    },
    setupTitle() {
      return this.cardTitle(this.setupWidgetKey || this.featured?.key)
    },
    setupSteps() {
      const guide = this.setupGuides.find((item) => item.platform === this.setupPlatform) || this.setupGuides[0]
      if (!guide) return []
      return this.cleanSteps(guide.steps_key)
    },
  },
  watch: {
    activeRole() {
      this.featureKey = ''
      this.syncFeatureSize()
    },
  },
  mounted() {
    this.bootstrap()
  },
  methods: {
    copy(key, fallback = '') {
      const value = this.t(key)
      if (value == null || value === '' || value === key || this.isTechnical(String(value))) return fallback
      return value
    },
    isTechnical(text) {
      return /clients\/|widgetkit|jetpack|glance|workmanager|app group|adaptive card|repository|pwa widget/i.test(String(text || ''))
    },
    async bootstrap() {
      this.loading = true
      this.loadError = ''
      try {
        const role = this.activeRole
        const widgetKeys = (ROLE_WIDGETS[role] || []).join(',')
        const [catalog, prefs, devices, preview] = await Promise.all([
          widgetsApi.catalog(),
          widgetsApi.preferences(),
          widgetsApi.listDevices().catch(() => []),
          widgetsApi.preview({
            platform: role,
            widgets: widgetKeys,
          }).catch(() => null),
        ])
        this.catalogEntries = Array.isArray(catalog?.widgets) ? catalog.widgets : []
        this.platformGuides = Array.isArray(catalog?.platform_guides) ? catalog.platform_guides : []
        this.prefs = { ...this.prefs, ...(prefs || {}) }
        this.devices = devices
        this.preview = preview
        this.syncFeatureSize()
      } catch (error) {
        if (error?.response?.status === 404) {
          this.loadError = this.copy('widgets.settings.unavailable', 'Widgets are not available right now.')
        } else {
          this.loadError = error?.response?.data?.message || this.copy('widgets.settings.load_failed', 'Could not load widgets.')
        }
      } finally {
        this.loading = false
      }
    },
    syncFeatureSize() {
      const key = this.featured?.key
      if (!key) return
      this.featureSize = this.defaultSize(key)
    },
    block(key) {
      const value = this.preview?.widgets?.[key]
      return value && typeof value === 'object' ? value : null
    },
    isInstallable(key) {
      const entry = this.catalogByKey[key]
      if (!entry || entry.kind === 'unavailable') return false
      if (!this.devices.some((device) => SUPPORTED_HOST_PLATFORMS.includes(device.platform) && entry.platforms?.includes(device.platform))) return false
      const data = this.block(key)
      if (data && data.available === false) return false
      return true
    },
    sizesFor(key) {
      if (!this.isInstallable(key)) return []
      const sizes = Array.isArray(this.catalogByKey[key]?.sizes) ? this.catalogByKey[key].sizes : []
      return SIZE_ORDER.filter((size) => sizes.includes(size))
    },
    defaultSize(key) {
      const sizes = this.sizesFor(key)
      if (!sizes.length) return 'large'
      return sizes[sizes.length - 1]
    },
    sizeLabel(size) {
      const labels = { small: 'Small', medium: 'Medium', large: 'Large' }
      return this.copy(`widgets.page.sizes.${size}`, labels[size] || size)
    },
    statusLabel(key) {
      return this.isInstallable(key)
        ? this.copy('widgets.page.app_required', 'Shows in the Mutqin app')
        : this.copy('widgets.page.preview_only', 'In-app preview · native setup unavailable')
    },
    statusClass(key) {
      return this.isInstallable(key) ? 'is-app' : 'is-off'
    },
    cardTitle(key) {
      return this.copy(`widgets.page.cards.${key}.title`, this.humanize(key))
    },
    cardDescription(key) {
      return this.copy(`widgets.page.cards.${key}.description`, '')
    },
    iconFor(key) {
      return WIDGET_ICONS[key] || 'bi-grid'
    },
    humanize(key) {
      return String(key || '').replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase())
    },
    count(value) {
      const number = Number(value)
      return Number.isFinite(number) ? String(number) : '0'
    },
    stat(labelKey, fallback, value) {
      return { label: this.copy(labelKey, fallback), value: this.count(value) }
    },
    textList(values, limit = 3) {
      return values.filter((value) => typeof value === 'string' && value.trim() !== '').slice(0, limit)
    },
    previewModel(key) {
      const data = this.block(key)
      const empty = { empty: true, headline: this.copy('widgets.page.empty', 'Nothing to show yet'), stats: [], rows: [] }
      if (!data) return empty
      if (key === 'teacher_todays_teaching') return this.teachingModel(data)
      if (key === 'teacher_attendance') return this.attendanceModel(data)
      if (key === 'teacher_students_needing_attention') return this.attentionModel(data)
      if (key === 'todays_learning') return this.learningModel(data)
      if (key === 'smart_revision') return this.revisionModel(data)
      if (key === 'continue_learning') return this.continueModel(data)
      if (key === 'parent_children_overview') return this.childrenModel(data)
      if (key === 'parent_todays_homework') return this.homeworkModel(data)
      if (key === 'parent_teacher_updates') return this.updatesModel(data)
      return empty
    },
    teachingModel(data) {
      const primary = data.primary_review && typeof data.primary_review === 'object' ? data.primary_review : null
      const name = primary?.student_name || primary?.name
      return {
        empty: Boolean(data.is_empty),
        headline: data.is_empty
          ? this.copy('widgets.page.empty', 'Nothing to show yet')
          : (name || this.copy('widgets.page.cards.teacher_todays_teaching.title', 'Today’s Teaching')),
        stats: [
          this.stat('widgets.page.stats.reviews', 'Reviews', data.pending_recitation_reviews),
          this.stat('widgets.page.stats.overdue', 'Overdue', data.overdue_assignments),
          this.stat('widgets.page.stats.messages', 'Messages', data.unread_messages),
        ],
        rows: this.textList((Array.isArray(data.classes) ? data.classes : []).map((row) => (typeof row === 'string' ? row : row?.name))),
      }
    },
    attendanceModel(data) {
      const unmarked = Array.isArray(data.unregistered_students) ? data.unregistered_students : []
      return {
        empty: Boolean(data.is_empty),
        headline: data.is_empty
          ? this.copy('widgets.page.empty', 'Nothing to show yet')
          : (data.complete
            ? this.copy('widgets.page.cards.teacher_attendance.title', 'Attendance')
            : `${this.count(data.unmarked_total)} ${this.copy('widgets.page.stats.unmarked', 'To mark')}`),
        stats: [
          this.stat('widgets.page.stats.marked', 'Marked', data.marked_total),
          this.stat('widgets.page.stats.unmarked', 'To mark', data.unmarked_total),
          this.stat('widgets.page.stats.class_size', 'Class', data.roster_total),
        ],
        rows: this.textList(unmarked.map((row) => row?.student_name)),
      }
    },
    attentionModel(data) {
      const students = Array.isArray(data.students) ? data.students : []
      return {
        empty: Boolean(data.is_empty) || students.length === 0,
        headline: students.length
          ? `${this.count(data.total || students.length)} ${this.copy('widgets.page.stats.students', 'Students')}`
          : this.copy('widgets.page.empty', 'Nothing to show yet'),
        stats: [this.stat('widgets.page.stats.students', 'Students', data.total || students.length)],
        rows: this.textList(students.map((row) => {
          const name = row?.student_name || this.copy('widgets.page.student', 'Student')
          const summary = typeof row?.summary === 'string' ? row.summary : ''
          return summary ? `${name} · ${summary}` : name
        })),
      }
    },
    learningModel(data) {
      if (data.available === false) {
        return { empty: true, headline: this.copy('widgets.page.empty', 'Nothing to show yet'), stats: [], rows: [] }
      }
      const items = Array.isArray(data.items) ? data.items : []
      const counts = data.counts || {}
      return {
        empty: Boolean(data.is_empty),
        headline: items[0]?.surah_label
          || (data.is_empty
            ? this.copy('widgets.page.empty', 'Nothing to show yet')
            : this.copy('widgets.page.cards.todays_learning.title', 'Today’s Learning')),
        stats: [
          this.stat('widgets.page.stats.due_today', 'Due today', counts.due_today),
          this.stat('widgets.page.stats.overdue', 'Overdue', counts.overdue),
          this.stat('widgets.page.stats.in_progress', 'In progress', counts.in_progress),
        ],
        rows: this.textList(items.map((row) => row?.surah_label)),
      }
    },
    revisionModel(data) {
      const primary = data.primary_reminder || data.next_session_recommendation
      const passage = primary?.surah_name
        ? [primary.surah_name, primary.ayah_start ? `${primary.ayah_start}` : ''].filter(Boolean).join(' ')
        : ''
      const weak = Array.isArray(data.weak_ayahs) ? data.weak_ayahs : []
      return {
        empty: Boolean(data.is_empty),
        headline: passage || (data.is_empty
          ? this.copy('widgets.page.empty', 'Nothing to show yet')
          : this.copy('widgets.page.cards.smart_revision.title', 'Smart Revision')),
        stats: [
          this.stat('widgets.page.stats.due_today', 'Due today', data.due_today_count),
          this.stat('widgets.page.stats.overdue', 'Overdue', data.overdue_count),
          this.stat('widgets.page.stats.outstanding', 'To revise', data.outstanding_count),
        ],
        rows: this.textList(weak.map((row) => (row?.surah_name ? `${row.surah_name} ${row.ayah_number || ''}`.trim() : ''))),
      }
    },
    continueModel(data) {
      if (!data.has_session) {
        return { empty: true, headline: this.copy('widgets.page.empty', 'Nothing to show yet'), stats: [], rows: [] }
      }
      const ayah = data.ayah_number ? ` · ${data.ayah_number}` : ''
      return {
        empty: false,
        headline: `${data.surah_name || this.copy('widgets.page.cards.continue_learning.title', 'Continue Learning')}${ayah}`,
        stats: data.page_number
          ? [this.stat('widgets.page.stats.page', 'Page', data.page_number)]
          : [],
        rows: this.textList([typeof data.learning_mode === 'string' ? this.humanize(data.learning_mode) : '']),
      }
    },
    childrenModel(data) {
      const children = Array.isArray(data.children) ? data.children : []
      return {
        empty: Boolean(data.is_empty) || Number(data.linked_children) === 0,
        headline: `${this.count(data.linked_children)} ${this.copy('widgets.page.stats.children', 'Children')}`,
        stats: [
          this.stat('widgets.page.stats.children', 'Children', data.linked_children),
          this.stat('widgets.page.stats.active', 'Active', data.assignments_active),
          this.stat('widgets.page.stats.practice', 'Ayahs this week', data.practice_ayahs_week),
        ],
        rows: this.textList(children.map((row) => {
          const index = row?.child_index
          const label = `${this.copy('widgets.page.child', 'Child')} ${index || ''}`.trim()
          const ayahs = row?.practice_ayahs_week
          return ayahs != null ? `${label} · ${ayahs}` : label
        })),
      }
    },
    homeworkModel(data) {
      const items = Array.isArray(data.items) ? data.items : []
      return {
        empty: Boolean(data.is_empty) || (Number(data.due_today_count) === 0 && Number(data.overdue_count) === 0 && items.length === 0),
        headline: `${this.count(data.due_today_count)} ${this.copy('widgets.page.stats.due_today', 'Due today')}`,
        stats: [
          this.stat('widgets.page.stats.due_today', 'Due today', data.due_today_count),
          this.stat('widgets.page.stats.overdue', 'Overdue', data.overdue_count),
        ],
        rows: this.textList(items.map((row) => row?.surah_label)),
      }
    },
    updatesModel(data) {
      return {
        empty: Boolean(data.is_empty) && Number(data.unread_total) === 0,
        headline: `${this.count(data.unread_total)} ${this.copy('widgets.page.stats.unread', 'Unread')}`,
        stats: [
          this.stat('widgets.page.stats.unread', 'Unread', data.unread_total),
          this.stat('widgets.page.stats.attention', 'Need a look', data.attendance_alert_count),
        ],
        rows: [],
      }
    },
    previewStale(key) {
      if (!this.prefs.show_stale_indicators || !this.preview?.client_hints?.stale_after) return false
      if (!this.block(key)) return false
      const staleAfter = Date.parse(this.preview.client_hints.stale_after)
      return Number.isFinite(staleAfter) && Date.now() > staleAfter
    },
    setupStepsFromKey(key) {
      const fromGlobal = this.$i18n?.global?.tm?.(key)
      const fromLegacy = typeof this.$tm === 'function' ? this.$tm(key) : undefined
      const raw = Array.isArray(fromGlobal)
        ? fromGlobal
        : (Array.isArray(fromLegacy)
          ? fromLegacy
          : (resolveEnMessage(key) ?? this.t(key)))
      if (Array.isArray(raw)) return raw
      if (typeof raw === 'string' && raw.trim() && raw !== key) {
        return raw.includes('\n') ? raw.split('\n') : [raw]
      }
      return []
    },
    sanitizeSetupStep(step) {
      const text = String(step || '').trim()
      if (!text || text.startsWith('widgets.platform.')) return ''
      if (/this copy of the app/i.test(text)) {
        return this.copy(
          'widgets.settings.step_widgets_unavailable',
          'If Mutqin still does not appear, home-screen widgets may not be available in the Mutqin app on this device yet.',
        )
      }
      return text
    },
    cleanSteps(key) {
      return this.setupStepsFromKey(key)
        .map((step) => this.sanitizeSetupStep(step))
        .filter((step) => step && !this.isTechnical(step))
    },
    platformLabel(guide) {
      const fromTitle = this.copy(guide.title_key, '')
      if (fromTitle) return fromTitle
      return this.copy(`widgets.platforms.${guide.platform}`, guide.platform)
    },
    deviceLabel(device) {
      const platform = device?.platform ? this.copy(`widgets.platforms.${device.platform}`, '') : ''
      return device?.label || platform || this.copy('widgets.settings.devices_title', 'Your devices')
    },
    selectWidget(key) {
      this.featureKey = key
      this.featureSize = this.defaultSize(key)
      this.$nextTick(() => {
        this.$refs.feature?.scrollIntoView?.({ block: 'nearest' })
      })
    },
    openSetup(key) {
      if (!this.isInstallable(key)) return
      const detected = this.detectPlatform()
      this.setupWidgetKey = key
      this.setupPlatform = this.setupGuides.some((guide) => guide.platform === detected)
        ? detected
        : (this.setupGuides[0]?.platform || detected)
      this.setupOpen = true
    },
    detectPlatform() {
      if (typeof navigator === 'undefined') return 'ios'
      const ua = `${navigator.userAgent || ''} ${navigator.platform || ''}`
      if (/Android/i.test(ua)) return 'android'
      if (/iPhone|iPad|iPod/i.test(ua)) return 'ios'
      if (/Win/i.test(ua)) return 'windows'
      if (/Mac/i.test(ua)) return 'macos'
      return 'ios'
    },
    setPref(key, value) {
      this.prefs = { ...this.prefs, [key]: value }
      this.savePrefs()
    },
    async savePrefs() {
      if (this.saving) return
      this.saving = true
      try {
        const updated = await widgetsApi.updatePreferences({ ...this.prefs })
        this.prefs = { ...this.prefs, ...updated }
        this.preview = await widgetsApi.preview()
      } catch (error) {
        this.loadError = error?.response?.data?.message || this.copy('widgets.settings.save_failed', 'Could not save these preferences.')
      } finally {
        this.saving = false
      }
    },
    async revoke(deviceUuid) {
      if (!deviceUuid || this.revoking) return
      this.revoking = deviceUuid
      try {
        await widgetsApi.revokeDevice(deviceUuid)
        this.devices = await widgetsApi.listDevices()
      } catch (error) {
        this.loadError = error?.response?.data?.message || this.copy('widgets.settings.revoke_failed', 'Could not remove that device.')
      } finally {
        this.revoking = ''
      }
    },
  },
}
</script>

<style scoped>
.widgets-settings {
  display: grid;
  gap: 18px;
  min-width: 0;
  color: var(--teacher-text, var(--text));
}
.widgets-settings__feature {
  display: grid;
  grid-template-columns: minmax(0, 1.05fr) minmax(220px, 0.95fr);
  gap: 20px;
  align-items: center;
  min-width: 0;
}
.widgets-settings__feature-copy {
  display: grid;
  gap: 6px;
  min-width: 0;
}
.widgets-settings__feature-copy h3 {
  margin: 0;
  font-size: 20px;
  font-weight: 650;
  letter-spacing: -0.01em;
}
.widgets-settings__feature-copy p {
  margin: 0;
  color: var(--teacher-text-soft, var(--text-muted));
  font-size: 14px;
  line-height: 1.45;
}
.widgets-settings__kicker {
  color: var(--teacher-accent-ink, var(--accent-strong));
  font-size: 12px;
  font-weight: 650;
  letter-spacing: 0.02em;
}
.widgets-settings__notice {
  margin: 0;
  max-width: 42rem;
  color: var(--teacher-text-soft, var(--text-muted));
  font-size: 13px;
  line-height: 1.45;
}
.widgets-settings__status {
  color: var(--teacher-text-soft, var(--text-muted));
  font-size: 12px;
  font-weight: 650;
}
.widgets-settings__status.is-app {
  color: var(--teacher-accent-ink, var(--accent-strong));
}
.widgets-settings__status.is-off {
  color: var(--teacher-text-soft, var(--text-muted));
}
.widgets-settings__feature-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  margin-top: 6px;
}
.widgets-settings__more {
  display: grid;
  gap: 10px;
  min-width: 0;
}
.widgets-settings__more h3,
.widgets-settings__devices h3 {
  margin: 0;
  font-size: 14px;
  font-weight: 650;
}
.widgets-settings__gallery {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}
.widgets-settings__gallery-card {
  display: grid;
  grid-template-columns: 148px minmax(0, 1fr);
  gap: 12px;
  align-items: center;
  width: 100%;
  min-width: 0;
  padding: 10px;
  border: 1px solid var(--teacher-line, var(--border));
  border-radius: var(--teacher-radius, 14px);
  background: var(--teacher-surface, var(--surface-strong));
  color: inherit;
  text-align: start;
  cursor: pointer;
}
.widgets-settings__gallery-card:hover {
  background: var(--teacher-surface-hover, var(--teacher-surface));
}
.widgets-settings__gallery-card:focus-visible {
  outline: 2px solid var(--teacher-accent, var(--accent));
  outline-offset: 2px;
}
.widgets-settings__gallery-copy {
  display: grid;
  gap: 3px;
  min-width: 0;
}
.widgets-settings__gallery-copy strong {
  font-size: 14px;
  font-weight: 650;
}
.widgets-settings__gallery-copy span {
  color: var(--teacher-text-soft, var(--text-muted));
  font-size: 13px;
  line-height: 1.35;
}
.widgets-settings__privacy {
  border: 1px solid var(--teacher-line, var(--border));
  border-radius: var(--teacher-radius, 14px);
  background: transparent;
  padding: 0 14px;
}
.widgets-settings__privacy summary {
  cursor: pointer;
  padding: 12px 0;
  font-size: 14px;
  font-weight: 650;
}
.widgets-settings__privacy summary:focus-visible {
  outline: 2px solid var(--teacher-accent, var(--accent));
  outline-offset: 2px;
}
.widgets-settings__pref {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 10px 0;
  border-top: 1px solid var(--teacher-line, var(--border));
}
.widgets-settings__pref p {
  margin: 0;
  font-size: 14px;
  line-height: 1.4;
}
.widgets-settings__devices {
  display: grid;
  gap: 6px;
  padding: 12px 0 14px;
  border-top: 1px solid var(--teacher-line, var(--border));
}
.widgets-settings__devices p,
.widgets-settings__devices-empty {
  margin: 0;
  color: var(--teacher-text-soft, var(--text-muted));
  font-size: 13px;
}
.widgets-settings__device-list {
  list-style: none;
  margin: 4px 0 0;
  padding: 0;
  display: grid;
  gap: 8px;
}
.widgets-settings__device-list li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  font-size: 14px;
}
.widgets-settings__setup-hint {
  margin: 0 0 12px;
  color: var(--teacher-text-soft, var(--text-muted));
  font-size: 14px;
}
.widgets-settings__devices-switch {
  margin-bottom: 12px;
  flex-wrap: wrap;
}
.widgets-settings__steps {
  margin: 0;
  padding-inline-start: 1.15rem;
  display: grid;
  gap: 8px;
  font-size: 14px;
}
@media (max-width: 760px) {
  .widgets-settings__feature,
  .widgets-settings__gallery {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
