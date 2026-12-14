<template>
  <section class="parent-home parent-homework teacher-stack">
    <header class="teacher-page-header teacher-page-header--actions">
      <div>
        <p class="teacher-kicker">{{ t('parent.workspace_label') }}</p>
        <h1 class="teacher-page-header__title">{{ t('parent.nav_learning') }}</h1>
      </div>
    </header>

    <div
      v-if="children.length && shared"
      class="parent-pills parent-homework-status-tabs"
      role="group"
      :aria-label="t('parent.filter_status')"
    >
      <button
        v-for="item in statusFilters"
        :key="item.id"
        type="button"
        :class="{ 'is-active': filters.status === item.id }"
        :aria-pressed="filters.status === item.id ? 'true' : 'false'"
        @click="updateFilter('status', item.id)"
      >
        {{ t(item.label) }}
      </button>
    </div>

    <div v-if="children.length && shared" class="parent-filters parent-homework-toolbar" :class="{ 'is-expanded': filtersOpen }">
      <button
        type="button"
        class="parent-homework-toolbar__toggle"
        :aria-expanded="filtersOpen ? 'true' : 'false'"
        @click="filtersOpen = !filtersOpen"
      >
        <i class="bi bi-funnel" aria-hidden="true"></i>
        {{ t('parent.filter_label') }}
      </button>
      <ParentChildLearningFilters
        :activity="filters.activity"
        :status="filters.status"
        :from="filters.from"
        :to="filters.to"
        :expanded="filtersOpen"
        hide-status
        @activity="updateFilter('activity', $event)"
        @status="updateFilter('status', $event)"
        @from="updateFilter('from', $event)"
        @to="updateFilter('to', $event)"
      />
    </div>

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
      :title="t('parent.permission_assignments_title')"
      :description="t('parent.permission_assignments')"
    />
    <div v-else-if="loading" class="parent-homework-loading" role="status">
      <div class="parent-homework-skeleton__toolbar teacher-skeleton" aria-hidden="true"></div>
      <div v-for="n in 3" :key="n" class="teacher-skeleton parent-homework-skeleton__card"></div>
      <span class="visually-hidden">{{ t('parent.loading') }}</span>
    </div>
    <NetworkFallback v-else-if="error" @retry="$emit('reload')" />
    <template v-else>
      <div v-if="filtersActive" class="parent-homework-toolbar__meta">
        <p class="parent-count">{{ listHint }}</p>
        <button v-if="filtersActive" type="button" class="parent-homework-reset" @click="resetFilters">
          {{ t('parent.filter_reset') }}
        </button>
      </div>
      <p v-if="truncated" class="parent-note">{{ t('parent.homework_truncated') }}</p>
      <div v-if="!sortedRows.length" class="parent-homework-empty">
        <TeacherEmpty
          icon="bi bi-check2-circle"
          :variant="filtersActive ? 'no-results' : 'empty'"
          :title="emptyTitle"
          :description="emptyDescription"
          :action-label="filtersActive ? t('parent.filter_reset') : ''"
          @action="resetFilters"
        />
      </div>
      <template v-else>
        <div id="parent-homework-breakdown" class="parent-homework-breakdown">
          <section
            v-for="group in groupedRows"
            :key="group.key"
            class="parent-homework-group"
            :aria-labelledby="`parent-homework-group-${group.key}`"
          >
            <div class="parent-homework-table-wrap">
              <header class="parent-homework-group__head">
                <h2 :id="`parent-homework-group-${group.key}`" class="parent-homework-group__title">
                  {{ groupTitle(group.key) }}
                </h2>
              </header>
              <table class="parent-homework-table">
                <thead>
                  <tr>
                    <th v-if="children.length > 1" scope="col">{{ t('parent.table_child') }}</th>
                    <th scope="col">{{ t('parent.homework_table_task') }}</th>
                    <th scope="col">{{ t('parent.homework_table_activity') }}</th>
                    <th scope="col">{{ t('parent.homework_table_due') }}</th>
                    <th scope="col">{{ t('parent.homework_table_status') }}</th>
                    <th scope="col"><span class="visually-hidden">{{ t('parent.table_actions') }}</span></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in group.rows" :key="item.id">
                    <td v-if="children.length > 1" :data-label="t('parent.table_child')">{{ item.child_name }}</td>
                    <td class="parent-homework-table__task" :dir="titleDir(item)" :data-label="t('parent.homework_table_task')">{{ taskTitle(item) }}</td>
                    <td :data-label="t('parent.homework_table_activity')">{{ categoryLabel(item) }}</td>
                    <td :data-label="t('parent.homework_table_due')">{{ dueLabel(item) }}</td>
                    <td :data-label="t('parent.homework_table_status')">
                      <span class="parent-status" :class="statusClass(item.display_status)">
                        {{ statusLabel(item.display_status) }}
                      </span>
                    </td>
                    <td class="parent-homework-table__action">
                      <button type="button" class="parent-row-action" :class="statusClass(item.display_status)" @click="openDetail(item)">
                        {{ t('parent.open_learning') }}
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                      </button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>
        </div>
      </template>
    </template>

    <TeacherDialog
      class="parent-homework-detail"
      data-testid="parent-homework-detail-modal"
      :open="Boolean(active)"
      :title="active ? detailTitle(active) : ''"
      :title-dir="active && !active.child_name ? titleDir(active) : ''"
      :size="detailWide ? 'xl' : 'lg'"
      :close-label="t('parent.modal_close')"
      @close="closeDetail"
    >
      <template v-if="active">
        <div class="parent-homework-read" :class="{ 'is-stacked': !detailWide }">
          <p class="parent-homework-read__lead">
            <span v-if="active.child_name" :dir="titleDir(active)">{{ taskTitle(active) }}</span>
            <span v-if="categoryLabel(active)">{{ categoryLabel(active) }}</span>
            <span class="parent-status" :class="statusClass(active.display_status)">{{ statusLabel(active.display_status) }}</span>
          </p>

          <div v-if="detailWide" class="parent-homework-read__page" dir="rtl">
            <PublishedMushafPassage
              part="page"
              :annotations="active.mushaf_annotations || []"
              :surah="passageSurah(active)"
              :ayah-from="passageFrom(active)"
              :ayah-to="passageTo(active)"
              :title="t('parent.homework_mushaf_title')"
            />
          </div>

          <div class="parent-homework-read__side" :aria-label="taskTitle(active)">
            <dl v-if="dialogFields(active).length" class="parent-homework-read__facts">
              <div v-for="field in dialogFields(active)" :key="field.key" class="parent-homework-read__fact">
                <dt>{{ field.label }}</dt>
                <dd>{{ field.value }}</dd>
              </div>
            </dl>

            <section v-if="reviewedAssessment(active)" class="parent-homework-read__section">
              <h3>
                {{ t('parent.assessment_heading') }}
                <span v-if="reportScore(active) !== null">{{ reportScore(active) }}%</span>
              </h3>
              <ParentAssessmentCard :assessment="reviewedAssessment(active)" />
            </section>

            <section v-if="publishedFeedback(active)" class="parent-homework-read__section">
              <h3>{{ t('parent.teacher_feedback') }}</h3>
              <p v-if="publishedFeedback(active).body" dir="auto">{{ publishedFeedback(active).body }}</p>
              <TeacherAudioFeedbackPlayer
                v-if="publishedFeedback(active).audio?.available && publishedFeedback(active).audio?.url"
                :src="publishedFeedback(active).audio.url"
                :duration-ms="publishedFeedback(active).audio.duration_ms"
                compact
              />
            </section>

            <section v-if="hasInstructions(active)" class="parent-homework-read__section">
              <h3>{{ t('parent.instructions') }}</h3>
              <p v-if="active.instructions" dir="auto">{{ active.instructions }}</p>
              <p v-if="assignmentFeedback(active)" dir="auto">{{ assignmentFeedback(active) }}</p>
              <p v-if="termHelp(active)" class="parent-homework-read__note">{{ termHelp(active) }}</p>
              <TeacherAudioFeedbackPlayer
                v-if="assignmentVoiceInstruction(active)?.available && assignmentVoiceInstruction(active)?.url"
                :src="assignmentVoiceInstruction(active).url"
                :duration-ms="assignmentVoiceInstruction(active).duration_ms"
                compact
                :play-label="t('teacher.assignment_voice_instruction_label')"
                :pause-label="t('teacher.pause_recording')"
              />
              <TeacherAudioFeedbackPlayer
                v-if="assignmentRecitationDemo(active)?.available && assignmentRecitationDemo(active)?.url"
                :src="assignmentRecitationDemo(active).url"
                :duration-ms="assignmentRecitationDemo(active).duration_ms"
                compact
                :play-label="t('teacher.assignment_recitation_demo_label')"
                :pause-label="t('teacher.pause_recording')"
              />
            </section>

            <section v-if="submissionRecording(active)" class="parent-homework-read__section">
              <h3>{{ t('parent.recording_label') }}</h3>
              <audio class="w-100" controls :src="submissionRecording(active)" preload="none">{{ t('parent.recording_label') }}</audio>
            </section>

            <section v-if="hasMushafNotes(active)" class="parent-homework-read__section">
              <h3>{{ t('parent.homework_mushaf_title') }}</h3>
              <PublishedMushafPassage
                part="notes"
                :annotations="active.mushaf_annotations || []"
                :surah="passageSurah(active)"
                :ayah-from="passageFrom(active)"
                :ayah-to="passageTo(active)"
                :title="t('parent.homework_mushaf_title')"
              />
            </section>

            <section v-if="historyRows(active).length" class="parent-homework-read__section">
              <h3>{{ t('parent.homework_timeline') }}</h3>
              <ol class="parent-homework-timeline">
                <li v-for="(step, index) in historyRows(active)" :key="`${step.label}-${index}`">
                  <span class="parent-homework-timeline__dot" aria-hidden="true"></span>
                  <div>
                    <strong>{{ step.label }}</strong>
                    <time v-if="step.when" :datetime="step.when">{{ step.whenLabel }}</time>
                  </div>
                </li>
              </ol>
            </section>

            <p v-if="!detailHasContent(active) && !detailWide" class="parent-homework-read__note">{{ t('parent.task_no_note') }}</p>
          </div>
        </div>
      </template>
    </TeacherDialog>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { activityName, formatWhen, passageLabel } from '../../scripts/parent/dashboard'
import {
  hasLearningFiltersActive,
  assignmentRecitationDemo,
  assignmentVoiceInstruction,
  homeworkDetailHasContent,
  homeworkDisplayStatusClass,
  learningTermHelp,
  passageTitleDirection,
  resetLearningFilters,
  publishedHomeworkFeedback,
  sharedReviewedAssessment,
  sortLearningRows,
  visibleAssignmentFeedback,
} from '../../scripts/parent/familyLearning'
import {
  homeworkIndicatorFromDisplayStatus,
  homeworkStatusLabelKey,
} from '../../scripts/learning/homeworkStatus'
import { groupHomeworkRows, historyLabelKey } from '../../scripts/parent/homeworkGroups'
import { homeworkDetailFields } from '../../scripts/parent/homeworkBreakdown'
import PublishedMushafPassage from '../shared/PublishedMushafPassage.vue'
import ParentAssessmentCard from './ParentAssessmentCard.vue'
import ParentChildLearningFilters from './ParentChildLearningFilters.vue'
import TeacherDialog from '../teacher/TeacherDialog.vue'
import TeacherEmpty from '../teacher/TeacherEmpty.vue'
import TeacherAudioFeedbackPlayer from '../teacher/TeacherAudioFeedbackPlayer.vue'
import NetworkFallback from '../NetworkFallback.vue'

export default {
  name: 'ParentFamilyLearning',
  components: {
    PublishedMushafPassage,
    ParentAssessmentCard,
    ParentChildLearningFilters,
    TeacherAudioFeedbackPlayer,
    TeacherDialog,
    TeacherEmpty,
    NetworkFallback,
  },
  mixins: [i18nMixin],
  props: {
    children: { type: Array, default: () => [] },
    rows: { type: Array, default: () => [] },
    selectedId: { type: Number, default: null },
    shared: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    error: { type: Boolean, default: false },
    truncated: { type: Boolean, default: false },
    filters: { type: Object, default: () => ({ activity: null, status: 'all', from: '', to: '' }) },
    focusAssignmentId: { type: Number, default: null },
  },
  emits: ['select-child', 'filter', 'reload', 'focus-cleared', 'supervision-updated', 'feedback-seen-updated'],
  data() {
    return {
      active: null,
      filtersOpen: false,
      statusFilters: [
        { id: 'all', label: 'parent.filter_all_statuses' },
        { id: 'pending', label: 'parent.homework_pending' },
        { id: 'overdue', label: 'parent.homework_overdue' },
        { id: 'awaiting_confirmation', label: 'parent.homework_status_awaiting_review' },
        { id: 'completed', label: 'parent.homework_completed' },
      ],
    }
  },
  watch: {
    rows: {
      immediate: true,
      handler() {
        this.openFocusedAssignment()
      },
    },
    focusAssignmentId() {
      this.openFocusedAssignment()
    },
    loading(next, prev) {
      if (prev && !next) {
        this.openFocusedAssignment()
      }
    },
  },
  computed: {
    groupedRows() {
      return groupHomeworkRows(this.sortedRows)
    },
    childSelectValue() {
      return this.selectedId ? String(this.selectedId) : ''
    },
    sortedRows() {
      return sortLearningRows(this.rows)
    },
    filtersActive() {
      return hasLearningFiltersActive(this.filters)
    },
    listHint() {
      const count = this.sortedRows.length
      return count === 1
        ? this.t('parent.homework_showing_one')
        : this.t('parent.homework_showing', { count })
    },
    emptyTitle() {
      return this.filtersActive
        ? this.t('parent.homework_empty_filter')
        : this.t('parent.homework_empty_title')
    },
    emptyDescription() {
      if (this.filtersActive) return this.t('parent.homework_empty_filter_desc')
      return this.t('parent.homework_empty_desc')
    },
    detailWide() {
      return this.passageSurah(this.active) > 0 && this.passageFrom(this.active) > 0
    },
  },
  methods: {
    openFocusedAssignment() {
      const id = Number(this.focusAssignmentId || 0)
      if (!id || this.loading || !this.rows.length) return
      const match = this.sortedRows.find((row) => Number(row.id) === id)
      if (match) {
        this.active = match
        this.$emit('focus-cleared')
      }
    },
    detailFields(item) {
      return homeworkDetailFields(this.t, item)
    },
    dialogFields(item) {
      return this.detailFields(item).filter((field) => field.key !== 'passage' && field.key !== 'activity')
    },
    detailTitle(item) {
      return item?.child_name || this.taskTitle(item)
    },
    passageSurah(item) {
      return Number(item?.assignment?.surah_number || 0)
    },
    passageFrom(item) {
      return Number(item?.assignment?.ayah_start || 0)
    },
    passageTo(item) {
      return Number(item?.assignment?.ayah_end || item?.assignment?.ayah_start || 0)
    },
    hasInstructions(item) {
      return Boolean(item?.instructions || this.assignmentFeedback(item) || this.assignmentVoiceInstruction(item) || this.assignmentRecitationDemo(item) || this.termHelp(item))
    },
    hasMushafNotes(item) {
      return (item?.mushaf_annotations || []).some((row) => row && row.is_published !== false && !row.is_draft)
    },
    reportScore(item) {
      const value = this.reviewedAssessment(item)?.word_match_percent
      return value === null || value === undefined || value === '' ? null : value
    },
    openDetail(item) {
      this.active = item
      this.$emit('focus-cleared')
    },
    dueLabel(item) {
      const due = item?.assignment?.due_at
      return due ? formatWhen(due) : this.t('parent.not_yet')
    },
    submissionRecording(item) {
      const assessment = item?.latest_assessment
      if (!assessment?.has_recording || !assessment?.recording_url) return ''
      return assessment.recording_url
    },
    closeDetail() {
      this.active = null
      this.$emit('focus-cleared')
    },
    termHelp(item) {
      return learningTermHelp(this.t, item)
    },
    groupTitle(key) {
      const labelKey = `parent.homework_group_${key}`
      const label = this.t(labelKey)
      return label && label !== labelKey ? label : key
    },
    historyRows(item) {
      const rows = Array.isArray(item?.history) ? item.history : []
      return rows.map((row) => {
        const labelKey = historyLabelKey(row.label)
        const label = labelKey ? this.t(labelKey) : row.label
        const when = row.at || ''
        return {
          label,
          when,
          whenLabel: when ? formatWhen(when) : '',
        }
      })
    },
    onChildChange(event) {
      const value = Number(event.target.value || 0)
      this.$emit('select-child', value > 0 ? value : null)
    },
    updateFilter(key, value) {
      this.$emit('filter', { ...this.filters, [key]: value || (key === 'status' ? 'all' : key === 'activity' ? null : '') })
    },
    resetFilters() {
      this.$emit('filter', resetLearningFilters())
    },
    viewLabel(item) {
      return `${this.t('parent.open_learning')}: ${this.taskTitle(item)}`
    },
    taskTitle(item) {
      const assignment = item.assignment || {}
      return passageLabel(assignment) || activityName(this.t, assignment.activity) || this.t('parent.nav_learning')
    },
    titleDir(item) {
      return passageTitleDirection(this.taskTitle(item))
    },
    categoryLabel(item) {
      return activityName(this.t, item.assignment?.activity)
    },
    cardMeta(item) {
      const assignment = item.assignment || {}
      return [
        item.child_name,
        item.teacher_name,
        assignment.due_at ? this.t('parent.homework_due_short', { when: formatWhen(assignment.due_at) }) : '',
      ].filter(Boolean).join(' · ')
    },
    assignmentFeedback: visibleAssignmentFeedback,
    assignmentVoiceInstruction,
    assignmentRecitationDemo,
    publishedFeedback: publishedHomeworkFeedback,
    reviewedAssessment: sharedReviewedAssessment,
    detailHasContent: homeworkDetailHasContent,
    statusLabel(status) {
      const key = homeworkStatusLabelKey(homeworkIndicatorFromDisplayStatus(status))
      const label = this.t(key)
      return label && label !== key ? label : status
    },
    statusClass(status) {
      return homeworkDisplayStatusClass(status)
    },
  },
}
</script>