<template>
  <div
    v-if="featuresEnabled"
    class="user-dashboard teacher-dashboard"
    data-platform-shell="parent"
    :data-parent-nav="navCompact ? 'compact' : 'expanded'"
    :data-keyboard="keyboardOpen ? 'open' : 'closed'"
    tabindex="-1"
  >
    <div class="container-fluid user-dashboard__shell teacher-dashboard__shell">
      <div v-if="loading && !shell" class="teacher-skeletons" role="status" aria-live="polite">
        <div v-for="n in 4" :key="n" class="teacher-skeleton"></div>
        <span class="visually-hidden">{{ t('parent.loading') }}</span>
      </div>

      <NetworkFallback
        v-else-if="error && !shell"
        class="user-dashboard__error"
        page
        :auto-retry-on-reconnect="false"
        home-href="/"
        @retry="loadShell"
      />

      <template v-else>
        <div class="teacher-dashboard__layout">
          <div id="parent-sidebar-nav" class="parent-sidebar">
            <button
              v-if="navIsTablet"
              type="button"
              class="parent-nav-collapse"
              :aria-expanded="navCompact ? 'false' : 'true'"
              aria-controls="parent-sidebar-nav"
              :aria-label="t(navCompact ? 'parent.nav_expand' : 'parent.nav_collapse')"
              @click="toggleNavCompact"
            >
              <i :class="navCompact ? 'bi bi-layout-sidebar' : 'bi bi-layout-sidebar-inset'" aria-hidden="true"></i>
            </button>
            <TeacherNav
              variant="desktop"
              :items="PARENT_NAV"
              :badges="navBadges"
              :active-view="navView"
              :show-account="false"
              neutral-counts
              count-label-key="parent.nav_badge"
              storage-key="mutqin.parent.moreNavExpanded"
              nav-label-key="parent.nav_label"
              settings-label-key="parent.nav_profile"
              style="--dash-delay: 40ms"
              @select="openPrimaryView"
            />
          </div>

          <div class="teacher-dashboard__main dash-reveal" style="--dash-delay: 80ms">
            <ParentChildContextBar
              v-if="showChildContext"
              :children="children"
              :selected-id="selectedChildId"
              :allow-all="childSelectorAllowsAll"
              @select="selectChild"
            />
            <div :key="view" class="teacher-view-stage">
              <ParentFamilyOverview
                v-if="view === 'overview'"
                :first-name="firstName"
                :children="children"
                :selected-child-id="selectedChildId"
                @open-child="openChild"
                @open-children="openView('children')"
                @open-learning="(id, assignmentId) => openLearning(id, assignmentId)"
                @open-messages="openMessages"
                @open-settings="openView('settings')"
              />
              <ParentFamilyChildren
                v-else-if="view === 'children'"
                :children="children"
                :homework="shell?.homework || []"
                :activity="visibleActivity"
                :loading="loading && !shell"
                @open-learning="(id, assignmentId) => openLearning(id, assignmentId)"
                @open-progress="(id, attemptId) => openProgress(id, attemptId)"
                @open-profile="openProfile"
                @open-messages="openMessages"
                @open-settings="openView('settings')"
              />
              <ParentChildMessages
                v-else-if="view === 'child-messages'"
                :children="children"
                :feedback="visibleFeedback"
                :child-id="selectedChildId"
                :parent-name="shell?.parent?.name || auth.name"
                :shared="messagesShared"
                @back="openView('children')"
                @open-learning="(id, assignmentId) => openLearning(id, assignmentId)"
                @unread-change="messageUnread = $event"
              />
              <ParentChildProfile
                v-else-if="view === 'child'"
                :profile="childProfile"
                :loading="profileLoading"
                :error="profileError"
                @reload="loadChildProfile"
                @back="openView('children')"
                @open-learning="(id, assignmentId) => openLearning(id || selectedChildId, assignmentId)"
                @open-progress="(id, attemptId) => openProgress(id ?? selectedChildId, attemptId)"
              />
              <ParentFamilyLearning
                v-else-if="view === 'learning'"
                :children="children"
                :rows="learningRows"
                :selected-id="selectedChildId"
                :focus-assignment-id="focusAssignmentId"
                :shared="assignmentsShared"
                :loading="learningLoading"
                :error="learningError"
                :truncated="learningTruncated"
                :filters="learningFilters"
                @select-child="selectChild"
                @filter="updateLearningFilters"
                @reload="loadLearningDetail"
                @focus-cleared="focusAssignmentId = null"
                @supervision-updated="patchLearningRow"
                @feedback-seen-updated="patchFeedbackSeen"
              />
              <ParentFamilyProgress
                v-else-if="view === 'progress'"
                :children="children"
                :selected-id="selectedChildId"
                :child-id="progressChildId"
                :shared="progressShared"
                :payload="progressPayload"
                :window="progressWindow"
                :loading="progressLoading"
                :error="progressError"
                :attendance="attendancePayload"
                :attendance-loading="attendanceLoading"
                :attendance-error="attendanceError"
                :attendance-shared="attendanceShared"
                :focus-attempt-id="progressFocusAttemptId"
                @window="setProgressWindow"
                @reload="reloadProgressAndAttendance"
                @open-learning="(id, assignmentId) => openLearning(id, assignmentId)"
                @open-messages="openMessages"
                @open-reports="openReports"
              />
              <ParentFamilyMore
                v-else-if="view === 'more'"
                :children-count="children.length"
                :attention-count="shell?.summary?.needs_attention || 0"
                @open="openView"
              />
              <ParentFamilyReports
                v-else-if="view === 'reports'"
                :children="children"
                :selected-id="selectedChildId"
                @select-child="selectChild"
              />
              <ParentFamilyMessages
                v-else-if="view === 'messages'"
                  :children="children"
                  :feedback="visibleFeedback"
                  :selected-id="selectedChildId"
                  :parent-name="shell?.parent?.name || auth.name"
                  :shared="messagesShared"
                  @select-child="selectChild"
                  @open-learning="(id, assignmentId) => openLearning(id, assignmentId)"
                  @unread-change="messageUnread = $event"
              />
              <ParentFamilySettings
                v-else-if="view === 'profile'"
                :logout-url="auth.logout_url || '/sign-out'"
                :parent-name="shell?.parent?.name || auth.name"
                :email="shell?.parent?.email || auth.email"
                :email-verified="auth.email_verified !== false"
                :profile-url="auth.profile_url || ''"
                :locale="auth.locale || 'en'"
                :theme="auth.theme || ''"
                :csrf-token="auth.csrf_token || ''"
                :children-count="children.length"
                :connection-links="connectionLinks"
                :invite-token="inviteToken"
                :link-code="linkCode"
                :acting="acting"
                :notice="actionNotice"
                :error="actionError"
                @open-children="openView('children')"
                @accept-invite="acceptInvite"
                @reject-invite="rejectInvite"
                @create-code="createCode"
                @update:invite-token="inviteToken = $event"
                @profile-updated="loadShell"
              />
            </div>
          </div>
        </div>

        <TeacherNav
          variant="mobile"
          :items="PARENT_MOBILE_NAV"
          :badges="navBadges"
          :active-view="mobileNavView"
          :show-account="false"
          neutral-counts
          count-label-key="parent.nav_badge"
          storage-key="mutqin.parent.moreNavExpanded"
          nav-label-key="parent.nav_label"
          settings-label-key="parent.nav_profile"
          @select="openPrimaryView"
        />
      </template>
    </div>
  </div>
</template>

<script>
import axios from 'axios'
import { leaveForPlatform } from '../scripts/platform/roleSession'
import { startVisiblePoll } from '../scripts/teacher/pollWhenVisible'
import { resetLearningFilters, sortLearningRows } from '../scripts/parent/familyLearning'
import TeacherNav from '../components/teacher/TeacherNav.vue'
import NetworkFallback from '../components/NetworkFallback.vue'
import ParentFamilyOverview from '../components/parent/ParentFamilyOverview.vue'
import ParentFamilyChildren from '../components/parent/ParentFamilyChildren.vue'
import ParentFamilyLearning from '../components/parent/ParentFamilyLearning.vue'
import ParentFamilyProgress from '../components/parent/ParentFamilyProgress.vue'
import ParentFamilyMessages from '../components/parent/ParentFamilyMessages.vue'
import ParentFamilySettings from '../components/parent/ParentFamilySettings.vue'
import ParentChildProfile from '../components/parent/ParentChildProfile.vue'
import ParentFamilyReports from '../components/parent/ParentFamilyReports.vue'
import ParentFamilyMore from '../components/parent/ParentFamilyMore.vue'
import ParentChildMessages from '../components/parent/ParentChildMessages.vue'
import ParentChildContextBar from '../components/parent/ParentChildContextBar.vue'
import {
  PARENT_MOBILE_NAV,
  PARENT_NAV,
  PARENT_SIDEBAR_COLLAPSED_KEY,
  PARENT_VIEWS,
  normalizeParentView,
  parentChildSelectorAllowsAll,
  parentMobileNavActiveView,
  parentNavActiveView,
  parentShowsChildSelector,
  readStoredParentChildId,
  writeStoredParentChildId,
} from '../scripts/parent/constants'
import { i18nMixin } from '../mixins/i18nMixin'
import { createResourceCache, DEFAULT_PARENT_DETAIL_TTL_MS } from '../scripts/navigation/resourceCache.js'

export default {
  name: 'ParentDashboard',
  components: {
    TeacherNav,
    NetworkFallback,
    ParentFamilyOverview,
    ParentFamilyChildren,
    ParentFamilyLearning,
    ParentFamilyProgress,
    ParentFamilyMessages,
    ParentFamilySettings,
    ParentChildProfile,
    ParentFamilyReports,
    ParentFamilyMore,
    ParentChildMessages,
    ParentChildContextBar,
  },
  mixins: [i18nMixin],
  props: {
    auth: { type: Object, required: true },
  },
  data() {
    return {
      PARENT_NAV,
      PARENT_MOBILE_NAV,
      view: 'overview',
      navCompact: false,
      navIsTablet: false,
      keyboardOpen: false,
      selectedChildId: null,
      loading: true,
      error: false,
      shell: null,
      acting: false,
      actionNotice: '',
      actionError: '',
      inviteToken: '',
      linkCode: '',
      learningFilters: { activity: null, status: 'all', from: '', to: '' },
      learningRows: [],
      learningLoading: false,
      learningError: false,
      progressWindow: 'week',
      progressPayload: null,
      progressLoading: false,
      progressError: false,
      childProfile: null,
      profileLoading: false,
      profileError: false,
      messageUnread: null,
      summaryPeriod: 'week',
      learningTruncated: false,
      focusAssignmentId: null,
      progressFocusAttemptId: null,
      attendancePayload: null,
      attendanceLoading: false,
      attendanceError: false,
      learningRequestId: 0,
      progressRequestId: 0,
      profileRequestId: 0,
      detailNavCache: null,
    }
  },
  created() {
    this.detailNavCache = createResourceCache(DEFAULT_PARENT_DETAIL_TTL_MS)
  },
  computed: {
    featuresEnabled() {
      return Boolean(this.auth?.parent_features_enabled)
    },
    firstName() {
      const name = String(this.shell?.parent?.name || this.auth?.name || '').trim()
      return name.split(/\s+/)[0] || name || 'Parent'
    },
    children() {
      return Array.isArray(this.shell?.children) ? this.shell.children : []
    },
    connectionLinks() {
      return Array.isArray(this.shell?.connection_links) ? this.shell.connection_links : []
    },
    visibleChildren() {
      if (!this.selectedChildId) return this.children
      return this.children.filter((child) => child.id === this.selectedChildId)
    },
    visibleHomework() {
      const rows = Array.isArray(this.shell?.homework) ? this.shell.homework : []
      if (!this.selectedChildId) return rows
      return rows.filter((row) => row.child_id === this.selectedChildId)
    },
    visibleActivity() {
      const rows = Array.isArray(this.shell?.activity) ? this.shell.activity : []
      if (!this.selectedChildId) return rows
      return rows.filter((row) => row.child_id === this.selectedChildId)
    },
    visibleFeedback() {
      const rows = Array.isArray(this.shell?.feedback) ? this.shell.feedback : []
      if (!this.selectedChildId) return rows
      return rows.filter((row) => row.child_id === this.selectedChildId)
    },
    visibleSummary() {
      const summary = this.shell?.summary || {}
      if (!this.selectedChildId) return summary
      const child = this.visibleChildren[0]
      const assignments = child?.assignments
      return {
        ...summary,
        children: this.visibleChildren.length,
        active_assignments: assignments?.active ?? 0,
        completed_assignments: assignments?.completed ?? 0,
        needs_attention: assignments?.needs_attention ?? 0,
        assignments_shared: Boolean(child?.permissions?.assignments),
        progress_shared: Boolean(child?.permissions?.progress),
        messages_shared: Boolean(child?.permissions?.messages),
      }
    },
    assignmentsShared() {
      if (this.selectedChildId) return Boolean(this.visibleChildren[0]?.permissions?.assignments)
      return Boolean(this.shell?.summary?.assignments_shared)
    },
    messagesShared() {
      if (this.selectedChildId) return Boolean(this.visibleChildren[0]?.permissions?.messages)
      return Boolean(this.shell?.summary?.messages_shared)
    },
    navBadges() {
      const count = this.selectedChildId
        ? Number(this.visibleSummary.needs_attention || 0)
        : Number(this.shell?.summary?.needs_attention || 0)
      const unread = this.messageUnread === null
        ? Number(this.shell?.summary?.message_unread || 0)
        : this.messageUnread
      const badges = {}
      if (count > 0) badges.learning = count
      if (unread > 0) badges.messages = unread
      return badges
    },
    childSelectorAllowsAll() {
      return parentChildSelectorAllowsAll(this.view)
    },
    showChildContext() {
      return this.children.length > 0 && parentShowsChildSelector(this.view)
    },
    parentUserId() {
      return Number(this.shell?.parent?.id || this.auth?.id || 0)
    },
    attendanceShared() {
      const child = this.progressChildId ? this.children.find((row) => row.id === this.progressChildId) : null
      return Boolean(child?.permissions?.attendance)
    },
    progressShared() {
      const child = this.selectedChildId ? this.visibleChildren[0] : null
      return child ? Boolean(child.permissions?.progress) : this.children.some((row) => row.permissions?.progress)
    },
    progressChildId() {
      return this.selectedChildId || null
    },
    detailChildIds() {
      if (this.selectedChildId) return [this.selectedChildId]
      return this.children.filter((child) => child.permissions?.assignments).map((child) => child.id)
    },
    navView() {
      return parentNavActiveView(this.view)
    },
    mobileNavView() {
      return parentMobileNavActiveView(this.view)
    },
  },
  watch: {
    view(next) {
      if (next === 'learning') this.loadLearningDetail()
      if (next === 'progress') this.reloadProgressAndAttendance()
      if (next === 'child') this.loadChildProfile()
      if (next === 'progress' && !this.selectedChildId && this.children.length === 1) {
        this.selectedChildId = this.children[0].id
        this.persistChildSelection()
        this.syncUrl()
      }
      if (next === 'progress' && this.children.length > 1 && !parentChildSelectorAllowsAll(next) && !this.selectedChildId) {
        const stored = readStoredParentChildId(this.parentUserId)
        if (stored > 0 && this.children.some((child) => child.id === stored)) {
          this.selectedChildId = stored
          this.persistChildSelection()
          this.syncUrl()
        }
      }
    },
    selectedChildId() {
      if (this.view === 'learning') this.loadLearningDetail()
      if (this.view === 'progress') this.reloadProgressAndAttendance()
      if (this.view === 'child') this.loadChildProfile()
      this.persistChildSelection()
      this.syncUrl()
    },
  },
  mounted() {
    const pathMatch = window.location.pathname.match(/\/guardian\/children\/(\d+)\/messages\/?$/)
    if (pathMatch) {
      this.selectedChildId = Number(pathMatch[1])
      this.view = 'child-messages'
    } else if (/\/parent\/(?:settings|profile)\/?$/.test(window.location.pathname)) {
      this.view = 'profile'
    } else if (/\/parent\/children\/?$/.test(window.location.pathname)) {
      this.view = 'children'
    } else {
      const params = new URLSearchParams(window.location.search)
      const view = params.get('view')
      if (view) this.view = normalizeParentView(view)
      const child = Number(params.get('child') || 0)
      if (child > 0) this.selectedChildId = child
      else {
        const stored = readStoredParentChildId(this.auth?.id)
        if (stored > 0) this.selectedChildId = stored
      }
    }
    this.loadShell().then(() => {
      this.ensureChildSelection()
    })
    this.bindParentShell()
    this.stopLiveRefresh = startVisiblePoll(() => {
      if (this.acting) return
      this.loadShell({ quiet: true })
    }, 15000)
  },
  beforeUnmount() {
    this.stopLiveRefresh?.()
    this.stopLiveRefresh = null
    this.unbindParentShell()
  },
  methods: {
    bindParentShell() {
      leaveForPlatform('parent')
      this._parentAxiosId = axios.interceptors.request.use((config) => {
        const url = String(config.url || '')
        const apiUrl = String(this.auth?.api_url || '')
        if ((apiUrl && url.startsWith(apiUrl)) || url.includes('/api/parent')) {
          config.headers = config.headers || {}
          config.headers['X-Mutqin-Platform'] = 'parent'
        }
        return config
      })
      this.syncNavLayout()
      if (typeof window.matchMedia === 'function') {
        this._navMedia = window.matchMedia('(min-width: 768px) and (max-width: 1199.98px)')
        this._onNavMedia = () => this.syncNavLayout()
        this._navMedia.addEventListener?.('change', this._onNavMedia)
      }
      const viewport = window.visualViewport
      if (viewport && this.$el?.style) {
        this._onKeyboard = () => {
          const inset = Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop)
          this.$el.style.setProperty('--parent-keyboard-inset', `${Math.round(inset)}px`)
          this.keyboardOpen = inset > 80
        }
        viewport.addEventListener('resize', this._onKeyboard)
        viewport.addEventListener('scroll', this._onKeyboard)
        this._onKeyboard()
      }
    },
    unbindParentShell() {
      if (this._parentAxiosId != null) {
        axios.interceptors.request.eject(this._parentAxiosId)
        this._parentAxiosId = null
      }
      this._navMedia?.removeEventListener?.('change', this._onNavMedia)
      const viewport = window.visualViewport
      if (viewport && this._onKeyboard) {
        viewport.removeEventListener('resize', this._onKeyboard)
        viewport.removeEventListener('scroll', this._onKeyboard)
      }
    },
    syncNavLayout() {
      const tablet = this._navMedia ? this._navMedia.matches : false
      this.navIsTablet = tablet
      this.navCompact = tablet ? this.readNavCollapsed() : false
    },
    readNavCollapsed() {
      try {
        const value = window.localStorage.getItem(PARENT_SIDEBAR_COLLAPSED_KEY)
        if (value === '0' || value === 'false') return false
        return true
      } catch {
        return true
      }
    },
    toggleNavCompact() {
      this.navCompact = !this.navCompact
      try {
        window.localStorage.setItem(PARENT_SIDEBAR_COLLAPSED_KEY, this.navCompact ? '1' : '0')
      } catch {
        /* Storage is optional. */
      }
    },
    openPrimaryView(id) {
      this.openView(id)
    },
    openView(id) {
      const next = normalizeParentView(id)
      if (next !== 'learning') this.focusAssignmentId = null
      if (next === 'progress' && !this.selectedChildId && this.children.length === 1) {
        this.selectedChildId = this.children[0].id
      }
      this.view = next
      this.syncUrl()
    },
    selectChild(id) {
      this.selectedChildId = id || null
      this.persistChildSelection()
      this.syncUrl()
    },
    ensureChildSelection() {
      if (this.selectedChildId && !this.children.some((child) => child.id === this.selectedChildId)) {
        this.selectedChildId = null
      }
      if (this.children.length === 1) {
        this.selectedChildId = this.children[0].id
      }
      this.persistChildSelection()
      this.syncUrl()
    },
    persistChildSelection() {
      writeStoredParentChildId(this.parentUserId || this.auth?.id, this.selectedChildId)
    },
    reloadProgressAndAttendance() {
      this.loadProgressDetail({ force: true })
    },
    openChild(id) {
      this.selectedChildId = id
      this.openView('child')
    },
    openLearning(id, assignmentId = null) {
      const childId = id
        || this.selectedChildId
        || (this.children.length === 1 ? this.children[0].id : null)
      if (childId) this.selectedChildId = childId
      const focusId = assignmentId ? Number(assignmentId) : null
      this.learningFilters = resetLearningFilters()
      this.focusAssignmentId = focusId
      const alreadyLearning = this.view === 'learning'
      this.openView('learning')
      this.persistChildSelection()
      if (alreadyLearning) this.loadLearningDetail()
    },
    openProgress(id) {
      this.openReports(id)
    },
    openMessages(id) {
      this.selectedChildId = id
      this.openView('messages')
    },
    openParentNotice(item) {
      const href = String(item?.href || '').trim()
      const childId = Number(item?.child_id || 0)
      if (childId > 0) this.selectedChildId = childId
      if (!href) {
        if (item?.type?.includes('message')) this.openView('messages')
        else if (item?.type?.includes('attendance')) this.openReports(childId || this.selectedChildId)
        else this.openView('learning')
        return
      }
      if (!href.startsWith('/parent')) {
        window.location.assign(href)
        return
      }
      try {
        const url = new URL(href, window.location.origin)
        const view = url.searchParams.get('view')
        const child = Number(url.searchParams.get('child') || childId || 0)
        if (child > 0) this.selectedChildId = child
        const assignment = url.searchParams.get('assignment') || url.searchParams.get('assignment_recipient')
        if (view === 'learning' || assignment) {
          this.openLearning(child || this.selectedChildId, assignment)
          return
        }
        if (view === 'messages') {
          this.openMessages(child || null)
          return
        }
        if (view === 'progress' || item?.type === 'parent_attendance') {
          this.openReports(child || this.selectedChildId)
          return
        }
        if (view === 'reports') {
          this.openReports(child || null)
          return
        }
        if (view) this.openView(normalizeParentView(view))
      } catch (_) {
        window.location.assign(href)
      }
    },
    openReports(id) {
      this.selectedChildId = id || this.selectedChildId || (this.children.length === 1 ? this.children[0].id : null)
      this.openView('reports')
    },
    openProfile(id) {
      this.selectedChildId = id
      this.openView('child')
    },
    updateLearningFilters(filters) {
      this.learningFilters = filters
      this.loadLearningDetail()
    },
    setProgressWindow(window) {
      this.progressWindow = window
      this.loadProgressDetail()
    },
    learningDetailCacheKey() {
      const filterKey = JSON.stringify(this.learningFilters || {})
      return this.detailNavCache.stableKey(['learning', this.detailChildIds.join(','), filterKey])
    },
    async loadLearningDetail(options = {}) {
      const ids = this.detailChildIds
      if (!ids.length || this.view !== 'learning') return
      const force = options.force === true
      const quiet = options.quiet === true
      const cacheKey = this.learningDetailCacheKey()
      if (!force && !quiet) {
        const cached = this.detailNavCache.read(cacheKey)
        if (cached) {
          this.learningRows = cached.rows
          this.learningTruncated = cached.truncated
          return
        }
      }
      const requestId = ++this.learningRequestId
      const hasRows = this.learningRows.length > 0
      if (!(quiet && hasRows)) this.learningLoading = true
      if (!quiet) this.learningError = false
      const params = {
        activity: this.learningFilters.activity || undefined,
        status: this.learningFilters.status,
        from: this.learningFilters.from || undefined,
        to: this.learningFilters.to || undefined,
      }
      try {
        const chunks = await Promise.all(ids.map(async (id) => {
          const { data } = await axios.get(`${this.auth.api_url}/children/${id}/assignments`, {
            params,
            headers: { Accept: 'application/json' },
          })
          return {
            assignments: data.assignments || [],
            truncated: Boolean(data.truncated),
          }
        }))
        if (requestId !== this.learningRequestId) return
        const rows = sortLearningRows(chunks.flatMap((chunk) => chunk.assignments))
        const truncated = chunks.some((chunk) => chunk.truncated)
        this.learningRows = rows
        this.learningTruncated = truncated
        this.learningError = false
        this.detailNavCache.write(cacheKey, { rows, truncated })
        if (this.focusAssignmentId) {
          const match = this.learningRows.find((row) => Number(row.id) === Number(this.focusAssignmentId))
          if (!match) this.focusAssignmentId = null
        }
      } catch {
        if (requestId !== this.learningRequestId) return
        if (quiet && hasRows) return
        this.learningError = true
        this.learningRows = []
      } finally {
        if (requestId === this.learningRequestId) this.learningLoading = false
      }
    },
    patchLearningRow(row) {
      if (!row?.id) return
      const index = this.learningRows.findIndex((item) => Number(item.id) === Number(row.id))
      if (index < 0) return
      const next = [...this.learningRows]
      next[index] = { ...next[index], ...row }
      this.learningRows = next
      this.detailNavCache?.invalidate('learning')
    },
    patchFeedbackSeen(payload) {
      if (!payload?.id || !this.shell) return
      const feedback = Array.isArray(this.shell.feedback) ? [...this.shell.feedback] : []
      const index = feedback.findIndex((row) => Number(row.id) === Number(payload.id))
      if (index >= 0) {
        feedback[index] = {
          ...feedback[index],
          seen: true,
          seen_at: payload.seen_at,
          unread: false,
        }
      }
      const summary = { ...(this.shell.summary || {}) }
      if (payload.unread_was !== false) {
        summary.unread_feedback_count = Math.max(0, Number(summary.unread_feedback_count || 0) - 1)
        summary.unread_total = Math.max(0, Number(summary.unread_total || 0) - 1)
      }
      this.shell = { ...this.shell, feedback, summary }
      if (payload.recipient_id) {
        const learningIndex = this.learningRows.findIndex((item) => Number(item.id) === Number(payload.recipient_id))
        if (learningIndex >= 0) {
          const published = this.learningRows[learningIndex].published_feedback || {}
          this.patchLearningRow({
            id: payload.recipient_id,
            published_feedback: {
              ...published,
              id: payload.id,
              seen: true,
              seen_at: payload.seen_at,
            },
          })
        }
      }
    },
    async loadAttendanceDetail() {
      const id = this.progressChildId
      if (!id || this.view !== 'progress') return
      if (!this.attendanceShared) {
        this.attendancePayload = null
        this.attendanceError = false
        return
      }
      this.attendanceLoading = true
      this.attendanceError = false
      try {
        const bounds = this.progressPayload || {}
        const { data } = await axios.get(`${this.auth.api_url}/children/${id}/attendance`, {
          params: {
            from: bounds.from ? String(bounds.from).slice(0, 10) : undefined,
            to: bounds.to ? String(bounds.to).slice(0, 10) : undefined,
          },
          headers: { Accept: 'application/json' },
        })
        this.attendancePayload = data
      } catch {
        this.attendanceError = true
        this.attendancePayload = null
      } finally {
        this.attendanceLoading = false
      }
    },
    async loadProgressDetail(options = {}) {
      const id = this.progressChildId
      if (!id || this.view !== 'progress') return
      const force = options.force === true
      const quiet = options.quiet === true
      const cacheKey = this.detailNavCache.stableKey(['progress', id, this.progressWindow])
      if (!force && !quiet) {
        const cached = this.detailNavCache.read(cacheKey)
        if (cached) {
          this.progressPayload = cached
          if (this.attendanceShared) this.loadAttendanceDetail()
          return
        }
      }
      const requestId = ++this.progressRequestId
      const hasPayload = Boolean(this.progressPayload)
      if (!(quiet && hasPayload)) this.progressLoading = true
      if (!quiet) this.progressError = false
      try {
        const { data } = await axios.get(`${this.auth.api_url}/children/${id}/progress`, {
          params: { window: this.progressWindow },
          headers: { Accept: 'application/json' },
        })
        if (requestId !== this.progressRequestId) return
        this.progressPayload = data
        this.progressError = false
        this.detailNavCache.write(cacheKey, data)
        if (this.attendanceShared && !quiet) this.loadAttendanceDetail()
      } catch {
        if (requestId !== this.progressRequestId) return
        if (quiet && hasPayload) return
        this.progressError = true
        this.progressPayload = null
      } finally {
        if (requestId === this.progressRequestId) this.progressLoading = false
      }
    },
    async loadChildProfile(options = {}) {
      const id = this.selectedChildId
      if (!id || this.view !== 'child') return
      const force = options.force === true
      const quiet = options.quiet === true
      const cacheKey = this.detailNavCache.stableKey(['profile', id])
      if (!force && !quiet) {
        const cached = this.detailNavCache.read(cacheKey)
        if (cached) {
          this.childProfile = cached
          return
        }
      }
      const requestId = ++this.profileRequestId
      const hasProfile = Boolean(this.childProfile)
      if (!(quiet && hasProfile)) this.profileLoading = true
      if (!quiet) this.profileError = false
      try {
        const { data } = await axios.get(`${this.auth.api_url}/children/${id}/profile`, {
          headers: { Accept: 'application/json' },
        })
        if (requestId !== this.profileRequestId) return
        this.childProfile = data
        this.profileError = false
        this.detailNavCache.write(cacheKey, data)
      } catch {
        if (requestId !== this.profileRequestId) return
        if (quiet && hasProfile) return
        this.profileError = true
        this.childProfile = null
      } finally {
        if (requestId === this.profileRequestId) this.profileLoading = false
      }
    },
    syncUrl() {
      if (this.view === 'child-messages' && this.selectedChildId) {
        const path = `/guardian/children/${this.selectedChildId}/messages`
        window.history.replaceState({}, '', path)
        return
      }
      if (this.view === 'profile' || this.view === 'settings') {
        const path = window.location.pathname
        const keepSettings = /\/parent\/settings\/?$/.test(path)
        window.history.replaceState({}, '', keepSettings ? '/parent/settings' : '/parent/profile')
        return
      }
      if (this.view === 'children' && !this.selectedChildId) {
        window.history.replaceState({}, '', '/parent/children')
        return
      }
      const url = new URL(window.location.origin + '/parent')
      if (this.view !== 'overview') url.searchParams.set('view', this.view)
      else url.searchParams.delete('view')
      if (this.selectedChildId && this.view !== 'child-messages') url.searchParams.set('child', String(this.selectedChildId))
      else url.searchParams.delete('child')
      window.history.replaceState({}, '', url)
    },
    async acceptInvite() {
      await this.postInvite('accept', 'parent.invite_accepted')
    },
    async rejectInvite() {
      await this.postInvite('reject', 'parent.invite_rejected')
    },
    async postInvite(action, noticeKey) {
      this.acting = true
      this.actionNotice = ''
      this.actionError = ''
      try {
        await axios.post(`${this.auth.api_url}/invitations/${action}`, { token: this.inviteToken })
        this.inviteToken = ''
        this.actionNotice = this.t(noticeKey)
        await this.loadShell()
      } catch (error) {
        this.actionError = error?.response?.data?.errors?.token?.[0] || this.t('parent.invite_failed')
      } finally {
        this.acting = false
      }
    },
    async createCode() {
      this.acting = true
      this.actionNotice = ''
      this.actionError = ''
      try {
        const { data } = await axios.post(`${this.auth.api_url}/link-codes`)
        this.linkCode = data.code || ''
        this.actionNotice = this.t('parent.code_once')
      } catch (error) {
        this.actionError = error?.response?.data?.errors?.code?.[0] || this.t('parent.code_failed')
      } finally {
        this.acting = false
      }
    },
    async loadShell(options = {}) {
      const quiet = options.quiet === true
      if (!quiet) {
        this.loading = this.shell === null
        this.error = false
      }
      try {
        const { data } = await axios.get(`${this.auth.api_url}/shell`, {
          headers: { Accept: 'application/json' },
          params: { period: this.summaryPeriod || 'week' },
        })
        this.detailNavCache?.invalidate()
        this.shell = data
        this.error = false
        this.messageUnread = null
        this.ensureChildSelection()
        if (this.view === 'learning') this.loadLearningDetail({ force: true, quiet })
        if (this.view === 'progress') this.loadProgressDetail({ force: true, quiet })
        if (this.view === 'child') this.loadChildProfile({ force: true, quiet })
      } catch {
        if (!quiet || !this.shell) this.error = true
      } finally {
        this.loading = false
      }
    },
  },
}
</script>
