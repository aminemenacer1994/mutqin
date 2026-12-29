<template>
  <section
    data-tour="teacher-assignments"
    class="teacher-stack teacher-assignments"
    :class="[
      compactView ? 'is-compact' : 'is-comfortable',
      mobileShell ? 'teacher-assignments--mobile' : 'teacher-assignments--desktop',
    ]"
  >
    <header class="teacher-page-header teacher-page-header--actions">
      <div>
        <h1 class="teacher-page-header__title">{{ t('teacher.nav_assignments') }}<BetaTeacherTip section="assignments" /></h1>
      </div>
      <div class="teacher-page-header__aside d-flex flex-wrap align-items-center gap-2">
        <button type="button" class="btn btn-primary btn-sm teacher-task-add" data-tour="teacher-new-assignment" :aria-label="t(mobileShell ? 'teacher.mobile_assign' : 'teacher.add_task')" :title="t(mobileShell ? 'teacher.mobile_assign' : 'teacher.add_task')" @click="$emit('new')">
          <i class="bi bi-plus-lg" aria-hidden="true"></i>
          <span v-if="!mobileShell">{{ t('teacher.add_task') }}</span>
        </button>
      </div>
    </header>

    <div v-if="homeworkStats.length && !(loading && !rows.length)" class="teacher-homework-stats" role="group" :aria-label="t('teacher.task_filter_label')">
      <button
        v-for="stat in mobileShell ? mobileHomeworkStats : homeworkStats"
        :key="stat.id"
        type="button"
        class="teacher-homework-stat"
        :class="[`is-${stat.tone}`, { 'is-active': activeStatusFilter === stat.id }]"
        :aria-pressed="activeStatusFilter === stat.id ? 'true' : 'false'"
        :aria-describedby="stat.id === 'overdue' && overdueOverlaps ? 'teacher-assignment-overdue-note' : undefined"
        :data-sandbox-tour="stat.id === 'submitted' ? 'nav-assignments-review' : stat.id === 'all' ? 'nav-assignments' : null"
        @click="setStatusFilter(stat.id)"
      >
        <span class="teacher-homework-stat__label">{{ stat.label }}</span>
      </button>
    </div>
    <p v-if="overdueOverlaps" id="teacher-assignment-overdue-note" class="teacher-page-header__hint mb-0">{{ t('teacher.task_filter_overdue_overlap') }}</p>
    <p v-if="reviewCaughtUp" class="teacher-inline-feedback" role="status">{{ t('teacher.review_caught_up') }}</p>

    <div
      class="teacher-toolbar teacher-toolbar--filters teacher-toolbar--notion teacher-toolbar--tasks teacher-homework-toolbar d-flex align-items-center gap-2"
      :class="desktopShell ? 'teacher-toolbar--one-row' : ''"
      role="group"
      :aria-label="t('teacher.filters')"
      tabindex="0"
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
      <TeacherMobileFilters class="teacher-homework-toolbar__filters" :active="hasActiveTaskFilters">
      <div
        class="teacher-homework-toolbar__fields d-flex align-items-center gap-2"
      >
        <label v-if="mobileShell" class="teacher-homework-field">
          <span class="form-label">{{ t('teacher.task_filter_label') }}</span>
          <select :value="mobileStatusFilter" class="form-select" @change="setStatusFilter($event.target.value)">
            <option value="assigned">{{ t('teacher.task_filter_todo') }}</option>
            <option value="submitted">{{ t('teacher.mobile_submitted') }}</option>
            <option value="done">{{ t('teacher.task_filter_completed') }}</option>
            <option value="overdue">{{ t('teacher.task_filter_overdue') }}</option>
            <option value="progress">{{ t('teacher.task_filter_progress') }}</option>
            <option value="all">{{ t('teacher.task_filter_all') }}</option>
          </select>
        </label>
        <label v-if="studentOptions.length > 1" class="teacher-homework-field">
          <span class="visually-hidden">{{ t('teacher.student') }}</span>
          <select v-model="studentFilter" class="form-select form-select-sm">
            <option value="">{{ t('teacher.all_students') }}</option>
            <option v-for="student in studentOptions" :key="student.id" :value="student.id">{{ student.label }}</option>
          </select>
        </label>
        <label v-if="typeOptions.length > 1" class="teacher-homework-field">
          <span class="visually-hidden">{{ t('teacher.hifz_task_type') }}</span>
          <select v-model="typeFilter" class="form-select form-select-sm">
            <option value="">{{ t('teacher.task_filter_all') }}</option>
            <option v-for="type in typeOptions" :key="type" :value="type">{{ type }}</option>
          </select>
        </label>
        <label class="teacher-homework-field">
          <span class="visually-hidden">{{ t('teacher.sort_newest') }}</span>
          <select v-model="sortOrder" class="form-select form-select-sm">
            <option value="newest">{{ t('teacher.sort_newest') }}</option>
            <option value="due">{{ t('teacher.sort_due') }}</option>
          </select>
        </label>
      </div>
      <DashIconButton
        v-if="hasActiveTaskFilters && desktopShell"
        :label="t('teacher.clear_filters')"
        icon="bi-x-lg"
        button-class="btn btn-outline-secondary btn-sm teacher-task-filters__clear"
        show-visually-hidden
        @click="resetFilters"
      />
      </TeacherMobileFilters>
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

    <TeacherWorkspaceSkeleton v-if="loading && !rows.length" variant="assignments" />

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
          <div class="teacher-task-row__copy">
            <button type="button" class="teacher-task-row__open" @click="openDetail(item)">
              <span class="teacher-task-row__student">{{ item.studentName }}</span>
              <span class="teacher-task-row__range">{{ item.title }}</span>
            </button>
            <span class="teacher-task-row__meta">
              <span class="badge rounded-pill text-bg-light border">{{ item.categoryLabel }}</span>
              <span v-if="item.recordingRequired" class="badge rounded-pill text-bg-light border teacher-task-row__meta-extra">{{ t('teacher.recording_required') }}</span>
              <span v-if="item.assignedOn" class="badge rounded-pill text-bg-light border teacher-task-row__meta-extra">{{ item.assignedOn }}</span>
              <span v-if="item.samePassageCount > 1" class="badge rounded-pill text-bg-light border teacher-task-row__meta-extra">{{ t('teacher.task_same_passage', { n: item.samePassageCount - 1 }) }}</span>
              <span v-if="item.due" class="badge rounded-pill text-bg-light border" :class="`is-${item.dueTone}`">{{ item.due }}</span>
              <span v-if="item.scheduleLabel" class="badge rounded-pill text-bg-light border teacher-task-row__repeat">{{ item.scheduleLabel }}</span>
              <span v-if="item.progress" class="badge rounded-pill text-bg-light border teacher-task-row__meta-extra">{{ item.progress }}</span>
            </span>
          </div>
          <div class="teacher-task-row__aside">
            <span v-if="!mobileShell" class="teacher-task-row__status" :class="`is-${item.statusTone}`">
              <i :class="item.statusIcon" aria-hidden="true"></i>
              <span>{{ item.statusLabel }}</span>
            </span>
            <span class="teacher-task-row__controls">
              <button
                type="button"
                :class="mobileShell ? 'teacher-row-action-icon teacher-task-row__review' : 'btn btn-sm btn-primary teacher-task-row__review'"
                :aria-label="`${rowPrimaryLabel(item)}: ${item.studentName}`"
                :title="rowPrimaryLabel(item)"
                @click="runRowPrimary(item)"
              >
                <i class="bi" :class="item.taskStateBase === 'WAITING_REVIEW' ? 'bi-chat-left-text' : (item.taskStateBase === 'DONE' ? 'bi-check2-circle' : 'bi-journal-check')" aria-hidden="true"></i>
                <span v-if="!mobileShell">{{ rowPrimaryLabel(item) }}</span>
              </button>
              <button
                type="button"
                :class="mobileShell ? 'teacher-row-action-icon teacher-task-row__view' : 'btn btn-sm btn-outline-secondary teacher-task-row__view'"
                :aria-label="`${t('teacher.task_view')}: ${item.studentName}`"
                :title="t('teacher.task_view')"
                @click="openDetail(item)"
              >
                <i class="bi bi-eye" aria-hidden="true"></i>
              </button>
              <div v-if="!mobileShell" class="teacher-plan-menu">
                <DashIconButton
                  :label="t('teacher.task_more')"
                  icon="bi-three-dots"
                  :show-tooltip="false"
                  button-class="btn btn-sm teacher-task-row__manage teacher-task-row__manage--icon teacher-plan-menu__toggle"
                  :aria-expanded="isTaskMenuOpen(item, 'card') ? 'true' : 'false'"
                  @click.stop="toggleTaskMenu(item, 'card', $event)"
                />
              </div>
              <i v-if="!mobileShell" class="bi bi-chevron-right teacher-task-row__go" aria-hidden="true"></i>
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
                  <div class="teacher-homework-desc-row">
                    <button type="button" class="teacher-homework-desc teacher-task-row__open" @click="openDetail(item)">
                      <span class="teacher-homework-desc__line">
                        <span class="teacher-homework-desc__title">{{ item.title }}</span>
                        <span class="teacher-homework-desc__dot" aria-hidden="true">·</span>
                        <span class="teacher-homework-desc__type">{{ item.categoryLabel }}</span>
                        <template v-if="item.scheduleLabel">
                          <span class="teacher-homework-desc__dot" aria-hidden="true">·</span>
                          <span class="teacher-homework-desc__repeat">{{ item.scheduleLabel }}</span>
                        </template>
                      </span>
                      <span class="visually-hidden">{{ item.studentName }}</span>
                    </button>
                  </div>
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
                      <button type="button" class="btn btn-sm btn-primary teacher-task-row__review" :aria-label="`${rowPrimaryLabel(item)}: ${item.studentName}`" @click="runRowPrimary(item)">{{ rowPrimaryLabel(item) }}</button>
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
        :title="t(reviewCaughtUp ? 'teacher.review_caught_up' : (rows.length ? 'teacher.task_filter_empty' : 'teacher.assignments_empty_title'))"
        :description="t(rows.length ? 'teacher.task_filter_empty_desc' : 'teacher.assignments_empty_desc')"
        :action-label="rows.length ? t('teacher.clear_filters') : t('teacher.add_task')"
        @action="rows.length ? resetFilters() : $emit('new')"
      />
    </div>

    <TeacherDialog
      class="teacher-homework-detail teacher-task-detail-dialog"
      compact
      :open="Boolean(detailItem)"
      :title="detailItem ? detailItem.title : t('teacher.task_view')"
      size="lg"
      :close-label="t('teacher.close')"
      @close="closeDetail"
    >
      <template v-if="detailItem" #pills>
        <span class="teacher-homework-detail__student" dir="auto">{{ detailItem.studentName }}</span>
        <span
          class="teacher-badge"
          :class="`teacher-badge--${detailItem.statusTone || 'muted'}`"
        >{{ detailStatusLabel }}</span>
      </template>
      <template v-if="detailItem && detailItem.recipientPayload">
        <TeacherHomeworkSubmissionWordingAudio
          v-if="detailPhase === 'submitted' || detailPhase === 'done'"
          :evidence="detailItem.evidence"
          :last-attempt="detailItem.recipientPayload?.last_attempt"
        />
        <section class="teacher-homework-detail__section">
          <TeacherTaskDetailBreakdown
            :show-status="detailPhase === 'done'"
            :recipient="detailItem.recipientPayload"
            :format-when="formatAssignmentWhen"
            :breakdown-id="`teacher-homework-breakdown-${detailItem.key}`"
            :meta="detailMeta"
            :badges="detailBadges"
          />
          <ul v-if="detailSignals.length" class="teacher-homework-detail__signals">
            <li v-for="signal in detailSignals" :key="signal.label">
              <i :class="`bi ${signal.icon}`" aria-hidden="true"></i>
              {{ signal.label }}
            </li>
          </ul>
        </section>

        <section
          v-if="detailPhase !== 'submitted' && detailPhase !== 'done' && (previousAttempts(detailItem).length || previousPassageFeedback(detailItem))"
          class="teacher-homework-detail__section"
        >
          <TeacherPreviousPassageFeedback
            v-if="previousPassageFeedback(detailItem)"
            :feedback="previousPassageFeedback(detailItem)"
            :heading="t('teacher.playback_previous_passage_feedback')"
            :when="formatAssignmentWhen(previousPassageFeedback(detailItem).created_at)"
            :collapsed="false"
          />
          <ul v-if="previousAttempts(detailItem).length" class="teacher-homework-detail__attempts list-unstyled">
            <li v-for="attempt in previousAttempts(detailItem)" :key="attempt.attempt_id || attempt.n">
              <span>{{ t('teacher.learner_attempt_row', { n: attempt.n }) }}</span>
              <span v-if="attempt.score != null"> · {{ attempt.score }}%</span>
            </li>
          </ul>
        </section>

        <section
          v-if="detailPhase === 'submitted' || detailPhase === 'done'"
          class="teacher-homework-detail__section"
          :class="{ 'teacher-homework-detail__section--completed': detailPhase === 'done' }"
          :aria-label="t('teacher.task_give_feedback')"
        >
          <template v-if="detailPhase === 'submitted'">
            <TeacherPreviousPassageFeedback
              v-if="previousPassageFeedback(detailItem)"
              :feedback="previousPassageFeedback(detailItem)"
              :heading="t('teacher.playback_previous_passage_feedback')"
              :when="formatAssignmentWhen(previousPassageFeedback(detailItem).created_at)"
              collapsed
            />
            <TeacherAudioFeedbackComposer
              v-if="detailItem"
              :key="detailItem.recipientId"
              ref="feedbackComposer"
              show-field-label
              hide-actions
              :show-heading="false"
              :show-history="false"
              :messages="detailItem.messages"
              :student-id="detailItem.studentId"
              :recipient-id="detailItem.recipientId"
              :assignment-id="detailItem.assignment?.id"
              :surah-number="detailItem.assignment?.surah_number"
              :ayah-start="detailItem.assignment?.ayah_start"
              :ayah-end="detailItem.assignment?.ayah_end"
              :passage-label="detailItem.title"
              @sent="onDetailFeedbackSent"
              @state="composerState = $event"
            />
            <TeacherHomeworkStudentProgressField
              v-model="studentProgressDraft"
              :previous-status="detailPreviousStudentProgress"
              :disabled="reviewSaving"
              compact
            />
            <TeacherFeedback :message="reviewError" />
          </template>
          <template v-else-if="detailPhase === 'done'">
            <TeacherTaskConversation
              v-if="detailItem.messages?.length"
              :messages="detailItem.messages"
              variant="teacher"
              viewer-role="teacher"
              :compose="false"
            />
            <TeacherHomeworkStudentProgressField
              v-if="detailSavedStudentProgress"
              :model-value="detailSavedStudentProgress"
              :saved-when="detailSavedStudentProgressWhen"
              read-only
              :collapsible="false"
            />
          </template>
        </section>

        <TeacherAssignmentSuggestion
          v-if="detailPhase === 'submitted' && hostedSuggestion(detailItem)"
          :suggestion="hostedSuggestion(detailItem)"
          :busy="reviewSuggestionBusy"
          :error="reviewSuggestionError"
          @use="openReviewedSuggestion('use')"
          @edit="openReviewedSuggestion('edit')"
          @dismiss="dismissVisibleSuggestion"
        />
      </template>
      <template v-if="detailItem && detailPhase === 'done' && !mobileShell" #footer>
        <button type="button" class="btn btn-outline-secondary" @click="closeDetail">{{ t('teacher.close') }}</button>
      </template>
      <template v-else-if="detailItem && detailPhase === 'todo' && !mobileShell" #footer>
        <button type="button" class="btn btn-outline-secondary" @click="closeDetail">{{ t('teacher.close') }}</button>
      </template>
      <template v-else-if="detailItem && detailPhase !== 'done' && detailPhase !== 'todo'" #footer>
        <div v-if="detailPhase === 'submitted'" class="teacher-homework-detail__actions teacher-homework-detail__actions--review">
          <TeacherReviewActionBar
            :busy="reviewSaving"
            :saving="composerState.saving"
            :recording="composerState.recording"
            :has-draft="composerState.hasDraft"
            :can-send="composerState.canSend"
            :has-next-review="hasNextReview"
            :queue-position="reviewQueuePosition"
            @request-revision="requestCorrection(detailItem)"
            @clear="$refs.feedbackComposer?.clear()"
            @save-draft="$refs.feedbackComposer?.saveDraft()"
            @send="$refs.feedbackComposer?.send()"
            @complete="approveSubmission(detailItem)"
            @complete-next="approveSubmission(detailItem, true)"
          />
        </div>
        <div v-else-if="detailPhase === 'todo'" class="teacher-homework-detail__actions">
            <label v-if="detailItem.recordingRequired" class="btn btn-primary mb-0">
              {{ reviewSaving ? t('teacher.saving_pending') : t('teacher.task_record_submission') }}
              <input class="visually-hidden" type="file" accept="audio/*,.webm,.mp3,.m4a,.wav,.ogg" :disabled="reviewSaving" @change="recordSubmissionFile(detailItem, $event)">
            </label>
            <button v-else type="button" class="btn btn-primary" :disabled="reviewSaving" @click="recordSubmission(detailItem)">{{ reviewSaving ? t('teacher.saving_pending') : t('teacher.task_record_submission') }}</button>
            <button
              v-if="pendingSubmissionFile && reviewError"
              type="button"
              class="btn btn-outline-secondary"
              :disabled="reviewSaving"
              @click="recordSubmission(detailItem, pendingSubmissionFile)"
            >{{ t('teacher.retry') }}</button>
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
        <TeacherAssignmentSuggestion
          v-if="hostedSuggestion(messageItem)"
          :suggestion="hostedSuggestion(messageItem)"
          :busy="reviewSuggestionBusy"
          :error="reviewSuggestionError"
          @use="openReviewedSuggestion('use')"
          @edit="openReviewedSuggestion('edit')"
          @dismiss="dismissVisibleSuggestion"
        />
        <TeacherFeedback :message="messageError" />
        <TeacherTaskConversation
          variant="teacher"
          :messages="messageItem.messages"
          :peer-name="messageItem.studentName"
          :teacher-note="messageItem.assignment.feedback || ''"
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
    <Teleport to="body">
      <div
        v-if="taskMenuItem"
        ref="taskMenuList"
        class="teacher-plan-menu__list teacher-plan-menu__list--portal teacher-plan-menu__list--task"
        role="menu"
        :style="taskMenuStyle"
      >
        <button type="button" role="menuitem" @click="viewFromMenu(taskMenuItem)">{{ t('teacher.task_view') }}</button>
        <button v-if="taskMenuCanChange(taskMenuItem)" type="button" role="menuitem" @click="editFromMenu(taskMenuItem)">{{ t('teacher.task_edit') }}</button>
        <button v-if="taskMenuCanChange(taskMenuItem)" type="button" role="menuitem" class="is-danger" @click="openRemove(taskMenuItem)">{{ t('teacher.task_remove') }}</button>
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
import TeacherMobileFilters from './TeacherMobileFilters.vue'
import { learningApi } from '../../scripts/api/learning'
import { teacherErrorMessage } from '../../scripts/teacher/errors'
import { teacherHomeworkOperationKey } from '../../scripts/teacher/feedbackResultMessages'
import { pushAppToast } from '../../utils/appToast'
import TeacherFeedback from './TeacherFeedback.vue'
import BetaTeacherTip from './BetaTeacherTip.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { assignmentDisplayLabel, assignmentPlainLabel, isTajweedTeacherTask } from '../../scripts/teacher/taskTypes'
import { assignmentHeadline, assignmentPassageKey, assignmentProgressLabel, formatTeacherWhen, studentInitial } from '../../scripts/teacher/formatters'
import { createStudentRosterNameContext } from '../../scripts/teacher/studentDirectory'
import {
  TASK_STATE,
  formatTaskDueUrgency,
  resolveDisplayTaskState,
  taskStateFromTeacherItem,
  taskStateIcon,
  teacherPlainStatusLabelKey,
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
import TeacherWorkspaceSkeleton from './TeacherWorkspaceSkeleton.vue'
import TeacherTaskDetailBreakdown from './TeacherTaskDetailBreakdown.vue'
import TeacherAudioFeedbackComposer from './TeacherAudioFeedbackComposer.vue'
import TeacherReviewActionBar from './TeacherReviewActionBar.vue'
import TeacherHomeworkSubmissionWordingAudio from './TeacherHomeworkSubmissionWordingAudio.vue'
import TeacherPreviousPassageFeedback from './TeacherPreviousPassageFeedback.vue'
import TeacherHomeworkStudentProgressField from './TeacherHomeworkStudentProgressField.vue'
import { hasAnotherWaitingReview, nextWaitingReview, reviewQueuePosition } from '../../scripts/teacher/homeworkReviewQueue'
import { applyHomeworkBoardRecipient } from '../../scripts/teacher/assignmentRecipientStateSync'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import { unwrapLocale } from '../../utils/i18nFormat.js'

const PAGE_SIZE = 25

export default {
  name: 'TeacherAssignmentsSection',
  components: { TeacherMobileFilters, TeacherFeedback, BetaTeacherTip,
    DashIconButton,
    TeacherAssignmentSuggestion,
    TeacherAudioFeedbackComposer,
    TeacherReviewActionBar,
    TeacherHomeworkSubmissionWordingAudio,
    TeacherPreviousPassageFeedback,
    TeacherHomeworkStudentProgressField,
    TeacherDialog,
    TeacherConsequentialConfirm,
    TeacherEmpty,
    TeacherPagination,
    TeacherRecitationPlaybackReview,
    TeacherTaskConversation,
    TeacherTaskDetailBreakdown,
    TeacherWorkspaceSkeleton,
  },
  mixins: [i18nMixin, teacherViewportMixin, teacherSuggestionMixin],
  inject: { reconcileAssignmentRecipient: { default: null } },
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
      statusFilter: ['all', 'assigned', 'submitted', 'overdue', 'done'].includes(this.initialStatusFilter) ? this.initialStatusFilter : 'all',
      mobileStatusFilter: ['submitted', 'progress', 'overdue', 'done'].includes(this.initialStatusFilter) ? this.initialStatusFilter : 'assigned',
      sortOrder: 'newest',
      feedbackOpen: false,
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
      reviewCaughtUp: false,
      reviewAdvancePending: false,
      pendingSubmissionFile: null,
      studentProgressDraft: '',
      composerState: { hasDraft: false, canSend: false, saving: false, recording: false },
      playbackItem: null,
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
      this.skipIneligibleReview()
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
      if (['all', 'assigned', 'submitted', 'progress', 'overdue', 'done'].includes(value)) this.setStatusFilter(value)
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
    activeStatusFilter() { return this.mobileShell ? this.mobileStatusFilter : this.statusFilter },
    hasActiveTaskFilters() { return Boolean(this.query || this.studentFilter || this.typeFilter || this.activeStatusFilter !== (this.mobileShell ? 'assigned' : 'all') || this.sortOrder !== 'newest') },
    detailPhase() {
      const item = this.detailItem
      if (!item) return ''
      if (item.taskStateBase === TASK_STATE.DONE) return 'done'
      if (item.taskStateBase === TASK_STATE.WAITING_REVIEW) return 'submitted'
      return 'todo'
    },
    detailStatusLabel() {
      const item = this.detailItem
      if (!item) return ''
      return item.statusLabel
    },
    detailFeedbackMessages() {
      const messages = this.detailItem?.messages
      return Array.isArray(messages) ? messages.filter((message) => String(message?.body || '').trim()) : []
    },
    detailSavedStudentProgress() {
      if (this.detailPhase !== 'done') return ''
      return this.detailItem?.recipientPayload?.student_progress_assessment?.status || ''
    },
    detailSavedStudentProgressWhen() {
      const at = this.detailItem?.recipientPayload?.student_progress_assessment?.assessed_at
      if (!at) return this.t('teacher.task_student_progress_saved')
      return `${this.t('teacher.task_student_progress_saved')} · ${this.formatAssignmentWhen(at)}`
    },
    detailPreviousStudentProgress() {
      if (this.detailPhase !== 'submitted') return ''
      return this.detailItem?.recipientPayload?.student_progress_previous?.status || ''
    },
    mobileHomeworkStats() {
      const assigned = this.flatItems.filter(item => ![TASK_STATE.WAITING_REVIEW, TASK_STATE.DONE, TASK_STATE.CANCELLED].includes(item.taskStateBase)).length
      return [
        { id: 'assigned', label: this.t('teacher.task_filter_todo'), count: assigned, tone: 'neutral' },
        { id: 'submitted', label: this.t('teacher.mobile_submitted'), count: this.taskFilters.find(row => row.id === 'submitted')?.count || 0, tone: 'warn' },
        { id: 'done', label: this.t('teacher.task_filter_completed'), count: this.taskFilters.find(row => row.id === 'done')?.count || 0, tone: 'good' },
      ]
    },
    homeworkStats() {
      const tones = { submitted: 'warn', overdue: 'danger', done: 'good' }
      const assigned = this.flatItems.filter(item => ![TASK_STATE.WAITING_REVIEW, TASK_STATE.DONE, TASK_STATE.CANCELLED].includes(item.taskStateBase)).length
      return [
        { id: 'all', label: this.t('teacher.task_filter_all'), count: this.flatItems.length, tone: 'neutral' },
        { id: 'assigned', label: this.t('teacher.task_filter_todo'), count: assigned, tone: 'neutral' },
        ...this.taskFilters
          .filter((filter) => filter.id !== 'progress' && filter.id !== 'all')
          .map((filter) => ({
            ...filter,
            tone: countDisplayTone(tones[filter.id] || 'neutral', filter.count, 'neutral'),
          })),
      ]
    },
    overdueOverlaps() {
      return this.flatItems.some((item) => item.taskStateDisplay === TASK_STATE.OVERDUE && item.taskStateBase === TASK_STATE.WAITING_REVIEW)
    },
    studentOptions() {
      const map = new Map()
      this.flatItems.forEach((item) => {
        if (item.studentId) map.set(String(item.studentId), item.studentName)
      })
      const rosterNames = createStudentRosterNameContext(this.students)
      return [...map.entries()]
        .map(([id, name]) => {
          const roster = (this.students || []).find((row) => String(row.id) === id)
          const student = roster || { id, name }
          return {
            id,
            name,
            label: roster ? rosterNames.displayName(roster) : name,
          }
        })
        .sort((a, b) => a.label.localeCompare(b.label))
    },
    typeOptions() {
      return [...new Set(this.flatItems.map((item) => item.categoryLabel).filter(Boolean))]
        .filter((type) => !/tajweed/i.test(type))
        .sort((a, b) => a.localeCompare(b))
    },
    taskFilters() {
      const counts = this.flatItems.reduce((result, item) => {
        result.all += 1
        if (item.taskStateBase === TASK_STATE.WAITING_REVIEW) result.submitted += 1
        if (item.taskStateDisplay === TASK_STATE.OVERDUE) result.overdue += 1
        if (item.taskStateBase === TASK_STATE.DONE) result.done += 1
        else if (item.taskStateBase === TASK_STATE.IN_PROGRESS || item.taskStateBase === TASK_STATE.NEEDS_CORRECTION) result.progress += 1
        else if (item.taskStateBase !== TASK_STATE.WAITING_REVIEW && item.taskStateBase !== TASK_STATE.CANCELLED) result.waiting += 1
        return result
      }, { all: 0, waiting: 0, progress: 0, submitted: 0, overdue: 0, done: 0 })
      return [
        { id: 'all', label: this.t('teacher.task_filter_all'), count: counts.all },
        { id: 'submitted', label: this.t('teacher.task_filter_submitted'), count: counts.submitted },
        { id: 'progress', label: this.t('teacher.task_filter_progress'), count: counts.progress },
        { id: 'overdue', label: this.t('teacher.task_filter_overdue'), count: counts.overdue },
        { id: 'done', label: this.t('teacher.task_filter_completed'), count: counts.done },
      ]
    },
    flatItems() {
      return this.rows.flatMap((row) => {
        const assignment = row.assignment || {}
        if (isTajweedTeacherTask(assignment)) return []
        const passage = `${assignment.surah_name} ${assignment.ayah_start}–${assignment.ayah_end}`
        const title = assignmentHeadline(assignment, passage)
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
          return {
            key: `${assignment.id}-${recipient.id}`,
            kind: assignment.kind,
            categoryLabel: (this.mobileShell ? assignmentPlainLabel : assignmentDisplayLabel)(assignment, this.t.bind(this)),
            recordingRequired: Boolean(assignment.recording_required),
            title,
            studentId: recipient.student_id,
            studentName: recipient.student_name || this.t('teacher.unavailable'),
            assignment,
            sourceRow: row,
            canManage: Boolean(row.can_manage) && !assignment.learning_group_id && recipients.length === 1 && recipientIndex === 0,
            status,
            taskStateBase: snapshot.base,
            taskStateDisplay: displayState,
            statusTone: teacherListStatusTone(recipient, this.statusState(recipient, snapshot)),
            statusIcon: `bi ${taskStateIcon(this.statusState(recipient, snapshot))}`,
            statusLabel: this.statusLabel(recipient, snapshot),
            priority: assignment.priority || 'normal',
            instructions: assignment.feedback || '',
            dueText: dueOn,
            dueOn,
            dueTone: daysRemaining !== null && daysRemaining < 0 ? 'danger' : (daysRemaining === 0 ? 'warn' : 'neutral'),
            due: dueOn,
            progress: this.progressLabel(recipient, assignment),
            completionEvidence: this.completionEvidenceLabel(recipient),
            recipientId: recipient.id,
            recipientPayload: recipient,
            evidence: recipient.evidence || null,
            messages: Array.isArray(recipient.messages) ? recipient.messages : [],
            occurredAt: recipient.updated_at || assignment.created_at || '',
            createdAt: assignment.created_at || recipient.created_at || '',
            assignedOn: assignment.created_at ? formatTeacherWhen(assignment.created_at) : '',
            scheduleLabel: this.scheduleLabel(assignment.schedule),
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
      const filtered = this.activeStatusFilter === 'all'
        ? items
        : items.filter((item) => {
          if (this.activeStatusFilter === 'assigned') return ![TASK_STATE.WAITING_REVIEW, TASK_STATE.DONE, TASK_STATE.CANCELLED].includes(item.taskStateBase)
          if (this.activeStatusFilter === 'done') return item.taskStateBase === TASK_STATE.DONE
          if (this.activeStatusFilter === 'overdue') return item.taskStateDisplay === TASK_STATE.OVERDUE
          if (this.activeStatusFilter === 'progress') return item.taskStateBase === TASK_STATE.IN_PROGRESS || item.taskStateBase === TASK_STATE.NEEDS_CORRECTION
          if (this.activeStatusFilter === 'submitted') return item.taskStateBase === TASK_STATE.WAITING_REVIEW
          return item.taskStateBase === TASK_STATE.NOT_STARTED
        })
      return filtered.sort((a, b) => {
        if (this.sortOrder === 'due') {
          const dateA = Date.parse(a.assignment?.due_at || '') || 0
          const dateB = Date.parse(b.assignment?.due_at || '') || 0
          return dateB - dateA || String(b.key).localeCompare(String(a.key), undefined, { numeric: true })
        }
        const createdA = Date.parse(a.createdAt || '') || 0
        const createdB = Date.parse(b.createdAt || '') || 0
        return createdB - createdA || String(b.key).localeCompare(String(a.key), undefined, { numeric: true })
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
    hasNextReview() {
      return hasAnotherWaitingReview(
        this.filteredItems,
        this.detailItem?.key,
        (item) => item.key,
        (item) => item.taskStateBase === TASK_STATE.WAITING_REVIEW,
      )
    },
    reviewQueuePosition() {
      return reviewQueuePosition(
        this.filteredItems,
        this.detailItem?.key,
        (item) => item.key,
        (item) => item.taskStateBase === TASK_STATE.WAITING_REVIEW,
      )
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
        { id: 'type', icon: 'bi-journal-bookmark', label: this.t('teacher.hifz_task_type'), value: item.categoryLabel || '—' },
        {
          id: 'due',
          icon: 'bi-calendar-event',
          label: this.t('teacher.due'),
          value: item.dueOn || '—',
          tone: item.dueOn && item.dueTone !== 'neutral' ? item.dueTone : '',
        },
      ]
      if (item.createdAt) {
        facts.push({
          id: 'assigned',
          icon: 'bi-send',
          label: this.t('teacher.task_detail_assigned'),
          value: formatTeacherWhen(item.createdAt, this.localeCode, this.viewerTimezone),
        })
      }
      if (item.scheduleLabel) {
        facts.push({
          id: 'repeat',
          icon: 'bi-arrow-repeat',
          label: this.t('teacher.repeat_label'),
          value: item.scheduleLabel,
        })
      }
      if (item.taskStateBase === TASK_STATE.DONE && item.recipientPayload?.completed_at) {
        facts.push({
          id: 'completed',
          icon: 'bi-check2-circle',
          label: this.t('teacher.task_filter_completed'),
          value: formatTeacherWhen(item.recipientPayload.completed_at, this.localeCode, this.viewerTimezone),
        })
      }
      return facts
    },
    detailBadges() {
      return []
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
    previousPassageFeedback(item) {
      const feedback = item?.recipientPayload?.previous_passage_feedback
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
    previousAttempts(item) {
      const attempts = Array.isArray(item?.recipientPayload?.attempts) ? item.recipientPayload.attempts : []
      return [...attempts].sort((a, b) => Number(a.n) - Number(b.n))
    },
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
      this.feedbackOpen = false
      this.correctionNote = ''
      this.studentProgressDraft = ''
      this.reviewError = ''
      this.holdReviewSuggestion()
    },
    closeDetail() {
      this.detailItem = null
      this.correctionNote = ''
      this.studentProgressDraft = ''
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
    skipIneligibleReview() {
      if (!this.reviewAdvancePending || this.reviewSaving || !this.detailItem) return
      if (this.detailItem.taskStateBase === TASK_STATE.WAITING_REVIEW) {
        this.reviewAdvancePending = false
        return
      }
      const nextItem = nextWaitingReview(
        this.filteredItems,
        this.detailItem.key,
        (row) => row.key,
        (item) => item.taskStateBase === TASK_STATE.WAITING_REVIEW,
      )
      if (nextItem && nextItem.key !== this.detailItem.key) {
        this.openDetail(nextItem)
        return
      }
      this.reviewAdvancePending = false
      this.closeDetail()
      this.reviewCaughtUp = true
    },
    editFromDetail(item) {
      this.detailItem = null
      this.$emit('edit', item.sourceRow)
    },
    taskMenuCanChange(item) {
      return Boolean(item?.canManage) && item.taskStateBase !== TASK_STATE.DONE && item.taskStateBase !== TASK_STATE.WAITING_REVIEW
    },
    viewFromMenu(item) {
      if (!item) return
      this.closeTaskMenu()
      this.openDetail(item)
    },
    editFromMenu(item) {
      if (!item || !this.taskMenuCanChange(item)) return
      this.closeTaskMenu()
      this.$emit('edit', item.sourceRow)
    },
    scheduleLabel(schedule) {
      if (!schedule?.id) return ''
      if (schedule.status === 'paused') return this.t('teacher.schedule_paused_label')
      if (schedule.frequency === 'weekly') return this.t('teacher.repeat_weekly_label')
      if (schedule.frequency === 'daily') return this.t('teacher.repeat_daily_label')
      return this.t('teacher.repeat_label')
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
    statusState(recipient, snapshot) {
      return snapshot.display
    },
    statusLabel(recipient, snapshot) {
      if (recipient.review_state === 'needs_correction') return this.t('teacher.task_state_returned')
      return this.t(teacherPlainStatusLabelKey(this.statusState(recipient, snapshot)))
    },
    rowPrimaryLabel(item) {
      if (item.taskStateBase === TASK_STATE.WAITING_REVIEW) return this.t('teacher.task_give_feedback')
      return this.t('teacher.task_view')
    },
    runRowPrimary(item) {
      this.openDetail(item)
      if (item.taskStateBase === TASK_STATE.WAITING_REVIEW) this.feedbackOpen = true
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
        this.messageError = teacherErrorMessage(error, this.t.bind(this))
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
        this.messageError = teacherErrorMessage(error, this.t.bind(this))
        throw error
      }
    },
    focusFeedback() {
      this.$nextTick(() => this.$refs.feedbackComposer?.focus?.())
    },
    onDetailFeedbackSent(message) {
      if (!this.detailItem || !message) return
      if (!Array.isArray(this.detailItem.messages)) this.detailItem.messages = []
      this.detailItem.messages.push(message)
      this.reviewError = ''
      this.$emit('refresh')
    },
    reviewProgressPayload() {
      return this.studentProgressDraft ? { student_progress: this.studentProgressDraft } : {}
    },
    async recordSubmission(item, file = null) {
      const target = item || this.detailItem
      if (!target?.recipientId || this.reviewSaving) return
      const recording = file || this.pendingSubmissionFile
      this.reviewSaving = true
      this.reviewError = ''
      if (recording) this.pendingSubmissionFile = recording
      try {
        const payload = await learningApi.recordTeacherAssignmentSubmission(target.recipientId, recording)
        this.pendingSubmissionFile = null
        if (payload?.recipient) this.syncReviewItem(target, payload.recipient, target.key)
        this.$emit('refresh')
      } catch (error) {
        this.reviewError = teacherErrorMessage(error, this.t.bind(this))
      } finally {
        this.reviewSaving = false
      }
    },
    recordSubmissionFile(item, event) {
      const file = event?.target?.files?.[0] || null
      if (event?.target) event.target.value = ''
      if (!file) return
      this.pendingSubmissionFile = file
      this.recordSubmission(item, file)
    },
    async approveSubmission(item, goNext = false) {
      const target = item || this.detailItem || this.messageItem
      if (!target?.recipientId || this.reviewSaving) return
      const targetKey = target.key
      const composer = this.$refs.feedbackComposer
      if (composer?.voiceState?.active) {
        this.reviewError = this.t('teacher.finish_voice_note_before_save')
        return
      }
      this.reviewSaving = true
      this.reviewError = ''
      this.messageError = ''
      this.reviewCaughtUp = false
      try {
        if (composer?.canSend) {
          const sent = await composer.send({ notify: false })
          if (!sent) return
        }
        const payload = await learningApi.approveTeacherAssignmentRecipient(target.recipientId, this.reviewProgressPayload())
        if (payload?.recipient) this.syncReviewItem(target, payload.recipient, targetKey)
        this.correctionNote = ''
        this.studentProgressDraft = ''
        this.queueReviewSuggestion(target.studentId, target.recipientId)
        const completeKey = teacherHomeworkOperationKey('complete')
        if (completeKey) pushAppToast({ kind: 'success', message: this.t(`teacher.${completeKey}`) })
        this.$emit('refresh')
        const waiting = (item) => item.taskStateBase === TASK_STATE.WAITING_REVIEW
        const nextItem = nextWaitingReview(this.filteredItems, target.key, (row) => row.key, waiting)
        if (goNext && nextItem && nextItem.key !== target.key && this.detailItem?.key === targetKey) {
          this.reviewAdvancePending = true
          this.openDetail(nextItem)
        } else if (!nextItem) {
          this.closeDetail()
          this.reviewCaughtUp = true
        }
      } catch (error) {
        this.reviewError = teacherErrorMessage(error, this.t.bind(this))
      } finally {
        this.reviewSaving = false
      }
    },
    async requestCorrection(item) {
      const target = item || this.detailItem || this.messageItem
      if (!target?.recipientId || this.reviewSaving) return
      const targetKey = target.key
      const composer = this.$refs.feedbackComposer
      const note = this.correctionNote.trim() || String(composer?.draftText?.() || '').trim()
      const hasVoice = Boolean(composer?.hasRecording)
      if (!note && !hasVoice) {
        this.reviewError = this.t('teacher.correction_feedback_placeholder')
        return
      }
      this.reviewSaving = true
      this.reviewError = ''
      this.messageError = ''
      try {
        if (composer?.canSend) {
          const sent = await composer.send({ notify: false })
          if (!sent) return
        } else if (note) {
          await this.onSendMessage(target.recipientId, note)
        }
        const payload = await learningApi.requestTeacherAssignmentCorrection(target.recipientId, note, this.reviewProgressPayload())
        if (payload?.recipient) this.syncReviewItem(target, payload.recipient, targetKey)
        this.correctionNote = ''
        this.studentProgressDraft = ''
        const returnKey = teacherHomeworkOperationKey('return')
        if (returnKey) pushAppToast({ kind: 'success', message: this.t(`teacher.${returnKey}`) })
        this.$emit('refresh')
      } catch (error) {
        this.reviewError = teacherErrorMessage(error, this.t.bind(this))
      } finally {
        this.reviewSaving = false
      }
    },
    syncReviewItem(item, recipient, targetKey = item?.key) {
      if (!item || !recipient) return
      this.reconcileAssignmentRecipient?.(recipient.id ?? item.recipientId, recipient)
      const row = targetKey
        ? this.flatItems.find((entry) => entry.key === targetKey) || item
        : item
      applyHomeworkBoardRecipient(row, recipient, {
        statusLabel: (merged, snapshot) => this.statusLabel(merged, snapshot),
        statusState: (merged, snapshot) => this.statusState(merged, snapshot),
      })
      if (this.detailItem?.key === row.key) {
        this.detailItem = row
      }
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
      if (this.mobileShell) this.mobileStatusFilter = filter
      else this.statusFilter = filter
      this.page = 1
      this.reviewCaughtUp = false
    },
    resetFilters() {
      this.query = ''
      this.studentFilter = ''
      this.typeFilter = ''
      if (this.mobileShell) this.mobileStatusFilter = 'assigned'
      else this.statusFilter = 'all'
      this.sortOrder = 'newest'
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
