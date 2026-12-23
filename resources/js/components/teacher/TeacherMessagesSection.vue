<template>
  <section
    class="teacher-stack teacher-messages-desk"
    :class="{ 'teacher-messages-desk--focused': mobileShell && threadOpen, 'teacher-messages-desk--modal': mobileShell && threadOpen }"
    :style="mobileShell && threadOpen ? viewportStyle : undefined"
  >
    <header v-if="!(mobileShell && threadOpen)" class="teacher-page-header teacher-page-header--actions" data-tour="teacher-messages">
      <div>
        <h1 class="teacher-page-header__title">{{ t('teacher.messages') }}<BetaTeacherTip section="messages" /></h1>
      </div>
      <div class="teacher-page-header__aside d-flex flex-wrap align-items-center gap-2">
        <span v-if="!mobileShell && !(loading && !students.length)" class="teacher-page-count">{{ students.length }} {{ t('teacher.kpi_students') }}</span>
      </div>
    </header>

    <div v-if="!(mobileShell && threadOpen)" class="teacher-toolbar teacher-toolbar--filters teacher-toolbar--notion teacher-messages-toolbar d-flex flex-wrap align-items-center gap-2">
      <label v-if="activeTab === 'students'" class="input-group teacher-search teacher-search--compact teacher-messages-toolbar__search flex-grow-1">
        <span class="visually-hidden">{{ t('teacher.student_search_placeholder') }}</span>
        <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
        <input
          v-model="studentQuery"
          class="form-control"
          type="search"
          :placeholder="t('teacher.student_search_placeholder')"
          autocomplete="off"
          @input="onStudentQueryInput"
        >
      </label>
      <div
        class="teacher-task-filter-shell teacher-messages-toolbar__segments"
        :class="{ 'teacher-messages-toolbar__tabs--solo': activeTab === 'parents' }"
      >
        <div class="btn-group btn-group-sm teacher-task-filters flex-wrap" role="tablist" :aria-label="t('teacher.messages')">
          <button
            type="button"
            role="tab"
            class="btn btn-outline-secondary btn-sm"
            :class="{ 'is-active': activeTab === 'students' }"
            :aria-selected="activeTab === 'students' ? 'true' : 'false'"
            @click="openStudentsTab"
          >
            {{ t('teacher.messages_tab_students') }}
            <span v-if="studentUnreadTotal" class="teacher-task-filter__count">{{ studentUnreadTotal }}</span>
          </button>
          <button
            v-if="!teacherBeta"
            type="button"
            role="tab"
            class="btn btn-outline-secondary btn-sm"
            :class="{ 'is-active': activeTab === 'parents' }"
            :aria-selected="activeTab === 'parents' ? 'true' : 'false'"
            @click="openParentsTab"
          >
            {{ t('teacher.messages_tab_parents') }}
            <span v-if="parentUnreadTotal" class="teacher-task-filter__count">{{ parentUnreadTotal }}</span>
          </button>
        </div>
      </div>
    </div>
    <p v-if="!mobileShell && activeTab === 'parents'" class="teacher-messages-desk__hint">{{ messagesDeskHint }}</p>

    <TeacherSectionPane v-if="loading && !students.length" flat>
      <div class="teacher-skeletons teacher-skeletons--loading" role="status" aria-live="polite" aria-busy="true">
        <p class="teacher-loading-inline teacher-workspace-skeleton__lead">
          <span class="app-status__spinner" aria-hidden="true"></span>
          <span>{{ t('teacher.loading') }}</span>
        </p>
        <div v-for="n in 4" :key="n" class="teacher-skeleton"></div>
      </div>
    </TeacherSectionPane>

    <div
      v-else
      class="teacher-messages-desk__workspace"
      data-mobile-ptr-root
      data-mobile-scroll-pane="teacher-messages"
      :class="{
        'is-detail-open': activeTab === 'students' ? Boolean(activeStudent) : Boolean(activeParent),
        'teacher-messages-desk__workspace--students': activeTab === 'students',
        'teacher-messages-desk__workspace--parents': activeTab === 'parents',
      }"
    >
      <aside class="teacher-messages-desk__inbox" :aria-label="inboxLabel">
        <TeacherEmpty
          v-if="activeTab === 'students' && !students.length"
          icon="bi bi-chat-dots"
          :title="t('teacher.direct_messages_empty_title')"
          :description="t('teacher.direct_messages_empty_desc')"
        />
        <template v-else-if="activeTab === 'students'">
          <TeacherEmpty
            v-if="!visibleStudents.length"
            inline
            variant="no-results"
            icon="bi bi-search"
            :message="t('teacher.student_no_results')"
          />
          <ul v-else class="teacher-activity-list teacher-messages-desk__list">
            <li v-for="student in visibleStudents" :key="student.id" :class="{ 'has-unread': studentUnread(student) }">
              <button
                type="button"
                class="teacher-activity-list__row"
                :aria-current="Number(activeStudentId) === Number(student.id) ? 'true' : null"
                @click="selectStudent(student)"
              >
                <ProfileAvatar
                  class="teacher-activity-list__avatar"
                  :name="student.name"
                  :avatar-url="student.avatar_url"
                  :initials="student.avatar_initials"
                  size="sm"
                />
                <span class="teacher-activity-list__copy">
                  <strong>{{ rosterDisplayName(student) }}</strong>
                  <small v-if="rosterSubtitle(student)">{{ rosterSubtitle(student) }}</small>
                </span>
                <span v-if="studentUnread(student)" class="teacher-pill is-flagged">{{ studentUnread(student) }}</span>
                <i v-else class="bi bi-chevron-right teacher-activity-list__action" aria-hidden="true"></i>
              </button>
            </li>
          </ul>
        </template>
        <template v-else>
          <p v-if="parentLoading" class="teacher-meta" role="status">{{ t('teacher.loading') }}</p>
          <TeacherFeedback v-else-if="parentLoadError" :message="parentLoadError" retry :busy="parentLoading" @retry="loadParentThreads" />
          <TeacherEmpty
            v-else-if="!parentThreads.length"
            icon="bi bi-people"
            :title="t('teacher.guardian_messages_empty_title')"
            :description="t('teacher.guardian_messages_empty_desc')"
          />
          <ul v-else class="teacher-activity-list teacher-messages-desk__list">
            <li v-for="row in parentThreads" :key="row.key" :class="{ 'has-unread': Number(row.unread || 0) > 0 }">
              <button
                type="button"
                class="teacher-activity-list__row"
                :aria-current="activeParentKey === row.key ? 'true' : null"
                @click="selectParent(row)"
              >
                <span class="teacher-activity-list__avatar" aria-hidden="true">{{ initials(row.parent_name) }}</span>
                <span class="teacher-activity-list__copy">
                  <strong>{{ row.parent_name }}</strong>
                  <small>{{ t('teacher.guardian_about', { student: row.student_name }) }}<template v-if="row.preview"> · {{ row.preview }}</template></small>
                </span>
                <span v-if="row.unread" class="teacher-pill is-flagged">{{ row.unread }}</span>
                <i v-else class="bi bi-chevron-right teacher-activity-list__action" aria-hidden="true"></i>
              </button>
            </li>
          </ul>
        </template>
      </aside>

      <div class="teacher-messages-desk__thread" role="tabpanel" :aria-label="threadLabel">
          <header
            v-if="mobileShell && (activeStudent || activeParent)"
            class="teacher-messages-desk__thread-head"
          >
            <button
              type="button"
              class="teacher-messages-desk__back"
              :aria-label="t('common.back')"
              :title="t('common.back')"
              @click="closeThread"
            >
              <i class="bi bi-arrow-left" aria-hidden="true"></i>
            </button>
            <div class="teacher-messages-desk__thread-copy">
              <h2 class="teacher-messages-desk__thread-title">
                {{ activeTab === 'students' ? (activeStudent?.name || '') : (activeParent?.parent_name || '') }}
              </h2>
              <p v-if="activeTab === 'parents' && activeParent?.student_name" class="teacher-messages-desk__thread-sub">
                {{ t('teacher.guardian_about', { student: activeParent.student_name }) }}
              </p>
            </div>
          </header>
          <button
            v-else-if="activeStudent || activeParent"
            type="button"
            class="teacher-messages-desk__back"
            :aria-label="t('common.back')"
            @click="closeThread"
          >
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>{{ t('common.back') }}</span>
          </button>
          <TeacherEmpty
            v-if="activeTab === 'students' && !activeStudent"
            inline
            icon="bi bi-chat-left-text"
            :message="t('teacher.messages_pick_student')"
          />
          <TeacherStudentProfileMessages
            v-else-if="activeTab === 'students' && activeStudent"
            :key="activeStudentId"
            :profile="activeStudentProfile"
            :format-when="formatWhen"
            :hide-title="mobileShell"
          />

          <TeacherEmpty
            v-else-if="activeTab === 'parents' && !activeParent"
            inline
            icon="bi bi-chat-left-text"
            :message="t('teacher.messages_parent_pick')"
          />
          <GuardianConversation
            v-else-if="activeTab === 'parents' && activeParent"
            :key="activeParentKey"
            :messages="parentMessages"
            viewer="teacher"
            :title="mobileShell ? '' : activeParent.parent_name"
            :subtitle="mobileShell ? '' : t('teacher.guardian_about', { student: activeParent.student_name })"
            :sending="parentSending"
            :error="parentSendError"
            :sent-token="parentSentToken"
            :has-earlier="parentHasEarlier"
            @send="sendParent"
            @load-earlier="loadEarlierParent"
          />
      </div>
    </div>
  </section>
</template>

<script>
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import { setModalScrollLock } from '../../utils/modalScrollLock'
import TeacherFeedback from './TeacherFeedback.vue'
import BetaTeacherTip from './BetaTeacherTip.vue'
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { learningApi } from '../../scripts/api/learning'
import { studentInitial } from '../../scripts/teacher/formatters'
import GuardianConversation from '../shared/GuardianConversation.vue'
import TeacherEmpty from './TeacherEmpty.vue'
import TeacherSectionPane from './TeacherSectionPane.vue'
import TeacherStudentProfileMessages from './profile/TeacherStudentProfileMessages.vue'
import {
  createStudentRosterNameContext,
  createStudentSearchDebouncer,
  studentMatchesQuery,
} from '../../scripts/teacher/studentDirectory'
import { registerMobileRefreshHandler } from '../../scripts/mobile/mobileRefreshHub'

export default {
  name: 'TeacherMessagesSection',
  components: { TeacherFeedback, BetaTeacherTip, ProfileAvatar, GuardianConversation, TeacherEmpty, TeacherSectionPane, TeacherStudentProfileMessages },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    initialStudentId: { type: [Number, String], default: null },
    students: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    formatWhen: { type: Function, required: true },
    teacherBeta: { type: Boolean, default: false },
  },
  emits: ['open-student', 'focus-change'],
  data() {
    return {
      viewportStyle: {},
      activeTab: 'students',
      studentQuery: '',
      studentQueryDebounced: '',
      studentSearchDebouncer: createStudentSearchDebouncer(280),
      activeStudentId: this.initialStudentId || null,
      parentThreads: [],
      parentLoading: false,
      parentLoadError: '',
      parentLoaded: false,
      activeParentKey: null,
      parentMessages: [],
      parentHasEarlier: false,
      parentSending: false,
      parentSendError: '',
      parentSentToken: 0,
    }
  },
  computed: {
    focused() { return this.mobileShell && this.threadOpen },
    threadOpen() { return Boolean(this.activeTab === 'students' ? this.activeStudent : this.activeParent) },
    inboxLabel() {
      return this.activeTab === 'students'
        ? this.t('teacher.messages_tab_students')
        : this.t('teacher.messages_tab_parents')
    },
    threadLabel() {
      return this.activeTab === 'students'
        ? this.t('teacher.messages_private_title')
        : this.t('teacher.messages_parent_title')
    },
    messagesDeskHint() {
      return this.activeTab === 'students'
        ? this.t('teacher.direct_messages_hint_students')
        : this.t('teacher.direct_messages_hint_parents')
    },
    visibleStudents() {
      const rows = [...(this.students || [])]
      rows.sort((left, right) => {
        const unreadDelta = this.studentUnread(right) - this.studentUnread(left)
        if (unreadDelta !== 0) return unreadDelta
        return this.studentActivityAt(right) - this.studentActivityAt(left)
      })
      const q = this.studentQueryDebounced
      if (!q) return rows
      return rows.filter((row) => studentMatchesQuery(row, q))
    },
    activeStudent() {
      return (this.students || []).find((row) => Number(row.id) === Number(this.activeStudentId)) || null
    },
    activeStudentProfile() {
      if (!this.activeStudent) return null
      return {
        student: { id: this.activeStudent.id, name: this.activeStudent.name },
        payload: { messages: [] },
      }
    },
    activeParent() {
      return this.parentThreads.find((row) => row.key === this.activeParentKey) || null
    },
    studentUnreadTotal() {
      return (this.students || []).reduce((sum, row) => sum + this.studentUnread(row), 0)
    },
    parentUnreadTotal() {
      return this.parentThreads.reduce((sum, row) => sum + Number(row.unread || 0), 0)
    },
    rosterNames() {
      return createStudentRosterNameContext(this.students)
    },
  },
  watch: {
    focused: { immediate: true, handler(value) { this.$emit('focus-change', value); setModalScrollLock(this, value); this.syncViewport() } },
    students() {
      if (this.activeStudentId && !this.activeStudent) this.activeStudentId = null
    },
  },
  created() {
    this.studentQueryDebounced = this.studentQuery
  },
  mounted() {
    this.$emit('focus-change', this.focused)
    this.syncViewport()
    window.visualViewport?.addEventListener('resize', this.syncViewport)
    window.visualViewport?.addEventListener('scroll', this.syncViewport)
    this._unregisterMobileRefresh = registerMobileRefreshHandler('teacher-messages', () => this.refreshMobileWorkspace())
  },
  beforeUnmount() {
    this.$emit('focus-change', false)
    setModalScrollLock(this, false)
    window.visualViewport?.removeEventListener('resize', this.syncViewport)
    window.visualViewport?.removeEventListener('scroll', this.syncViewport)
    this.studentSearchDebouncer.cancel()
    this._unregisterMobileRefresh?.()
    this._unregisterMobileRefresh = null
  },
  methods: {
    rosterDisplayName(student) {
      return this.rosterNames.displayName(student)
    },
    rosterSubtitle(student) {
      return this.rosterNames.isAmbiguous(student) ? this.rosterNames.subtitle(student) : ''
    },
    syncViewport() {
      const viewport = window.visualViewport
      this.viewportStyle = { '--teacher-thread-height': `${viewport?.height || window.innerHeight}px`, '--teacher-thread-top': `${viewport?.offsetTop || 0}px` }
    },
    async refreshMobileWorkspace() {
      this.parentLoaded = false
      if (this.activeTab === 'parents') {
        await this.loadParentThreads()
        return
      }
      if (Number(this.activeStudentId) > 0) {
        const id = this.activeStudentId
        this.activeStudentId = null
        await this.$nextTick()
        this.activeStudentId = id
      }
    },
    onStudentQueryInput() {
      this.studentSearchDebouncer.push(() => {
        this.studentQueryDebounced = this.studentQuery
      })
    },
    initials(name) {
      return studentInitial(name)
    },
    studentUnread(student) {
      return Math.max(0, Number(student?.unread_messages || student?.unread || 0))
    },
    studentActivityAt(student) {
      const stamp = student?.last_message_at || student?.last_activity_at || student?.updated_at || ''
      const parsed = Date.parse(stamp)
      return Number.isFinite(parsed) ? parsed : 0
    },
    selectStudent(student) {
      this.threadReturnFocus = document.activeElement
      this.activeStudentId = Number(student?.id) || null
      if (student && this.studentUnread(student) > 0) {
        student.unread_messages = 0
        student.unread = 0
      }
    },
    closeThread() {
      this.activeStudentId = null
      this.activeParentKey = null
      this.$nextTick(() => this.threadReturnFocus?.focus({ preventScroll: true }))
    },
    openStudentsTab() {
      if (this.activeTab !== 'students') {
        this.activeTab = 'students'
        this.activeParentKey = null
        this.parentMessages = []
        this.parentSendError = ''
      }
    },
    openParentsTab() {
      if (this.activeTab !== 'parents') {
        this.activeTab = 'parents'
        this.activeStudentId = null
        this.parentSendError = ''
      }
      if (!this.parentLoaded) this.loadParentThreads()
    },
    async loadParentThreads() {
      this.parentLoading = true
      this.parentLoadError = ''
      try {
        const batches = await Promise.all((this.students || []).map(async (student) => {
          try {
            const payload = await learningApi.getTeacherGuardianThreads(student.id)
            const threads = Array.isArray(payload?.threads) ? payload.threads : []
            return threads.map((row) => ({
              ...row,
              student_id: student.id,
              student_name: student.name,
              key: `${row.parent_id}-${student.id}`,
            }))
          } catch {
            return []
          }
        }))
        const merged = batches.flat()
        merged.sort((left, right) => String(right.last_at || '').localeCompare(String(left.last_at || '')))
        this.parentThreads = merged
        this.parentLoaded = true
      } catch {
        this.parentLoadError = this.t('teacher.guardian_messages_failed')
      } finally {
        this.parentLoading = false
      }
    },
    async selectParent(row) {
      this.activeParentKey = row.key
      this.parentSendError = ''
      await this.refreshParentThread()
    },
    async refreshParentThread() {
      const row = this.activeParent
      if (!row) return
      try {
        const payload = await learningApi.getTeacherGuardianThread(row.student_id, row.parent_id)
        this.parentMessages = payload?.messages || []
        this.parentHasEarlier = Boolean(payload?.has_earlier)
        row.unread = 0
      } catch {
        this.parentSendError = this.t('teacher.guardian_messages_failed')
      }
    },
    async loadEarlierParent() {
      const row = this.activeParent
      const first = this.parentMessages[0]
      if (!row || !first?.id) return
      try {
        const payload = await learningApi.getTeacherGuardianThread(row.student_id, row.parent_id, first.id)
        this.parentMessages = [...(payload?.messages || []), ...this.parentMessages]
        this.parentHasEarlier = Boolean(payload?.has_earlier)
      } catch {
        this.parentSendError = this.t('teacher.guardian_messages_failed')
      }
    },
    async sendParent(body) {
      const row = this.activeParent
      const text = String(body || '').trim()
      if (!row || !text || this.parentSending) return
      this.parentSending = true
      this.parentSendError = ''
      try {
        const payload = await learningApi.sendTeacherGuardianMessage(row.student_id, row.parent_id, text)
        if (payload?.message) this.parentMessages = [...this.parentMessages, payload.message]
        this.parentSentToken += 1
        await this.loadParentThreads()
        if (this.activeParent) {
          const refreshed = this.parentThreads.find((item) => item.key === this.activeParentKey)
          if (refreshed) Object.assign(row, refreshed)
        }
      } catch {
        this.parentSendError = this.t('teacher.guardian_messages_failed')
      } finally {
        this.parentSending = false
      }
    },
  },
}
</script>
