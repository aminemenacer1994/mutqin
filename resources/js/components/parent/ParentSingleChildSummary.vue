<template>
  <article class="parent-child-summary">
    <header class="parent-child-summary__head">
      <span class="parent-avatar parent-avatar--lg" aria-hidden="true">{{ initial(child.name) }}</span>
      <div class="parent-child-summary__identity">
        <h2 class="parent-child-summary__title">
          <button type="button" class="parent-child-summary__profile-link" @click="$emit('open-profile', child.id)">
            {{ child.name }}
            <i class="bi bi-chevron-right" aria-hidden="true"></i>
          </button>
        </h2>
      </div>
    </header>

    <div class="parent-child-summary__boards">
      <section class="parent-child-board" :aria-label="t('parent.single_child_homework')">
        <p v-if="!upcoming.length" class="parent-child-board__empty">{{ t('parent.homework_empty_desc') }}</p>
        <div v-else class="teacher-table-shell parent-child-table-wrap">
          <header class="parent-child-board__head">
            <h3>{{ t('parent.single_child_homework') }}</h3>
          </header>
          <div class="teacher-table-wrap">
          <table class="teacher-table parent-child-table">
            <thead>
              <tr>
                <th scope="col">{{ t('parent.homework_table_task') }}</th>
                <th scope="col">{{ t('parent.homework_table_due') }}</th>
                <th scope="col">{{ t('parent.homework_table_status') }}</th>
                <th scope="col"><span class="visually-hidden">{{ t('parent.table_actions') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in upcoming" :key="row.id">
                <td class="parent-child-table__task" :data-label="t('parent.homework_table_task')">
                  <span class="parent-child-table__task-title">{{ taskTitle(row) }}</span>
                  <small v-if="row.teacher_name">{{ row.teacher_name }}</small>
                </td>
                <td class="parent-child-table__due" :data-label="t('parent.homework_table_due')">{{ taskDue(row) }}</td>
                <td class="parent-child-table__status" :data-label="t('parent.homework_table_status')">
                  <span class="parent-status" :class="taskStatusClass(row)">{{ taskStatusLabel(row) }}</span>
                </td>
                <td class="parent-child-table__action">
                  <button type="button" class="btn btn-sm btn-primary" @click="$emit('open-learning', child.id, row.id)">
                    {{ t('parent.open_learning') }}
                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
          </div>
        </div>
      </section>
    </div>
  </article>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import {
  activityName,
  formatWhen,
  initial,
  passageLabel,
} from '../../scripts/parent/dashboard'
import {
  homeworkForChild,
  homeworkRowStatusClass,
  upcomingHomeworkRows,
} from '../../scripts/parent/homeDashboard'
import { homeworkRowStatusLabelKey } from '../../scripts/parent/familyLearning'

export default {
  name: 'ParentSingleChildSummary',
  mixins: [i18nMixin],
  props: {
    child: { type: Object, required: true },
    homework: { type: Array, default: () => [] },
  },
  emits: ['open-learning', 'open-progress', 'open-messages', 'open-profile'],
  computed: {
    childRows() {
      return homeworkForChild(this.homework, this.child.id)
    },
    upcoming() {
      return upcomingHomeworkRows(this.childRows, 4)
    },
  },
  methods: {
    initial,
    formatWhen,
    taskTitle(row) {
      return [activityName(this.t, row.activity), passageLabel(row)].filter(Boolean).join(' · ') || this.t('parent.nav_learning')
    },
    taskDue(row) {
      return row.due_at ? formatWhen(row.due_at) : this.t('parent.not_yet')
    },
    taskStatusLabel(row) {
      if (row.overdue) return this.t('learning.homework_status_overdue')
      if (row.due_soon) return this.t('parent.homework_due_soon')
      return this.t(homeworkRowStatusLabelKey({
        display_status: row.display_status || row.status || 'pending',
      }))
    },
    taskStatusClass(row) {
      return homeworkRowStatusClass(row)
    },
  },
}
</script>
