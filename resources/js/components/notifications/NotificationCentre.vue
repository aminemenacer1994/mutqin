<template>
  <section
    v-if="!hideWhenEmpty || loading || error || rows.length"
    class="teacher-pane learner-notifications"
    :class="{ 'learner-notifications--compact': compact }"
    :aria-label="t('dashboard.notifications_inbox_title')"
    :data-testid="`${audience}-notifications`"
  >
    <header class="teacher-pane__head learner-notifications__head">
      <div class="teacher-pane__titles">
        <h2 class="teacher-pane__title">
          {{ t('dashboard.notifications_inbox_title') }}
          <span v-if="unreadCount" class="learner-notifications__count">{{ unreadCount }}</span>
        </h2>
        <p v-if="!compact" class="teacher-meta">{{ inboxHint }}</p>
      </div>
      <button
        v-if="unreadCount"
        type="button"
        class="learner-notifications__mark-all"
        :disabled="markingAll"
        :aria-label="t('dashboard.notifications_mark_all_read')"
        @click="markAllRead"
      >
        <i class="bi bi-check2-all" aria-hidden="true"></i>
      </button>
    </header>
    <div class="teacher-pane__body learner-notifications__body">
      <p v-if="loading" class="teacher-meta" role="status">{{ t('common.loading') }}</p>
      <p v-else-if="error" class="teacher-meta" role="alert">
        {{ t('dashboard.notifications_error') }}
        <button type="button" class="dash-text-link" @click="refreshNotifications()">{{ t('common.retry') }}</button>
      </p>
      <p v-else-if="!visibleRows.length" class="teacher-meta">{{ t('dashboard.notifications_empty') }}</p>
      <ul v-else class="learner-notifications__list list-unstyled mb-0">
        <li
          v-for="item in visibleRows"
          :key="item.id"
          class="learner-notifications__item"
          :class="{ 'is-unread': item.unread }"
        >
          <button type="button" class="learner-notifications__row" @click="openNotice(item)">
            <span class="learner-notifications__mark" aria-hidden="true">
              <i class="bi" :class="iconFor(item.type)"></i>
            </span>
            <span class="learner-notifications__copy">
              <strong>{{ displayTitle(item) }}</strong>
              <span v-if="childAttribution(item)" class="teacher-meta">{{ childAttribution(item) }}</span>
              <span v-else-if="noticePreview(item)" class="teacher-meta">{{ noticePreview(item) }}</span>
              <time v-if="item.created_at" class="teacher-meta" :datetime="item.created_at">{{ when(item.created_at) }}</time>
            </span>
            <span v-if="item.unread" class="learner-notifications__dot" aria-hidden="true"></span>
          </button>
        </li>
      </ul>
      <button
        v-if="compact && hasMore"
        type="button"
        class="dash-text-link learner-notifications__more"
        @click="$emit('expand')"
      >
        {{ t('dashboard.notifications_view_all') }}
      </button>
      <button
        v-if="!compact && nextCursor"
        type="button"
        class="btn btn-outline-secondary btn-sm"
        :disabled="loading"
        @click="refreshNotifications(true)"
      >
        {{ t('teacher.load_more') }}
      </button>
    </div>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { formatTeacherWhen } from '../../scripts/teacher/formatters.js'
import learningApi from '../../scripts/api/learning.js'

const TYPE_ICONS = {
  deadline: 'bi-calendar-event',
  revision: 'bi-arrow-repeat',
  revision_reminder_due: 'bi-arrow-repeat',
  lesson: 'bi-mortarboard',
  teacher_feedback: 'bi-chat-square-text',
  assignment_update: 'bi-pencil-square',
  assignment_approved: 'bi-check-circle',
  assignment_correction: 'bi-exclamation-circle',
  parent_homework: 'bi-journal-check',
  parent_deadline: 'bi-calendar-event',
  parent_overdue: 'bi-alarm',
  parent_feedback: 'bi-chat-square-text',
  parent_message: 'bi-chat-heart',
  parent_learning_update: 'bi-lightning',
  parent_attendance: 'bi-person-check',
  parent_weekly_summary: 'bi-graph-up',
  parent_learning_report: 'bi-file-earmark-text',
  parent_student_progress_report: 'bi-file-earmark-bar-graph',
  student_submission: 'bi-upload',
  parent_message_report: 'bi-flag',
  parent_feedback_seen: 'bi-eye',
}

const AUDIENCE_API = {
  student: {
    list: (params) => learningApi.getStudentNotifications(params),
    markRead: (id) => learningApi.markStudentNotificationRead(id),
    markAll: () => learningApi.markAllStudentNotificationsRead(),
    hintKey: 'dashboard.notifications_inbox_hint',
  },
  parent: {
    list: (params) => learningApi.getParentNotifications(params),
    markRead: (id) => learningApi.markParentNotificationRead(id),
    markAll: () => learningApi.markAllParentNotificationsRead(),
    hintKey: 'parent.notifications_inbox_hint',
  },
  teacher: {
    list: (params) => learningApi.getTeacherNotifications(params),
    markRead: (id) => learningApi.markTeacherNotificationRead(id),
    markAll: () => learningApi.markAllTeacherNotificationsRead(),
    hintKey: 'teacher.notifications_inbox_hint',
  },
}

export default {
  name: 'NotificationCentre',
  mixins: [i18nMixin],
  props: {
    audience: {
      type: String,
      required: true,
      validator: (value) => ['student', 'parent', 'teacher'].includes(value),
    },
    compact: { type: Boolean, default: false },
    limit: { type: Number, default: 5 },
    hideWhenEmpty: { type: Boolean, default: false },
  },
  emits: ['expand', 'open', 'unread-change', 'changed'],
  data() {
    return {
      loading: false,
      refreshQueued: false,
      error: false,
      markingAll: false,
      rows: [],
      unreadCount: 0,
      nextCursor: null,
    }
  },
  computed: {
    api() {
      return AUDIENCE_API[this.audience] || AUDIENCE_API.student
    },
    inboxHint() {
      const key = this.api.hintKey
      const text = this.t(key)
      return text !== key ? text : this.t('dashboard.notifications_inbox_hint')
    },
    visibleRows() {
      const rows = Array.isArray(this.rows) ? this.rows : []
      return this.compact ? rows.slice(0, Math.max(1, Number(this.limit) || 5)) : rows
    },
    hasMore() {
      return this.rows.length > this.visibleRows.length || Boolean(this.nextCursor)
    },
  },
  watch: {
    compact(value) {
      if (!value) this.refreshNotifications()
    },
    audience() {
      this.refreshNotifications()
    },
  },
  mounted() {
    this.refreshNotifications()
  },
  methods: {
    async refreshNotifications(append = false) {
      if (this.loading) {
        if (!append) this.refreshQueued = true
        return
      }
      this.loading = true
      this.error = false
      try {
        const data = await this.api.list({
          limit: this.compact ? this.limit : 10,
          cursor: append ? this.nextCursor : undefined,
        })
        const merged = [...(append ? this.rows : []), ...(data?.notifications || [])]
        this.rows = [...new Map(merged.map((row) => [row.id, row])).values()]
        this.unreadCount = Number(data?.unread_count || 0)
        this.nextCursor = data?.next_cursor || null
        this.$emit('unread-change', this.unreadCount)
      } catch (_) {
        this.error = true
      } finally {
        this.loading = false
        if (this.refreshQueued) {
          this.refreshQueued = false
          this.refreshNotifications()
        }
      }
    },
    async markAllRead() {
      if (this.markingAll) return
      this.markingAll = true
      try {
        await this.api.markAll()
        this.rows = this.rows.map((row) => ({ ...row, unread: false, read_at: row.read_at || new Date().toISOString() }))
        this.unreadCount = 0
        this.$emit('unread-change', 0)
        this.$emit('changed')
      } catch (_) {
        this.error = true
      } finally {
        this.markingAll = false
      }
    },
    async openNotice(item) {
      if (!item?.id) return
      if (item.unread) {
        try {
          const data = await this.api.markRead(item.id)
          this.unreadCount = Number(data?.unread_count ?? Math.max(0, this.unreadCount - 1))
          const row = this.rows.find((r) => r.id === item.id)
          if (row) row.unread = false
          this.$emit('unread-change', this.unreadCount)
          this.$emit('changed')
        } catch (_) { /* still navigate */ }
      }
      this.$emit('open', item)
    },
    iconFor(type) {
      return TYPE_ICONS[type] || 'bi-bell'
    },
    typeLabel(type) {
      const key = `dashboard.notifications_type_${type}`
      const translated = this.t(key)
      return translated !== key ? translated : type.replace(/^parent_/, '').replace(/_/g, ' ')
    },
    displayTitle(item) {
      const title = String(item?.title || '').trim()
      return title || this.typeLabel(item?.type)
    },
    childAttribution(item) {
      if (this.audience !== 'parent') return ''
      const name = String(item?.child_name || '').trim()
      return name ? this.t('parent.notifications_child', { name }) : ''
    },
    noticePreview(item) {
      const body = String(item?.body || '').trim()
      if (body) return body
      if (item?.type === 'teacher_feedback' && item?.teacher_note_id) return this.t('teacher.voice_feedback')
      return ''
    },
    when(value) {
      return formatTeacherWhen(value)
    },
  },
}
</script>
