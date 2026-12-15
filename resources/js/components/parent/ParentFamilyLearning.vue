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
            <div class="teacher-table-shell teacher-homework-table-shell parent-homework-table-wrap">
              <header class="parent-homework-group__head">
                <h2 :id="`parent-homework-group-${group.key}`" class="parent-homework-group__title">
                  {{ groupTitle(group.key) }}
                </h2>
              </header>
              <div class="teacher-table-wrap">
              <table class="teacher-table parent-homework-table">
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
                      <button type="button" class="btn btn-sm btn-primary" @click="openDetail(item)">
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
      </template>
    </template>

    <TeacherDialog
      class="parent-homework-detail student-platform-modal"
      :class="{ 'teacher-playback-studio is-studio': studioOpen }"
      data-testid="parent-homework-detail-modal"
      :open="Boolean(active)"
      :title="active ? modalTitle(active) : ''"
      :title-dir="active ? titleDir(active) : ''"
      :size="studioOpen ? 'xl' : 'lg'"
      compact
      :close-label="t('parent.modal_close')"
      @close="closeDetail"
    >
      <template v-if="active && studioOpen" #pills>
        <span class="teacher-playback__crumb" :class="statusTone(active)">{{ statusLabel(active.display_status) }}</span>
      </template>

      <ParentHomeworkStudioRead v-if="active && studioOpen" :item="active" />

      <template v-else-if="active">
        <div class="parent-homework-read is-stacked">
          <p class="parent-homework-read__lead">
            <span v-if="active.child_name" :dir="titleDir(active)">{{ taskTitle(active) }}</span>
            <span v-if="categoryLabel(active)">{{ categoryLabel(active) }}</span>
            <span class="parent-status" :class="statusClass(active.display_status)">{{ statusLabel(active.display_status) }}</span>
            <span v-if="reportScore(active) !== null" class="parent-homework-read__score">{{ reportScore(active) }}%</span>
          </p>

          <div class="parent-homework-read__side" :aria-label="taskTitle(active)">
            <StudentModalFactGrid v-if="dialogFields(active).length">
              <StudentModalFact
                v-for="field in dialogFields(active)"
                :key="field.key"
                :label="field.label"
                :value="field.value"
              />
            </StudentModalFactGrid>

            <StudentModalSection v-if="feedbackCopy(active) || feedbackAudio(active) || extraFeedbackSegments(active).length" :title="t('parent.teacher_feedback')">
              <p v-if="feedbackCopy(active)" dir="auto">{{ feedbackCopy(active) }}</p>
              <TeacherAudioFeedbackPlayer
                v-if="feedbackAudio(active)"
                :src="feedbackAudio(active).url"
                :duration-ms="feedbackAudio(active).duration_ms"
                compact
              />
              <div v-for="(segment, index) in extraFeedbackSegments(active)" :key="segment.id || index" class="parent-homework-read__extra">
                <p v-if="segment.body && segment.body !== feedbackCopy(active)" dir="auto">{{ segment.body }}</p>
                <TeacherAudioFeedbackPlayer
                  v-if="segment.audio?.available && segment.audio?.url && segment.audio.url !== feedbackAudio(active)?.url"
                  :src="segment.audio.url"
                  :duration-ms="segment.audio.duration_ms"
                  compact
                />
              </div>
            </StudentModalSection>

            <StudentModalSection v-if="hasInstructions(active)" :title="t('parent.instructions')">
              <p v-if="instructionText(active)" dir="auto">{{ instructionText(active) }}</p>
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
            </StudentModalSection>

            <StudentModalSection v-if="submissionRecording(active)" :title="t('parent.recording_label')">
              <audio class="w-100" controls :src="submissionRecording(active)" preload="none">{{ t('parent.recording_label') }}</audio>
            </StudentModalSection>

            <StudentModalSection v-if="hasMushafNotes(active)" :title="t('parent.homework_mushaf_title')">
              <PublishedMushafPassage
                part="notes"
                :annotations="active.mushaf_annotations || []"
                :surah="passageSurah(active)"
                :ayah-from="passageFrom(active)"
                :ayah-to="passageTo(active)"
                :title="t('parent.homework_mushaf_title')"
              />
            </StudentModalSection>

            <StudentModalSection v-if="historyRows(active).length > 1" :title="t('parent.homework_timeline')">
              <ol class="parent-homework-timeline">
                <li v-for="(step, index) in historyRows(active)" :key="`${step.label}-${index}`">
                  <span class="parent-homework-timeline__dot" aria-hidden="true"></span>
                  <div>
                    <span class="parent-homework-timeline__label">{{ step.label }}</span>
                    <time v-if="step.when" :datetime="step.when">{{ step.whenLabel }}</time>
                  </div>
                </li>
              </ol>
            </StudentModalSection>

            <p v-if="!sideHasContent(active)" class="parent-homework-read__note">{{ t('parent.task_no_note') }}</p>
          </div>
        </div>
      </template>

      <template v-if="active && studioOpen" #footer>
        <div class="teacher-playback__review-status">
          <p v-if="studioQueueLabel" class="teacher-playback__queue">{{ studioQueueLabel }}</p>
          <p class="teacher-playback__review-copy">
            <strong>{{ statusLabel(active.display_status) }}</strong>
          </p>
          <div v-if="studioQueue.length > 1" class="teacher-playback__review-actions">
            <button type="button" class="btn btn-outline-secondary" :disabled="!studioHasPrevious" @click="openStudioSibling(-1)">
              {{ t('teacher.playback_previous') }}
            </button>
            <button type="button" class="btn btn-outline-secondary" :disabled="!studioHasNext" @click="openStudioSibling(1)">
              {{ t('teacher.playback_next') }}
            </button>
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
  homeworkDisplayStatusClass,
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
import '../dashboard/StudentPlatformModals.css'
import StudentModalFact from '../dashboard/studentModals/StudentModalFact.vue'
import StudentModalFactGrid from '../dashboard/studentModals/StudentModalFactGrid.vue'
import StudentModalSection from '../dashboard/studentModals/StudentModalSection.vue'
import PublishedMushafPassage from '../shared/PublishedMushafPassage.vue'
import ParentHomeworkStudioRead from './ParentHomeworkStudioRead.vue'
import ParentChildLearningFilters from './ParentChildLearningFilters.vue'
import { parentHomeworkStudioRows } from '../../scripts/parent/homeworkPlayback'
import { productTerm } from '../../scripts/mutqin/productGlossary'
import TeacherDialog from '../teacher/TeacherDialog.vue'
import TeacherEmpty from '../teacher/TeacherEmpty.vue'
import TeacherAudioFeedbackPlayer from '../teacher/TeacherAudioFeedbackPlayer.vue'
import NetworkFallback from '../NetworkFallback.vue'

export default {
  name: 'ParentFamilyLearning',
  components: {
    PublishedMushafPassage,
    ParentHomeworkStudioRead,
    ParentChildLearningFilters,
    StudentModalFact,
    StudentModalFactGrid,
    StudentModalSection,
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
    emptyTitle() {
      return this.filtersActive
        ? this.t('parent.homework_empty_filter')
        : this.t('parent.homework_empty_title')
    },
    emptyDescription() {
      if (this.filtersActive) return this.t('parent.homework_empty_filter_desc')
      return this.t('parent.homework_empty_desc')
    },
    studioOpen() {
      return this.passageSurah(this.active) > 0 && this.passageFrom(this.active) > 0
    },
    studioQueue() {
      return parentHomeworkStudioRows(this.sortedRows)
    },
    studioQueueIndex() {
      if (!this.active) return -1
      return this.studioQueue.findIndex((row) => Number(row.id) === Number(this.active.id))
    },
    studioHasPrevious() {
      return this.studioQueueIndex > 0
    },
    studioHasNext() {
      return this.studioQueueIndex >= 0 && this.studioQueueIndex < this.studioQueue.length - 1
    },
    studioQueueLabel() {
      if (this.studioQueue.length < 2 || this.studioQueueIndex < 0) return ''
      return this.t('teacher.playback_queue_position', {
        n: this.studioQueueIndex + 1,
        total: this.studioQueue.length,
        label: productTerm(this.t, 'assignment'),
      })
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
      return this.detailFields(item).filter((field) => !['passage', 'activity', 'review', 'score'].includes(field.key))
    },
    feedbackCopy(item) {
      const published = String(this.publishedFeedback(item)?.body || '').trim()
      if (published) return published
      const note = String(this.reviewedAssessment(item)?.teacher_note || '').trim()
      if (note) return note
      return this.assignmentFeedback(item)
    },
    feedbackAudio(item) {
      const audio = this.publishedFeedback(item)?.audio
      if (audio?.available && audio?.url) return audio
      return null
    },
    extraFeedbackSegments(item) {
      const primary = this.feedbackCopy(item)
      const audioUrl = this.feedbackAudio(item)?.url || ''
      const segments = this.reviewedAssessment(item)?.feedback_segments
      if (!Array.isArray(segments)) return []
      return segments.filter((segment) => {
        const text = String(segment?.body || '').trim()
        const url = segment?.audio?.available ? segment.audio.url : ''
        if (text && text === primary && (!url || url === audioUrl)) return false
        if (!text && (!url || url === audioUrl)) return false
        return Boolean(text || url)
      })
    },
    instructionText(item) {
      const text = String(item?.instructions || '').trim()
      if (!text || text === this.feedbackCopy(item)) return ''
      return text
    },
    sideHasContent(item) {
      return Boolean(
        this.dialogFields(item).length
        || this.feedbackCopy(item)
        || this.feedbackAudio(item)
        || this.extraFeedbackSegments(item).length
        || this.hasInstructions(item)
        || this.submissionRecording(item)
        || this.hasMushafNotes(item)
        || this.historyRows(item).length > 1,
      )
    },
    modalTitle(item) {
      return this.taskTitle(item)
    },
    openStudioSibling(delta) {
      const next = this.studioQueue[this.studioQueueIndex + delta]
      if (next) this.active = next
    },
    statusTone(item) {
      const status = typeof item === 'string' ? item : item?.display_status
      const key = homeworkIndicatorFromDisplayStatus(status)
      if (key === 'submitted') return 'is-partial'
      if (key === 'reviewed') return 'is-score'
      if (key === 'overdue') return 'is-flagged'
      return ''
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
      return Boolean(this.instructionText(item) || this.assignmentVoiceInstruction(item) || this.assignmentRecitationDemo(item))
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