<template>
  <div
    class="teacher-workspace-skeleton"
    :class="[`teacher-workspace-skeleton--${variant}`, { 'is-compact': compact }]"
    role="status"
    aria-live="polite"
    aria-busy="true"
    :aria-label="ariaLabel"
  >
    <span class="visually-hidden">{{ ariaLabel }}</span>
    <p class="teacher-workspace-skeleton__lead" aria-hidden="true">
      <span class="app-status__spinner"></span>
      <span>{{ ariaLabel }}</span>
    </p>

    <template v-if="variant === 'overview'">
      <div class="teacher-workspace-skeleton__kpis" aria-hidden="true">
        <div v-for="n in 4" :key="`kpi-${n}`" class="teacher-skeleton teacher-workspace-skeleton__kpi" />
      </div>
      <div class="teacher-workspace-skeleton__facts teacher-skeleton" aria-hidden="true" />
      <div class="teacher-workspace-skeleton__columns" aria-hidden="true">
        <div class="teacher-skeleton teacher-workspace-skeleton__panel" />
        <div class="teacher-skeleton teacher-workspace-skeleton__panel" />
      </div>
    </template>

    <template v-else-if="variant === 'learner-home'">
      <div class="teacher-workspace-skeleton__learner-hero teacher-skeleton" aria-hidden="true" />
      <div class="teacher-workspace-skeleton__learner-stack" aria-hidden="true">
        <div class="teacher-skeleton teacher-workspace-skeleton__learner-card" />
        <div class="teacher-skeleton teacher-workspace-skeleton__learner-card" />
        <div class="teacher-skeleton teacher-workspace-skeleton__learner-card is-short" />
      </div>
    </template>

    <template v-else-if="variant === 'students'">
      <div class="teacher-table-shell teacher-table-shell--students teacher-workspace-skeleton__table-shell" aria-hidden="true">
        <div class="teacher-student-cards teacher-workspace-skeleton__student-cards">
          <div v-for="n in rowCount" :key="`sc-${n}`" class="teacher-skeleton teacher-workspace-skeleton__student-card" />
        </div>
        <div class="teacher-table-wrap">
          <table class="table align-middle mb-0 teacher-table teacher-table--students teacher-workspace-skeleton__table">
            <thead class="table-light">
              <tr>
                <th scope="col"><span class="visually-hidden">{{ t('teacher.select_student', { name: '' }) }}</span></th>
                <th scope="col">{{ t('teacher.col_name') }}</th>
                <th scope="col">{{ t('teacher.monitor_tasks') }}</th>
                <th scope="col">{{ t('teacher.monitor_outstanding') }}</th>
                <th scope="col">{{ t('teacher.last') }}</th>
                <th scope="col" class="text-end">{{ t('teacher.student_actions') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="n in rowCount" :key="`sr-${n}`" class="teacher-workspace-skeleton__table-row">
                <td colspan="6">
                  <div class="teacher-skeleton teacher-workspace-skeleton__row-bar" />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    <template v-else-if="variant === 'attendance'">
      <div class="teacher-workspace-skeleton__attendance-nav teacher-skeleton" aria-hidden="true" />
      <div class="teacher-workspace-skeleton__attendance-week teacher-skeleton" aria-hidden="true" />
      <div class="teacher-attendance__scroll teacher-attendance__roster-card teacher-workspace-skeleton__attendance-roster" aria-hidden="true">
        <div class="teacher-workspace-skeleton__attendance-head teacher-skeleton" />
        <ul class="teacher-attendance__roster-list teacher-workspace-skeleton__attendance-rows">
          <li v-for="n in rowCount" :key="`ar-${n}`" class="teacher-workspace-skeleton__attendance-row">
            <span class="teacher-skeleton teacher-workspace-skeleton__attendance-avatar" />
            <span class="teacher-skeleton teacher-workspace-skeleton__attendance-name" />
            <span class="teacher-skeleton teacher-workspace-skeleton__attendance-actions" />
          </li>
        </ul>
      </div>
    </template>

    <template v-else-if="variant === 'assignments'">
      <div class="teacher-homework-cards teacher-workspace-skeleton__homework-cards" aria-hidden="true">
        <div v-for="n in rowCount" :key="`hc-${n}`" class="teacher-skeleton teacher-workspace-skeleton__homework-card" />
      </div>
      <div class="teacher-homework-table-shell teacher-table-shell teacher-workspace-skeleton__table-shell" aria-hidden="true">
        <div class="teacher-table-wrap">
          <table class="table align-middle mb-0 teacher-table teacher-table--homework">
            <thead>
              <tr>
                <th scope="col">{{ t('teacher.student') }}</th>
                <th scope="col" class="teacher-homework-desc-head">{{ t('teacher.nav_assignments') }}</th>
                <th scope="col">{{ t('teacher.due') }}</th>
                <th scope="col">{{ t('teacher.col_status') }}</th>
                <th scope="col" class="text-end">{{ t('teacher.student_actions') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="n in rowCount" :key="`hr-${n}`">
                <td colspan="5">
                  <div class="teacher-skeleton teacher-workspace-skeleton__row-bar" />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    <template v-else-if="variant === 'profile'">
      <article class="teacher-skeleton teacher-workspace-skeleton__profile-hero" aria-hidden="true" />
      <div class="teacher-workspace-skeleton__profile-tabs" aria-hidden="true">
        <span v-for="n in 5" :key="`pt-${n}`" class="teacher-skeleton teacher-workspace-skeleton__profile-tab" />
      </div>
      <div class="teacher-workspace-skeleton__profile-body" aria-hidden="true">
        <div class="teacher-skeleton teacher-workspace-skeleton__panel" />
      </div>
    </template>

    <template v-else-if="variant === 'learner-assignments'">
      <div class="teacher-workspace-skeleton__learner-intro teacher-skeleton" aria-hidden="true" />
      <div class="teacher-workspace-skeleton__learner-toolbar teacher-skeleton" aria-hidden="true" />
      <ul class="teacher-workspace-skeleton__learner-tasks" aria-hidden="true">
        <li v-for="n in rowCount" :key="`lt-${n}`">
          <div class="teacher-skeleton teacher-workspace-skeleton__learner-task" />
        </li>
      </ul>
    </template>

    <template v-else-if="variant === 'learner-task-rows'">
      <ul class="teacher-workspace-skeleton__learner-tasks" aria-hidden="true">
        <li v-for="n in rowCount" :key="`ltr-${n}`">
          <div class="teacher-skeleton teacher-workspace-skeleton__learner-task" />
        </li>
      </ul>
    </template>

    <template v-else-if="variant === 'task-list'">
      <div v-for="n in rowCount" :key="`tl-${n}`" class="teacher-skeleton teacher-workspace-skeleton__task-row" aria-hidden="true" />
    </template>

    <template v-else-if="variant === 'metrics'">
      <div class="teacher-workspace-skeleton__metrics" aria-hidden="true">
        <div v-for="n in 3" :key="`m-${n}`" class="teacher-skeleton teacher-workspace-skeleton__metric" />
      </div>
    </template>

    <template v-else>
      <div v-for="n in rowCount" :key="`fb-${n}`" class="teacher-skeleton" aria-hidden="true" />
    </template>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'

export default {
  name: 'TeacherWorkspaceSkeleton',
  mixins: [i18nMixin],
  props: {
    variant: {
      type: String,
      default: 'blocks',
      validator: (value) => [
        'blocks',
        'overview',
        'learner-home',
        'students',
        'attendance',
        'assignments',
        'profile',
        'learner-assignments',
        'learner-task-rows',
        'task-list',
        'metrics',
      ].includes(value),
    },
    rows: { type: Number, default: 0 },
    compact: { type: Boolean, default: false },
    labelKey: { type: String, default: '' },
  },
  computed: {
    rowCount() {
      if (this.rows > 0) return this.rows
      if (this.variant === 'attendance') return 8
      if (this.variant === 'students' || this.variant === 'assignments') return 6
      if (this.compact) return 3
      return 4
    },
    ariaLabel() {
      return this.labelKey ? this.t(this.labelKey) : this.t('teacher.loading')
    },
  },
}
</script>