<template>
  <section class="teacher-task-breakdown" :aria-labelledby="breakdownId">
    <p :id="breakdownId" class="visually-hidden">{{ t('teacher.task_detail_breakdown_title') }}</p>
    <header v-if="!compact && showStatus && statusSummary" class="teacher-task-breakdown__hero">
      <p class="teacher-task-breakdown__status">{{ statusSummary }}</p>
    </header>

    <dl v-if="compact && meta.length" class="teacher-task-breakdown__meta">
      <div v-for="fact in meta" :key="fact.id" :class="fact.tone ? `is-${fact.tone}` : ''">
        <dt>
          <i v-if="fact.icon" :class="`bi ${fact.icon}`" aria-hidden="true"></i>
          {{ fact.label }}
        </dt>
        <dd>{{ fact.value }}</dd>
      </div>
    </dl>

    <ul v-if="!compact && badges.length" class="teacher-task-breakdown__badges">
      <li v-for="badge in badges" :key="badgeLabel(badge)">
        <i v-if="badgeIcon(badge)" :class="`bi ${badgeIcon(badge)}`" aria-hidden="true"></i>
        {{ badgeLabel(badge) }}
      </li>
    </ul>

    <component
      :is="expanded || !mobileShell ? 'div' : 'details'"
      v-if="!compact"
      class="teacher-task-breakdown__layout teacher-task-breakdown__history"
      :open="expanded || !mobileShell ? undefined : mobileShell"
    >
      <summary v-if="!expanded && mobileShell">
        <span>{{ detailsSummary }}</span>
        <i class="bi bi-chevron-down" aria-hidden="true"></i>
      </summary>
      <dl v-if="meta.length" class="teacher-task-breakdown__meta">
        <div v-for="fact in meta" :key="fact.id" :class="fact.tone ? `is-${fact.tone}` : ''">
          <dt>
            <i v-if="fact.icon" :class="`bi ${fact.icon}`" aria-hidden="true"></i>
            {{ fact.label }}
          </dt>
          <dd>{{ fact.value }}</dd>
        </div>
      </dl>
      <article
        v-if="progressPercent !== null && progressLabel"
        class="teacher-task-breakdown__progress"
        :class="{ 'is-checks': usesChecksRow, 'is-checks-complete': usesChecksRow && checksComplete }"
      >
        <div
          v-if="usesChecksRow"
          class="teacher-task-breakdown__checks-row"
          role="status"
          :aria-label="checksStatusLabel"
        >
          <span class="teacher-task-breakdown__checks-mark" aria-hidden="true">
            <i :class="checksComplete ? 'bi bi-check-circle-fill' : 'bi bi-circle'"></i>
          </span>
          <span class="teacher-task-breakdown__checks-label">{{ checksStatusLabel }}</span>
          <span class="teacher-task-breakdown__checks-fraction">{{ checksFraction }}</span>
        </div>
        <template v-else>
          <div class="teacher-task-breakdown__progress-copy">
            <div class="teacher-task-breakdown__progress-topline">
              <span class="teacher-task-breakdown__progress-kicker">{{ requirementLabel }}</span>
              <strong class="teacher-task-breakdown__progress-value">{{ progressPercent }}%</strong>
            </div>
            <span class="teacher-task-breakdown__progress-count">{{ progressLabel }}</span>
          </div>
          <div
            class="teacher-task-breakdown__progress-bar"
            role="progressbar"
            :aria-valuenow="progressPercent"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-label="progressLabel"
          >
            <span :style="{ width: `${progressPercent}%` }"></span>
          </div>
        </template>
      </article>

      <section v-if="timeline.length" class="teacher-task-breakdown__timeline-panel" :aria-label="t('teacher.task_breakdown_timeline_title')">
        <h3 v-if="!mobileShell" class="teacher-task-breakdown__aside-title">{{ t('teacher.task_breakdown_timeline_title') }}</h3>
        <ol class="teacher-task-breakdown__timeline">
          <li v-for="step in timeline" :key="step.id" :class="step.state">
            <span class="teacher-task-breakdown__mark" aria-hidden="true">
              <i :class="`bi ${step.icon || 'bi-circle'}`"></i>
            </span>
            <div class="teacher-task-breakdown__step-copy">
              <strong>{{ step.label }}</strong>
              <p v-if="step.detail" class="teacher-task-breakdown__step-detail">{{ step.detail }}</p>
              <time v-if="step.when" :datetime="step.iso">{{ step.when }}</time>
              <span v-else-if="step.pending" class="teacher-task-breakdown__step-pending">{{ step.pending }}</span>
            </div>
          </li>
        </ol>
      </section>
    </component>

    <details v-if="!compact && attemptLog.length" class="teacher-task-breakdown__attempts" :open="mobileShell">
      <summary>{{ t('teacher.task_attempt_log_title') }}</summary>
      <ul>
        <li v-for="attempt in attemptLog" :key="attempt.key" class="teacher-task-breakdown__attempt-row">
          <div class="teacher-task-breakdown__attempt-main">
            <strong>{{ attempt.title }}</strong>
            <p v-if="attempt.note" class="teacher-task-breakdown__attempt-note">{{ attempt.note }}</p>
          </div>
          <div class="teacher-task-breakdown__attempt-meta">
            <time v-if="attempt.when" class="teacher-task-breakdown__attempt-when" :datetime="attempt.when">{{ attempt.when }}</time>
            <span v-if="attempt.score !== null" class="teacher-fact" :class="attempt.score >= 85 ? 'teacher-fact--good' : (attempt.score >= 65 ? 'teacher-fact--warn' : 'teacher-fact--danger')">{{ attempt.score }}%</span>
          </div>
        </li>
      </ul>
    </details>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import {
  assignmentCountsScoredChecks,
  assignmentProgressLabel,
  assignmentRequirementLabel,
  issueLabel,
} from '../../scripts/teacher/formatters'
import {
  resolveTaskLifecycle,
  TASK_LIFECYCLE,
  teacherTaskDetailTimeline,
  teacherTaskProgressPercent,
  teacherTaskStatusSummary,
} from '../../scripts/teacher/taskState'

export default {
  name: 'TeacherTaskDetailBreakdown',
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    recipient: { type: Object, required: true },
    formatWhen: { type: Function, required: true },
    breakdownId: { type: String, default: 'teacher-task-breakdown' },
    meta: { type: Array, default: () => [] },
    badges: { type: Array, default: () => [] },
    compact: { type: Boolean, default: false },
    expanded: { type: Boolean, default: false },
    showStatus: { type: Boolean, default: true },
  },
  computed: {
    isAiRecite() {
      return assignmentCountsScoredChecks(this.recipient?.assignment)
    },
    usesChecksRow() {
      return this.progressPercent !== null && Boolean(this.progressLabel)
    },
    statusSummary() {
      if (resolveTaskLifecycle(this.recipient) === TASK_LIFECYCLE.COMPLETED) return ''
      return teacherTaskStatusSummary(this.recipient, this.t.bind(this))
    },
    detailsSummary() {
      const due = this.meta.find((fact) => fact.id === 'due')
      if (due?.value && due.value !== '—') {
        return `${this.t('teacher.task_detail_breakdown_title')} · ${this.t('teacher.due')} ${due.value}`
      }
      return this.t('teacher.task_detail_breakdown_title')
    },
    timeline() {
      return teacherTaskDetailTimeline(this.recipient, this.t.bind(this), this.formatWhen)
    },
    progressPercent() {
      return teacherTaskProgressPercent(this.recipient)
    },
    progressLabel() {
      if (!this.recipient?.progress) return ''
      return assignmentProgressLabel(this.recipient, this.t.bind(this))
    },
    requirementLabel() {
      if (this.isAiRecite) return this.t('teacher.task_breakdown_checks_label')
      return assignmentRequirementLabel(this.recipient?.assignment || {}, this.t.bind(this))
    },
    checksProgress() {
      const progress = this.recipient?.progress
      if (!progress?.target) return null
      const target = Math.max(1, Number(progress.target))
      const raw = Math.max(0, Number(progress.activity_count ?? progress.completed ?? 0))
      const completed = Math.min(target, raw)
      return { completed, target }
    },
    checksFraction() {
      const progress = this.checksProgress
      if (!progress) return ''
      return `${progress.completed}/${progress.target}`
    },
    checksComplete() {
      const progress = this.checksProgress
      return Boolean(progress && progress.completed >= progress.target)
    },
    checksStatusLabel() {
      if (this.checksComplete) return this.t('teacher.task_breakdown_checks_all_complete')
      return this.progressLabel
    },
    attemptLog() {
      const attempts = Array.isArray(this.recipient?.attempts) ? this.recipient.attempts : []
      if (attempts.length < 2) return []
      return [...attempts]
        .sort((a, b) => Number(b.n) - Number(a.n))
        .map((attempt) => ({
          key: attempt.attempt_id || attempt.n,
          title: this.t('teacher.learner_attempt_row', { n: attempt.n }),
          when: attempt.completed_at ? this.formatWhen(attempt.completed_at) : '',
          score: typeof attempt.score === 'number' ? attempt.score : null,
          note: this.attemptNote(attempt),
        }))
    },
  },
  methods: {
    attemptNote(attempt) {
      const teacherNote = String(attempt?.teacher_note || '').trim()
      if (teacherNote && !teacherNote.startsWith('teacher.')) {
        return teacherNote
      }
      if (attempt?.issues) {
        const formatted = issueLabel(attempt.issues, this.t.bind(this), this.formatterLocale)
        if (formatted && formatted !== this.t('teacher.unavailable')) {
          return formatted
        }
      }
      return teacherNote.startsWith('teacher.') ? '' : teacherNote
    },
    badgeLabel(badge) {
      return typeof badge === 'string' ? badge : badge.label
    },
    badgeIcon(badge) {
      return typeof badge === 'string' ? '' : (badge.icon || '')
    },
  },
}
</script>
