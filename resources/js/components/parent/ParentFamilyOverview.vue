<template>
  <section class="parent-home parent-home-dashboard teacher-stack" aria-labelledby="parent-overview-heading">
    <header class="dash-reveal teacher-hero parent-home-hero">
      <div class="teacher-hero__row">
        <div class="teacher-hero__identity">
          <span class="teacher-hero__mark" aria-hidden="true"><i class="bi bi-people"></i></span>
          <div class="teacher-hero__copy">
            <p class="teacher-hero__eyebrow">{{ t('parent.workspace_label') }}</p>
            <h1 id="parent-overview-heading" class="teacher-hero__title">{{ t('parent.greeting', { name: firstName }) }}</h1>
            <p class="teacher-meta" role="status">{{ statusSubtitle }}</p>
          </div>
        </div>
        <button type="button" class="btn btn-primary" @click="$emit('open-children')">
          <i class="bi bi-people" aria-hidden="true"></i>{{ t('parent.nav_children') }}
        </button>
      </div>
    </header>

    <ConnectPrompt
      v-if="!children.length"
      storage-key="mutqin_connect_prompt_parent"
      :title="t('ui.connections_connect_title')"
      :body="t('ui.connections_prompt_parent')"
      :status="t('ui.connections_status_none')"
    />

    <section v-if="!children.length" class="parent-panel parent-home-empty">
      <TeacherEmpty
        icon="bi bi-people"
        :title="t('parent.children_empty_title')"
        :description="t('parent.children_empty')"
        :action-label="t('parent.home_empty_action_messages')"
        :secondary-action-label="t('parent.home_empty_action_settings')"
        @action="$emit('open-messages', null)"
        @secondary-action="$emit('open-settings')"
      />
    </section>

    <template v-else>
      <TeacherSectionPane
        class="parent-home-snapshot parent-home-snapshot--featured"
        :title="t('parent.home_snapshot_title')"
        icon="bi bi-sun"
        flat
      >
        <div class="parent-home-snapshot__body">
          <div class="dash-range-toggle parent-home-period" role="group" :aria-label="t('parent.monitor_period')">
            <button type="button" class="dash-btn dash-btn--ghost dash-btn--sm" :class="{ 'is-active': period === 'week' }" :aria-pressed="period === 'week' ? 'true' : 'false'" @click="$emit('set-period', 'week')">{{ t('parent.monitor_week') }}</button>
            <button type="button" class="dash-btn dash-btn--ghost dash-btn--sm" :class="{ 'is-active': period === 'month' }" :aria-pressed="period === 'month' ? 'true' : 'false'" @click="$emit('set-period', 'month')">{{ t('parent.monitor_month') }}</button>
          </div>
          <dl v-if="focusMonitoring" class="parent-home-today__facts">
            <div>
              <dt>{{ t('parent.monitor_homework') }}</dt>
              <dd>{{ focusHomeworkLabel }}</dd>
            </div>
            <div>
              <dt>{{ attendanceFactLabel }}</dt>
              <dd><span class="parent-status" :class="focusAttendanceClass">{{ focusAttendanceLabel }}</span></dd>
            </div>
            <div>
              <dt>{{ revisionFactLabel }}</dt>
              <dd>{{ focusRevisionLabel }}</dd>
            </div>
          </dl>
          <dl v-if="upcomingLesson" class="parent-home-today__facts parent-home-snapshot__next">
            <div>
              <dt>{{ t('parent.monitor_upcoming_lesson_label') }}</dt>
              <dd>
                <button type="button" class="parent-home-link" @click="openUpcomingLesson">
                  {{ upcomingLessonLabel }}<i class="bi bi-arrow-right" aria-hidden="true"></i>
                </button>
              </dd>
            </div>
          </dl>
          <dl v-if="showNextLesson" class="parent-home-today__facts parent-home-snapshot__next">
            <div>
              <dt>{{ t('parent.home_next_lesson') }}</dt>
              <dd>
                <button
                  type="button"
                  class="parent-home-link"
                  @click="$emit('open-learning', nextLesson.child_id, nextLesson.id)"
                >
                  {{ nextLessonLabel }}<i class="bi bi-arrow-right" aria-hidden="true"></i>
                </button>
              </dd>
            </div>
          </dl>
          <div v-if="weeklyCards.length" class="parent-home-snapshot__week" role="list">
            <article
              v-for="card in weeklyCards"
              :key="card.childId"
              class="parent-stat parent-home-weekly-card parent-home-snapshot__stat"
              role="listitem"
            >
              <button type="button" @click="$emit('open-progress', card.childId)">
                <span aria-hidden="true"><i class="bi bi-graph-up-arrow"></i></span>
                <strong>{{ card.label }}</strong>
                <small>
                  {{ children.length > 1 ? `${card.childName} · ` : '' }}{{ card.practiceLabel }}
                </small>
              </button>
            </article>
          </div>
        </div>
        <TeacherEmpty
          v-if="!nextLesson && !upcomingLesson && !weeklyCards.length && !todayRows.length"
          inline
          icon="bi bi-check2-circle"
          :message="t('parent.homework_empty')"
        />
      </TeacherSectionPane>

      <TeacherSectionPane
        v-if="attention.length"
        class="parent-home-attention"
        :title="t('parent.home_attention_title')"
        icon="bi bi-lightning"
        tone="warn"
        flat
      >
        <ul class="teacher-activity-list">
          <li v-for="item in attention" :key="item.id">
            <button type="button" @click="openAttention(item)">
              <span class="teacher-activity-list__avatar" aria-hidden="true"><i :class="item.icon"></i></span>
              <span class="teacher-activity-list__copy">
                <strong>{{ item.name }}</strong>
                <small>{{ item.detail }}</small>
              </span>
              <span class="teacher-activity-list__score">{{ item.action }}</span>
              <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </button>
          </li>
        </ul>
      </TeacherSectionPane>

      <div v-if="showDetailColumns" class="parent-home-columns parent-home-columns--split">
        <TeacherSectionPane
          v-if="showHomeworkPane"
          :title="t('parent.home_today_homework')"
          :hint="todayHint"
          icon="bi bi-journal-check"
          flat
        >
          <TeacherEmpty v-if="!todayRows.length" inline icon="bi bi-check2-circle" :message="t('parent.homework_empty')" />
          <template v-else>
            <ul class="teacher-activity-list parent-home-task-list">
              <li v-for="row in todayRows" :key="row.id">
                <button type="button" @click="$emit('open-learning', row.child_id, row.id)">
                  <span class="teacher-activity-list__avatar" aria-hidden="true"><i :class="activityIcon(row.activity)"></i></span>
                  <span class="teacher-activity-list__copy">
                    <strong>{{ taskChildPrefix(row) }}{{ taskTitle(row) }}</strong>
                    <small>{{ taskMeta(row) }}</small>
                  </span>
                  <span class="parent-status" :class="taskStatusClass(row)">
                    {{ taskStatusLabel(row) }}
                  </span>
                  <i class="bi bi-chevron-right" aria-hidden="true"></i>
                </button>
              </li>
            </ul>
            <div class="parent-home-section-foot">
              <button
                type="button"
                class="parent-home-link"
                @click="$emit('open-learning', focusChild?.id || selectedChildId || (children.length === 1 ? children[0].id : null))"
              >
                {{ t('parent.home_view_homework') }}<i class="bi bi-arrow-right" aria-hidden="true"></i>
              </button>
            </div>
          </template>
        </TeacherSectionPane>

        <TeacherSectionPane
          v-if="showFeedbackPane"
          :title="t('parent.overview_feedback')"
          icon="bi bi-chat-square-quote"
          flat
        >
          <TeacherEmpty v-if="!recentFeedback.length" inline icon="bi bi-chat-left" :message="t('parent.feedback_empty')" />
          <ul v-else class="parent-home-feedback">
            <li v-for="row in recentFeedback" :key="row.id">
              <header class="parent-home-feedback__head">
                <strong v-if="showFeedbackChildName">{{ row.child_name }}</strong>
                <p>{{ feedbackMeta(row) }}</p>
              </header>
              <blockquote v-if="row.excerpt">
                <p>{{ row.excerpt }}</p>
              </blockquote>
              <p v-else class="parent-home-feedback__voice-label">{{ t('teacher.voice_feedback') }}</p>
              <TeacherAudioFeedbackPlayer
                v-if="row.audio?.available && row.audio?.url"
                :src="row.audio.url"
                :duration-ms="row.audio.duration_ms"
                compact
              />
              <p v-if="feedbackSeen(row)" class="parent-homework-supervision-done" role="status">
                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                {{ feedbackSeenLabel(row) }}
              </p>
              <button
                v-else-if="canMarkFeedbackSeen(row)"
                type="button"
                class="btn btn-primary btn-sm"
                :disabled="feedbackAckingId === row.id"
                @click="acknowledgeFeedbackSeen(row)"
              >
                {{ feedbackAckingId === row.id ? t('parent.feedback_seen_saving') : t('parent.feedback_mark_seen') }}
              </button>
              <p v-if="canMarkFeedbackSeen(row) && !feedbackSeen(row)" class="teacher-playback__hint">{{ t('parent.feedback_seen_hint') }}</p>
              <button type="button" class="parent-home-link" @click="openFeedbackRecord(row)">
                {{ feedbackLinkLabel(row) }}<i class="bi bi-arrow-right" aria-hidden="true"></i>
              </button>
            </li>
          </ul>
        </TeacherSectionPane>
      </div>

      <TeacherSectionPane
        v-if="showChildrenSummary"
        :title="t('parent.home_children_title')"
        icon="bi bi-people"
        flat
      >
        <div class="parent-home-children-grid">
          <ParentHomeChildCard
            v-for="child in children"
            :key="child.id"
            :child="child"
            :homework="homework"
            @open-learning="(id, assignmentId) => $emit('open-learning', id, assignmentId)"
            @open-progress="$emit('open-progress', $event)"
            @open-profile="$emit('open-child', $event)"
          />
        </div>
      </TeacherSectionPane>

      <TeacherSectionPane
        v-if="activity.length"
        :title="t('parent.overview_activity')"
        icon="bi bi-activity"
        flat
      >
        <ul class="teacher-activity-list">
          <li v-for="row in activity" :key="row.id">
            <button type="button" @click="$emit('open-progress', row.child_id)">
              <span class="teacher-activity-list__avatar" aria-hidden="true">{{ initial(row.child_name) }}</span>
              <span class="teacher-activity-list__copy">
                <strong>{{ row.child_name }}</strong>
                <small>{{ activityLine(row) }}</small>
              </span>
              <span class="teacher-activity-list__score">{{ formatWhen(row.at) }}</span>
              <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </button>
          </li>
        </ul>
      </TeacherSectionPane>
    </template>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import {
  activityIcon,
  activityName,
  formatWhen,
  initial,
  passageLabel,
} from '../../scripts/parent/dashboard'
import { metricScopeText, monitorAttendanceKey, revisionConsistencyLabel, studentHomeworkHeaderLine } from '../../scripts/teacher/homeworkMonitor'
import {
  buildAttentionItems,
  feedbackExcludingAttention,
  homeStatusSubtitle,
  homeworkRowStatusClass,
  latestFeedbackRows,
  nextScheduledHomework,
  resolveFocusChild,
  isDueToday,
  todayHomeworkRows,
  weeklyProgressCards,
} from '../../scripts/parent/homeDashboard'
import { homeworkRowStatusLabelKey } from '../../scripts/parent/familyLearning'
import ConnectPrompt from '../ConnectPrompt.vue'
import TeacherEmpty from '../teacher/TeacherEmpty.vue'
import TeacherSectionPane from '../teacher/TeacherSectionPane.vue'
import ParentHomeChildCard from './ParentHomeChildCard.vue'
import TeacherAudioFeedbackPlayer from '../teacher/TeacherAudioFeedbackPlayer.vue'
import { learningApi } from '../../scripts/api/learning'

export default {
  name: 'ParentFamilyOverview',
  components: { ConnectPrompt, ParentHomeChildCard, TeacherAudioFeedbackPlayer, TeacherEmpty, TeacherSectionPane },
  mixins: [i18nMixin],
  data() {
    return { feedbackAckingId: null }
  },
  props: {
    firstName: { type: String, required: true },
    children: { type: Array, default: () => [] },
    homework: { type: Array, default: () => [] },
    feedback: { type: Array, default: () => [] },
    activity: { type: Array, default: () => [] },
    messageUnread: { type: Number, default: 0 },
    attendanceAlerts: { type: Array, default: () => [] },
    selectedChildId: { type: Number, default: null },
    period: { type: String, default: 'week' },
  },
  emits: ['open-child', 'open-children', 'open-learning', 'open-messages', 'open-progress', 'open-settings', 'set-period', 'feedback-seen-updated'],
  computed: {
    focusChild() {
      return resolveFocusChild(this.children, this.selectedChildId)
    },
    focusMonitoring() {
      return this.focusChild?.monitoring || (this.children.length === 1 ? this.children[0].monitoring : null)
    },
    periodScopeLabel() {
      return metricScopeText(this.t.bind(this), this.period === 'month' ? 'month' : 'week')
    },
    attendanceFactLabel() {
      return `${this.t('parent.monitor_attendance')} · ${this.periodScopeLabel}`
    },
    revisionFactLabel() {
      return `${this.t('parent.monitor_revision')} · ${this.periodScopeLabel}`
    },
    focusHomeworkLabel() {
      if (!this.focusMonitoring?.tasks) return this.t('parent.monitor_hidden')
      return studentHomeworkHeaderLine(this.t.bind(this), this.focusMonitoring, this.period === 'month' ? 'month' : 'week')
    },
    focusAttendanceLabel() {
      if (!this.focusMonitoring?.attendance) return this.t('parent.monitor_hidden')
      return this.t(`parent.monitor_attendance_${monitorAttendanceKey(this.focusMonitoring)}`)
    },
    focusAttendanceClass() {
      const key = monitorAttendanceKey(this.focusMonitoring)
      if (key === 'absent' || key === 'late') return 'is-late'
      if (key === 'present' || key === 'excused') return 'is-ok'
      return 'is-quiet'
    },
    focusRevisionLabel() {
      if (!this.focusMonitoring || this.focusMonitoring.revision_consistency === undefined) return this.t('parent.monitor_hidden')
      const rate = revisionConsistencyLabel(this.focusMonitoring)
      return rate == null ? this.t('parent.monitor_revision_none') : this.t('parent.monitor_revision_rate', { n: rate })
    },
    statusSubtitle() {
      return homeStatusSubtitle(this.t, {
        homework: this.scopedHomework,
        feedback: this.feedback,
        messageUnread: this.messageUnread,
        hasChildren: this.children.length > 0,
      })
    },
    scopedHomework() {
      const childId = this.focusChild?.id || this.selectedChildId
      if (!childId) return this.homework
      return this.homework.filter((row) => Number(row.child_id) === Number(childId))
    },
    todayRows() {
      return todayHomeworkRows(this.scopedHomework)
    },
    todayShowsUpcoming() {
      return this.todayRows.length > 0 && !this.todayRows.some((row) => row.overdue || isDueToday(row))
    },
    todayHint() {
      return this.todayShowsUpcoming ? this.t('parent.home_today_next') : this.todayLead
    },
    attention() {
      const alerts = this.selectedChildId
        ? this.attendanceAlerts.filter((row) => Number(row.child_id) === Number(this.selectedChildId))
        : this.attendanceAlerts
      const shown = new Set(this.todayRows.map((row) => Number(row.id)))
      return buildAttentionItems({
        t: this.t,
        homework: this.scopedHomework,
        feedback: this.feedback,
        messageUnread: this.messageUnread,
        attendanceAlerts: alerts,
        formatWhen,
        activityName,
        passageLabel,
      }).filter((item) => {
        if (item.kind !== 'overdue' && item.kind !== 'due_soon') return true
        const id = Number(String(item.id).replace(/^(overdue|due-soon)-/, ''))
        return !shown.has(id)
      })
    },
    recentFeedback() {
      return latestFeedbackRows(feedbackExcludingAttention(this.feedback, this.attention), 3)
    },
    upcomingLesson() {
      const children = this.focusChild ? [this.focusChild] : this.children
      const rows = []
      children.forEach((child) => {
        ;(child.monitoring?.upcoming_lessons || []).forEach((lesson) => {
          rows.push({ ...lesson, child_id: child.id, child_name: child.name })
        })
      })
      rows.sort((a, b) => String(a.date || '').localeCompare(String(b.date || '')))
      return rows[0] || null
    },
    upcomingLessonLabel() {
      const lesson = this.upcomingLesson
      if (!lesson) return ''
      const title = lesson.title || this.t('parent.monitor_lesson_untitled')
      const who = this.children.length > 1 && !this.focusChild ? `${lesson.child_name} · ` : ''
      return `${who}${this.t('parent.monitor_upcoming_lesson', {
        title,
        date: lesson.date,
        prep: (lesson.preparation || []).length,
      })}`
    },
    nextLesson() {
      return nextScheduledHomework(this.homework, this.focusChild?.id || null)
    },
    showNextLesson() {
      if (!this.nextLesson) return false
      return !this.todayRows.some((row) => Number(row.id) === Number(this.nextLesson.id))
    },
    nextLessonLabel() {
      if (!this.nextLesson) return ''
      const task = this.taskTitle(this.nextLesson)
      const name = this.children.length > 1 ? `${this.nextLesson.child_name} · ` : ''
      const due = this.nextLesson.due_at
        ? this.t('parent.homework_due_short', { when: formatWhen(this.nextLesson.due_at) })
        : ''
      return [name + task, due].filter(Boolean).join('. ')
    },
    todayLead() {
      if (this.focusChild) {
        return this.t('parent.home_today_child', { name: this.focusChild.name })
      }
      return this.t('parent.home_today_family', { count: this.children.length })
    },
    weeklyCards() {
      return weeklyProgressCards(this.t, this.children, this.selectedChildId)
    },
    showChildrenSummary() {
      return this.children.length > 1 && !this.selectedChildId
    },
    showHomeworkPane() {
      return this.children.some((child) => child.permissions?.assignments)
    },
    showFeedbackPane() {
      return this.children.some((child) => child.permissions?.messages)
    },
    showDetailColumns() {
      return this.showHomeworkPane || this.showFeedbackPane
    },
    showFeedbackChildName() {
      return this.children.length > 1 && !this.selectedChildId
    },
  },
  methods: {
    initial,
    openUpcomingLesson() {
      const lesson = this.upcomingLesson
      if (!lesson) return
      const prep = (lesson.preparation || []).find((item) => item.recipient_id)
      this.$emit('open-learning', lesson.child_id, prep?.recipient_id || null)
    },
    formatWhen,
    activityIcon,
    taskChildPrefix(row) {
      if (this.children.length <= 1 || this.selectedChildId) return ''
      return `${row.child_name} · `
    },
    taskTitle(row) {
      return [activityName(this.t, row.activity), passageLabel(row)].filter(Boolean).join(' · ') || this.t('parent.nav_learning')
    },
    taskMeta(row) {
      return [
        row.teacher_name,
        row.due_at ? this.t('parent.homework_due_short', { when: formatWhen(row.due_at) }) : '',
      ].filter(Boolean).join(' · ')
    },
    taskStatusClass(row) {
      return homeworkRowStatusClass(row)
    },
    taskStatusLabel(row) {
      const displayStatus = row.display_status || (row.overdue ? 'overdue' : row.status) || 'pending'
      return this.t(homeworkRowStatusLabelKey({ ...row, display_status: displayStatus }))
    },
    activityLine(row) {
      if (row.kind === 'practice') {
        const count = Number(row.recent_ayahs || 0)
        return count === 1 ? this.t('parent.activity_practice_one') : this.t('parent.activity_practice', { count })
      }
      const task = [activityName(this.t, row.activity), passageLabel(row)].filter(Boolean).join(' · ')
      return this.t('parent.activity_completed', { task: task || this.t('parent.nav_learning') })
    },
    feedbackMeta(row) {
      const task = [activityName(this.t, row.activity), passageLabel(row)].filter(Boolean).join(' · ')
      return [
        row.teacher_name,
        task,
        row.at ? formatWhen(row.at) : '',
      ].filter(Boolean).join(' · ')
    },
    feedbackLinkLabel(row) {
      if (row.recipient_id) return this.t('parent.open_learning')
      if (row.attempt_id) return this.t('parent.feedback_open_record')
      return this.t('parent.open_progress')
    },
    openFeedbackRecord(row) {
      if (row.recipient_id) {
        this.$emit('open-learning', row.child_id, row.recipient_id)
        return
      }
      if (row.attempt_id) {
        this.$emit('open-progress', row.child_id, row.attempt_id)
        return
      }
      this.$emit('open-progress', row.child_id)
    },
    feedbackSeen(row) {
      return Boolean(row?.seen)
    },
    feedbackSeenLabel(row) {
      const at = row?.seen_at
      return at
        ? this.t('parent.feedback_seen_done_when', { when: formatWhen(at) })
        : this.t('parent.feedback_seen_done')
    },
    canMarkFeedbackSeen(row) {
      return Boolean(row?.can_mark_seen ?? row?.id)
    },
    async acknowledgeFeedbackSeen(row) {
      if (!row?.id || !row?.child_id || this.feedbackAckingId) return
      this.feedbackAckingId = row.id
      try {
        const data = await learningApi.acknowledgeParentFeedbackSeen(row.child_id, row.id)
        this.$emit('feedback-seen-updated', {
          id: row.id,
          child_id: row.child_id,
          seen: true,
          seen_at: data?.seen_at || new Date().toISOString(),
        })
      } finally {
        this.feedbackAckingId = null
      }
    },
    openAttention(item) {
      if (item.kind === 'messages') {
        this.$emit('open-messages', null)
        return
      }
      if (item.kind === 'feedback') {
        const row = (this.feedback || []).find((entry) => Number(entry.id) === Number(String(item.id).replace(/^feedback-/, '')))
        if (row) {
          this.openFeedbackRecord(row)
          return
        }
        this.$emit('open-progress', item.childId)
        return
      }
      if (item.kind === 'attendance') {
        this.$emit('open-progress', item.childId)
        return
      }
      const match = String(item.id || '').match(/^(?:overdue|due-soon)-(\d+)$/)
      const assignmentId = match ? Number(match[1]) : null
      this.$emit('open-learning', item.childId, assignmentId)
    },
  },
}
</script>
