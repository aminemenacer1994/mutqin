<template>
  <section
    v-if="visible"
    class="teacher-pane teacher-pane--flat teacher-overview-queue learner-home__checklist"
    data-testid="dashboard-daily-checklist"
    :aria-labelledby="headingId"
  >
    <header class="teacher-pane__head learner-home__section-head">
      <div class="teacher-pane__titles">
        <h2 :id="headingId" class="teacher-pane__title">{{ t('dashboard.home_today') }}</h2>
        <p v-if="checklist.progress.total" class="teacher-meta learner-home__checklist-summary">
          {{ progressLabel }}
        </p>
      </div>
      <button
        type="button"
        class="student-action btn btn-link dash-text-link"
        @click="$emit('view-all')"
        :aria-label="t('dashboard.home_all_tasks')"
        :title="t('dashboard.home_all_tasks')"
      >
        <i class="bi bi-three-dots" aria-hidden="true"></i>
        <span class="student-action__label">{{ t('dashboard.home_all_tasks') }}</span>
      </button>
    </header>

    <div class="teacher-pane__body learner-home__checklist-body">
    <div
      v-if="checklist.progress.total"
      class="learner-home__checklist-meter-wrap"
      role="status"
      :aria-label="progressLabel"
    >
      <span
        class="learner-home__checklist-meter"
        role="progressbar"
        :aria-valuemin="0"
        :aria-valuemax="checklist.progress.total"
        :aria-valuenow="checklist.progress.done"
        :aria-label="progressLabel"
      >
        <span
          class="learner-home__checklist-meter-fill"
          :style="{ width: `${checklist.progress.percent}%` }"
        ></span>
      </span>
    </div>

    <template>
      <div v-if="visibleTodo.length" class="learner-home__checklist-group">
        <h3 class="learner-home__checklist-subhead">{{ t('dashboard.home_daily_todo') }}</h3>
        <ul class="learner-home__checklist-list list-unstyled mb-0">
          <li
            v-for="item in visibleTodo"
            :key="item.key"
            class="learner-home__checklist-row"
            :class="`is-${item.marker}`"
          >
            <span
              class="learner-home__checklist-marker"
              :class="`is-${item.marker}`"
              aria-hidden="true"
            >
              <i :class="markerIcon(item.marker)"></i>
            </span>
            <div class="learner-home__checklist-copy">
              <span class="learner-home__checklist-label">{{ itemLabel(item) }}</span>
              <span class="teacher-meta learner-home__checklist-meta">{{ itemMeta(item) }}</span>
            </div>
            <button
              v-if="item.kind === 'assignment' && item.marker !== 'submitted' && item.row.teacher_access !== false"
              type="button"
              class="student-action btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm learner-home__checklist-open"
              :disabled="Boolean(disabledId)"
              @click="$emit('open-assignment', item.row)"
              :aria-label="actionLabel(item.row)"
              :title="actionLabel(item.row)"
            >
              <i class="bi bi-play-circle" aria-hidden="true"></i>
              <span class="student-action__label">{{ actionLabel(item.row) }}</span>
            </button>
            <span
              v-else
              class="teacher-badge learner-home__status is-muted learner-home__checklist-plan"
            >
              {{ item.marker === 'submitted' ? t('teacher.learner_assignments_filter_review') : t('dashboard.home_daily_plan_waiting') }}
            </span>
          </li>
        </ul>
      </div>

      <div v-if="visibleCompleted.length" class="learner-home__checklist-group">
        <h3 class="learner-home__checklist-subhead">{{ t('dashboard.home_daily_completed') }}</h3>
        <ul class="learner-home__checklist-list list-unstyled mb-0">
          <li
            v-for="item in visibleCompleted"
            :key="item.key"
            class="learner-home__checklist-row is-completed"
          >
            <span class="learner-home__checklist-marker is-completed" aria-hidden="true">
              <i class="bi bi-check2-circle"></i>
            </span>
            <div class="learner-home__checklist-copy">
              <span class="learner-home__checklist-label">{{ itemLabel(item) }}</span>
              <span class="teacher-meta learner-home__checklist-meta">{{ t('dashboard.home_daily_verified') }}</span>
            </div>
          </li>
        </ul>
      </div>
    </template>
    </div>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { DAILY_CHECKLIST_KIND, buildDailyChecklist } from '../../scripts/dashboard/studentDailyChecklist.js'
import { homeworkStatusLabelKey, resolveHomeworkIndicator } from '../../scripts/learning/homeworkStatus.js'
import { learnerPrimaryActionKey } from '../../scripts/teacher/learnerDashboard.js'
import { resolveViewerTimeZone } from '../../utils/appDateTime.js'

export default {
  name: 'LearnerDailyChecklist',
  mixins: [i18nMixin],
  props: {
    assignments: { type: Array, default: () => [] },
    plan: { type: Object, default: null },
    timeZone: { type: String, default: '' },
    disabledId: { type: [Number, String], default: null },
    show: { type: Boolean, default: true },
    excludeAssignmentIds: { type: Array, default: () => [] },
  },
  emits: ['open-assignment', 'view-all'],
  computed: {
    visible() {
      return this.show && (this.visibleTodo.length > 0 || this.visibleCompleted.length > 0)
    },
    headingId() {
      return 'learner-home-daily-checklist'
    },
    checklist() {
      const tz = this.timeZone || resolveViewerTimeZone()
      return buildDailyChecklist(this.assignments, this.plan, new Date(), tz)
    },
    visibleTodo() {
      const excluded = new Set(this.excludeAssignmentIds.map(Number))
      return this.checklist.todo.filter((item) => item.kind !== DAILY_CHECKLIST_KIND.ASSIGNMENT || !excluded.has(Number(item.row?.id)))
    },
    visibleCompleted() {
      const excluded = new Set(this.excludeAssignmentIds.map(Number))
      return this.checklist.completed.filter((item) => !excluded.has(Number(item.row?.id)))
    },
    progressLabel() {
      const { done, total } = this.checklist.progress
      if (!total) return this.t('dashboard.home_daily_checklist_clear')
      return this.t('dashboard.home_daily_progress', { done, total })
    },
  },
  methods: {
    itemLabel(item) {
      if (item.kind === DAILY_CHECKLIST_KIND.PLAN) {
        return item.row?.label || this.t('teacher.learner_my_plan')
      }
      const assignment = item.row?.assignment
      if (!assignment) return ''
      const range = assignment.ayah_start === assignment.ayah_end
        ? this.t('dashboard.ayah_n', { n: assignment.ayah_start })
        : this.t('dashboard.ayah_range', { start: assignment.ayah_start, end: assignment.ayah_end })
      const passage = assignment.surah_name ? `${assignment.surah_name} · ${range}` : range
      const custom = String(assignment.title || '').trim()
      if (!custom) return passage
      if (!passage || custom === passage) return custom
      return `${custom} · ${passage}`
    },
    itemMeta(item) {
      if (item.kind === DAILY_CHECKLIST_KIND.PLAN) {
        return this.t('teacher.learner_my_plan')
      }
      const indicator = resolveHomeworkIndicator(item.row)
      return this.t(homeworkStatusLabelKey(indicator))
    },
    markerIcon(marker) {
      const map = {
        completed: 'bi bi-check2-circle',
        submitted: 'bi bi-hourglass-split',
        in_progress: 'bi bi-arrow-repeat',
        overdue: 'bi bi-exclamation-circle',
        not_started: 'bi bi-circle',
      }
      return map[marker] || map.not_started
    },
    actionLabel(row) {
      const key = learnerPrimaryActionKey(row)
      if (key === 'redo') return this.t('teacher.coaching_practise_again')
      if (key === 'resume') return this.t('common.resume')
      return this.t('teacher.learner_upcoming_start')
    },
  },
}
</script>
