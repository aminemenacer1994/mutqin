<template>
  <section
    class="parent-home parent-messages teacher-stack"
    :class="{ 'is-thread-open': Boolean(active) && isMobileViewport }"
  >
    <header class="teacher-page-header">
      <div>
        <p class="teacher-kicker">{{ t('parent.workspace_label') }}</p>
        <h1 class="teacher-page-header__title">{{ t('parent.nav_messages') }}</h1>
      </div>
    </header>
    <TeacherEmpty
      v-if="!children.length"
      icon="bi bi-people"
      :title="t('parent.children_empty_title')"
      :description="t('parent.children_empty')"
    />
    <TeacherEmpty
      v-else-if="!shared"
      variant="unavailable"
      icon="bi bi-lock"
      :title="t('parent.permission_messages_title')"
      :description="t('parent.permission_messages')"
    />
    <NetworkFallback v-else-if="loadError" @retry="loadInbox" />
    <div v-else-if="loading && !conversations.length" class="teacher-skeletons" role="status">
      <div v-for="n in 3" :key="n" class="teacher-skeleton"></div>
      <span class="visually-hidden">{{ t('parent.loading') }}</span>
    </div>
    <template v-else>
      <div class="parent-messages-layout">
        <div
          class="parent-messages-workspace"
          :class="{
            'is-detail-open': Boolean(active) && isMobileViewport,
            'is-empty-inbox': !conversations.length,
            'is-keyboard-open': keyboardOpen,
          }"
          :style="workspaceStyle"
        >
          <aside class="parent-messages-inbox" :aria-label="t('parent.nav_messages')">
            <TeacherEmpty
              v-if="!conversations.length"
              icon="bi bi-chat"
              :title="t('parent.messages_empty_title')"
              :description="t('parent.messages_empty')"
            />
            <ul v-else class="parent-messages-list">
              <li
                v-for="row in visibleConversations"
                :key="conversationKey(row)"
                :class="{ 'is-active': isActive(row), 'has-unread': Number(row.unread) > 0 }"
              >
                <button
                  type="button"
                  :data-conversation-key="conversationKey(row)"
                  :aria-current="isActive(row) ? 'true' : null"
                  @click="openConversation(row)"
                >
                  <span class="parent-messages-list__avatar" aria-hidden="true">{{ initial(row.teacher_name) }}</span>
                  <span class="parent-messages-list__copy">
                    <span class="parent-messages-list__title">
                      <strong>{{ row.teacher_name || t('parent.teacher_fallback') }}</strong>
                      <time v-if="row.last_at" :datetime="row.last_at">{{ formatConversationWhen(row.last_at) }}</time>
                    </span>
                    <small v-if="children.length > 1" class="parent-messages-list__child">{{ row.child_name }}</small>
                    <small v-if="row.preview" class="parent-messages-list__preview" dir="auto">{{ row.preview }}</small>
                    <small v-else class="parent-messages-list__preview is-muted">{{ t('parent.messages_start') }}</small>
                  </span>
                  <span v-if="row.unread" class="parent-messages-list__badge" :aria-label="t('parent.messages_unread', { n: row.unread })">
                    {{ row.unread }}
                  </span>
                </button>
              </li>
            </ul>
          </aside>
          <div class="parent-messages-thread-pane">
            <GuardianConversation
              v-if="active"
              :messages="thread"
              viewer="parent"
              :viewer-display-name="parentName"
              :title="active.teacher_name || t('parent.teacher_fallback')"
              :subtitle="children.length > 1 ? active.child_name : ''"
              :sending="sending"
              :loading="threadLoading"
              :reporting="reporting"
              :error="sendError"
              :sent-token="sentToken"
              :has-earlier="hasEarlier"
              :show-back="isMobileViewport"
              :read-only="threadReadOnly"
              @send="send"
              @retry="retry"
              @report="report"
              @load-earlier="loadEarlier"
              @back="closeConversation"
            />
            <div v-else-if="!isMobileViewport" class="parent-messages-thread-empty">
              <TeacherEmpty inline icon="bi bi-chat-left-text" :message="t('parent.messages_pick')" />
            </div>
          </div>
        </div>
      </div>
    </template>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { createClientMessageId, learningApi } from '../../scripts/api/learning'
import { formatConversationWhen, initial } from '../../scripts/parent/dashboard'
import {
  conversationKey,
  earlierCursor,
  filterConversations,
  mergeServerThread,
  optimisticParentMessage,
  sortConversations,
} from '../../scripts/parent/messages'
import { startVisiblePoll } from '../../scripts/teacher/pollWhenVisible'
import GuardianConversation from '../shared/GuardianConversation.vue'
import NetworkFallback from '../NetworkFallback.vue'
import TeacherEmpty from '../teacher/TeacherEmpty.vue'

const MOBILE_DETAIL_MQ = '(max-width: 767.98px)'

export default {
  name: 'ParentFamilyMessages',
  components: { GuardianConversation, NetworkFallback, TeacherEmpty },
  mixins: [i18nMixin],
  props: {
    children: { type: Array, default: () => [] },
    feedback: { type: Array, default: () => [] },
    selectedId: { type: Number, default: null },
    shared: { type: Boolean, default: false },
    parentName: { type: String, default: '' },
  },
  emits: ['select-child', 'unread-change', 'open-learning'],
  data() {
    return {
      conversations: [],
      thread: [],
      hasEarlier: false,
      active: null,
      loading: false,
      threadLoading: false,
      sending: false,
      reporting: false,
      loadError: false,
      sendError: '',
      sentToken: 0,
      threadReadOnly: false,
      isMobileViewport: false,
      viewportHeight: 0,
      headerOffset: 0,
      keyboardOpen: false,
      media: null,
      stopPoll: null,
    }
  },
  computed: {
    visibleConversations() {
      return sortConversations(filterConversations(this.conversations, { selectedId: this.selectedId }))
    },
    unreadTotal() {
      return this.conversations.reduce((sum, row) => sum + Number(row.unread || 0), 0)
    },
    workspaceStyle() {
      const style = {}
      if (this.viewportHeight) style['--parent-messages-visible-height'] = `${this.viewportHeight}px`
      if (this.headerOffset) style['--parent-messages-header-offset'] = `${this.headerOffset}px`
      return Object.keys(style).length ? style : undefined
    },
  },
  watch: {
    selectedId() {
      if (this.active && this.selectedId && this.active.child_id !== this.selectedId) {
        this.closeConversation()
      }
    },
    shared: {
      immediate: true,
      handler(value) {
        if (value) {
          this.loadInbox()
          this.startPolling()
        } else this.stopPolling()
      },
    },
    visibleConversations(rows) {
      if (this.active && !rows.some((row) => this.isActive(row))) {
        this.closeConversation()
      }
    },
  },
  mounted() {
    if (typeof window !== 'undefined' && window.matchMedia) {
      this.media = window.matchMedia(MOBILE_DETAIL_MQ)
      this.media.addEventListener('change', this.onMediaChange)
      window.visualViewport?.addEventListener('resize', this.onViewportChange)
      window.addEventListener('resize', this.onViewportChange)
      this.onMediaChange()
    }
  },
  beforeUnmount() {
    this.stopPolling()
    this.media?.removeEventListener('change', this.onMediaChange)
    window.visualViewport?.removeEventListener('resize', this.onViewportChange)
    window.removeEventListener('resize', this.onViewportChange)
  },
  methods: {
    initial,
    formatConversationWhen,
    conversationKey,
    onMediaChange() {
      this.isMobileViewport = Boolean(this.media?.matches)
      this.onViewportChange()
    },
    onViewportChange() {
      if (typeof window === 'undefined') return
      const viewport = window.visualViewport
      const visible = viewport?.height || window.innerHeight
      const header = document.querySelector('.app-navbar')
      const headerBottom = header ? header.getBoundingClientRect().bottom : 0
      this.headerOffset = Math.max(0, Math.round(headerBottom - (viewport?.offsetTop || 0)))
      this.viewportHeight = Math.round(visible)
      this.keyboardOpen = this.isMobileViewport && visible < window.innerHeight - 120
    },
    isActive(row) {
      return this.active && this.active.teacher_id === row.teacher_id && this.active.child_id === row.child_id
    },
    closeConversation() {
      const key = this.active ? this.conversationKey(this.active) : ''
      this.active = null
      this.thread = []
      this.hasEarlier = false
      this.sendError = ''
      this.threadLoading = false
      this.threadReadOnly = false
      if (key && this.isMobileViewport) {
        this.$nextTick(() => this.$el.querySelector(`[data-conversation-key="${key}"]`)?.focus?.({ preventScroll: true }))
      }
    },
    focusThreadBack() {
      if (!this.isMobileViewport) return
      this.$nextTick(() => this.$el.querySelector('.parent-messages-back')?.focus?.({ preventScroll: true }))
    },
    startPolling() {
      this.stopPolling()
      this.stopPoll = startVisiblePoll(() => {
        if (this.sending || this.threadLoading) return
        this.loadInbox({ silent: true })
        if (this.active) this.refreshThread()
      }, 10000)
    },
    stopPolling() {
      this.stopPoll?.()
      this.stopPoll = null
    },
    async loadInbox({ silent = false } = {}) {
      if (!silent) {
        this.loading = this.conversations.length === 0
        this.loadError = false
      }
      try {
        const data = await learningApi.getParentMessages()
        this.conversations = sortConversations(Array.isArray(data.conversations) ? data.conversations : [])
        this.$emit('unread-change', this.unreadTotal)
        if (!this.active && !silent && !this.isMobileViewport && this.visibleConversations.length === 1) {
          this.openConversation(this.visibleConversations[0])
        } else if (this.active) {
          const refreshed = this.conversations.find((row) => this.isActive(row))
          if (refreshed) this.active = { ...refreshed, unread: 0 }
          else if (!silent) this.closeConversation()
        }
      } catch {
        if (!silent) {
          this.loadError = true
          this.conversations = []
          this.closeConversation()
        }
      } finally {
        if (!silent) this.loading = false
      }
    },
    async openConversation(row) {
      this.active = row
      this.sendError = ''
      this.thread = []
      this.hasEarlier = false
      this.threadReadOnly = false
      this.threadLoading = true
      this.focusThreadBack()
      try {
        const data = await learningApi.getParentMessageThread(row.teacher_id, row.child_id)
        this.thread = Array.isArray(data.messages) ? data.messages : []
        this.hasEarlier = Boolean(data.has_earlier)
        row.unread = 0
        this.$emit('unread-change', this.unreadTotal)
      } catch (error) {
        this.sendError = this.t('parent.messages_thread_failed')
        this.thread = []
        this.threadReadOnly = error?.response?.status === 404
      } finally {
        this.threadLoading = false
      }
    },
    async refreshThread() {
      if (!this.active || this.sending) return
      try {
        const data = await learningApi.getParentMessageThread(this.active.teacher_id, this.active.child_id)
        this.thread = mergeServerThread(this.thread, Array.isArray(data.messages) ? data.messages : [])
        this.hasEarlier = Boolean(data.has_earlier)
      } catch (error) {
        if (error?.response?.status === 404) {
          this.threadReadOnly = true
          this.sendError = this.t('parent.permission_messages')
        }
      }
    },
    async loadEarlier() {
      if (!this.active) return
      const cursor = earlierCursor(this.thread)
      if (!cursor) return
      try {
        const data = await learningApi.getParentMessageThread(this.active.teacher_id, this.active.child_id, cursor)
        const older = Array.isArray(data.messages) ? data.messages : []
        const stored = this.thread.filter((row) => !row.pending && !row.failed)
        this.thread = mergeServerThread(this.thread, [...older, ...stored])
        this.hasEarlier = Boolean(data.has_earlier)
      } catch {
        this.sendError = this.t('parent.messages_failed')
      }
    },
    noteActivity(body) {
      const lastAt = new Date().toISOString()
      if (this.active) {
        this.active.preview = body
        this.active.last_at = lastAt
      }
      this.conversations = sortConversations(this.conversations.map((row) => (
        this.isActive(row) ? { ...row, preview: body, last_at: lastAt } : row
      )))
    },
    async deliver(body, clientMessageId) {
      if (!this.active || this.threadReadOnly) return
      this.sending = true
      this.sendError = ''
      const teacherId = this.active.teacher_id
      const childId = this.active.child_id
      try {
        const data = await learningApi.sendParentMessage(teacherId, childId, body, clientMessageId)
        const delivered = data.message || optimisticParentMessage(body, clientMessageId)
        this.thread = mergeServerThread(
          this.thread.filter((row) => row.client_message_id !== clientMessageId),
          [...this.thread.filter((row) => !row.pending && !row.failed && row.client_message_id !== clientMessageId), delivered],
        )
        this.noteActivity(body)
      } catch (error) {
        if (error?.response?.status === 404) {
          this.threadReadOnly = true
          this.sendError = this.t('parent.permission_messages')
          this.thread = this.thread.filter((row) => row.client_message_id !== clientMessageId)
          await this.loadInbox({ silent: true })
          return
        }
        this.thread = this.thread.map((row) => (
          row.client_message_id === clientMessageId ? { ...row, pending: false, failed: true } : row
        ))
        this.sendError = this.t('parent.messages_failed')
      } finally {
        this.sending = false
      }
    },
    async send(body) {
      if (!this.active || this.threadReadOnly || this.sending) return
      const clientMessageId = createClientMessageId()
      this.thread = mergeServerThread(this.thread, [...this.thread.filter((row) => !row.pending && !row.failed), optimisticParentMessage(body, clientMessageId)])
      this.sentToken += 1
      this.noteActivity(body)
      await this.deliver(body, clientMessageId)
    },
    retry(message) {
      if (!message?.failed || !message.client_message_id) return
      this.thread = this.thread.map((row) => (
        row.client_message_id === message.client_message_id ? { ...row, pending: true, failed: false } : row
      ))
      this.deliver(message.body, message.client_message_id)
    },
    async report({ message, reason }) {
      this.reporting = true
      this.sendError = ''
      try {
        const data = await learningApi.reportParentMessage(message.id, reason)
        this.thread = this.thread.map((row) => (row.id === message.id ? { ...row, ...(data.message || {}), reported: true } : row))
      } catch {
        this.sendError = this.t('parent.messages_failed')
      } finally {
        this.reporting = false
      }
    },
  },
}
</script>