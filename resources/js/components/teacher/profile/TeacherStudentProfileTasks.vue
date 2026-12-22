<template>
  <section class="teacher-student-tasks" :aria-label="t('teacher.student_tasks_title')">
    <TeacherWorkspaceSkeleton v-if="!ready" variant="task-list" :rows="5" />
    <header v-else class="teacher-student-tasks__head">
      <div class="teacher-student-tasks__intro">
        <h2>{{ t('teacher.student_tasks_title') }}</h2>
      </div>
      <div v-if="taskRows.length" class="teacher-student-tasks__filters-bar">
        <label v-if="mobileShell" class="teacher-student-tasks__mobile-filter">
          <span class="visually-hidden">{{ t('teacher.task_filter_label') }}</span>
          <select v-model="activeFilter" class="form-select">
            <option v-for="filter in progressFilters" :key="filter.id" :value="filter.id">{{ filter.id === 'submitted' ? t('teacher.mobile_submitted') : filter.label }} ({{ filter.count }})</option>
            <option value="overdue">{{ t('teacher.task_filter_overdue') }} ({{ counts.overdue }})</option>
          </select>
        </label>
        <div v-else class="teacher-student-tasks__filters" role="group" :aria-label="t('teacher.task_filter_label')">
          <button
            v-for="filter in progressFilters"
            :key="filter.id"
            type="button"
            :class="['is-' + filter.id, { 'is-active': activeFilter === filter.id }]"
            :aria-pressed="activeFilter === filter.id ? 'true' : 'false'"
            @click="activeFilter = filter.id"
          >
            {{ filter.label }}<span>{{ filter.count }}</span>
          </button>
          <button
            type="button"
            class="is-due"
            :class="{ 'is-active': activeFilter === 'overdue' }"
            :aria-pressed="activeFilter === 'overdue' ? 'true' : 'false'"
            :title="t('teacher.task_overdue_filter_help')"
            @click="activeFilter = 'overdue'"
          >
            {{ t('teacher.task_filter_overdue') }}<span>{{ counts.overdue }}</span>
          </button>
        </div>
      </div>
    </header>

    <div v-if="ready" class="teacher-student-tasks__list">
      <p v-if="missingTask" class="teacher-student-tasks__alert" role="status">{{ t('teacher.task_missing') }}</p>
      <p v-if="taskRows.length && !visibleRows.length" class="teacher-student-tasks__empty">{{ t('teacher.no_tasks_in_filter') }}</p>
      <TeacherEmpty
        v-else-if="!taskRows.length"
        class="teacher-profile-quiet"
        icon="bi bi-clipboard-check"
        :title="t('teacher.student_tasks_empty_title')"
        :description="t('teacher.student_tasks_empty_desc')"
        :action-label="t('teacher.assign_task')"
        @action="$emit('assign-revision', profile.student)"
      />
      <ul v-else class="teacher-student-tasks__rows">
        <li v-for="row in visibleRows" :key="row.key">
          <article class="teacher-student-tasks__row" :class="{ 'is-selected': String(row.key) === String(selectedTaskKey) }">
            <button type="button" class="teacher-student-tasks__open" @click="chooseTask(row.key)">
              <strong><i :class="row.icon" aria-hidden="true"></i>{{ row.title }}</strong>
            </button>
            <div class="teacher-student-tasks__pills">
              <span class="teacher-fact teacher-fact--neutral">{{ row.typeLabel }}</span>
              <span class="teacher-fact" :class="row.overdue ? 'teacher-fact--danger' : 'teacher-fact--warn'">{{ row.due }}</span>
              <span v-if="row.progress" class="teacher-fact teacher-fact--info">{{ row.progress }}</span>
              <span class="teacher-badge" :class="`teacher-badge--${row.tone}`">{{ row.statusLabel }}</span>
            </div>
            <div class="teacher-student-tasks__row-actions">
              <button
                type="button"
                class="teacher-task-row__review teacher-task-row__review--icon"
                :class="[
                  mobileShell ? 'teacher-row-action-icon' : 'btn btn-sm btn-primary',
                  { 'is-emphasis': row.primary === 'review' || row.primary === 'feedback' },
                ]"
                :aria-label="`${rowPrimaryLabel(row)}: ${row.title}`"
                @click="runRowPrimary(row)"
              >
                <i class="bi" :class="row.primary === 'review' || row.primary === 'feedback' ? 'bi-chat-left-text' : 'bi-journal-check'" aria-hidden="true"></i>
                <span v-if="!mobileShell">{{ rowPrimaryLabel(row) }}</span>
              </button>
              <button
                v-if="mobileShell"
                type="button"
                class="btn btn-sm btn-outline-secondary teacher-task-row__view"
                :aria-label="`${t('teacher.task_view')}: ${row.title}`"
                :title="t('teacher.task_view')"
                @click="openRow(row)"
              >
                <i class="bi bi-eye" aria-hidden="true"></i>
              </button>
              <div v-if="!mobileShell" class="teacher-plan-menu teacher-student-tasks__menu">
                <DashIconButton
                  :label="t('teacher.task_more')"
                  icon="bi-three-dots"
                  :show-tooltip="false"
                  button-class="teacher-plan-menu__toggle"
                  :aria-expanded="rowMenuKey === row.key ? 'true' : 'false'"
                  @click.stop="toggleRowMenu(row)"
                />
                <div v-if="rowMenuKey === row.key" class="teacher-plan-menu__list" role="menu">
                  <button type="button" role="menuitem" @click="openRow(row)">{{ t('teacher.task_view') }}</button>
                  <button v-if="row.canChange" type="button" role="menuitem" @click="editRow(row)">{{ t('teacher.task_edit') }}</button>
                  <button v-if="row.canChange" type="button" role="menuitem" class="is-danger" @click="removeRow(row)">{{ t('teacher.task_remove') }}</button>
                </div>
              </div>
            </div>
          </article>
        </li>
      </ul>
    </div>

    <TeacherDialog
      :open="Boolean(selectedAssignment) && !playbackAttemptId && !removeTarget"
      class="teacher-task-detail-dialog"
      compact
      :title="selectedTitle"
      size="lg"
      :dirty="taskDialogDirty"
      :close-label="t('teacher.close')"
      @close="closeTask"
    >
      <template v-if="selectedView" #pills>
        <span class="teacher-homework-detail__student" dir="auto">{{ profile.student.name }}</span>
        <span
          class="teacher-badge"
          :class="`teacher-badge--${selectedView.tone}`"
        >{{ detailStatusLabel }}</span>
      </template>
    <article v-if="selectedAssignment" class="teacher-student-tasks__detail" :aria-label="selectedTitle">
      <TeacherHomeworkSubmissionWordingAudio
        v-if="detailPhase === 'submitted' || detailPhase === 'done'"
        :evidence="selectedAssignment?.evidence"
        :last-attempt="selectedAssignment?.last_attempt"
      />
      <section class="teacher-homework-detail__section">
        <TeacherTaskDetailBreakdown
          :show-status="detailPhase === 'done'"
          :recipient="selectedAssignment"
          :format-when="formatWhen"
          :breakdown-id="`teacher-task-breakdown-${selectedTaskKey}`"
          :meta="detailMetaFacts"
        />
      </section>

      <section
        v-if="detailPhase !== 'submitted' && detailPhase !== 'done' && (submissions.length || previousPassageFeedback(selectedAssignment))"
        class="teacher-homework-detail__section"
      >
        <TeacherPreviousPassageFeedback
          v-if="previousPassageFeedback(selectedAssignment)"
          :feedback="previousPassageFeedback(selectedAssignment)"
          :heading="t('teacher.playback_previous_passage_feedback')"
          :when="formatWhen(previousPassageFeedback(selectedAssignment).created_at)"
          collapsed
        />
        <ul v-if="submissions.length" class="list-unstyled mb-0">
          <li v-for="submission in submissions" :key="submission.id">
            <span>{{ submission.when }}</span>
            <span v-if="submission.score != null"> · {{ submission.score }}%</span>
          </li>
        </ul>
      </section>

      <section
        v-if="detailPhase === 'submitted' || detailPhase === 'done'"
        class="teacher-homework-detail__section"
        :aria-label="t('teacher.task_give_feedback')"
      >
        <section v-if="detailPhase === 'submitted' && selectedSelfAssessment" class="teacher-student-tasks__self-assessment" :aria-label="t('teacher.assignment_self_assessment')">
          <div>
            <span>{{ t('teacher.assignment_self_assessment') }}</span>
            <strong>{{ selfAssessmentFeelingLabel(selectedSelfAssessment.feeling) }}</strong>
            <p v-if="selectedSelfAssessment.note || selectedSelfAssessment.help_request">{{ selectedSelfAssessment.note || selectedSelfAssessment.help_request }}</p>
          </div>
        </section>
        <TeacherPreviousPassageFeedback
          v-if="previousPassageFeedback(selectedAssignment)"
          :feedback="previousPassageFeedback(selectedAssignment)"
          :heading="t('teacher.playback_previous_passage_feedback')"
          :when="formatWhen(previousPassageFeedback(selectedAssignment).created_at)"
          collapsed
        />
        <TeacherAudioFeedbackComposer
          v-if="detailPhase === 'submitted' && selectedAssignment"
          :key="selectedAssignment.id"
          ref="composer"
          show-field-label
          hide-actions
          :show-heading="false"
          :show-history="true"
          :messages="selectedMessages"
          :student-id="profile.student.id"
          :recipient-id="selectedAssignment.id"
          :assignment-id="selectedAssignment.assignment?.id"
          :surah-number="selectedAssignment.assignment?.surah_number"
          :ayah-start="selectedAssignment.assignment?.ayah_start"
          :ayah-end="selectedAssignment.assignment?.ayah_end"
          :passage-label="selectedTitle"
          @sent="onFeedbackSent"
          @draft-change="onDraftChange"
          @state="composerState = $event"
        />
        <TeacherHomeworkStudentProgressField
          v-if="detailPhase === 'submitted'"
          v-model="studentProgressDraft"
          :previous-status="previousStudentProgress"
          :disabled="Boolean(actionBusy)"
          compact
        />
        <TeacherTaskConversation
          v-if="lifecycle === 'completed' && selectedMessages.length"
          :messages="selectedMessages"
          variant="teacher"
          viewer-role="teacher"
          :compose="false"
        />
        <TeacherHomeworkStudentProgressField
          v-if="detailPhase === 'done' && savedStudentProgress"
          :model-value="savedStudentProgress"
          :saved-when="savedStudentProgressWhen"
          read-only
          :collapsible="false"
        />
      </section>

      <p v-if="actionError" class="teacher-student-tasks__alert" role="alert">{{ actionError }}</p>
      <p v-else-if="actionNotice" class="teacher-student-tasks__notice" role="status">{{ actionNotice }}</p>
      <TeacherAssignmentSuggestion
        v-if="detailPhase === 'submitted' && taskSuggestion"
        :suggestion="taskSuggestion"
        :busy="reviewSuggestionBusy"
        :error="reviewSuggestionError"
        @use="openTaskSuggestion('use')"
        @edit="openTaskSuggestion('edit')"
        @dismiss="dismissVisibleSuggestion"
      />

      <form v-if="rescheduleOpen" class="teacher-student-tasks__reschedule" @submit.prevent="saveDueDate">
        <label :for="dueFieldId">{{ t('teacher.due') }}</label>
        <input :id="dueFieldId" v-model="dueDraft" type="date" required>
        <button type="submit" class="btn btn-primary btn-sm" :disabled="actionBusy === 'due' || !dueDraft">{{ t('teacher.task_reschedule_save') }}</button>
      </form>

    </article>
      <template v-if="detailPhase === 'done' && !mobileShell" #footer>
        <div class="teacher-homework-detail__actions">
          <TeacherReopenHomework
            :recipient="selectedAssignment"
            @reopened="onHomeworkReopened"
          />
        </div>
      </template>
      <template v-else-if="detailPhase === 'submitted'" #footer>
        <div class="teacher-homework-detail__actions teacher-homework-detail__actions--review">
          <TeacherReviewActionBar
            :show-decisions="canComplete && lifecycle !== 'revision_requested'"
            :busy="Boolean(actionBusy)"
            :saving="composerState.saving"
            :recording="composerState.recording"
            :has-draft="composerState.hasDraft"
            :can-send="composerState.canSend"
            :has-next-review="hasNextReview"
            :queue-position="reviewQueuePosition"
            @request-revision="requestRevision"
            @clear="$refs.composer?.clear()"
            @save-draft="$refs.composer?.saveDraft()"
            @send="$refs.composer?.send()"
            @complete="markComplete(false)"
            @complete-next="markComplete(true)"
          />
        </div>
      </template>
      <template v-else-if="detailPhase === 'todo'" #footer>
        <div class="teacher-homework-detail__actions">
          <label v-if="selectedRecordingRequired" class="btn btn-primary mb-0">
            {{ actionBusy === 'record' ? t('teacher.saving_pending') : t('teacher.task_record_submission') }}
            <input class="visually-hidden" type="file" accept="audio/*,.webm,.mp3,.m4a,.wav,.ogg" :disabled="Boolean(actionBusy)" @change="recordSubmissionFile">
          </label>
          <button v-else type="button" class="btn btn-primary" :disabled="Boolean(actionBusy)" @click="recordSubmission()">{{ actionBusy === 'record' ? t('teacher.saving_pending') : t('teacher.task_record_submission') }}</button>
          <button
            v-if="pendingSubmissionFile && actionError"
            type="button"
            class="btn btn-outline-secondary"
            :disabled="Boolean(actionBusy)"
            @click="recordSubmission(pendingSubmissionFile)"
          >{{ t('teacher.retry') }}</button>
          <button v-if="!mobileShell" type="button" class="btn btn-outline-secondary" @click="removeTarget = selectedAssignment">{{ t('teacher.task_remove') }}</button>
          <button v-if="canEdit && !mobileShell" type="button" class="btn btn-outline-secondary" @click="toggleReschedule">{{ t('teacher.task_reschedule') }}</button>
          <button v-if="canEdit && !mobileShell" type="button" class="btn btn-outline-secondary" @click="$emit('edit-task', selectedAssignment)">{{ t('teacher.task_edit') }}</button>
        </div>
      </template>
    </TeacherDialog>

    <TeacherDialog
      :open="Boolean(removeTarget)"
      size="sm"
      :title="t('teacher.task_remove_title')"
      :close-label="t('teacher.close')"
      @close="removeTarget = null"
    >
      <p class="mb-0">{{ t('teacher.task_remove_confirm') }}</p>
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" @click="removeTarget = null">{{ t('teacher.cancel') }}</button>
        <button type="button" class="btn btn-danger" @click="confirmRemoveTask">{{ t('teacher.task_remove') }}</button>
      </template>
    </TeacherDialog>


    <TeacherRecitationPlaybackReview
      :open="Boolean(playbackAttemptId)"
      :student-id="profile.student.id"
      :attempt-id="playbackAttemptId"
      @close="playbackAttemptId = null"
      @reviewed="onReviewed"
    />

    <TeacherDialog :open="pendingTaskId !== null || pendingClose" :title="t('teacher.unsaved_changes')" size="sm" :close-label="t('teacher.close')" @close="cancelPending">
      <p>{{ t('teacher.unsaved_changes') }}</p>
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" @click="cancelPending">{{ t('teacher.keep_editing') }}</button>
        <button type="button" class="btn btn-danger" @click="discardAndSwitch">{{ t('teacher.discard_changes') }}</button>
      </template>
    </TeacherDialog>
  </section>
</template>

<script>
import { teacherErrorMessage } from '../../../scripts/teacher/errors'
import { teacherHomeworkOperationKey } from '../../../scripts/teacher/feedbackResultMessages'
import { pushAppToast } from '../../../utils/appToast'
import { i18nMixin } from '../../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../../mixins/teacherViewportMixin'
import { learningApi } from '../../../scripts/api/learning'
import { hasAnotherWaitingReview, nextWaitingReview, reviewQueuePosition } from '../../../scripts/teacher/homeworkReviewQueue'
import {
  assignmentAttemptHelp,
  assignmentHeadline,
  assignmentProgressLabel,
  assignmentRequirementLabel,
} from '../../../scripts/teacher/formatters'
import { wordingScoreFromWords } from '../../../scripts/teacher/wordingMatchScore'
import { assignmentDisplayLabel, assignmentPlainLabel, withoutTajweedTeacherTasks } from '../../../scripts/teacher/taskTypes'
import {
  resolveDisplayTaskState,
  resolveTaskLifecycle,
  studentTaskMatchesFilter,
  summarizeStudentTaskCounts,
  taskIsOverdue,
  taskLifecycleTone,
  teacherPlainStatusLabelKey,
  TASK_LIFECYCLE,
} from '../../../scripts/teacher/taskState'
import TeacherAssignmentSuggestion from '../TeacherAssignmentSuggestion.vue'
import TeacherTaskDetailBreakdown from '../TeacherTaskDetailBreakdown.vue'
import TeacherAudioFeedbackComposer from '../TeacherAudioFeedbackComposer.vue'
import TeacherPreviousPassageFeedback from '../TeacherPreviousPassageFeedback.vue'
import TeacherReviewActionBar from '../TeacherReviewActionBar.vue'
import TeacherTaskConversation from '../TeacherTaskConversation.vue'
import DashIconButton from '../../shared/DashIconButton.vue'
import TeacherHomeworkSubmissionWordingAudio from '../TeacherHomeworkSubmissionWordingAudio.vue'
import TeacherHomeworkStudentProgressField from '../TeacherHomeworkStudentProgressField.vue'
import { teacherSuggestionMixin } from '../../../scripts/teacher/suggestionHost'
import TeacherDialog from '../TeacherDialog.vue'
import TeacherEmpty from '../TeacherEmpty.vue'
import TeacherRecitationPlaybackReview from '../TeacherRecitationPlaybackReview.vue'
import TeacherWorkspaceSkeleton from '../TeacherWorkspaceSkeleton.vue'
import TeacherReopenHomework from '../TeacherReopenHomework.vue'

export default {
  name: 'TeacherStudentProfileTasks',
  components: {
    TeacherAssignmentSuggestion,
    DashIconButton,
    TeacherAudioFeedbackComposer,
    TeacherPreviousPassageFeedback,
    TeacherReviewActionBar,
    TeacherTaskConversation,
    TeacherHomeworkSubmissionWordingAudio,
    TeacherHomeworkStudentProgressField,
    TeacherDialog,
    TeacherEmpty,
    TeacherRecitationPlaybackReview,
    TeacherTaskDetailBreakdown,
    TeacherWorkspaceSkeleton,
    TeacherReopenHomework,
  },
  mixins: [i18nMixin, teacherViewportMixin, teacherSuggestionMixin],
  inject: { reconcileAssignmentRecipient: { default: null } },
  props: {
    profile: { type: Object, required: true },
    formatWhen: { type: Function, required: true },
    focusTaskId: { type: [Number, String], default: null },
    initialFilter: { type: String, default: '' },
    ready: { type: Boolean, default: true },
    returnToMessages: { type: Boolean, default: false },
  },
  emits: ['assign-revision', 'refresh', 'edit-task', 'remove', 'open-messages', 'open-plan', 'unsent-change', 'return-to-messages'],
  data() {
    return {
      activeFilter: 'all',
      selectedTaskKey: null,
      composing: false,
      composerReady: false,
      feedbackUnsent: false,
      rescheduleOpen: false,
      dueDraft: '',
      actionBusy: '',
      actionError: '',
      pendingSubmissionFile: null,
      actionNotice: '',
      revisionNote: '',
      studentProgressDraft: '',
      composerState: { hasDraft: false, canSend: false, saving: false, recording: false },
      rowMenuKey: null,
      playbackAttemptId: null,
      filterReady: false,
      pendingTaskId: null,
      pendingClose: false,
      missingTask: false,
      removeTarget: null,
      dueFieldId: `teacher-task-due-${Math.random().toString(36).slice(2, 8)}`,
    }
  },
  computed: {
    assignments() {
      return withoutTajweedTeacherTasks(this.profile.payload?.assignments || [])
    },
    counts() {
      return summarizeStudentTaskCounts(this.assignments)
    },
    progressFilters() {
      return [
        { id: 'all', label: this.t('teacher.task_filter_all'), count: this.counts.all },
        { id: 'todo', label: this.t('teacher.task_filter_todo'), count: this.counts.todo },
        { id: 'submitted', label: this.t('teacher.task_filter_submitted'), count: this.counts.submitted + this.counts.needs_review },
        { id: 'completed', label: this.t('teacher.task_filter_completed'), count: this.counts.completed },
      ]
    },
    taskRows() {
      return [...this.assignments]
        .sort((a, b) => {
          const aDue = Date.parse(a.assignment?.due_at || '') || 0
          const bDue = Date.parse(b.assignment?.due_at || '') || 0
          if (aDue || bDue) return bDue - aDue || Number(b.id) - Number(a.id)
          const aAt = Date.parse(a.assignment?.created_at || a.created_at || '') || 0
          const bAt = Date.parse(b.assignment?.created_at || b.created_at || '') || 0
          return bAt - aAt || Number(b.id) - Number(a.id)
        })
        .map((item) => this.presentRow(item))
    },
    visibleRows() {
      return this.taskRows.filter((row) => studentTaskMatchesFilter(row.source, this.activeFilter))
    },
    selectedAssignment() {
      return this.assignments.find((item) => String(item.id) === String(this.selectedTaskKey)) || null
    },
    selectedView() {
      return this.selectedAssignment ? this.presentRow(this.selectedAssignment) : null
    },
    selectedTitle() {
      return this.selectedView?.title || ''
    },
    taskSuggestion() {
      if (!this.selectedAssignment) return null
      return this.suggestionMatches(this.profile?.student?.id, this.selectedAssignment.id) ? this.reviewSuggestion : null
    },
    selectedDue() {
      const due = this.selectedAssignment?.assignment?.due_at
      return due ? this.formatWhen(due) : this.t('teacher.no_due_date')
    },
    selectedInstructions() {
      return String(this.selectedAssignment?.assignment?.feedback || '').trim()
    },
    selectedMemorisationSummary() {
      const summary = this.selectedAssignment?.memorisation_summary
      if (!summary || !summary.configured) return null
      return summary
    },
    selectedMessages() {
      return this.selectedAssignment?.messages || []
    },
    submissions() {
      return this.submissionRows(this.selectedAssignment)
    },
    reviewAttemptId() {
      return this.submissions.find((submission) => submission.attemptId)?.attemptId || null
    },
    lifecycle() {
      return this.selectedAssignment ? resolveTaskLifecycle(this.selectedAssignment) : ''
    },
    detailPhase() {
      if (this.lifecycle === TASK_LIFECYCLE.COMPLETED) return 'done'
      if (this.lifecycle === TASK_LIFECYCLE.SUBMITTED || this.lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW) return 'submitted'
      return 'todo'
    },
    hasNextReview() {
      return hasAnotherWaitingReview(
        this.assignments,
        this.selectedAssignment?.id,
        (item) => item.id,
        (item) => {
          const lifecycle = resolveTaskLifecycle(item)
          return lifecycle === TASK_LIFECYCLE.SUBMITTED || lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW
        },
      )
    },
    reviewQueuePosition() {
      return reviewQueuePosition(
        this.assignments,
        this.selectedAssignment?.id,
        (item) => item.id,
        (item) => {
          const lifecycle = resolveTaskLifecycle(item)
          return lifecycle === TASK_LIFECYCLE.SUBMITTED || lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW
        },
      )
    },
    savedStudentProgress() {
      return this.selectedAssignment?.student_progress_assessment?.status || ''
    },
    savedStudentProgressWhen() {
      const at = this.selectedAssignment?.student_progress_assessment?.assessed_at
      if (!at) return this.t('teacher.task_student_progress_saved')
      return `${this.t('teacher.task_student_progress_saved')} · ${this.formatWhen(at)}`
    },
    previousStudentProgress() {
      return this.selectedAssignment?.student_progress_previous?.status || ''
    },
    detailStatusLabel() {
      if (!this.selectedView) return ''
      if (this.selectedView.overdue) return `${this.selectedView.statusLabel} · ${this.t('teacher.overdue')}`
      return this.selectedView.statusLabel
    },
    canEdit() {
      const item = this.selectedAssignment
      if (!item) return false
      return this.lifecycle === TASK_LIFECYCLE.NOT_STARTED
        && !item.started_at
        && !item.student_submitted_at
        && !item.evidence?.attempt_id
    },
    selectedRecordingRequired() {
      const item = this.selectedAssignment
      const assignment = item?.assignment || item || {}
      return Boolean(assignment.recording_required)
    },
    canComplete() {
      return Boolean(this.selectedAssignment?.student_submitted_at) && this.lifecycle !== TASK_LIFECYCLE.COMPLETED
    },
    canRequestRevision() {
      return this.canComplete && this.lifecycle !== TASK_LIFECYCLE.REVISION_REQUESTED
    },
    hasSubmission() {
      return this.submissions.length > 0
    },
    reviewableLifecycle() {
      return [TASK_LIFECYCLE.SUBMITTED, TASK_LIFECYCLE.NEEDS_REVIEW, TASK_LIFECYCLE.REVISION_REQUESTED].includes(this.lifecycle)
    },
    canReviewSubmission() {
      return this.reviewableLifecycle && Boolean(this.reviewAttemptId)
    },
    canGiveFeedback() {
      return this.reviewableLifecycle && this.hasSubmission
    },
    canViewFeedback() {
      return this.lifecycle === TASK_LIFECYCLE.COMPLETED && this.selectedMessages.length > 0
    },
    hasDetailReviewActions() {
      return this.canReviewSubmission
        || this.canGiveFeedback
        || this.canViewFeedback
        || this.canRequestRevision
        || this.canComplete
    },
    detailFocus() {
      if (!this.selectedAssignment || !this.selectedView) return null
      if (this.canReviewSubmission) {
        return {
          kicker: this.t('teacher.task_detail_section_review'),
          title: this.t('teacher.task_review_submission'),
          lead: this.t('teacher.task_detail_focus_review'),
          action: this.t('teacher.task_review_submission'),
          onClick: () => this.openReview(this.reviewAttemptId),
        }
      }
      if (this.canGiveFeedback) {
        return {
          kicker: this.t('teacher.task_detail_section_review'),
          title: this.t('teacher.task_give_feedback'),
          lead: this.t('teacher.task_detail_focus_feedback'),
          action: this.t('teacher.task_give_feedback'),
          onClick: () => this.toggleFeedback(),
        }
      }
      if (this.canViewFeedback) {
        return {
          kicker: this.t('teacher.task_detail_section_review'),
          title: this.t('teacher.task_view_feedback'),
          lead: this.t('teacher.task_detail_focus_results'),
          action: this.t('teacher.task_view_feedback'),
          onClick: () => this.showFeedback(),
        }
      }
      return null
    },
    taskDialogDirty() {
      const dueChanged = this.rescheduleOpen && this.dueDraft && this.dueDraft !== this.currentDueValue()
      return Boolean(this.feedbackUnsent || dueChanged)
    },
    learningPlanLabel() {
      const plan = this.profile?.meta?.learning_plan
      if (!plan?.title && !plan?.status) return ''
      return plan.title || ''
    },
    selectedSelfAssessment() {
      return this.selectedAssignment?.self_assessment || null
    },
    assessmentRevisionPayload() {
      const assignment = this.selectedAssignment?.assignment || {}
      return {
        id: Number(this.profile?.student?.id || 0),
        activity: 'revision',
        hifz_category: assignment.hifz_category === 'manzil' ? 'manzil' : 'sabqi',
        weak_example: {
          surah_number: Number(assignment.surah_number || 0),
          ayah_number: Number(assignment.ayah_start || 0),
          ayah_start: Number(assignment.ayah_start || 0),
          ayah_end: Number(assignment.ayah_end || assignment.ayah_start || 0),
        },
      }
    },
    messageContext() {
      return {
        recipientId: this.selectedAssignment?.id || null,
        assignmentId: this.selectedAssignment?.assignment?.id || null,
        title: this.selectedTitle,
      }
    },
    detailMetaFacts() {
      if (!this.selectedAssignment) return []
      const assigned = this.selectedAssignment?.assignment?.created_at
      const assignment = this.selectedAssignment?.assignment || {}
      const facts = [
        {
          id: 'type',
          icon: 'bi-journal-bookmark',
          label: this.t('teacher.hifz_task_type'),
          value: (this.mobileShell ? assignmentPlainLabel : assignmentDisplayLabel)(assignment, this.t.bind(this)) || '—',
        },
        { id: 'due', icon: 'bi-calendar-event', label: this.t('teacher.due'), value: this.selectedDue },
      ]
      if (assigned) {
        facts.push({ id: 'assigned', icon: 'bi-send', label: this.t('teacher.task_detail_assigned'), value: this.formatWhen(assigned) })
      }
      return facts
    },
  },
  watch: {
    'profile.student.id'() {
      this.activeFilter = 'all'
      this.selectedTaskKey = null
      this.composing = false
      this.feedbackUnsent = false
      this.reportUnsent()
    },
    focusTaskId: {
      immediate: true,
      handler() { this.openFocusedTask(true) },
    },
    assignments() { this.openFocusedTask(false) },
    initialFilter: {
      immediate: true,
      handler(value) {
        if (value) this.activeFilter = value
      },
    },
    feedbackUnsent() { this.reportUnsent() },
    rescheduleOpen() { this.reportUnsent() },
    dueDraft() { this.reportUnsent() },
    selectedTaskKey(value) { this.pinReviewSuggestion?.(Boolean(value)) },
  },
  mounted() {
    this._rowMenuDoc = (event) => {
      if (!this.rowMenuKey) return
      if (event.target?.closest?.('.teacher-student-tasks__menu')) return
      this.rowMenuKey = null
    }
    document.addEventListener('click', this._rowMenuDoc, true)
  },
  beforeUnmount() {
    if (this._rowMenuDoc) document.removeEventListener('click', this._rowMenuDoc, true)
    this.releaseReviewSuggestion()
  },
  methods: {
    previousPassageFeedback(item) {
      const feedback = item?.previous_passage_feedback
      if (!feedback || typeof feedback !== 'object') return null
      const body = String(feedback.body || '').trim()
      const audio = feedback.audio?.available && feedback.audio?.url ? feedback.audio : null
      if (!body && !audio) return null
      return {
        body,
        audio,
        created_at: feedback.created_at || '',
        teacher_name: feedback.teacher_name || '',
      }
    },
    sameReview(attemptId) {
      return this.canReviewSubmission && String(attemptId) === String(this.reviewAttemptId)
    },
    reportUnsent() {
      const dueChanged = this.rescheduleOpen && this.dueDraft && this.dueDraft !== this.currentDueValue()
      this.$emit('unsent-change', Boolean(this.feedbackUnsent || dueChanged))
    },
    presentRow(item) {
      const assignment = item.assignment || {}
      const lifecycle = resolveTaskLifecycle(item)
      const submitted = Boolean(item.student_submitted_at || item.evidence?.attempt_id || (Array.isArray(item.attempts) && item.attempts.length))
      let primary = 'view'
      if (lifecycle === TASK_LIFECYCLE.COMPLETED) primary = 'results'
      else if (lifecycle === TASK_LIFECYCLE.IN_PROGRESS) primary = 'progress'
      else if (lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW && item.evidence?.attempt_id) primary = 'review'
      else if (submitted && (lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW || lifecycle === TASK_LIFECYCLE.SUBMITTED || lifecycle === TASK_LIFECYCLE.REVISION_REQUESTED)) primary = 'feedback'
      const assigned = assignment.created_at ? this.t('teacher.task_assigned_on', { date: this.formatWhen(assignment.created_at) }) : ''
      const due = assignment.due_at ? this.t('teacher.task_due_date', { date: this.formatWhen(assignment.due_at) }) : this.t('teacher.no_due_date')
      return {
        key: item.id,
        source: item,
        icon: assignment.kind === 'ai_recite' ? 'bi bi-mic' : 'bi bi-journal-text',
        typeLabel: (this.mobileShell ? assignmentPlainLabel : assignmentDisplayLabel)(assignment, this.t.bind(this)),
        title: assignmentHeadline(assignment, `${assignment.surah_name || this.t('teacher.surah')} ${assignment.ayah_start}–${assignment.ayah_end}`),
        assigned,
        due,
        meta: [assigned, due].filter(Boolean).join(' · '),
        instructions: String(assignment.feedback || '').trim(),
        progress: item.progress ? assignmentProgressLabel(item, this.t.bind(this), this.formatterLocale) : '',
        requirementLabel: assignmentRequirementLabel(assignment, this.t.bind(this)),
        requirementHelp: assignmentAttemptHelp(item, this.t.bind(this)),
        tone: taskLifecycleTone(lifecycle),
        statusLabel: item.review_state === 'needs_correction'
          ? this.t('teacher.task_state_returned')
          : this.t(teacherPlainStatusLabelKey(resolveDisplayTaskState(item))),
        showOverdueBadge: item.review_state === 'needs_correction' && taskIsOverdue(item),
        overdue: taskIsOverdue(item),
        primary,
        canChange: lifecycle === TASK_LIFECYCLE.NOT_STARTED
          && !item.started_at
          && !item.student_submitted_at
          && !item.evidence?.attempt_id,
      }
    },
    submissionRows(item) {
      if (!item) return []
      const attempts = Array.isArray(item.attempts) ? item.attempts : []
      if (attempts.length) {
        return attempts.map((attempt) => ({
          id: attempt.attempt_id || attempt.n,
          when: attempt.completed_at ? this.formatWhen(attempt.completed_at) : this.t('teacher.task_submissions'),
          score: typeof attempt.score === 'number' ? attempt.score : null,
          match: null,
          audio: attempt.recording_url ? { available: true, url: attempt.recording_url } : null,
          attemptId: attempt.attempt_id || null,
        }))
      }
      const evidence = item.evidence || null
      if (!item.student_submitted_at && !evidence?.attempt_id) return []
      return [{
        id: evidence?.attempt_id || item.id,
        when: this.formatWhen(item.student_submitted_at || item.updated_at),
        score: typeof item.last_attempt?.accuracy_percent === 'number' ? item.last_attempt.accuracy_percent : null,
        match: this.wordMatch(evidence?.words),
        audio: evidence?.audio?.available ? evidence.audio : null,
        attemptId: evidence?.attempt_id || null,
      }]
    },
    wordMatch(words) {
      if (!Array.isArray(words) || !words.length) return null
      const score = wordingScoreFromWords(words)
      if (!score.evaluated) return null
      return { matched: score.matched, total: score.evaluated }
    },
    selfAssessmentFeelingLabel(feeling) {
      const key = `dashboard.assignment_self_assessment_${feeling}`
      const label = this.t(key)
      return label && label !== key ? label : feeling
    },
    openFocusedTask(force = false) {
      const id = this.focusTaskId
      if (id === null || id === undefined || id === '') return
      if (!force && this.selectedTaskKey) return
      const match = this.assignments.find((item) => String(item.id) === String(id) || String(item.assignment?.id) === String(id))
      if (match) {
        this.missingTask = false
        this.openTask(match.id)
        return
      }
      if (force && this.ready) this.missingTask = true
    },
    backToConversation() {
      this.closeTask()
      this.$emit('return-to-messages')
    },
    showFeedback() {
      document.getElementById('teacher-task-feedback')?.scrollIntoView({ block: 'nearest' })
    },
    chooseTask(id) {
      if (String(id) === String(this.selectedTaskKey)) return
      if (this.feedbackUnsent) {
        this.pendingTaskId = id
        return
      }
      this.openTask(id)
    },
    toggleFeedback() {
      this.composerReady = true
      this.composing = true
    },
    closeFeedback() {
      if (this.feedbackUnsent) {
        this.pendingClose = true
        return
      }
      this.composing = false
      this.selectedTaskKey = null
    },
    openTask(id, extras = {}) {
      this.selectedTaskKey = id
      this.composing = Boolean(extras.feedback)
      if (extras.feedback) this.composerReady = true
      this.rescheduleOpen = false
      this.dueDraft = this.currentDueValue()
      this.actionError = ''
      this.actionNotice = ''
      this.studentProgressDraft = ''
      if (extras.review) this.playbackAttemptId = extras.review
    },
    closeTask() {
      if (this.feedbackUnsent) {
        this.$refs.composer?.clear()
        const draftId = this.selectedAssignment?.id
        if (draftId) sessionStorage.removeItem(`mutqin-teacher-task-draft:${draftId}`)
        this.feedbackUnsent = false
      }
      this.pendingClose = false
      this.selectedTaskKey = null
      this.composing = false
      this.studentProgressDraft = ''
      this.playbackAttemptId = null
    },
    reviewProgressPayload() {
      return this.studentProgressDraft ? { student_progress: this.studentProgressDraft } : {}
    },
    cancelPending() {
      this.pendingTaskId = null
      this.pendingClose = false
    },
    discardAndSwitch() {
      this.$refs.composer?.clear()
      const draftId = this.selectedAssignment?.id
      if (draftId) sessionStorage.removeItem(`mutqin-teacher-task-draft:${draftId}`)
      this.feedbackUnsent = false
      const next = this.pendingTaskId
      const closing = this.pendingClose
      this.pendingTaskId = null
      this.pendingClose = false
      this.composing = false
      if (closing) {
        this.selectedTaskKey = null
        this.playbackAttemptId = null
        return
      }
      if (next === null) this.selectedTaskKey = null
      else this.openTask(next)
    },
    rowPrimaryLabel(row) {
      if (row.primary === 'review' || row.primary === 'feedback') return this.t('teacher.task_give_feedback')
      return this.t('teacher.task_view')
    },
    runRowPrimary(row) {
      this.rowMenuKey = null
      if (row.primary === 'review' || row.primary === 'feedback') this.openTask(row.key, { feedback: true })
      else this.chooseTask(row.key)
    },
    toggleRowMenu(row) {
      this.rowMenuKey = this.rowMenuKey === row.key ? null : row.key
    },
    openRow(row) {
      this.rowMenuKey = null
      this.chooseTask(row.key)
    },
    editRow(row) {
      if (!row?.canChange) return
      this.rowMenuKey = null
      this.$emit('edit-task', row.source)
    },
    removeRow(row) {
      if (!row?.canChange) return
      this.rowMenuKey = null
      this.removeTarget = row.source
    },
    confirmRemoveTask() {
      const id = this.removeTarget?.assignment?.id
      this.removeTarget = null
      this.selectedTaskKey = null
      this.composing = false
      if (id) this.$emit('remove', id)
    },
    openReview(attemptId) {
      if (attemptId) this.playbackAttemptId = attemptId
    },
    onReviewed() {
      this.playbackAttemptId = null
      this.$emit('refresh')
    },
    focusFeedback() {
      this.$nextTick(() => this.$refs.composer?.focus?.())
    },
    onFeedbackSent() {
      this.feedbackUnsent = false
      this.composing = false
      this.$emit('refresh')
    },
    onDraftChange(value) {
      this.feedbackUnsent = Boolean(value)
    },
    currentDueValue() {
      const due = this.selectedAssignment?.assignment?.due_at
      return due ? String(due).slice(0, 10) : ''
    },
    toggleReschedule() {
      this.rescheduleOpen = !this.rescheduleOpen
      this.dueDraft = this.currentDueValue()
    },
    async saveDueDate() {
      const assignment = this.selectedAssignment?.assignment
      if (!assignment || !this.dueDraft || this.actionBusy) return
      this.actionBusy = 'due'
      this.actionError = ''
      try {
        await learningApi.updateTeacherAssignment(assignment.id, {
          kind: assignment.kind,
          hifz_category: assignment.hifz_category || 'sabaq',
          activity: assignment.activity || null,
          recording_required: Boolean(assignment.recording_required),
          surah_number: assignment.surah_number,
          ayah_start: assignment.ayah_start,
          ayah_end: assignment.ayah_end,
          repetition_target: assignment.repetition_target || 1,
          due_at: this.dueDraft,
          priority: assignment.priority || 'normal',
          feedback: assignment.feedback || '',
        })
        this.rescheduleOpen = false
        this.actionNotice = this.t('teacher.task_rescheduled')
        this.$emit('refresh')
      } catch (error) {
        this.actionError = teacherErrorMessage(error, this.t.bind(this))
      } finally {
        this.actionBusy = ''
      }
    },
    openTaskSuggestion(mode) {
      this.openSuggestionDraft(mode)
      this.selectedTaskKey = null
      this.releaseReviewSuggestion()
    },
    async recordSubmission(file = null) {
      if (!this.selectedAssignment?.id || this.actionBusy) return
      const recording = file || this.pendingSubmissionFile
      this.actionBusy = 'record'
      this.actionError = ''
      if (recording) this.pendingSubmissionFile = recording
      try {
        await learningApi.recordTeacherAssignmentSubmission(this.selectedAssignment.id, recording)
        this.pendingSubmissionFile = null
        this.actionNotice = this.t('teacher.task_record_submission_notice')
        this.$emit('refresh')
      } catch (error) {
        this.actionError = teacherErrorMessage(error, this.t.bind(this))
      } finally {
        this.actionBusy = ''
      }
    },
    recordSubmissionFile(event) {
      const file = event?.target?.files?.[0] || null
      if (event?.target) event.target.value = ''
      if (!file) return
      this.pendingSubmissionFile = file
      this.recordSubmission(file)
    },
    async markComplete(goNext = false) {
      if (!this.canComplete || this.actionBusy) return
      const composer = this.$refs.composer
      if (composer?.voiceState?.active) {
        this.actionError = this.t('teacher.finish_voice_note_before_save')
        return
      }
      const nextItem = goNext
        ? nextWaitingReview(
          this.assignments,
          this.selectedAssignment?.id,
          (item) => item.id,
          (item) => {
            const lifecycle = resolveTaskLifecycle(item)
            return lifecycle === TASK_LIFECYCLE.SUBMITTED || lifecycle === TASK_LIFECYCLE.NEEDS_REVIEW
          },
        )
        : null
      this.actionBusy = 'complete'
      this.actionError = ''
      try {
        if (composer?.canSend) {
          const sent = await composer.send({ notify: false })
          if (!sent) return
        }
        const studentId = this.profile?.student?.id
        const recipientId = this.selectedAssignment.id
        await learningApi.approveTeacherAssignmentRecipient(recipientId, this.reviewProgressPayload())
        this.queueReviewSuggestion(studentId, recipientId)
        this.actionNotice = ''
        const completeKey = teacherHomeworkOperationKey('complete')
        if (completeKey) pushAppToast({ kind: 'success', message: this.t(`teacher.${completeKey}`) })
        this.composing = false
        this.revisionNote = ''
        this.studentProgressDraft = ''
        this.$emit('refresh')
        if (goNext && nextItem?.id) this.openTask(nextItem.id)
      } catch (error) {
        this.actionError = teacherErrorMessage(error, this.t.bind(this))
      } finally {
        this.actionBusy = ''
      }
    },
    async requestRevision() {
      if (!this.canRequestRevision || this.actionBusy) return
      const composer = this.$refs.composer
      const note = this.revisionNote.trim() || String(composer?.draftText?.() || '').trim()
      const hasVoice = Boolean(composer?.hasRecording)
      if (!note && !hasVoice) {
        this.actionError = this.t('teacher.correction_feedback_placeholder')
        return
      }
      this.actionBusy = 'revision'
      this.actionError = ''
      try {
        if (composer?.canSend) {
          const sent = await composer.send({ notify: false })
          if (!sent) return
        }
        const payload = await learningApi.requestTeacherAssignmentCorrection(this.selectedAssignment.id, note, this.reviewProgressPayload())
        if (payload?.recipient) {
          this.reconcileAssignmentRecipient?.(this.selectedAssignment.id, payload.recipient)
        }
        this.actionNotice = ''
        const returnKey = teacherHomeworkOperationKey('return')
        if (returnKey) pushAppToast({ kind: 'success', message: this.t(`teacher.${returnKey}`) })
        this.composing = false
        this.revisionNote = ''
        this.studentProgressDraft = ''
        this.$emit('refresh')
      } catch (error) {
        this.actionError = teacherErrorMessage(error, this.t.bind(this))
      } finally {
        this.actionBusy = ''
      }
    },
    onHomeworkReopened(recipient) {
      if (recipient) {
        this.reconcileAssignmentRecipient?.(recipient.id, recipient)
      }
      this.closeTask()
      this.$emit('refresh')
    },
  },
}
</script>
