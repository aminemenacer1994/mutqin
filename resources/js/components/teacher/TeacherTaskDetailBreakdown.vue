<template>
  <section class="teacher-task-breakdown" :aria-labelledby="breakdownId">
    <header class="teacher-task-breakdown__hero">
      <p :id="breakdownId" class="visually-hidden">{{ t('teacher.task_detail_breakdown_title') }}</p>
      <p v-if="statusSummary" class="teacher-task-breakdown__status">{{ statusSummary }}</p>
      <p v-if="nextStepHint" class="teacher-task-breakdown__next">{{ nextStepHint }}</p>
    </header>

    <dl v-if="meta.length" class="teacher-task-breakdown__meta">
      <div v-for="fact in meta" :key="fact.id" :class="fact.tone ? `is-${fact.tone}` : ''">
        <dt>
          <i v-if="fact.icon" :class="`bi ${fact.icon}`" aria-hidden="true"></i>
          {{ fact.label }}
        </dt>
        <dd>{{ fact.value }}</dd>
      </div>
    </dl>

    <ul v-if="badges.length" class="teacher-task-breakdown__badges">
      <li v-for="badge in badges" :key="badgeLabel(badge)">
        <i v-if="badgeIcon(badge)" :class="`bi ${badgeIcon(badge)}`" aria-hidden="true"></i>
        {{ badgeLabel(badge) }}
      </li>
    </ul>

    <div class="teacher-task-breakdown__layout">
      <div class="teacher-task-breakdown__main">
        <article
          v-if="progressPercent !== null && progressLabel"
          class="teacher-task-breakdown__progress"
          :class="{ 'is-ai': isAiRecite }"
        >
          <div class="teacher-task-breakdown__progress-head">
            <i :class="isAiRecite ? 'bi bi-soundwave' : 'bi bi-bullseye'" aria-hidden="true"></i>
            <div>
              <span class="teacher-task-breakdown__progress-kicker">{{ requirementLabel }}</span>
              <strong class="teacher-task-breakdown__progress-value">{{ progressLabel }}</strong>
            </div>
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
          <p v-if="isAiRecite" class="teacher-task-breakdown__progress-note">{{ t('teacher.task_breakdown_ai_progress_note') }}</p>
        </article>

        <details v-if="isAiRecite && requirementHelp" class="teacher-task-breakdown__help">
          <summary>{{ t('teacher.how_checks_work') }}</summary>
          <p>{{ requirementHelp }}</p>
          <p class="teacher-task-breakdown__disclaimer">{{ t('teacher.playback_ai_wording_only') }}</p>
        </details>
        <p v-else-if="requirementHelp" class="teacher-task-breakdown__help-line">{{ requirementHelp }}</p>

        <p v-if="requirementAiNote" class="teacher-task-breakdown__ai-note">
          <i class="bi bi-info-circle" aria-hidden="true"></i>
          <span>{{ requirementAiNote }}</span>
        </p>
      </div>

      <aside v-if="timeline.length" class="teacher-task-breakdown__aside" :aria-label="t('teacher.task_breakdown_timeline_title')">
        <h3 class="teacher-task-breakdown__aside-title">{{ t('teacher.task_breakdown_timeline_title') }}</h3>
        <ol class="teacher-task-breakdown__timeline">
          <li v-for="step in timeline" :key="step.id" :class="step.state">
            <span class="teacher-task-breakdown__mark" aria-hidden="true">
              <i :class="`bi ${step.icon || 'bi-circle'}`"></i>
            </span>
            <div>
              <strong>{{ step.label }}</strong>
              <p v-if="step.detail" class="teacher-task-breakdown__step-detail">{{ step.detail }}</p>
              <time v-if="step.when" :datetime="step.iso">{{ step.when }}</time>
              <span v-else-if="step.pending" class="teacher-task-breakdown__step-pending">{{ step.pending }}</span>
            </div>
          </li>
        </ol>
      </aside>
    </div>

    <section v-if="attemptLog.length" class="teacher-task-breakdown__attempts" :aria-label="t('teacher.task_attempt_log_title')">
      <h3 class="teacher-task-breakdown__aside-title">{{ t('teacher.task_attempt_log_title') }}</h3>
      <ul>
        <li v-for="attempt in attemptLog" :key="attempt.key">
          <strong>{{ attempt.title }}</strong>
          <span v-if="attempt.when" class="teacher-task-breakdown__attempt-when">{{ attempt.when }}</span>
          <span v-if="attempt.score !== null" class="teacher-fact" :class="attempt.score >= 85 ? 'teacher-fact--good' : (attempt.score >= 65 ? 'teacher-fact--warn' : 'teacher-fact--danger')">{{ attempt.score }}%</span>
          <p v-if="attempt.note" class="teacher-task-breakdown__attempt-note">{{ attempt.note }}</p>
        </li>
      </ul>
    </section>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import {
  assignmentAttemptHelp,
  assignmentCountsScoredChecks,
  assignmentProgressLabel,
  assignmentRequirementAiNote,
  assignmentRequirementLabel,
} from '../../scripts/teacher/formatters'
import {
  teacherTaskDetailTimeline,
  teacherTaskNextStepHint,
  teacherTaskProgressPercent,
  teacherTaskStatusSummary,
} from '../../scripts/teacher/taskState'

export default {
  name: 'TeacherTaskDetailBreakdown',
  mixins: [i18nMixin],
  props: {
    recipient: { type: Object, required: true },
    formatWhen: { type: Function, required: true },
    breakdownId: { type: String, default: 'teacher-task-breakdown' },
    meta: { type: Array, default: () => [] },
    badges: { type: Array, default: () => [] },
  },
  computed: {
    isAiRecite() {
      return assignmentCountsScoredChecks(this.recipient?.assignment)
    },
    statusSummary() {
      return teacherTaskStatusSummary(this.recipient, this.t.bind(this))
    },
    nextStepHint() {
      return teacherTaskNextStepHint(this.recipient, this.t.bind(this))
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
    requirementHelp() {
      return assignmentAttemptHelp(this.recipient, this.t.bind(this))
    },
    requirementAiNote() {
      return assignmentRequirementAiNote(this.recipient, this.t.bind(this))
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
          note: String(attempt.teacher_note || '').trim(),
        }))
    },
  },
  methods: {
    badgeLabel(badge) {
      return typeof badge === 'string' ? badge : badge.label
    },
    badgeIcon(badge) {
      return typeof badge === 'string' ? '' : (badge.icon || '')
    },
  },
}
</script>