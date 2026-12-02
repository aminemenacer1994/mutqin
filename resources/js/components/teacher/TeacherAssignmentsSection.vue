<template>
  <section
    class="teacher-stack teacher-assignments"
    :class="[
      compactView ? 'is-compact' : 'is-comfortable',
      mobileShell ? 'teacher-assignments--mobile' : 'teacher-assignments--desktop',
    ]"
  >
    <header class="teacher-page-header teacher-page-header--actions">
      <div>
        <p class="teacher-kicker">{{ t('teacher.workspace_label') }}</p>
        <h1 class="teacher-page-header__title">{{ t('teacher.nav_assignments') }}</h1>
        <p class="teacher-page-header__hint">{{ t('teacher.tasks_order_help') }}</p>
      </div>
      <div class="teacher-page-header__aside d-flex flex-wrap align-items-center gap-2">
        <span class="teacher-page-count">{{ assignmentCount }} {{ t('teacher.nav_assignments') }}</span>
        <button type="button" class="btn btn-primary btn-sm teacher-task-add" @click="$emit('new')">
          <i class="bi bi-plus-lg" aria-hidden="true"></i>
          {{ t('teacher.add_task') }}
        </button>
      </div>
    </header>
    <p v-if="success" class="alert alert-success mb-0" role="status">{{ success }}</p>
    <p v-if="error && !formOpen" class="alert alert-danger mb-0" role="alert">{{ error }}</p>

    <div v-if="homeworkStats.length" class="teacher-homework-stats" role="group" :aria-label="t('teacher.task_filter_label')">
      <button
        v-for="stat in homeworkStats"
        :key="stat.id"
        type="button"
        class="teacher-homework-stat"
        :class="[`is-${stat.tone}`, { 'is-active': statusFilter === stat.id }]"
        :aria-pressed="statusFilter === stat.id ? 'true' : 'false'"
        @click="setStatusFilter(statusFilter === stat.id ? 'all' : stat.id)"
      >
        <span class="teacher-homework-stat__value">{{ stat.count }}</span>
        <span class="teacher-homework-stat__label">{{ stat.label }}</span>
      </button>
    </div>

    <div
      class="teacher-toolbar teacher-toolbar--filters teacher-toolbar--notion teacher-toolbar--tasks teacher-homework-toolbar d-flex flex-wrap align-items-center gap-2"
      :class="desktopShell ? 'teacher-toolbar--one-row flex-nowrap' : ''"
    >
      <label
        class="input-group teacher-search teacher-search--compact teacher-search--tasks"
        :class="desktopShell ? 'teacher-homework-toolbar__search' : 'flex-grow-1'"
      >
        <span class="visually-hidden">{{ t('teacher.search') }}</span>
        <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
        <input v-model="query" class="form-control" type="search" :placeholder="t('teacher.task_search_placeholder')" autocomplete="off">
      </label>
      <span
        v-if="desktopShell"
        class="teacher-student-toolbar__divider"
        aria-hidden="true"
      ></span>
      <div
        class="teacher-homework-toolbar__fields d-flex align-items-center"
        :class="desktopShell ? 'flex-nowrap gap-2' : 'flex-wrap gap-2'"
      >
        <label class="teacher-homework-field">
          <span class="visually-hidden">{{ t('teacher.student') }}</span>
          <select v-model="studentFilter" class="form-select form-select-sm">
            <option value="">{{ t('teacher.all_students') }}</option>
            <option v-for="student in studentOptions" :key="student.id" :value="student.id">{{ student.name }}</option>
          </select>
        </label>
        <label v-if="typeOptions.length > 1" class="teacher-homework-field">
          <span class="visually-hidden">{{ t('teacher.hifz_task_type') }}</span>
          <select v-model="typeFilter" class="form-select form-select-sm">
            <option value="">{{ t('teacher.task_filter_all') }}</option>
            <option v-for="type in typeOptions" :key="type" :value="type">{{ type }}</option>
          </select>
        </label>
      </div>
      <div class="teacher-task-filter-shell">
        <div class="btn-group btn-group-sm teacher-task-filters flex-wrap" role="group" :aria-label="t('teacher.task_filter_label')">
          <button
            v-for="filter in taskFilters"
            :key="filter.id"
            type="button"
            class="btn btn-outline-secondary btn-sm"
            :class="{ 'is-active': statusFilter === filter.id }"
            :aria-pressed="statusFilter === filter.id ? 'true' : 'false'"
            :data-sandbox-tour="filter.id === 'submitted' ? 'nav-assignments-review' : filter.id === 'all' ? 'nav-assignments' : null"
            @click="setStatusFilter(filter.id)"
          >
            {{ filter.label }}
          </button>
          <DashIconButton
            v-if="hasActiveTaskFilters"
            :label="t('teacher.clear_filters')"
            icon="bi-x-lg"
            button-class="btn btn-outline-secondary btn-sm teacher-task-filters__clear"
            show-visually-hidden
            @click="resetFilters"
          />
        </div>
      </div>
      <DashIconButton
        v-if="desktopShell"
        :label="compactView ? t('teacher.switch_comfortable_view') : t('teacher.switch_compact_view')"
        :hint="compactView ? t('teacher.comfortable_view_help') : t('teacher.compact_view_help')"
        :icon="compactView ? 'bi-arrows-angle-expand' : 'bi-list'"
        :aria-pressed="compactView ? 'true' : 'false'"
        show-visually-hidden
        :button-class="['btn btn-outline-secondary btn-sm teacher-density-toggle', { 'is-active': compactView }]"
        @click="toggleCompactView"
      />
    </div>

    <TeacherWorkspaceSkeleton v-if="loading" variant="assignments" />

    <div v-else-if="filteredItems.length" class="teacher-homework-board">
      <div v-if="mobileShell" class="teacher-homework-cards" role="list" :aria-label="t('teacher.nav_assignments')">
        <article
          v-for="item in pagedItems"
          :key="`card-${item.key}`"
          class="teacher-homework-card teacher-task-row"
          :class="`is-${item.statusTone}`"
          role="listitem"
        >
          <span class="teacher-task-row__icon" :class="`is-${item.statusTone}`" aria-hidden="true">
            <i :class="item.kind === 'ai_recite' ? 'bi bi-mic' : 'bi bi-journal-text'"></i>
          </span>
          <button type="button" class="teacher-task-row__copy teacher-task-row__open" @click="openDetail(item)">
            <span class="teacher-task-row__student">{{ item.studentName }}</span>
            <span class="teacher-task-row__range">{{ item.title }}</span>
            <span class="teacher-task-row__meta">
              <span class="badge rounded-pill text-bg-light border">{{ item.categoryLabel }}</span>
              <span v-if="item.recordingRequired" class="badge rounded-pill text-bg-light border teacher-task-row__meta-extra">{{ t('teacher.recording_required') }}</span>
              <span v-if="item.assignedOn" class="badge rounded-pill text-bg-light border teacher-task-row__meta-extra">{{ item.assignedOn }}</span>
              <span v-if="item.samePassageCount > 1" class="badge rounded-pill text-bg-light border teacher-task-row__meta-extra">{{ t('teacher.task_same_passage', { n: item.samePassageCount - 1 }) }}</span>
              <span v-if="item.due" class="badge rounded-pill text-bg-light border" :class="`is-${item.dueTone}`">{{ item.due }}</span>
              <span v-if="item.progress" class="badge rounded-pill text-bg-light border teacher-task-row__meta-extra">{{ item.progress }}</span>
            </span>
          </button>
          <div class="teacher-task-row__aside">
            <span class="teacher-task-row__status" :class="`is-${item.statusTone}`">
              <i :class="item.statusIcon" aria-hidden="true"></i>
              <span>{{ item.statusLabel }}</span>
            </span>
            <span class="teacher-task-row__controls">
              <DashIconButton
                :label="messageLabel(item)"
                icon="bi-chat-dots"
                button-class="btn btn-sm btn-outline-secondary teacher-task-row__manage teacher-task-row__manage--icon teacher-task-row__message"
                show-visually-hidden
                @click="openMessages(item)"
              />
              <DashIconButton
                v-if="item.taskStateDisplay === 'OVERDUE' && item.studentId"
                :label="`${t('teacher.task_remind')}: ${item.studentName}`"
                icon="bi-bell"
                button-class="btn btn-sm btn-outline-secondary teacher-task-row__manage teacher-task-row__manage--icon"
                @click="remindItem = item"
              />
              <button type="button" class="btn btn-sm btn-primary teacher-task-row__review" :aria-label="`${rowPrimaryLabel(item)}: ${item.studentName}`" @click="runRowPrimary(item)">{{ rowPrimaryLabel(item) }}</button>
              <div v-if="item.canManage" class="teacher-plan-menu">
                <DashIconButton
                  :label="t('teacher.task_more')"
                  icon="bi-three-dots"
                  button-class="btn btn-sm teacher-task-row__manage teacher-task-row__manage--icon teacher-plan-menu__toggle"
                  :aria-expanded="isTaskMenuOpen(item, 'card') ? 'true' : 'false'"
                  @click.stop="toggleTaskMenu(item, 'card', $event)"
                />
              </div>
            </span>
          </div>
        </article>
      </div>
      <div v-else class="teacher-table-shell teacher-homework-table-shell" :class="{ 'is-compact': compactView }">
        <div class="table-responsive teacher-table-wrap" role="region" :aria-label="t('teacher.nav_assignments')" tabindex="0">
          <table class="table align-middle mb-0 teacher-table teacher-table--homework" :aria-label="t('teacher.nav_assignments')">
            <colgroup>
              <col class="teacher-homework-col teacher-homework-col--student">
              <col class="teacher-homework-col teacher-homework-col--task">
              <col class="teacher-homework-col teacher-homework-col--due">
              <col class="teacher-homework-col teacher-homework-col--status">
              <col class="teacher-homework-col teacher-homework-col--actions">
            </colgroup>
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
              <tr v-for="item in pagedItems" :key="item.key" class="teacher-table__row teacher-task-row" :class="{ 'is-menu-open': isTaskMenuOpen(item, 'table') }">
                <td class="teacher-table__cell teacher-table__cell--name">
                  <span class="teacher-table__name-block">
                    <span class="teacher-table__avatar" aria-hidden="true">{{ initial(item.studentName) }}</span>
                    <span class="teacher-table__identity">
                      <button type="button" class="teacher-table__name teacher-homework-link" @click="openDetail(item)">{{ item.studentName }}</button>
                    </span>
                  </span>
                </td>
                <td class="teacher-table__cell teacher-homework-desc-cell">
                  <button type="button" class="teacher-homework-desc teacher-task-row__open" @click="openDetail(item)">
                    <span class="teacher-homework-desc__line">
                      <span class="teacher-homework-desc__title">{{ item.title }}</span>
                      <span class="teacher-homework-desc__dot" aria-hidden="true">·</span>
                      <span class="teacher-homework-desc__type">{{ item.categoryLabel }}</span>
                    </span>
                    <span class="visually-hidden">{{ item.studentName }}</span>
                  </button>
                </td>
                <td class="teacher-table__cell teacher-table__cell--meta">
                  <span class="teacher-homework-due" :class="item.due ? `is-${item.dueTone}` : ''">{{ item.due || '—' }}</span>
                </td>
                <td class="teacher-table__cell teacher-table__cell--status">
                  <span class="teacher-task-row__status" :class="`is-${item.statusTone}`">
                    <i :class="item.statusIcon" aria-hidden="true"></i>
                    <span>{{ item.statusLabel }}</span>
                  </span>
                </td>
                <td class="teacher-table__cell teacher-table__cell--actions text-end">
                  <div class="teacher-task-row__aside">
                    <span class="teacher-task-row__controls">
                      <DashIconButton
                        :label="messageLabel(item)"
                        icon="bi-chat-dots"
                        button-class="btn btn-sm btn-outline-secondary teacher-task-row__manage teacher-task-row__manage--icon teacher-task-row__message"
                        show-visually-hidden
                        @click="openMessages(item)"
                      />
                      <DashIconButton
                        v-if="item.taskStateDisplay === 'OVERDUE' && item.studentId"
                        :label="`${t('teacher.task_remind')}: ${item.studentName}`"
                        icon="bi-bell"
                        button-class="btn btn-sm btn-outline-secondary teacher-task-row__manage teacher-task-row__manage--icon"
                        @click="remindItem = item"
                      />
                      <button type="button" class="btn btn-sm btn-primary teacher-task-row__review" :aria-label="`${rowPrimaryLabel(item)}: ${item.studentName}`" @click="runRowPrimary(item)">{{ rowPrimaryLabel(item) }}</button>
                      <div v-if="item.canManage" class="teacher-plan-menu teacher-plan-menu--table">
                        <DashIconButton
                          :label="t('teacher.task_more')"
                          icon="bi-three-dots"
                          button-class="teacher-plan-menu__toggle"
                          :aria-expanded="isTaskMenuOpen(item, 'table') ? 'true' : 'false'"
                          @click.stop="toggleTaskMenu(item, 'table', $event)"
                        />
                      </div>
                    </span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      <TeacherPagination
        :current-page="page"
        :page-count="pageCount"
        :total="filteredItems.length"
        :loading="loading"
        summary-mode="rows"
        :aria-label="t('teacher.nav_assignments')"
        @page="page = $event"
      />
    </div>
    <div v-else class="teacher-task-empty">
      <TeacherEmpty
        icon="bi bi-clipboard-check"
        :variant="rows.length ? 'no-results' : 'empty'"
        :title="t(rows.length ? 'teacher.task_filter_empty' : 'teacher.assignments_empty_title')"
        :description="t(rows.length ? 'teacher.task_filter_empty_desc' : 'teacher.assignments_empty_desc')"
        :action-label="rows.length ? t('teacher.clear_filters') : t('teacher.add_task')"
        @action="rows.length ? resetFilters() : $emit('new')"
      />
    </div>

    <TeacherDialog
      class="teacher-homework-detail"
      :open="Boolean(detailItem)"
      :eyebrow="detailItem ? detailItem.studentName : ''"
      :title="detailItem ? detailItem.title : t('teacher.task_view')"
      size="lg"
      :close-label="t('teacher.close')"
      @close="closeDetail"
    >
      <template v-if="detailItem" #pills>
        <span class="teacher-badge" :class="`teacher-badge--${detailItem.statusTone || 'muted'}`">{{ detailItem.statusLabel }}</span>
        <span v-if="detailItem.categoryLabel" class="teacher-dialog__context">{{ detailItem.categoryLabel }}</span>
      </template>
      <template v-if="detailItem && detailItem.recipientPayload">
        <TeacherTaskDetailBreakdown
          :recipient="detailItem.recipientPayload"
          :format-when="formatAssignmentWhen"
          :breakdown-id="`teacher-homework-breakdown-${detailItem.key}`"
          :meta="detailMeta"
          :badges="detailSignals"
        />

        <section
          v-if="canReviewPlayback(detailItem) || canDecide(detailItem)"
          class="teacher-student-tasks__focus"
          :aria-label="t('teacher.task_detail_section_review')"
        >
          <div class="teacher-student-tasks__focus-copy">
            <p class="teacher-student-tasks__focus-kicker">{{ t('teacher.task_detail_section_review') }}</p>
            <p class="teacher-student-tasks__focus-lead">{{ detailReviewLead }}</p>
          </div>
          <button
            v-if="canReviewPlayback(detailItem)"
            type="button"
            class="btn btn-primary btn-sm"
            @click="reviewFromDetail(detailItem)"
          >
            <i class="bi bi-play-circle" aria-hidden="true"></i>{{ t('teacher.playback_open') }}
          </button>
        </section>

        <TeacherAudioFeedbackPlayer
          v-if="evidenceAudio(detailItem)"
          :src="evidenceAudio(detailItem).url"
          :duration-ms="evidenceAudio(detailItem).duration_ms"
          compact
        />

        <div v-if="canDecide(detailItem)" class="teacher-homework-review">
          <label class="teacher-homework-review__label" :for="`teacher-correction-note-detail-${detailItem.recipientId}`">{{ t('teacher.correction_feedback_label') }}</label>
          <textarea
            :id="`teacher-correction-note-detail-${detailItem.recipientId}`"
            v-model="correctionNote"
            class="form-control form-control-sm"
            rows="2"
            maxlength="2000"
            :placeholder="t('teacher.correction_feedback_placeholder')"
          ></textarea>
          <div class="teacher-homework-review__actions">
            <button type="button" class="btn btn-success btn-sm" :disabled="reviewSaving" @click="approveSubmission(detailItem)">{{ t('teacher.task_approve') }}</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="reviewSaving" @click="requestCorrection(detailItem)">{{ t('teacher.task_request_correction') }}</button>
          </div>
          <p v-if="reviewError" class="alert alert-danger mb-0" role="alert">{{ reviewError }}</p>
        </div>

        <TeacherAssignmentSuggestion
          v-if="hostedSuggestion(detailItem)"
          :suggestion="hostedSuggestion(detailItem)"
          :busy="reviewSuggestionBusy"
          :error="reviewSuggestionError"
          @use="openReviewedSuggestion('use')"
          @edit="openReviewedSuggestion('edit')"
          @dismiss="dismissVisibleSuggestion"
        />

        <section v-if="detailItem.instructions" class="teacher-homework-detail__instructions">
          <h3>{{ t('teacher.assignment_instructions_label') }}</h3>
          <p>{{ detailItem.instructions }}</p>
        </section>
      </template>
      <template v-if="detailItem" #footer>
        <div class="teacher-homework-detail__actions">
          <button v-if="canReviewPlayback(detailItem)" type="button" class="btn btn-primary" @click="reviewFromDetail(detailItem)">
            <i class="bi bi-play-circle" aria-hidden="true"></i>{{ t('teacher.playback_open') }}
          </button>
          <button type="button" class="btn btn-outline-secondary" @click="openMessages(detailItem)">
            <i class="bi bi-chat" aria-hidden="true"></i>{{ t('teacher.task_conversation') }}
          </button>
          <button v-if="detailItem.taskStateDisplay === 'OVERDUE' && detailItem.studentId" type="button" class="btn btn-outline-secondary" @click="remindFromDetail(detailItem)">
            <i class="bi bi-bell" aria-hidden="true"></i>{{ t('teacher.task_remind') }}
          </button>
          <button v-if="detailItem.canManage" type="button" class="btn btn-outline-secondary" @click="editFromDetail(detailItem)">
            <i class="bi bi-pencil" aria-hidden="true"></i>{{ t('teacher.task_edit') }}
          </button>
          <button v-if="detailItem.canManage" type="button" class="btn btn-link teacher-homework-detail__remove" :disabled="saving" @click="openRemove(detailItem)">{{ t('teacher.task_remove') }}</button>
        </div>
      </template>
    </TeacherDialog>
    <TeacherConsequentialConfirm
      class="teacher-homework-remove"
      :open="Boolean(removeItem)"
      size="sm"
      :title="t('teacher.task_remove_title')"
      :message="t('teacher.task_remove_confirm')"
      :confirm-label="t('teacher.task_remove')"
      :cancel-label="t('teacher.cancel')"
      :busy="saving"
      :destructive="true"
      @cancel="closeRemove"
      @close="closeRemove"
      @confirm="confirmRemove"
    >
      <div v-if="removeItem" class="teacher-homework-remove__body">
        <p class="teacher-homework-remove__who">{{ removeItem.studentName }}</p>
        <p class="teacher-homework-remove__what">{{ removeItem.title }}</p>
        <p v-if="removeItemShowsNotStarted" class="teacher-homework-remove__note mb-0">{{ t('teacher.task_remove_not_started') }}</p>
        <p v-else-if="removeItemHasActivity" class="teacher-homework-remove__note mb-0">{{ t('teacher.task_remove_activity') }}</p>
      </div>
    </TeacherConsequentialConfirm>
    <TeacherDialog
      class="teacher-homework-message"
      :open="Boolean(messageItem)"
      size="lg"
      compact
      :busy="messageSending || reviewSaving"
      :title="messageItem ? messageItem.studentName : t('teacher.messages')"
      :close-label="t('teacher.close')"
      @close="closeMessages"
    >
      <template v-if="messageItem" #pills>
        <span class="teacher-dialog__context">{{ messageItem.title }}</span>
        <span class="teacher-badge" :class="`teacher-badge--${messageItem.statusTone || 'muted'}`">{{ messageItem.statusLabel }}</span>
      </template>
      <template v-if="messageItem">
        <dl class="teacher-homework-detail__grid teacher-homework-detail__grid--compact">
          <div>
            <dt>{{ t('teacher.hifz_task_type') }}</dt>
            <dd>{{ messageItem.categoryLabel || '—' }}</dd>
          </div>
          <div>
            <dt>{{ t('teacher.due') }}</dt>
            <dd>{{ messageItem.dueOn || '—' }}</dd>
          </div>
        </dl>
        <div v-if="canDecide(messageItem)" class="teacher-homework-review">
          <label class="teacher-homework-review__label" :for="`teacher-correction-note-${messageItem.recipientId}`">{{ t('teacher.correction_feedback_label') }}</label>
          <textarea
            :id="`teacher-correction-note-${messageItem.recipientId}`"
            v-model="correctionNote"
            class="form-control form-control-sm"
            rows="2"
            maxlength="2000"
            :placeholder="t('teacher.correction_feedback_placeholder')"
          ></textarea>
          <div class="teacher-homework-review__actions">
            <button type="button" class="btn btn-success btn-sm" :disabled="reviewSaving" @click="approveSubmission(messageItem)">{{ t('teacher.task_approve') }}</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="reviewSaving" @click="requestCorrection(messageItem)">{{ t('teacher.task_request_correction') }}</button>
          </div>
          <p v-if="reviewError" class="alert alert-danger mb-0" role="alert">{{ reviewError }}</p>
        </div>
        <TeacherAssignmentSuggestion
          v-if="hostedSuggestion(messageItem)"
          :suggestion="hostedSuggestion(messageItem)"
          :busy="reviewSuggestionBusy"
          :error="reviewSuggestionError"
          @use="openReviewedSuggestion('use')"
          @edit="openReviewedSuggestion('edit')"
          @dismiss="dismissVisibleSuggestion"
        />
        <p v-if="messageError" class="alert alert-danger" role="alert">{{ messageError }}</p>
        <TeacherTaskConversation
          variant="teacher"
          :messages="messageItem.messages"
          :peer-name="messageItem.studentName"
          :teacher-note="messageItem.assignment.feedback || ''"
          :evidence-audio="messageItem.evidence?.audio || null"
          :composer-id="`teacher-task-reply-${messageItem.recipientId}`"
          :composer-label="t('teacher.message')"
          :composer-placeholder="t('teacher.reply_placeholder')"
          :empty-label="t('teacher.messages_empty_short')"
          :on-send="sendConversationMessage"
          :on-delete="deleteConversationMessage"
          @sending-change="messageSending = $event"
        />
      </template>
    </TeacherDialog>
    <TeacherTaskReminder
      :open="Boolean(remindItem)"
      :student-name="remindItem?.studentName || ''"
      :task-title="remindItem?.title || ''"
      :due-label="remindItem?.dueText || ''"
      :due-at="remindItem?.assignment?.due_at || ''"
      :recipient-id="remindItem?.recipientId || null"
      @close="remindItem = null"
      @sent="onReminded"
    />
    <Teleport to="body">
      <div
        v-if="taskMenuItem"
        ref="taskMenuList"
        class="teacher-plan-menu__list teacher-plan-menu__list--portal teacher-plan-menu__list--task"
        role="menu"
        :style="taskMenuStyle"
      >
        <button v-if="taskMenuItem.canManage" type="button" role="menuitem" @click="editFromMenu(taskMenuItem)">{{ t('teacher.task_edit') }}</button>
        <button v-if="taskMenuItem.canManage" type="button" role="menuitem" class="is-danger" @click="openRemove(taskMenuItem)">{{ t('teacher.task_remove') }}</button>
      </div>
    </Teleport>
    <TeacherRecitationPlaybackReview
      :open="Boolean(playbackItem)"
      :student-id="playbackItem?.studentId"
      :attempt-id="playbackItem?.evidence?.attempt_id"
      :queue="playbackQueue"
      autoplay
      @close="playbackItem = null"
      @navigate="onPlaybackNavigate"
      @reviewed="$emit('refresh', playbackItem && playbackItem.studentId)"
    />
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { assignmentDisplayLabel } from '../../scripts/teacher/taskTypes'
import { assignmentPassageKey, assignmentProgressLabel, formatTeacherWhen, studentInitial } from '../../scripts/teacher/formatters'
import {
  TASK_STATE,
  formatTaskDueUrgency,
  resolveDisplayTaskState,
  taskStateFromTeacherItem,
  taskStateIcon,
  taskStateLabelKey,
  teacherListStatusTone,
  teacherTaskStatusSummary,
} from '../../scripts/teacher/taskState'
import { countDisplayTone } from '../../scripts/teacher/statusSemantic'
import DashIconButton from '../shared/DashIconButton.vue'
import TeacherAssignmentSuggestion from './TeacherAssignmentSuggestion.vue'
import TeacherDialog from './TeacherDialog.vue'
import TeacherConsequentialConfirm from '../shared/TeacherConsequentialConfirm.vue'
import { teacherSuggestionMixin } from '../../scripts/teacher/suggestionHost'
import TeacherEmpty from './TeacherEmpty.vue'
import TeacherPagination from './TeacherPagination.vue'
import TeacherRecitationPlaybackReview from './TeacherRecitationPlaybackReview.vue'
import TeacherTaskConversation from './TeacherTaskConversation.vue'
import TeacherTaskReminder from './TeacherTaskReminder.vue'
import TeacherWorkspaceSkeleton from './TeacherWorkspaceSkeleton.vue'
import TeacherTaskDetailBreakdown from './TeacherTaskDetailBreakdown.vue'
import TeacherAudioFeedbackPlayer from './TeacherAudioFeedbackPlayer.vue'
import { learningApi } from '../../scripts/api/learning'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import { unwrapLocale } from '../../utils/i18nFormat.js'

const PAGE_SIZE = 25

export default {
  name: 'TeacherAssignmentsSection',
  components: {
    DashIconButton,
    TeacherAssignmentSuggestion,
    TeacherAudioFeedbackPlayer,
    TeacherDialog,
    TeacherConsequentialConfirm,
    TeacherEmpty,
    TeacherPagination,
    TeacherRecitationPlaybackReview,
    TeacherTaskConversation,
    TeacherTaskDetailBreakdown,
    TeacherTaskReminder,
    TeacherWorkspaceSkeleton,
  },
  mixins: [i18nMixin, teacherViewportMixin, teacherSuggestionMixin],
  props: {
    form: { type: Object, required: true },
    formOpen: { type: Boolean, default: false },
    editing: { type: Boolean, default: false },
    saving: { type: Boolean, default: false },
    success: { type: String, default: '' },
    error: { type: String, default: '' },
    rows: { type: Array, default: () => [] },
    initialStatusFilter: { type: String, default: 'all' },
    loading: { type: Boolean, default: false },
    students: { type: Array, default: () => [] },
    surahs: { type: Array, default: () => [] },
    onSendMessage: { type: Function, required: true },
    viewerTimezone: { type: String, default: '' },
  },
  emits: ['update:form', 'update:formOpen', 'new', 'edit', 'save', 'remove', 'open-student', 'refresh'],
  data() {
    return {
      page: 1,
      query: '',
      studentFilter: '',
      typeFilter: '',
      statusFilter: ['all', 'submitted', 'progress', 'overdue', 'done'].includes(this.initialStatusFilter) ? this.initialStatusFilter : 'all',
      detailItem: null,
      removeItem: null,
      removePending: false,
      messageItem: null,
      messageSending: false,
      messageDraft: '',
      messageSaving: false,
      messageError: '',
      messageSent: false,
      messageSentTimer: null,
      correctionNote: '',
      reviewError: '',
      reviewSaving: false,
      playbackItem: null,
      remindItem: null,
      compactView: false,
      taskMenuKey: null,
      taskMenuItem: null,
      taskMenuVariant: null,
      taskMenuStyle: null,
      taskMenuToggleEl: null,
    }
  },
  watch: {
    saving(next, previous) {
      if (!this.removePending || !previous || next) return
      this.removePending = false
      if (!this.error) this.removeItem = null
    },
    rows() {
      this.syncDetailItem()
    },
    detailItem(value) {
      if (!value && !this.messageItem) this.releaseReviewSuggestion()
    },
    messageItem(value) {
      if (!value && !this.detailItem) this.releaseReviewSuggestion()
    },
    query() { this.page = 1 },
    studentFilter() { this.page = 1 },
    typeFilter() { this.page = 1 },
    initialStatusFilter(value) {
      if (['all', 'submitted', 'progress', 'overdue', 'done'].includes(value)) this.setStatusFilter(value)
    },
    pageCount(count) {
      if (this.page > count) this.page = count
    },
    mobileShell: {
      immediate: true,
      handler(mobile) {
        if (mobile) {
          this.compactView = true
          return
        }
        try {
          this.compactView = window.localStorage.getItem('mutqin.teacher.tasks.compact') === '1'
        } catch {
          this.compactView = false
        }
      },
    },
  },
  mounted() {
    this._taskMenuDocClick = (event) => {
      if (!this.taskMenuKey) return
      if (event.target?.closest?.('.teacher-plan-menu__list--task') || event.target?.closest?.('.teacher-plan-menu__toggle')) return
      this.closeTaskMenu()
    }
    this._taskMenuDismiss = () => { if (this.taskMenuKey) this.closeTaskMenu() }
    this._taskMenuReposition = () => { if (this.taskMenuItem) this.positionTaskMenu() }
    document.addEventListener('click', this._taskMenuDocClick, true)
    window.addEventListener('scroll', this._taskMenuDismiss, true)
    window.addEventListener('resize', this._taskMenuReposition)
  },
  beforeUnmount() {
    if (this.messageSentTimer) clearTimeout(this.messageSentTimer)
    if (this._taskMenuDocClick) document.removeEventListener('click', this._taskMenuDocClick, true)
    if (this._taskMenuDismiss) window.removeEventListener('scroll', this._taskMenuDismiss, true)
    if (this._taskMenuReposition) window.removeEventListener('resize', this._taskMenuReposition)
    this.releaseReviewSuggestion()
  },
  computed: {
    localeCode() {
      return unwrapLocale(this.$i18n?.locale)
    },
    assignmentCount() {
      return this.flatItems.length
    },
    hasActiveTaskFilters() { return Boolean(this.query || this.studentFilter || this.typeFilter || this.statusFilter !== 'all') },
    homeworkStats() {
      const tones = { submitted: 'warn', progress: 'neutral', overdue: 'danger', done: 'good' }
      return this.taskFilters
        .filter((filter) => filter.id !== 'all')
        .map((filter) => ({
          ...filter,
          tone: countDisplayTone(tones[filter.id] || 'neutral', filter.count, 'neutral'),
        }))
    },
    studentOptions() {
      const map = new Map()
      this.flatItems.forEach((item) => {
        if (item.studentId) map.set(String(item.studentId), item.studentName)
      })
      return [...map.entries()]
        .map(([id, name]) => ({ id, name }))
        .sort((a, b) => a.name.localeCompare(b.name))
    },
    typeOptions() {
      return [...new Set(this.flatItems.map((item) => item.categoryLabel).filter(Boolean))]
        .sort((a, b) => a.localeCompare(b))
    },
    taskFilters() {
      const counts = this.flatItems.reduce((result, item) => {
        result.all += 1
        if (item.taskStateBase === TASK_STATE.WAITING_REVIEW) result.submitted += 1
        if (item.taskStateDisplay === TASK_STATE.DONE) result.done += 1
        else if (item.taskStateDisplay === TASK_STATE.OVERDUE) result.overdue += 1
        else if (item.taskStateDisplay === TASK_STATE.IN_PROGRESS || item.taskStateDisplay === TASK_STATE.NEEDS_CORRECTION) result.progress += 1
        else result.waiting += 1
        return result
      }, { all: 0, waiting: 0, progress: 0, submitted: 0, overdue: 0, done: 0 })
      return [
        { id: 'all', label: this.t('teacher.task_filter_all'), count: counts.all },
        { id: 'submitted', label: this.t('teacher.task_filter_needs_review'), count: counts.submitted },
        { id: 'progress', label: this.t('teacher.task_filter_progress'), count: counts.progress },
        { id: 'overdue', label: this.t('teacher.task_filter_overdue'), count: counts.overdue },
        { id: 'done', label: this.t('teacher.task_filter_completed'), count: counts.done },
      ]
    },
    flatItems() {
      return this.rows.flatMap((row) => {
        const assignment = row.assignment || {}
        const title = `${assignment.surah_name} ${assignment.ayah_start}–${assignment.ayah_end}`
        const recipients = row.recipients || []
        return recipients.map((recipient, recipientIndex) => {
          const status = this.normalizedStatus(recipient.status)
          const snapshot = taskStateFromTeacherItem(recipient, assignment)
          const displayState = snapshot.display
          const dueUrgency = formatTaskDueUrgency(assignment.due_at, {
            done: snapshot.base === TASK_STATE.DONE,
            t: this.t.bind(this),
            formatDate: (value) => formatTeacherWhen(value, this.localeCode, this.viewerTimezone),
            timeZone: this.viewerTimezone,
          })
          const dueOn = assignment.due_at
            ? formatTeacherWhen(assignment.due_at, this.localeCode, this.viewerTimezone)
            : ''
          const daysRemaining = dueUrgency.daysRemaining
          const dueSoon = daysRemaining !== null && daysRemaining <= 3
          return {
            key: `${assignment.id}-${recipient.id}`,
            kind: assignment.kind,
            categoryLabel: assignmentDisplayLabel(assignment, this.t.bind(this)),
            recordingRequired: Boolean(assignment.recording_required) || assignment.kind === 'ai_recite',
            title,
            studentId: recipient.student_id,
            studentName: recipient.student_name || this.t('teacher.unavailable'),
            assignment,
            sourceRow: row,
            canManage: Boolean(row.can_manage) && !assignment.learning_group_id && recipients.length === 1 && recipientIndex === 0,
            status,
            taskStateBase: snapshot.base,
            taskStateDisplay: displayState,
            statusTone: teacherListStatusTone(recipient, displayState),
            statusIcon: `bi ${taskStateIcon(displayState)}`,
            statusLabel: recipient.review_state === 'needs_correction'
              ? this.t('teacher.status_needs_correction')
              : (recipient.completion_evidence?.teacher_reviewed_at && recipient.review_state === 'submitted'
                ? this.t('teacher.task_reviewed_approve')
                : this.t(taskStateLabelKey(displayState))),
            priority: assignment.priority || 'normal',
            instructions: assignment.feedback || '',
            dueText: dueOn,
            dueOn,
            dueTone: daysRemaining !== null && daysRemaining < 0 ? 'danger' : (daysRemaining === 0 ? 'warn' : 'neutral'),
            due: dueSoon ? (dueUrgency.text || dueOn) : dueOn,
            progress: this.progressLabel(recipient, assignment),
            completionEvidence: this.completionEvidenceLabel(recipient),
            recipientId: recipient.id,
            recipientPayload: recipient,
            evidence: recipient.evidence || null,
            messages: Array.isArray(recipient.messages) ? recipient.messages : [],
            occurredAt: recipient.updated_at || assignment.created_at || '',
            assignedOn: assignment.created_at ? formatTeacherWhen(assignment.created_at) : '',
            passageKey: assignmentPassageKey({ studentId: recipient.student_id, assignment }),
          }
        })
      })
    },
    passageCounts() {
      return this.flatItems.reduce((counts, item) => {
        counts.set(item.passageKey, (counts.get(item.passageKey) || 0) + 1)
        return counts
      }, new Map())
    },
    filteredItems() {
      const needle = this.query.trim().toLowerCase()
      const items = this.flatItems.filter((item) => {
        if (this.studentFilter && String(item.studentId) !== String(this.studentFilter)) return false
        if (this.typeFilter && item.categoryLabel !== this.typeFilter) return false
        if (!needle) return true
        return item.title.toLowerCase().includes(needle) || item.studentName.toLowerCase().includes(needle)
      })
      const filtered = this.statusFilter === 'all'
        ? items
        : items.filter((item) => {
          if (this.statusFilter === 'done') return item.taskStateDisplay === TASK_STATE.DONE
          if (this.statusFilter === 'overdue') return item.taskStateDisplay === TASK_STATE.OVERDUE
          if (this.statusFilter === 'progress') return item.taskStateDisplay === TASK_STATE.IN_PROGRESS || item.taskStateDisplay === TASK_STATE.NEEDS_CORRECTION
          if (this.statusFilter === 'submitted') return item.taskStateBase === TASK_STATE.WAITING_REVIEW
          return item.taskStateDisplay === TASK_STATE.NOT_STARTED
        })
      return filtered.sort((a, b) => {
        const rank = (item) => {
          if (item.taskStateDisplay === TASK_STATE.OVERDUE) return 0
          if (item.taskStateDisplay === TASK_STATE.NOT_STARTED) return 1
          if (item.taskStateDisplay === TASK_STATE.IN_PROGRESS || item.taskStateDisplay === TASK_STATE.NEEDS_CORRECTION) return 2
          if (item.taskStateDisplay === TASK_STATE.WAITING_REVIEW) return 3
          return 4
        }
        const urgencyDifference = rank(a) - rank(b)
        if (urgencyDifference) return urgencyDifference
        const dateA = Date.parse(a.occurredAt || '') || 0
        const dateB = Date.parse(b.occurredAt || '') || 0
        return dateB - dateA || String(b.key).localeCompare(String(a.key), undefined, { numeric: true })
      }).map((item) => ({ ...item, samePassageCount: this.passageCounts.get(item.passageKey) || 1 }))
    },
    pageCount() {
      return Math.max(1, Math.ceil(this.filteredItems.length / PAGE_SIZE))
    },
    pagedItems() {
      const start = (this.page - 1) * PAGE_SIZE
      return this.filteredItems.slice(start, start + PAGE_SIZE)
    },
    playbackQueue() {
      return this.filteredItems
        .filter((item) => item.studentId && item.evidence?.attempt_id)
        .map((item) => ({ studentId: item.studentId, attemptId: item.evidence.attempt_id }))
    },
    removeItemShowsNotStarted() {
      const item = this.removeItem
      if (!item) return false
      return item.taskStateDisplay === TASK_STATE.NOT_STARTED
        && !this.removeItemHasActivity
    },
    removeItemHasActivity() {
      const item = this.removeItem
      if (!item) return false
      if (item.taskStateDisplay !== TASK_STATE.NOT_STARTED) return true
      if (Array.isArray(item.messages) && item.messages.length) return true
      return Boolean(item.evidence?.attempt_id)
    },
    detailMeta() {
      const item = this.detailItem
      if (!item) return []
      const facts = [
        { id: 'student', icon: 'bi-person', label: this.t('teacher.student'), value: item.studentName },
        {
          id: 'due',
          icon: 'bi-calendar-event',
          label: this.t('teacher.due'),
          value: item.dueOn || '—',
          tone: item.dueOn && item.dueTone !== 'neutral' ? item.dueTone : '',
        },
        { id: 'priority', icon: 'bi-flag', label: this.t('teacher.priority'), value: this.priorityLabel(item) },
        { id: 'type', icon: 'bi-journal-bookmark', label: this.t('teacher.hifz_task_type'), value: item.categoryLabel || '—' },
      ]
      return facts
    },
    detailSignals() {
      const item = this.detailItem
      if (!item) return []
      const signals = []
      if (this.needsRecording(item)) signals.push({ icon: 'bi-mic', label: this.t('teacher.recording_required') })
      if (item.samePassageCount > 1) {
        signals.push({ icon: 'bi-layers', label: this.t('teacher.task_same_passage', { n: item.samePassageCount - 1 }) })
      }
      if (item.completionEvidence) signals.push({ icon: 'bi-check2', label: item.completionEvidence })
      return signals
    },
    detailReviewLead() {
      const item = this.detailItem
      if (!item?.recipientPayload) return ''
      if (this.canDecide(item)) return this.t('teacher.task_detail_focus_feedback')
      return teacherTaskStatusSummary(item.recipientPayload, this.t.bind(this))
    },
    detailHasReviewFooter() {
      return this.detailItem && this.canReviewPlayback(this.detailItem)
    },
  },
  methods: {
    formatAssignmentWhen(value) {
      return formatTeacherWhen(value, this.localeCode, this.viewerTimezone)
    },
    initial: studentInitial,
    normalizedStatus(status) {
      return status || 'pending'
    },
    messageLabel(item) {
      const count = item.messages.length
        ? `, ${this.t('teacher.task_messages_count', { n: item.messages.length })}`
        : ''
      return `${this.t('teacher.task_conversation')} ${item.studentName}${count}`
    },
    priorityLabel(item) {
      const value = item?.priority || item?.assignment?.priority || 'normal'
      const key = { low: 'teacher.priority_low', high: 'teacher.priority_high', normal: 'teacher.priority_normal' }[value]
      return key ? this.t(key) : value
    },
    taskMenuStorageKey(item, variant) {
      return variant === 'table' ? `table-${item.key}` : item.key
    },
    isTaskMenuOpen(item, variant) {
      return this.taskMenuKey === this.taskMenuStorageKey(item, variant)
    },
    toggleTaskMenu(item, variant, event) {
      const key = this.taskMenuStorageKey(item, variant)
      if (this.taskMenuKey === key) {
        this.closeTaskMenu()
        return
      }
      this.taskMenuKey = key
      this.taskMenuItem = item
      this.taskMenuVariant = variant
      this.taskMenuToggleEl = event?.currentTarget || null
      this.$nextTick(() => this.positionTaskMenu())
    },
    positionTaskMenu() {
      const toggle = this.taskMenuToggleEl
      const menu = this.$refs.taskMenuList
      if (!toggle || !menu) return
      const rect = toggle.getBoundingClientRect()
      const view = window.visualViewport
      const width = view?.width || window.innerWidth
      const height = view?.height || window.innerHeight
      const originX = view?.offsetLeft || 0
      const originY = view?.offsetTop || 0
      const menuW = Math.max(menu.scrollWidth, menu.offsetWidth, 232)
      const menuH = menu.offsetHeight || 132
      const gutter = 8
      let left = rect.right - menuW
      const maxLeft = originX + width - menuW - gutter
      left = Math.min(Math.max(originX + gutter, left), Math.max(originX + gutter, maxLeft))
      let top = rect.bottom + 4
      if (top + menuH > originY + height - gutter) top = Math.max(originY + gutter, rect.top - menuH - 4)
      this.taskMenuStyle = { top: `${Math.round(top)}px`, left: `${Math.round(left)}px`, width: `${Math.ceil(menuW)}px` }
    },
    closeTaskMenu() {
      this.taskMenuKey = null
      this.taskMenuItem = null
      this.taskMenuVariant = null
      this.taskMenuStyle = null
      this.taskMenuToggleEl = null
    },
    openDetail(item) {
      this.closeTaskMenu()
      this.detailItem = item
      this.correctionNote = ''
      this.reviewError = ''
      this.holdReviewSuggestion()
    },
    closeDetail() {
      this.detailItem = null
      this.correctionNote = ''
      this.reviewError = ''
      if (!this.messageItem) this.releaseReviewSuggestion()
    },
    hostedSuggestion(item) {
      if (!item || this.formOpen || this.canDecide(item)) return null
      return this.suggestionMatches(item.studentId, item.recipientId) ? this.reviewSuggestion : null
    },
    openReviewedSuggestion(mode) {
      this.openSuggestionDraft(mode)
      this.detailItem = null
      this.messageItem = null
      this.releaseReviewSuggestion()
    },
    syncDetailItem() {
      if (!this.detailItem) return
      const fresh = this.flatItems.find((item) => item.key === this.detailItem.key)
      this.detailItem = fresh || null
    },
    editFromDetail(item) {
      this.detailItem = null
      this.$emit('edit', item.sourceRow)
    },
    editFromMenu(item) {
      if (!item) return
      this.closeTaskMenu()
      this.$emit('edit', item.sourceRow)
    },
    remindFromDetail(item) {
      this.detailItem = null
      this.remindItem = item
    },
    reviewFromDetail(item) {
      this.detailItem = null
      this.openPlayback(item)
    },
    toggleCompactView() {
      this.compactView = !this.compactView
      try { window.localStorage.setItem('mutqin.teacher.tasks.compact', this.compactView ? '1' : '0') } catch { /* Storage is optional. */ }
    },
    openRemove(item) {
      this.closeTaskMenu()
      this.detailItem = null
      this.removeItem = item
    },
    closeRemove() {
      if (this.saving) return
      this.removePending = false
      this.removeItem = null
    },
    confirmRemove() {
      if (!this.removeItem || this.saving || this.removePending) return
      this.removePending = true
      this.$emit('remove', this.removeItem.assignment.id)
    },
    onReminded(result) {
      if (result?.fresh) this.$emit('refresh')
    },
    openPlayback(item) {
      this.playbackItem = item
    },
    onPlaybackNavigate(item) {
      const match = this.filteredItems.find((entry) => Number(entry.evidence?.attempt_id) === Number(item?.attemptId))
      if (match) this.playbackItem = match
    },
    canReviewPlayback(item) {
      return Boolean(item?.studentId && item?.evidence?.attempt_id)
    },
    canDecide(item) {
      return item?.status === 'awaiting_confirmation' && Boolean(item?.recipientId)
    },
    needsRecording(item) {
      if (!item?.recordingRequired) return false
      if (item.status === 'awaiting_confirmation' || item.status === 'completed') return false
      if (item.taskStateBase === TASK_STATE.WAITING_REVIEW || item.taskStateDisplay === TASK_STATE.DONE) return false
      return true
    },
    evidenceAudio(item) {
      const audio = item?.evidence?.audio
      return audio?.available && audio?.url ? audio : null
    },
    rowPrimaryLabel(item) {
      return this.canReviewPlayback(item) || this.canDecide(item) ? this.t('teacher.playback_open') : this.t('teacher.reviews_open')
    },
    runRowPrimary(item) {
      if (this.canReviewPlayback(item)) this.openPlayback(item)
      else this.openDetail(item)
    },
    openMessages(item) {
      if (this.messageSentTimer) clearTimeout(this.messageSentTimer)
      this.detailItem = null
      this.messageItem = item
      this.messageDraft = ''
      this.correctionNote = ''
      this.reviewError = ''
      this.messageError = ''
      this.messageSent = false
      this.holdReviewSuggestion()
    },
    closeMessages() {
      if (this.messageSending || this.reviewSaving) return
      if (this.messageSentTimer) clearTimeout(this.messageSentTimer)
      this.correctionNote = ''
      this.reviewError = ''
      this.messageItem = null
      if (!this.detailItem) this.releaseReviewSuggestion()
    },
    clearMessageComposer() {
      this.messageDraft = ''
      this.messageError = ''
      this.messageSent = false
    },
    openMessageStudent() {
      const id = this.messageItem?.studentId
      this.closeMessages()
      if (id) this.$emit('open-student', id)
    },
    async sendConversationMessage(body, recording = null) {
      if (!this.messageItem) return
      const item = this.messageItem
      this.messageError = ''
      try {
        const payload = await this.onSendMessage(item.recipientId, body, recording)
        const message = payload?.message || payload
        if (message) item.messages.push(message)
      } catch (error) {
        this.messageError = error?.response?.data?.message || this.t('teacher.action_failed')
        throw error
      }
    },
    async deleteConversationMessage(message) {
      if (!message?.id) return
      this.messageError = ''
      try {
        await learningApi.deleteTeacherNote(message.id)
        this.messageItem.messages = this.messageItem.messages.filter((item) => item.id !== message.id)
      } catch (error) {
        this.messageError = error?.response?.data?.message || this.t('teacher.action_failed')
        throw error
      }
    },
    async approveSubmission(item) {
      const target = item || this.detailItem || this.messageItem
      if (!target?.recipientId || this.reviewSaving) return
      this.reviewSaving = true
      this.reviewError = ''
      this.messageError = ''
      try {
        const payload = await learningApi.approveTeacherAssignmentRecipient(target.recipientId)
        if (payload?.recipient) this.syncReviewItem(target, payload.recipient)
        this.correctionNote = ''
        this.queueReviewSuggestion(target.studentId, target.recipientId)
        this.$emit('refresh')
      } catch (error) {
        this.reviewError = error?.response?.data?.message || this.t('teacher.action_failed')
      } finally {
        this.reviewSaving = false
      }
    },
    async requestCorrection(item) {
      const target = item || this.detailItem || this.messageItem
      if (!target?.recipientId || this.reviewSaving) return
      const note = this.correctionNote.trim()
      if (!note) {
        this.reviewError = this.t('teacher.correction_feedback_placeholder')
        return
      }
      this.reviewSaving = true
      this.reviewError = ''
      this.messageError = ''
      try {
        const payload = await learningApi.requestTeacherAssignmentCorrection(target.recipientId, note)
        if (payload?.recipient) this.syncReviewItem(target, payload.recipient)
        this.correctionNote = ''
        this.$emit('refresh')
      } catch (error) {
        this.reviewError = error?.response?.data?.message || this.t('teacher.action_failed')
      } finally {
        this.reviewSaving = false
      }
    },
    syncReviewItem(item, recipient) {
      if (!item) return
      const assignment = item.assignment || {}
      const snapshot = taskStateFromTeacherItem(recipient, assignment)
      const displayState = snapshot.display
      item.status = recipient.status
      item.taskStateBase = snapshot.base
      item.taskStateDisplay = displayState
      item.statusLabel = recipient.review_state === 'needs_correction'
        ? this.t('teacher.status_needs_correction')
        : (recipient.completion_evidence?.teacher_reviewed_at && recipient.review_state === 'submitted'
          ? this.t('teacher.task_reviewed_approve')
          : this.t(taskStateLabelKey(displayState)))
      item.statusTone = teacherListStatusTone(recipient, displayState)
      item.statusIcon = `bi ${taskStateIcon(displayState)}`
    },
    messageWhen(message) {
      try {
        const date = new Date(message?.created_at)
        if (Number.isNaN(date.getTime())) return ''
        return date.toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
      } catch (_) {
        return ''
      }
    },
    setStatusFilter(filter) {
      this.statusFilter = filter
      this.page = 1
    },
    resetFilters() {
      this.query = ''
      this.studentFilter = ''
      this.typeFilter = ''
      this.statusFilter = 'all'
      this.page = 1
    },
    progressLabel(recipient, assignment) {
      if (!recipient?.progress) return ''
      return assignmentProgressLabel({ ...recipient, assignment }, this.t.bind(this), this.formatterLocale)
    },
    completionEvidenceLabel(recipient) {
      if (recipient?.status !== 'completed' || !recipient?.completed_at) return ''
      return this.t('teacher.learner_assignments_completed_at', {
        date: formatTeacherWhen(recipient.completed_at),
      })
    },
  },
}
</script>
