<template>
  <section
    id="dash-my-learning"
    class="dash-reveal"
    :class="workspaceDesign === 'teacher' ? ['teacher-stack teacher-assignments', mobileShell ? 'teacher-assignments--mobile' : 'teacher-assignments--desktop'] : 'dash-section dash-section--learner-teacher'"
    aria-labelledby="learner-teacher-heading"
    tabindex="-1"
    style="--dash-delay: 15ms"
  >
    <div class="learner-teacher" :class="workspaceDesign === 'teacher' ? '' : 'dash-section__body'">
      <div v-if="error" class="alert alert-danger learner-teacher__alert" role="alert">
        <span>{{ error }}</span>
        <button
          v-if="failedItem"
          type="button"
          class="student-action btn btn-sm btn-outline-danger"
          :disabled="savingId === failedItem.id"
          @click="$emit('complete', failedItem)"
          :aria-label="t('common.retry')"
          :title="t('common.retry')"
        >
          <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
          <span class="student-action__label">{{ t('common.retry') }}</span>
        </button>
      </div>
      <div v-if="completionMessage" class="alert alert-success learner-teacher__alert" role="status" aria-live="polite">
        <span>{{ completionMessage }}</span>
        <span class="learner-teacher__alert-actions">
          <button
            type="button"
            class="student-action btn btn-sm btn-outline-success"
            @click="$emit('view-completed')"
            :aria-label="t('teacher.learner_assignments_view_completed')"
            :title="t('teacher.learner_assignments_view_completed')"
          >
            <i class="bi bi-check2-circle" aria-hidden="true"></i>
            <span class="student-action__label">{{ t('teacher.learner_assignments_view_completed') }}</span>
          </button>
          <button type="button" class="btn-close" :aria-label="t('common.close')" @click="$emit('dismiss-completion')"></button>
        </span>
      </div>
      <p v-if="groupsError" class="teacher-alert" role="alert">{{ groupsError }}</p>

      <TeacherWorkspaceSkeleton v-if="loading" variant="learner-assignments" label-key="teacher.loading" />

      <template v-else>
        <div class="learner-teacher__shell">
        <div class="learner-teacher__workspace" :class="{ 'learner-teacher__workspace--single': !showLearningSidebar }">
        <section class="learner-teacher__block">
          <h2 id="learner-teacher-heading" class="visually-hidden">{{ t('dashboard.learning_lessons_title') }}</h2>
          <div
            class="teacher-homework-stats student-homework-tabs"
            role="group"
            :aria-label="t('teacher.learner_assignments_filter_label')"
          >
            <button
              v-for="stat in mobileHomeworkStats"
              :key="stat.id"
              type="button"
              class="teacher-homework-stat"
              :class="[`is-${stat.tone}`, { 'is-active': activeFilter === stat.id }]"
              :aria-pressed="activeFilter === stat.id ? 'true' : 'false'"
              @click="setFilter(stat.id)"
            >
              <span class="teacher-homework-stat__label">{{ stat.label }}</span><span class="student-homework-tabs__count visually-hidden">{{ stat.count }}</span>
            </button>
          </div>

          <div
            class="learner-teacher__assignments-toolbar"
            :class="workspaceDesign === 'teacher' ? ['teacher-toolbar teacher-toolbar--filters teacher-toolbar--notion teacher-toolbar--tasks teacher-homework-toolbar d-flex align-items-center gap-2', { 'teacher-toolbar--one-row': !mobileShell }] : ''"
            data-testid="learner-assignments-toolbar"
            role="group"
            :aria-label="t('teacher.filters')"
          >
            <label
              class="student-assignment-search"
              :class="workspaceDesign === 'teacher' ? ['input-group teacher-search teacher-search--compact teacher-search--tasks', mobileShell ? 'flex-grow-1' : 'teacher-homework-toolbar__search'] : ''"
            >
              <span class="visually-hidden">{{ t('dashboard.student_assignment_search') }}</span>
              <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
              <input
                v-model="assignmentSearch"
                class="form-control"
                type="search"
                maxlength="120"
                :placeholder="t('dashboard.student_assignment_search_short')"
                autocomplete="off"
                @input="scheduleAssignmentSearch"
              >
            </label>
            <TeacherMobileFilters disclosure icon="bi-funnel" class="student-assignment-filters teacher-homework-toolbar__filters" :active="hasActiveAssignmentFilters">
              <div class="student-assignment-filters__fields">
                <label>
                  <span class="form-label">{{ t('teacher.learner_assignments_filter_label') }}</span>
                  <select class="form-select learner-teacher__status-select-input" :value="activeFilter" :aria-controls="`learner-teacher-panel-${activeFilter}`" @change="setFilter($event.target.value)">
                    <option v-for="filter in primaryFilters" :key="filter.id" :value="filter.id">{{ filter.label }} ({{ filter.count }})</option>
                  </select>
                </label>
                <label>
                  <span class="form-label">{{ t('teacher.learner_category_all') }}</span>
                  <select class="form-select" :value="activeCategory" @change="setCategory($event.target.value)">
                    <option v-for="filter in categoryFilters" :key="filter.id" :value="filter.id">{{ filter.label }} ({{ filter.count }})</option>
                  </select>
                </label>
                <label>
                  <span class="form-label">{{ t('dashboard.student_assignment_deadlines') }}</span>
                  <select class="form-select" :value="activeDueFilter" @change="setDueFilter($event.target.value)">
                    <option v-for="filter in secondaryDueFilters" :key="filter.id" :value="filter.id">{{ filter.label }} ({{ filter.count }})</option>
                  </select>
                </label>
              </div>
            </TeacherMobileFilters>
          </div>

            <div :id="`learner-teacher-panel-${activeFilter}`" role="region" :aria-label="primaryFilters.find(f => f.id === activeFilter)?.label">
            <TeacherWorkspaceSkeleton
              v-if="assignmentListLoading && !listItems.length"
              variant="learner-task-rows"
              :rows="4"
              label-key="common.loading"
            />
            <div v-if="assignmentListError" class="alert alert-danger" role="alert">{{ assignmentListError }} <button
                type="button"
                class="student-action btn btn-outline-danger btn-sm"
                @click="loadAssignmentPage(assignmentFailedPage)"
                :aria-label="t('common.retry')"
                :title="t('common.retry')"
              >
                <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                <span class="student-action__label">{{ t('common.retry') }}</span>
              </button></div>
            <TeacherEmpty
              v-if="!assignmentListLoading && !assignmentListError && !listItems.length && !hasAssignmentFilters && !assignmentCounts?.[activeFilter]"
              inline
              class="learner-teacher__empty"
              :title="listEmptyMessage"
              :description="!assignments.length ? t('teacher.learner_assignments_empty') : ''"
            />
            <p
              v-else-if="!assignmentListLoading && !assignmentListError && listEmptyMessage"
              class="learner-teacher__uptodate"
            >
              <i v-if="activeFilter === 'actionable'" class="bi bi-check-circle-fill" aria-hidden="true"></i>
              {{ listEmptyMessage }}
            </p>
            <div v-if="listItems.length && mobileShell && workspaceDesign === 'teacher'" class="teacher-homework-cards" role="list" :aria-label="t('dashboard.jump_learning')">
              <LearnerAssignmentRow v-for="item in listItems" :key="item.id" :view="assignmentCard(item)" @primary="onPrimaryAction(item)" @details="openAssignmentDetail(item)" />
            </div>
            <ul
              v-if="listItems.length && workspaceDesign !== 'teacher'"
              class="learner-teacher__list learner-teacher__task-rows"
              :class="{ 'learner-teacher__task-rows--status': isStatusHomeworkTab }"
            >
              <li
                v-for="entry in assignmentListEntries"
                :key="entry.kind === 'heading' ? `due-${entry.id}` : entry.item.id"
                :class="{ 'learner-teacher__due-window-heading': entry.kind === 'heading' }"
              >
                <h3
                  v-if="entry.kind === 'heading'"
                  class="learner-teacher__due-window-label"
                  :class="`is-${entry.id}`"
                >
                  {{ dueWindowHeadingLabel(entry.id) }}
                  <span class="learner-teacher__due-window-count">{{ entry.count }}</span>
                </h3>
                <article
                  v-else
                  :id="`learner-task-card-${entry.item.id}`"
                  class="learner-teacher__task-row teacher-homework-card teacher-task-row"
                  :class="[cardToneClass(entry.item), deadlineAccentClass(entry.item), { 'is-priority': isPriorityCard(entry.item, entry.index), 'is-attention': rowNeedsAttention(entry.item) }]"
                >
                  <span class="teacher-task-row__icon" :class="pillClass(entry.item)" aria-hidden="true"><i class="bi" :class="homeworkFamilyIcon(entry.item)"></i></span>
                  <div class="learner-teacher__task-row__main teacher-task-row__copy">
                    <div class="learner-teacher__task-row__head">
                      <strong class="learner-teacher__task-row__title teacher-task-row__title">{{ rangeLabel(entry.item) }}</strong>
                      <span class="learner-teacher__family" :class="`is-${homeworkFamily(entry.item)}`">
                        <i :class="homeworkFamilyIcon(entry.item)" aria-hidden="true"></i>
                        {{ homeworkFamilyLabel(entry.item) }}
                      </span>
                      <span
                        v-if="cardStatusText(entry.item)"
                        class="learner-home__status learner-teacher__task-row__status"
                        :class="pillClass(entry.item)"
                      >{{ cardStatusText(entry.item) }}</span>
                    </div>
                    <p class="learner-teacher__card-meta learner-teacher__task-row__meta teacher-task-row__meta">
                      <span v-if="listContextLine(entry.item)">{{ listContextLine(entry.item) }}</span>
                      <span
                        v-if="cardMetaTail(entry.item).text"
                        class="learner-teacher__task-row__due"
                        :class="cardMetaTail(entry.item).tone ? `is-${cardMetaTail(entry.item).tone}` : ''"
                      >{{ cardMetaTail(entry.item).text }}</span>
                    </p>
                    <div
                      v-if="showProgressBar(entry.item)"
                      class="learner-teacher__task-row__progress"
                      role="progressbar"
                      :aria-valuemin="0"
                      :aria-valuemax="100"
                      :aria-valuenow="progressPercent(entry.item)"
                      :aria-label="progressLabel(entry.item)"
                    >
                      <span class="learner-teacher__progress-meter">
                        <span class="learner-teacher__progress-meter-fill" :style="{ width: `${progressPercent(entry.item)}%` }"></span>
                      </span>
                      <small>{{ progressLabel(entry.item) }}</small>
                    </div>
                    <p v-if="taskFeedbackPreview(entry.item)" class="learner-teacher__feedback-preview">{{ taskFeedbackPreview(entry.item) }}</p>
                  </div>
                  <div class="learner-teacher__task-row__actions teacher-task-row__aside">
                    <LearnerAssignmentActions :primary="primaryAction(entry.item)" :busy="savingId === entry.item.id" :listen-href="listenActionHref(entry.item) || ''" :show-details="showSecondaryDetailsAction(entry.item)" :icon-only="workspaceDesign === 'teacher' && mobileShell" @primary="onPrimaryAction(entry.item)" @details="openAssignmentDetail(entry.item)" />
                  </div>
                </article>
              </li>
            </ul>
            <div v-if="listItems.length && !mobileShell && workspaceDesign === 'teacher'" class="teacher-table-shell teacher-homework-table-shell">
              <div class="table-responsive teacher-table-wrap" role="region" :aria-label="t('dashboard.jump_learning')" tabindex="0">
                <table class="table align-middle mb-0 teacher-table teacher-table--homework" :aria-label="t('dashboard.jump_learning')">
                  <colgroup><col class="teacher-homework-col teacher-homework-col--student"><col class="teacher-homework-col teacher-homework-col--task"><col class="teacher-homework-col teacher-homework-col--due"><col class="teacher-homework-col teacher-homework-col--status"><col class="teacher-homework-col teacher-homework-col--actions"></colgroup>
                  <thead><tr><th scope="col">{{ t('teacher.teacher') }}</th><th scope="col">{{ t('dashboard.jump_learning') }}</th><th scope="col">{{ t('teacher.due') }}</th><th scope="col">{{ t('teacher.col_status') }}</th><th scope="col" class="text-end">{{ t('teacher.student_actions') }}</th></tr></thead>
                  <tbody>
                    <tr v-for="item in listItems" :key="item.id" :id="`learner-task-card-${item.id}`" class="teacher-table__row teacher-task-row" data-student-assignment-row>
                      <td class="teacher-table__cell teacher-table__cell--name"><span class="teacher-table__name-block"><span class="teacher-table__avatar" aria-hidden="true">{{ teacherName(item).slice(0, 1) }}</span><span class="teacher-table__identity"><span class="teacher-table__name">{{ teacherName(item) || '—' }}</span><small class="teacher-meta">{{ classFact(item).className }}</small></span></span></td>
                      <td class="teacher-table__cell teacher-homework-desc-cell"><div class="teacher-homework-desc-row"><button type="button" class="teacher-homework-desc teacher-task-row__open" @click="openAssignmentDetail(item)"><span class="teacher-homework-desc__line"><strong class="teacher-homework-desc__title">{{ rangeLabel(item) }}</strong><span class="teacher-homework-desc__dot" aria-hidden="true">·</span><span class="teacher-homework-desc__type">{{ homeworkFamilyLabel(item) }}</span></span></button></div><small v-if="progressLabel(item)" class="teacher-meta">{{ progressLabel(item) }}</small><p v-if="taskFeedbackPreview(item)" class="teacher-meta">{{ taskFeedbackPreview(item) }}</p></td>
                      <td class="teacher-table__cell teacher-table__cell--meta"><span class="teacher-homework-due" :class="cardMetaTail(item).tone ? `is-${cardMetaTail(item).tone}` : ''">{{ cardMetaTail(item).text || dueValue(item) || '—' }}</span></td>
                      <td class="teacher-table__cell teacher-table__cell--status"><span class="teacher-task-row__status" :class="pillClass(item)">{{ cardStatusText(item) }}</span></td>
                      <td class="teacher-table__cell teacher-table__cell--actions"><LearnerAssignmentActions :primary="primaryAction(item)" :busy="savingId === item.id" :listen-href="listenActionHref(item) || ''" :show-details="showSecondaryDetailsAction(item)" @primary="onPrimaryAction(item)" @details="openAssignmentDetail(item)" /></td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
            <div v-if="showViewAll" class="learner-teacher__footer">
              <button type="button" class="dash-text-link" :disabled="assignmentListLoading" @click="loadAssignmentPage(assignmentNextPage)">
                {{ ldtp('teacher.learner_assignments_view_more', Math.min(listLimit, remainingCount), { n: Math.min(listLimit, remainingCount) }) }}
              </button>
            </div>
            <div v-if="showPlanSlot" class="learner-teacher__plan-slot">
              <slot name="learning-plan"></slot>
            </div>
            </div>
        </section>

        <div v-if="showLearningSidebar" class="learner-teacher__sidebar">
        <LearnerRevisionTargets
          v-if="revisionTargets.length"
          embedded
          class="learner-teacher__revision-panel"
          :targets="revisionTargets"
        />
        <LearnerWordCorrections v-if="wordCorrections.length" :items="wordCorrections" />
        </div>
        </div>
        </div>
      </template>
    </div>

    <TeacherDialog
      :open="Boolean(detailItem)"
      :title="detailItem ? detailModalTitle(detailItem) : ''"
      :close-label="t('common.close')"
      size="lg"
      compact
      class="learner-assignment-modal student-platform-modal teacher-homework-detail teacher-task-detail-dialog"
      :class="{ 'is-rich': detailItem && detailIsRich(detailItem) }"
      data-testid="learner-assignment-detail-modal"
      @close="closeAssignmentDetail"
    >
      <template v-if="detailItem" #pills><span class="teacher-homework-detail__student">{{ homeworkFamilyLabel(detailItem) }}</span><span class="teacher-badge" :class="pillClass(detailItem)">{{ cardStatusText(detailItem) }}</span></template>
      <template #default>
        <div v-if="detailItem" class="learner-assignment-modal__body student-homework-detail">
          <TeacherTaskDetailBreakdown compact :recipient="detailItem" :format-when="displayDate" :meta="assignmentDetailFacts(detailItem)" :breakdown-id="`student-task-facts-${detailItem.id}`" />
          <div
            v-if="detailPhase(detailItem) !== 'completed' && showProgressBar(detailItem)"
            class="student-modal-meter"
            aria-hidden="true"
          >
            <span class="student-modal-meter__track">
              <span :style="{ width: `${progressPercent(detailItem)}%` }"></span>
            </span>
          </div>
          <p
            v-if="detailPhase(detailItem) === 'completed' && isTeacherApproved(detailItem)"
            class="student-modal-affirmation"
          >{{ t('teacher.learner_completion_teacher_reviewed') }}</p>
          <StudentModalCallout v-if="showDetailCallout(detailItem)" :tone="detailStatusCalloutTone(detailItem)">
            {{ detailStatusCallout(detailItem) }}
          </StudentModalCallout>
          <StudentModalSection
            v-if="instructionText(detailItem) || instructionVoice(detailItem)?.available || recitationDemoVoice(detailItem)?.available"
            :title="t('teacher.assignment_instructions_label')"
          >
            <p v-if="instructionText(detailItem)">{{ instructionText(detailItem) }}</p>
            <TeacherAudioFeedbackPlayer
              v-if="instructionVoice(detailItem)?.available && instructionVoice(detailItem)?.url"
              :src="instructionVoice(detailItem).url"
              :duration-ms="instructionVoice(detailItem).duration_ms"
              compact
              :play-label="t('teacher.assignment_voice_instruction_label')"
              :pause-label="t('teacher.pause_recording')"
            />
            <TeacherAudioFeedbackPlayer
              v-if="recitationDemoVoice(detailItem)?.available && recitationDemoVoice(detailItem)?.url"
              class="mt-2"
              :src="recitationDemoVoice(detailItem).url"
              :duration-ms="recitationDemoVoice(detailItem).duration_ms"
              compact
              :play-label="t('teacher.assignment_recitation_demo_label')"
              :pause-label="t('teacher.pause_recording')"
            />
          </StudentModalSection>
          <PublishedMushafPassage
            :annotations="detailItem.mushaf_annotations || []"
            :surah="Number(detailItem.assignment?.surah_number || 0)"
            :ayah-from="Number(detailItem.assignment?.ayah_start || 0)"
            :ayah-to="Number(detailItem.assignment?.ayah_end || detailItem.assignment?.ayah_start || 0)"
            :title="t('teacher.learner_passage_notes_title')"
            :hint="t('teacher.learner_passage_notes_hint')"
            :play-label="t('teacher.learner_passage_notes_play')"
          />
          <TeacherPreviousPassageFeedback
            v-if="latestTeacherFeedback(detailItem)"
            class="learner-assignment-modal__section"
            :feedback="latestTeacherFeedback(detailItem)"
            :heading="t('dashboard.submission_feedback')"
            :when="displayDate(latestTeacherFeedback(detailItem).created_at)"
            :collapsed="false"
            student-facing
          />
          <section v-if="showCorrectionNote(detailItem)" class="learner-assignment-modal__section">
            <h3>{{ t('teacher.correction_feedback') }}</h3>
            <p>{{ correctionNote(detailItem) }}</p>
            <p v-if="correctionWhen(detailItem)" class="learner-teacher__attempt-history-date">{{ correctionWhen(detailItem) }}</p>
          </section>
          <section v-if="archivedCorrectionNotes(detailItem).length" class="learner-assignment-modal__section">
            <h3>{{ t('teacher.task_step_revision') }}</h3>
            <ul class="list-unstyled mb-0">
              <li v-for="(entry, index) in archivedCorrectionNotes(detailItem)" :key="`${entry.at}-${index}`">
                <p class="mb-1">{{ entry.note }}</p>
                <span v-if="entry.at" class="learner-teacher__attempt-history-date">{{ displayDate(entry.at) }}</span>
              </li>
            </ul>
          </section>
          <section v-if="needsCorrection(detailItem) && completionLink(detailItem)?.opensMistakeDetails" class="learner-assignment-modal__section">
            <h3>{{ t('teacher.correction_words_to_practise') }}</h3>
            <LearnerCompletionMistakePanel
              :result="completionResult(detailItem)"
              :mistakes="completionMistakes(detailItem)"
              :feedback-segments="completionFeedbackSegments(detailItem)"
              :recording-url="completionRecordingUrl(detailItem)"
              :surah="detailItem.assignment?.surah_number"
              hide-perfect-banner
            />
          </section>
          <section v-if="detailPhase(detailItem) !== 'todo' && detailAttempts(detailItem).length" class="learner-assignment-modal__section">
            <h3>{{ t('teacher.learner_attempt_history_title') }}</h3>
            <ul class="learner-teacher__attempt-history list-unstyled mb-0">
              <li v-for="attempt in detailAttempts(detailItem)" :key="attemptKey(attempt)">
                <article class="learner-teacher__attempt-history-row">
                  <div class="learner-teacher__attempt-history-main">
                    <strong>{{ t('teacher.learner_attempt_row', { n: attempt.n }) }}</strong>
                    <span v-if="attemptDate(attempt)" class="learner-teacher__attempt-history-date">{{ attemptDate(attempt) }}</span>
                    <span
                      v-if="attempt.score != null && Number.isFinite(Number(attempt.score))"
                      class="learner-teacher__attempt-history-score"
                    >{{ attempt.score }}%</span>
                  </div>
                  <p v-if="attempt.teacher_note" class="learner-teacher__attempt-history-note">{{ attempt.teacher_note }}</p>
                </article>
              </li>
            </ul>
          </section>
          <section v-if="detailPhase(detailItem) === 'revision' && retryContextVisible(detailItem)" class="learner-assignment-modal__section">
            <p>{{ retryScoreLine(detailItem) }}</p>
            <p v-if="retryTeacherNote(detailItem)">{{ retryTeacherNote(detailItem) }}</p>
          </section>
          <section v-if="detailShowsCompletion(detailItem)" class="learner-assignment-modal__section">
            <h3 v-if="completionAiScoreRow(detailItem)">{{ completionHeadline(detailItem) }}</h3>
            <p v-if="completionAiScoreRow(detailItem)">{{ completionAiScoreRow(detailItem).percent }}% {{ completionAiScoreContext(detailItem) }}</p>
            <button
              v-if="completionRecordingUrl(detailItem)"
              type="button"
              class="student-action btn btn-outline-secondary"
              @click="openAttemptPlayback(detailItem)"
              :aria-label="t('teacher.learner_playback_listen')"
              :title="t('teacher.learner_playback_listen')"
            >
              <i class="bi bi-headphones" aria-hidden="true"></i>
              <span class="student-action__label">{{ t('teacher.learner_playback_listen') }}</span>
            </button>
            <LearnerCompletionMistakePanel
              v-if="completionLink(detailItem)?.opensMistakeDetails"
              hide-perfect-banner
              :result="completionResult(detailItem)"
              :mistakes="completionMistakes(detailItem)"
              :feedback-segments="completionFeedbackSegments(detailItem)"
              :recording-url="completionRecordingUrl(detailItem)"
              :surah="detailItem.assignment?.surah_number"
            />
          </section>
        </div>
      </template>
        <template v-if="detailItem && (listenActionHref(detailItem) || primaryAction(detailItem))" #footer>
          <a
            v-if="listenActionHref(detailItem)"
            class="student-action btn btn-outline-secondary"
            :href="listenActionHref(detailItem)"
            :aria-label="t('teacher.assignment_listen_repeat')"
            :title="t('teacher.assignment_listen_repeat')"
          >
            <i class="bi bi-headphones" aria-hidden="true"></i>
            <span class="student-action__label">{{ t('teacher.assignment_listen_repeat') }}</span>
          </a>
          <component
            :is="primaryAction(detailItem)?.href ? 'a' : 'button'"
            v-if="primaryAction(detailItem) && primaryAction(detailItem).emit !== 'details'"
            class="student-action btn btn-primary"
            :href="primaryAction(detailItem)?.href || undefined"
            :disabled="!primaryAction(detailItem)?.href && savingId === detailItem.id"
            @click="!primaryAction(detailItem)?.href && onPrimaryAction(detailItem)"
            :aria-label="primaryAction(detailItem).label"
            :title="primaryAction(detailItem).label"
          >
            <i class="bi" :class="primaryAction(detailItem).icon || 'bi-play'" aria-hidden="true"></i>
            <span class="student-action__label">{{ primaryAction(detailItem).label }}</span>
          </component>
        </template>
    </TeacherDialog>


    <Teleport to="body">
    <LearnerTaskThreadPanel
      ref="taskThreadPanel"
      :open="Boolean(threadTask)"
      :task="threadTask"
      :is-mobile-layout="isMobileLayout"
      :on-send="sendTaskMessageOptimistic"
      @close="closeTaskThread"
      @messages-updated="onThreadMessagesUpdated"
    />
    </Teleport>

    <TeacherDialog
      :open="Boolean(selectedSubmission)"
      :title="selectedSubmission?.title || ''"
      :eyebrow="selectedSubmission ? submissionModalEyebrow(selectedSubmission) : ''"
      :close-label="t('common.close')"
      size="lg"
      compact
      class="learner-submission-modal student-platform-modal teacher-homework-detail teacher-task-detail-dialog"
      data-testid="learner-submission-modal"
      @close="closeSubmission"
    >
      <template v-if="selectedSubmission" #pills><span class="teacher-homework-detail__student">{{ submissionBanner(selectedSubmission).title }}</span><span class="teacher-badge">{{ submissionBanner(selectedSubmission).subtitle }}</span></template>
      <template #default>
        <div v-if="selectedSubmission" class="learner-teacher__submission-detail student-homework-detail">
          <TeacherPreviousPassageFeedback
            v-if="selectedSubmission.teacher_feedback"
            class="learner-assignment-modal__section"
            :feedback="selectedSubmission.teacher_feedback"
            :heading="t('dashboard.submission_feedback')"
            :when="displayDate(selectedSubmission.teacher_feedback.created_at)"
            :collapsed="false"
            student-facing
          />
          <TeacherTaskDetailBreakdown compact :recipient="submissionAssignmentRow(selectedSubmission) || {}" :format-when="displayDate" :meta="submissionDetailFacts(selectedSubmission)" breakdown-id="student-submission-facts" />
          <StudentModalCallout
            v-if="selectedSubmission.review_state !== 'approved' && selectedSubmission.review_state !== 'needs_correction'"
            tone="info"
          >
            {{ t('dashboard.learning_teacher_will_review') }}
          </StudentModalCallout>
          <p
            v-if="selectedSubmission.teacher_correction && selectedSubmission.teacher_correction !== selectedSubmission.teacher_feedback?.body"
            class="learner-teacher__card-note is-correction"
          >
            {{ selectedSubmission.teacher_correction }}
          </p>
          <audio v-if="selectedSubmission.audio?.available && selectedSubmission.audio?.url" controls preload="metadata" class="learner-teacher__submission-audio" :src="selectedSubmission.audio.url"></audio>
          <p v-if="selectedSubmission.transcript" class="learner-teacher__submission-transcript">{{ selectedSubmission.transcript }}</p>
          <section v-if="selectedSubmission.self_assessment" class="learner-self-assessment-summary" :aria-label="t('dashboard.assignment_self_assessment_title')">
            <span class="learner-self-assessment-summary__label">{{ t('dashboard.assignment_self_assessment_title') }}</span>
            <strong>{{ selfAssessmentFeelingLabel(selectedSubmission.self_assessment.feeling) }}</strong>
            <p v-if="selectedSubmission.self_assessment.note || selectedSubmission.self_assessment.help_request">{{ selectedSubmission.self_assessment.note || selectedSubmission.self_assessment.help_request }}</p>
            <small>{{ t('dashboard.assignment_self_assessment_score_note') }}</small>
          </section>
        </div>
      </template>
      <template v-if="selectedSubmission && submissionPracticeHref(selectedSubmission)" #footer>
          <a
            class="student-action btn btn-primary"
            :href="submissionPracticeHref(selectedSubmission)"
            :aria-label="t('dashboard.learning_practise_again')"
            :title="t('dashboard.learning_practise_again')"
          >
            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
            <span class="student-action__label">{{ t('dashboard.learning_practise_again') }}</span>
          </a>
      </template>
    </TeacherDialog>

    <TeacherDialog
      :open="Boolean(mistakeDrawerRow)"
      :title="t('teacher.learner_view_results')"
      :eyebrow="mistakeDrawerRow ? passageRangeSubtitle(mistakeDrawerRow) : ''"
      :close-label="t('common.close')"
      size="lg"
      class="learner-results-modal student-platform-modal"
      data-testid="learner-results-modal"
      @close="closeMistakeDrawer"
    >
      <template #pills><span v-if="mistakeDrawerRow" class="teacher-meta">{{ rangeLabel(mistakeDrawerRow) }}</span></template>
      <LearnerCompletionMistakePanel
        v-if="mistakeDrawerRow"
        :result="completionResult(mistakeDrawerRow)"
        :mistakes="completionMistakes(mistakeDrawerRow)"
        :feedback-segments="completionFeedbackSegments(mistakeDrawerRow)"
        :recording-url="completionRecordingUrl(mistakeDrawerRow)"
        :surah="mistakeDrawerRow?.assignment?.surah_number"
      />
    </TeacherDialog>

    <LearnerAttemptPlaybackModal
      :open="Boolean(playbackRow)"
      :row="playbackRow"
      :is-mobile="isMobileLayout"
      @close="playbackRow = null"
    />

    <TeacherReciteEvidenceModal
      :open="Boolean(recitationReviewRow)"
      :row="recitationReviewRow"
      mode="mushaf"
      @close="recitationReviewRow = null"
    />
  </section>
</template>

<script>
import './LearnerTeacherWorkspace.css'
import './LearnerFeedbackModal.css'
import '../dashboard/StudentPlatformModals.css'
import LearnerAssignmentActions from './LearnerAssignmentActions.vue'
import LearnerAssignmentRow from './LearnerAssignmentRow.vue'
import TeacherTaskDetailBreakdown from './TeacherTaskDetailBreakdown.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { setModalScrollLock } from '../../utils/modalScrollLock.js'
import TeacherDialog from './TeacherDialog.vue'
import { assignmentCountsScoredChecks, learnerRecitationReviewRow } from '../../scripts/teacher/formatters'
import {
  learnerAssignmentProgressLabel,
  learnerAttemptsFactLabel,
  learnerAssignmentActivityCount,
  learnerSubmissionAttemptsSummary,
} from '../../scripts/dashboard/learnerModalCopy.js'
import StudentModalCallout from '../dashboard/studentModals/StudentModalCallout.vue'
import StudentModalSection from '../dashboard/studentModals/StudentModalSection.vue'
import {
  TASK_STATE,
  formatTaskDueUrgency,
  resolveBaseTaskState,
  resolveDisplayTaskState,
  taskStateCardClass,
  taskStateIcon,
  taskStateLabelKey,
} from '../../scripts/teacher/taskState'
import { homeworkStatusLabelKey, resolveHomeworkIndicator } from '../../scripts/learning/homeworkStatus'
import { learningApi } from '../../scripts/api/learning'
import { sanitizeUserFacingError } from '../../utils/networkStatus'
import { formatLearnerDisplayDate } from '../../utils/learnerDisplayDate.js'
import { learnerDashboardT, learnerDashboardTp } from '../../scripts/teacher/learnerDashboardI18n.js'
import {
  ALL_TAB_COMPLETED_PREVIEW,
  buildAllTabList,
  completionAiScoreSummary,
  completionResultLink,
  completionScoreBand,
  learnerCompletedPerformanceLabel,
  learnerTaskAttemptCount,
  isLearnerTaskApproved,
  isLearnerSubmitted,
  learnerNeedsCorrection,
  mergeFeedbackReadState,
  persistFeedbackRead,
  readFeedbackReadMap,
  sortAllTabAssignments,
  sortFeedbackInbox,
  learnerWeeklyProgressFromAssignments,
} from '../../scripts/teacher/learnerDashboard.js'
import {
  buildDueWindowGroups,
  learnerAssignmentCategoryLabel,
  learnerAssignmentDueMeta,
  countDueWindows,
  countLearningBuckets,
  dueWindowForRow,
  filterLearningAssignments,
  learningCategoryCounts,
  learningStatusBucket,
  matchesDueWindow,
  normaliseHomeworkStatus,
  readLearnerMyLearningFilters,
  shouldGroupAssignmentsByDueWindow,
  writeLearnerMyLearningFilters,
} from '../../scripts/dashboard/learnerLearningView.js'
import {
  cardHasExpandableContent as learnerCardHasExpandableContent,
  resolveCardExpanded,
} from '../../scripts/teacher/learnerCardExpansion.js'
import LearnerWordCorrections from './LearnerWordCorrections.vue'
import LearnerRevisionTargets from './LearnerRevisionTargets.vue'
import LearnerAttemptPlaybackModal from '@/components/shared/LearnerAttemptPlaybackModal.vue'
import DashIconButton from '../shared/DashIconButton.vue'
import LearnerCompletionMistakePanel from '@/components/shared/LearnerCompletionMistakePanel.vue'
import PublishedMushafPassage from '../shared/PublishedMushafPassage.vue'
import TeacherReciteEvidenceModal from './TeacherReciteEvidenceModal.vue'
import LearnerTaskThreadPanel from './LearnerTaskThreadPanel.vue'
import TeacherWorkspaceSkeleton from './TeacherWorkspaceSkeleton.vue'
import TeacherEmpty from './TeacherEmpty.vue'
import TeacherMobileFilters from './TeacherMobileFilters.vue'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import TeacherAudioFeedbackPlayer from './TeacherAudioFeedbackPlayer.vue'
import TeacherPreviousPassageFeedback from './TeacherPreviousPassageFeedback.vue'
import { resolveLearnerCompletionAttempt } from '../../scripts/teacher/learnerCompletionMistakes.js'
import { isTajweedTeacherTask, resolveTeacherTaskType } from '../../scripts/teacher/taskTypes.js'

const ACTIVE_STATUSES = new Set(['pending', 'in_progress', 'overdue', 'awaiting_confirmation'])

export default {
  name: 'LearnerTeacherSection',
  components: {
    LearnerAssignmentActions,
    LearnerAssignmentRow,
    TeacherTaskDetailBreakdown,
    DashIconButton,
    TeacherDialog,
    LearnerWordCorrections,
    LearnerRevisionTargets,
    LearnerCompletionMistakePanel,
    LearnerAttemptPlaybackModal,
    PublishedMushafPassage,
    TeacherReciteEvidenceModal,
    LearnerTaskThreadPanel,
    TeacherWorkspaceSkeleton,
    TeacherEmpty,
    TeacherMobileFilters,
    TeacherAudioFeedbackPlayer,
    TeacherPreviousPassageFeedback,
    StudentModalCallout,
    StudentModalSection,
  },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    workspaceDesign: { type: String, default: '' },
    support: { type: Object, default: null },
    loading: { type: Boolean, default: false },
    error: { type: String, default: '' },
    savingId: { type: Number, default: 0 },
    completionMessage: { type: String, default: '' },
    failedItem: { type: Object, default: null },
    studentFirstName: { type: String, default: '' },
    onSendNote: { type: Function, required: true },
  },
  emits: ['start', 'complete', 'self-assess', 'view-completed', 'dismiss-completion', 'support-thread-update', 'open-progress', 'open-practice', 'open-message'],
  data() {
    return {
      activeFilter: 'actionable',
      activeDueFilter: 'all',
      activeCategory: 'all',
      categoryOpen: false,
      assignmentFiltersOpen: false,
      directDisposed: false,
      listLimit: 10,
      visibleLimit: 10,
      assignmentSearch: '',
      assignmentTeacher: '',
      assignmentSort: 'priority',
      assignmentTeachers: [],
      assignmentCounts: null,
      assignmentRows: [],
      assignmentDetailRows: [],
      assignmentNextPage: null,
      assignmentTotal: 0,
      assignmentListLoading: false,
      assignmentListError: '',
      assignmentFailedPage: 1,
      assignmentRequestId: 0,
      assignmentSearchTimer: null,
      selectedItem: null,
      threadTask: null,
      selectedSubmission: null,
      recitationReviewRow: null,
      expandedMistakeDetailsId: null,
      mistakeDrawerRow: null,
      mistakeDrawerTitleId: `learner-mistake-drawer-${Math.random().toString(36).slice(2, 9)}`,
      isMobileLayout: false,
      mobileMedia: null,
      playbackRow: null,
      focusConversationComposer: false,
      feedbackDrawerOpen: false,
      detailItemId: null,
      detailModalTitleId: `learner-assignment-detail-${Math.random().toString(36).slice(2, 9)}`,
      feedbackDrawerTitleId: `learner-feedback-drawer-${Math.random().toString(36).slice(2, 9)}`,
      showOlderCompleted: false,
      expandedRetryNotes: {},
      expandedCardIds: {},
      feedbackReadVersion: 0,
      defaultFilterSynced: false,
    }
  },
  computed: {
    overview() {
      return this.support?.overview || {
        tasks_due_today: 0,
        submitted_awaiting_review: 0,
        revision_overdue: 0,
        revision_upcoming: 0,
        weekly_completed: 0,
        weekly_goal: 0,
        active_days_this_week: 0,
        practice_streak_days: 0,
      }
    },
    learnerAttendance() {
      const attendance = this.support?.attendance
      if (!attendance || attendance.rate_percent == null || !Number(attendance.total || 0)) return null
      return attendance
    },
    learnerAttendanceHint() {
      if (!this.learnerAttendance) return ''
      const counts = this.learnerAttendance.counts || {}
      return this.t('teacher.attendance_absent_late', {
        absent: Number(counts.absent || 0),
        late: Number(counts.late || 0),
      })
    },
    learning() {
      return this.support?.learning || null
    },
    wordCorrections() {
      return Array.isArray(this.learning?.word_corrections) ? this.learning.word_corrections : []
    },
    learnerLocale() {
      return this.formatterLocale
    },
    showWeeklyProgress() {
      return !this.loading && this.weeklyProgressTotal > 0
    },
    weeklyProgressSnapshot() {
      if (this.support?.overview) {
        const total = Number(this.overview.weekly_goal || 0)
        const done = Number(this.overview.weekly_completed || 0)
        return { total, done, percent: total ? Math.round(done / total * 100) : 0 }
      }
      return learnerWeeklyProgressFromAssignments(
        this.assignments,
        (row) => this.isTeacherApproved(row),
      )
    },
    weeklyProgressDone() {
      return this.weeklyProgressSnapshot.done
    },
    weeklyProgressTotal() {
      return this.weeklyProgressSnapshot.total
    },
    weeklyProgressLabel() {
      const done = Number(this.weeklyProgressDone || 0)
      const total = Number(this.weeklyProgressTotal || 0)
      return this.t('teacher.learner_header_line', {
        done,
        total,
        open: Math.max(0, total - done),
      })
    },
    weeklyProgressPercent() {
      return this.weeklyProgressSnapshot.percent
    },
    weeklyMeterStyle() {
      const percent = Number(this.weeklyProgressPercent) || 0
      return {
        width: percent <= 0 ? '0px' : `${percent}%`,
        '--learner-weekly-fill': percent <= 0 ? '0px' : `${percent}%`,
      }
    },
    todoAssignmentIds() {
      return this.assignments
        .filter((row) => ACTIVE_STATUSES.has(row.status) || this.needsCorrection(row))
        .map((row) => row.id)
    },
    showLearningSidebar() {
      return Boolean(this.revisionTargets.length || this.wordCorrections.length)
    },
    teacherNames() {
      const fromAssignments = [...new Set(this.assignments.map((row) => row?.teacher_name).filter(Boolean))]
      if (fromAssignments.length) return fromAssignments
      return [...new Set((this.support?.direct_threads || []).map((thread) => thread.teacher_name).filter(Boolean))]
    },
    teacherEyebrow() {
      return this.teacherNames.length > 1
        ? this.ldt('teacher.learner_teachers_multiple')
        : this.ldt('teacher.learner_section_from_label')
    },
    sectionHeading() {
      const title = this.ldt('teacher.learner_section_title')
      const names = this.teacherNames
      if (names.length === 1) return `${title} · ${names[0]}`
      if (names.length > 1) {
        return `${title} · ${this.ldtp('teacher.learner_teachers_context', names.length, { n: names.length })}`
      }
      return title
    },
    primaryTeacherName() {
      const names = this.teacherNames
      if (names.length === 1) return names[0]
      if (names.length === 2) return this.ldt('teacher.learner_teachers_pair', { a: names[0], b: names[1] })
      if (names.length > 2) return this.ldt('teacher.learner_teachers_named_more', { name: names[0], n: names.length - 1 })
      return this.t('teacher.learner_teacher_fallback')
    },
    teacherInitials() {
      const name = this.teacherNames[0] || this.t('teacher.learner_teacher_fallback')
      const fallback = this.t('teacher.learner_teacher_fallback')
      if (!name || name === fallback) return 'T'
      return name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase()
    },
    feedbackItemsRaw() {
      return Array.isArray(this.learning?.feedback_inbox) ? this.learning.feedback_inbox : []
    },
    feedbackInboxMerged() {
      void this.feedbackReadVersion
      const map = readFeedbackReadMap()
      return sortFeedbackInbox(mergeFeedbackReadState(this.feedbackItemsRaw, map))
    },
    feedbackItems() {
      return this.feedbackInboxMerged
    },
    feedbackUnreadCount() {
      return this.feedbackInboxMerged.filter((item) => item.unread).length
    },
    learningForPanel() {
      if (!this.learning) return null
      return { ...this.learning, feedback_inbox: this.feedbackInboxMerged }
    },
    feedbackTabAriaLabel() {
      const base = this.ldt('teacher.learner_feedback_open_aria')
      if (!this.feedbackUnreadCount) return base
      return `${base}. ${this.ldtp('teacher.learner_feedback_unread', this.feedbackUnreadCount)}`
    },
    directThreadDirection() {
      return ['ar', 'ur'].includes(String(this.learnerLocale).split('-')[0]) ? 'rtl' : 'ltr'
    },
    allTabGroups() {
      return sortAllTabAssignments(this.assignments, {
        isTeacherApproved: (row) => this.isTeacherApproved(row),
        isPending: (row) => ACTIVE_STATUSES.has(row.status) || this.needsCorrection(row),
      })
    },
    allTabHiddenCompletedCount() {
      return buildAllTabList(this.allTabGroups, ALL_TAB_COMPLETED_PREVIEW).hiddenCompletedCount
    },
    isStatusHomeworkTab() {
      return ['all', 'actionable', 'review', 'completed'].includes(this.activeFilter)
    },
    showShowOlderCompleted() {
      return this.activeFilter === 'completed'
        && !this.showOlderCompleted
        && this.dueFilteredItems.length > ALL_TAB_COMPLETED_PREVIEW
    },
    revisionTargets() {
      return Array.isArray(this.support?.circle?.revision_targets) ? this.support.circle.revision_targets : []
    },
    directThreads() {
      return this.support?.direct_threads || []
    },
    assignments() {
      const rows = [...new Map([...this.assignmentDetailRows, ...(this.support?.assignments || []), ...this.assignmentRows].map(row => [row.id, row])).values()]
      return rows.filter((row) => !isTajweedTeacherTask(row?.assignment || row))
    },
    hifzSummary() {
      return this.support?.hifz_summary || null
    },
    hasHifzCoverage() {
      const summary = this.hifzSummary
      const coverage = summary?.coverage || {}
      return Boolean(summary && !summary.empty && [
        coverage.learning_ayahs,
        coverage.new_memorisation?.ayahs,
        coverage.recent_revision?.ayahs,
        coverage.older_revision?.ayahs,
      ].some((count) => Number(count || 0) > 0))
    },
    detailItem() {
      if (!this.detailItemId) return null
      return this.assignments.find((row) => Number(row.id) === Number(this.detailItemId)) || null
    },
    detailModalSubtitle() {
      if (!this.detailItem) return ''
      return [this.taskTypeLabel(this.detailItem), this.cardStatusText(this.detailItem)]
        .filter(Boolean)
        .filter((value, index, list) => list.indexOf(value) === index)
        .join(' · ')
    },
    pendingCount() {
      return this.bucketCounts.todo
    },
    completedCount() {
      return this.bucketCounts.completed
    },
    bucketCounts() {
      return this.assignmentCounts || countLearningBuckets(this.assignments)
    },
    categoryCounts() {
      return learningCategoryCounts(this.assignments, this.activeFilter)
    },
    showCategoryFilters() {
      const counts = this.categoryCounts
      const present = ['nazra', 'hifz', 'revision'].filter((id) => counts[id] > 0)
      return present.length > 1 || this.activeCategory !== 'all'
    },
    showPlanSlot() {
      return this.activeFilter === 'actionable' && Boolean(this.support?.learning_plan || this.support?.circle?.learning_plans?.length)
    },
    categoryButtonLabel() {
      const active = this.categoryFilters.find((item) => item.id === this.activeCategory)
      if (!active || active.id === 'all') return this.t('dashboard.student_filter_type')
      return active.label
    },
    categoryFilters() {
      const counts = this.categoryCounts
      const label = {
        all: this.ldt('teacher.learner_category_all'),
        nazra: this.t('dashboard.activity_area_nazra'),
        hifz: this.t('dashboard.activity_area_hifz'),
        revision: this.t('dashboard.activity_area_revision'),
      }
      return [
        { id: 'all', label: label.all, count: counts.all },
        { id: 'nazra', label: label.nazra, count: counts.nazra },
        { id: 'hifz', label: label.hifz, count: counts.hifz },
        { id: 'revision', label: label.revision, count: counts.revision },
      ].filter((item) => item.id === 'all' || item.count > 0 || item.id === this.activeCategory)
    },
    primaryFilters() {
      const counts = this.bucketCounts
      return [
        { id: 'all', label: this.t('dashboard.learning_status_all'), count: counts.all || 0 },
        { id: 'actionable', label: this.t('dashboard.learning_status_todo'), count: counts.actionable || 0 },
        { id: 'review', label: this.t('dashboard.learning_status_submitted'), count: counts.review || 0 },
        { id: 'completed', label: this.t('dashboard.learning_status_completed'), count: counts.completed || 0 },
      ]
    },
    mobileHomeworkStats() {
      const counts = this.bucketCounts
      return [
        { id: 'actionable', label: this.t('dashboard.learning_status_todo'), count: counts.actionable || 0, tone: 'neutral' },
        { id: 'review', label: this.t('dashboard.learning_status_submitted'), count: counts.review || 0, tone: 'warn' },
        { id: 'completed', label: this.t('dashboard.learning_status_completed'), count: counts.completed || 0, tone: 'good' },
      ]
    },
    hasActiveAssignmentFilters() {
      return Boolean(
        this.assignmentSearch
          || this.activeFilter !== 'actionable'
          || this.activeCategory !== 'all'
          || this.activeDueFilter !== 'all',
      )
    },
    secondaryDueFilters() {
      const counts = countDueWindows(this.assignments, {
        status: this.activeFilter,
        category: this.activeCategory,
      })
      return [
        { id: 'all', label: this.t('dashboard.student_assignment_deadlines'), count: counts.all },
        { id: 'today', label: this.t('teacher.due_today'), count: counts.today },
        { id: 'upcoming', label: this.ldt('teacher.learner_assignments_due_upcoming'), count: counts.upcoming },
        { id: 'overdue', label: this.t('teacher.task_filter_overdue'), count: counts.overdue },
      ]
    },
    filteredByStatus() {
      return filterLearningAssignments(this.assignments, {
        status: this.activeFilter,
        category: this.activeCategory,
      })
    },
    listEmptyMessage() {
      if (this.listItems.length) return ''
      if (this.assignmentSearch.trim()) return this.t('teacher.task_filter_empty')
      if (this.activeDueFilter !== 'all') return this.t('teacher.task_filter_empty')
      if (this.activeCategory !== 'all') return this.ldt('teacher.learner_assignments_empty_category')
      if (this.activeFilter === 'actionable' || this.activeFilter === 'todo') return this.ldt('teacher.learner_assignments_caught_up')
      if (this.activeFilter === 'review') return this.ldt('teacher.learner_assignments_empty_review')
      if (this.activeFilter === 'completed') return this.ldt('teacher.learner_assignments_no_completed')
      if (this.activeFilter === 'all') return this.ldt('teacher.learner_assignments_empty')
      return ''
    },
    dueFilteredItems() {
      const base = this.filteredByStatus
      const scoped = this.activeDueFilter === 'all'
        ? base
        : base.filter((row) => matchesDueWindow(row, this.activeDueFilter))
      if (this.activeFilter === 'completed' && !this.showOlderCompleted && scoped.length > ALL_TAB_COMPLETED_PREVIEW) {
        return scoped.slice(0, ALL_TAB_COMPLETED_PREVIEW)
      }
      return scoped
    },
    dueFilteredItemsFull() {
      const base = this.filteredByStatus
      if (this.activeDueFilter === 'all') return base
      return base.filter((row) => matchesDueWindow(row, this.activeDueFilter))
    },
    listItems() {
      return this.assignmentRows
    },
    showDueWindowGroups() {
      if (this.activeDueFilter !== 'all') return false
      if (this.activeFilter !== 'actionable') return false
      if (this.assignmentSort === 'recent') return false
      return shouldGroupAssignmentsByDueWindow(this.listItems)
    },
    assignmentListEntries() {
      if (!this.showDueWindowGroups) {
        return this.listItems.map((item, index) => ({ kind: 'item', item, index }))
      }
      const entries = []
      let index = 0
      for (const group of buildDueWindowGroups(this.listItems)) {
        if (group.labeled) {
          entries.push({ kind: 'heading', id: group.id, count: group.items.length })
        }
        for (const item of group.items) {
          entries.push({ kind: 'item', item, index: index++ })
        }
      }
      return entries
    },
    openListCount() {
      return this.assignmentTotal
    },
    remainingCount() {
      return Math.max(0, this.assignmentTotal - this.assignmentRows.length)
    },
    showViewAll() {
      return Boolean(this.assignmentNextPage)
    },
    hasAssignmentFilters() {
      return Boolean(this.assignmentSearch || this.assignmentTeacher || this.activeCategory !== 'all' || this.activeDueFilter !== 'all' || this.assignmentSort !== 'priority')
    },
  },
  watch: {
    assignments: {
      handler() {
        this.syncDefaultFilter()
      },
      immediate: true,
    },
    selectedItem(value) {
      this.syncModalOpen()
    },
    threadTask() {
      this.syncModalOpen()
    },
    support: {
      handler() {
        this.loadAssignmentPage()
        if (this.detailItemId && !this.assignments.some((item) => Number(item.id) === Number(this.detailItemId))) {
          this.detailItemId = null
        }
        if (!this.threadTask?.id) return
        const row = this.assignments.find((item) => Number(item.id) === Number(this.threadTask.id))
        if (row) this.threadTask = row
      },
    },
  },
  beforeUnmount() {
    this.directDisposed = true
    this.assignmentRequestId += 1
    window.clearTimeout(this.assignmentSearchTimer)
    setModalScrollLock(this, false)
    if (this.mobileMedia?.removeEventListener) {
      this.mobileMedia.removeEventListener('change', this.syncMobileLayout)
    }
  },
  mounted() {
    this.syncDefaultFilter()
    this.loadAssignmentPage()
    if (typeof window !== 'undefined' && window.matchMedia) {
      this.mobileMedia = window.matchMedia('(max-width: 767.98px)')
      this.syncMobileLayout()
      this.mobileMedia.addEventListener('change', this.syncMobileLayout)
    }
  },
  methods: {
    assignmentCard(row) {
      return {
        item: row, range: this.rangeLabel(row), family: this.homeworkFamilyLabel(row), icon: this.homeworkFamilyIcon(row),
        status: this.cardStatusText(row), statusClass: this.pillClass(row), tone: this.cardToneClass(row),
        context: this.listContextLine(row), due: this.cardMetaTail(row).text,
        progress: this.showProgressBar(row) ? this.progressPercent(row) : null, progressLabel: this.progressLabel(row),
        feedback: this.taskFeedbackPreview(row), primary: this.primaryAction(row), busy: this.savingId === row.id,
        listenHref: this.listenActionHref(row) || '', showDetails: this.showSecondaryDetailsAction(row),
      }
    },
    assignmentDetailFacts(row) {
      const phase = this.detailPhase(row)
      const context = this.classFact(row)
      return [
        { id: 'teacher', icon: 'bi-person', label: this.t('teacher.teacher'), value: this.teacherName(row) },
        { id: 'class', icon: 'bi-people', label: this.t('dashboard.student_area_class'), value: context.className },
        { id: 'school', icon: 'bi-building', label: this.t('ui.connections_teacher_institution'), value: context.school },
        ...(['todo', 'revision'].includes(phase) ? [{ id: 'due', icon: 'bi-calendar-event', label: this.t('teacher.due'), value: this.dueValue(row) || this.t('teacher.unavailable') }] : []),
        ...(phase === 'submitted' ? [{ id: 'submitted', icon: 'bi-send', label: this.t('teacher.learner_submitted_on'), value: this.displayDate(row.student_submitted_at) }] : []),
        ...(phase === 'completed' ? [{ id: 'completed', icon: 'bi-check2-circle', label: this.t('dashboard.learning_status_completed'), value: this.completedWhen(row) }] : []),
        { id: 'attempts', icon: 'bi-arrow-repeat', label: this.attemptFactLabel(row), value: this.progressLabel(row) },
      ].filter(fact => fact.value)
    },
    submissionDetailFacts(row) {
      return [
        { id: 'submitted', icon: 'bi-send', label: this.t('teacher.learner_submitted_on'), value: this.submissionWhen(row.submitted_at) },
        { id: 'teacher', icon: 'bi-person', label: this.t('teacher.teacher'), value: row.teacher_name || this.t('teacher.unavailable') },
        { id: 'class', icon: 'bi-people', label: this.t('dashboard.student_area_class'), value: this.submissionClassName(row) },
        ...(this.submissionRangeLabel(row) !== row.title ? [{ id: 'range', icon: 'bi-journal-bookmark', label: this.t('teacher.learner_submission_range'), value: this.submissionRangeLabel(row) }] : []),
        { id: 'attempts', icon: 'bi-arrow-repeat', label: this.attemptFactLabel(this.submissionAssignmentRow(row)), value: this.submissionAttemptsLabel(row) },
        { id: 'instructions', icon: 'bi-chat-left-text', label: this.t('teacher.assignment_instructions_label'), value: row.teacher_instructions },
      ].filter(fact => fact.value)
    },
    scheduleAssignmentSearch() {
      window.clearTimeout(this.assignmentSearchTimer)
      // Invalidate an in-flight response immediately, before the debounce ends.
      this.assignmentRequestId += 1
      this.assignmentSearchTimer = window.setTimeout(() => this.changeAssignmentFilters(), 250)
    },
    changeAssignmentFilters() {
      this.persistLearningFilters()
      this.loadAssignmentPage()
    },
    resetAssignmentFilters() {
      this.assignmentSearch = ''
      this.assignmentTeacher = ''
      this.assignmentSort = 'priority'
      this.activeCategory = 'all'
      this.activeDueFilter = 'all'
      this.changeAssignmentFilters()
    },
    async loadAssignmentPage(page = 1) {
      if (!page || this.directDisposed) return
      const requestId = ++this.assignmentRequestId
      this.assignmentListLoading = true
      this.assignmentListError = ''
      this.assignmentFailedPage = page
      if (page === 1) this.assignmentNextPage = null
      try {
        const result = await learningApi.getLearnerAssignments({
          status: this.activeFilter, category: this.activeCategory, due: this.activeDueFilter,
          search: this.assignmentSearch, teacher_id: this.assignmentTeacher || undefined,
          sort: this.assignmentSort, page, limit: this.listLimit,
        })
        if (this.directDisposed || requestId !== this.assignmentRequestId) return
        this.assignmentRows = [...new Map([...(page === 1 ? [] : this.assignmentRows), ...(result.assignments || [])].map(row => [row.id, row])).values()]
        this.assignmentCounts = result.counts
        this.assignmentTeachers = result.teachers || []
        this.assignmentTotal = result.total || 0
        this.assignmentNextPage = result.next_page
      } catch (error) {
        if (requestId === this.assignmentRequestId) this.assignmentListError = this.t('dashboard.drawer_load_error')
      } finally {
        if (requestId === this.assignmentRequestId) this.assignmentListLoading = false
      }
    },
    ldt(key, params = {}) {
      return learnerDashboardT(this.learnerLocale, this.$i18n, key, params)
    },
    ldtp(key, count, params = {}) {
      return learnerDashboardTp(this.learnerLocale, this.$i18n, key, count, params)
    },
    persistLearningFilters() {
      writeLearnerMyLearningFilters({
        status: this.activeFilter,
        due: this.activeDueFilter,
        category: this.activeCategory,
        search: this.assignmentSearch, teacher: this.assignmentTeacher, sort: this.assignmentSort,
      })
    },
    syncDefaultFilter() {
      if (this.defaultFilterSynced || this.loading) return
      this.defaultFilterSynced = true
      const saved = readLearnerMyLearningFilters()
      if (saved) {
        if (saved.status) this.activeFilter = normaliseHomeworkStatus(saved.status)
        if (saved.due) this.activeDueFilter = saved.due
        if (saved.category) this.activeCategory = saved.category
        this.assignmentSearch = saved.search || ''
        this.assignmentTeacher = saved.teacher || ''
        this.assignmentSort = saved.sort || 'priority'
      }
    },
    syncModalOpen() {
      setModalScrollLock(this, Boolean(this.threadTask))
    },
    openTeacherThread(teacherId) {
      const thread = this.directThreads.find((row) => Number(row.teacher_id) === Number(teacherId))
      if (thread) this.openDirectThread(thread)
    },
    openDirectThreadByTeacherId(teacherId) {
      this.openTeacherThread(teacherId)
    },
    openDirectThread(thread) {
      if (thread?.teacher_id) this.$emit('open-message', Number(thread.teacher_id))
    },
    async sendTaskMessageOptimistic(task, body, recording = null, clientMessageId = null) {
      const message = await this.onSendNote(task, body, recording, clientMessageId)
      return { message }
    },
    onThreadMessagesUpdated(payload) {
      this.$emit('support-thread-update', payload)
    },
    taskThreadUnread(row) {
      if (Number.isFinite(Number(row?.thread_unread_count))) {
        return Math.max(0, Number(row.thread_unread_count))
      }
      return this.unreadTeacherMessages(row)
    },
    openTaskThread(row) {
      this.detailItemId = null
      this.selectedSubmission = null
      this.feedbackDrawerOpen = false
      this.threadTask = row
    },
    closeTaskThread() {
      this.threadTask = null
    },
    openAssignmentDetail(row) {
      if (!row?.id) return
      this.detailItemId = row.id
    },
    closeAssignmentDetail() {
      this.detailItemId = null
    },
    setFilter(id) {
      if (id === 'done' || id === 'completed') {
        this.activeFilter = 'completed'
      } else {
        const known = ['all', 'actionable', 'review']
        this.activeFilter = known.includes(id) ? id : 'actionable'
      }
      this.visibleLimit = this.listLimit
      this.showOlderCompleted = false
      if (['completed', 'review', 'all'].includes(this.activeFilter)) this.activeDueFilter = 'all'
      this.changeAssignmentFilters()
    },
    setDueFilter(id) {
      const known = ['all', 'today', 'upcoming', 'overdue']
      this.activeDueFilter = known.includes(id) ? id : 'all'
      this.visibleLimit = this.listLimit
      this.changeAssignmentFilters()
    },
    setCategory(id) {
      const known = ['all', 'nazra', 'hifz', 'revision']
      this.activeCategory = known.includes(id) ? id : 'all'
      this.visibleLimit = this.listLimit
      this.changeAssignmentFilters()
    },
    chooseCategory(id) {
      this.setCategory(id)
      this.categoryOpen = false
    },
    cardSecondaryMeta(row) {
      const parts = [this.teacherName(row), this.cardStatusText(row)]
      if (this.isTeacherApproved(row) && this.completedPerformanceLabel(row)) {
        parts.push(this.completedPerformanceLabel(row))
      } else if (this.showCompactAttemptCount(row)) {
        parts.push(this.taskAttemptCountLabel(row))
      }
      const tail = this.cardMetaTail(row).text
      if (tail && tail !== this.cardStatusText(row)) parts.push(tail)
      return parts.filter(Boolean).join(' · ')
    },
    onTaskFilterKeydown(event, id) {
      if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return
      event.preventDefault()
      const ids = this.primaryFilters.map(filter => filter.id)
      const direction = this.directThreadDirection === 'rtl' ? -1 : 1
      const offset = event.key === 'ArrowRight' ? direction : -direction
      const index = event.key === 'Home' ? 0 : event.key === 'End' ? ids.length - 1 : (ids.indexOf(id) + offset + ids.length) % ids.length
      this.setFilter(ids[index])
      this.$nextTick(() => this.$el.querySelector(`#learner-filter-${ids[index]}`)?.focus())
    },
    openDetails(row) {
      this.openAssignmentDetail(row)
    },
    openDetailsWithReply(row) {
      this.openAssignmentDetail(row)
    },
    async openAssignmentById(recipientId) {
      const id = Number(recipientId)
      if (!Number.isInteger(id) || id < 1) return
      let row = this.assignments.find(item => Number(item.id) === id)
      try {
        if (!row) {
          row = await learningApi.getLearnerAssignment(id)
          if (this.directDisposed) return
          this.assignmentDetailRows = [...this.assignmentDetailRows.filter(item => item.id !== row.id), row]
        }
        this.closeSubmission()
        this.openAssignmentDetail(row)
      } catch (error) {
        this.assignmentListError = sanitizeUserFacingError(error?.response?.data?.message, this.t('teacher.action_failed'))
      }
    },
    openFeedback(item) {
      const recipientId = Number(item?.recipient_id || item?.related_assignment?.recipient_id || 0)
      const assignmentId = Number(item?.related_assignment?.id || 0)
      if (recipientId || assignmentId) {
        const row = this.assignments.find((assignment) => (
          (recipientId && Number(assignment.id) === recipientId)
          || (assignmentId && Number(assignment.assignment?.id) === assignmentId)
        ))
        if (row) {
          this.closeSubmission()
          this.openDetailsWithReply(row)
          return true
        }
      }
      if (item?.teacher_id) {
        const thread = this.directThreads.find((row) => Number(row.teacher_id) === Number(item.teacher_id))
        if (thread) {
          this.openDirectThread(thread, item)
          return true
        }
      }
      return false
    },
    openFeedbackFromPanel(item) {
      this.markFeedbackRead(item)
      this.openFeedback(item)
    },
    openFeedbackFromDrawer(item) {
      this.markFeedbackRead(item)
      this.closeFeedbackDrawer()
      this.openFeedback(item)
    },
    markFeedbackRead(item) {
      if (!item?.id) return
      persistFeedbackRead(item.id)
      this.feedbackReadVersion += 1
    },
    isCardExpanded(row) {
      return resolveCardExpanded(row, { expandedOverrides: this.expandedCardIds })
    },
    toggleCardExpanded(id) {
      const row = this.assignments.find((item) => Number(item.id) === Number(id))
      if (!row) return
      this.expandedCardIds = {
        ...this.expandedCardIds,
        [Number(id)]: !this.isCardExpanded(row),
      }
    },
    expandTaskCard(id) {
      const cardId = Number(id)
      if (!Number.isFinite(cardId)) return
      this.expandedCardIds = { ...this.expandedCardIds, [cardId]: true }
    },
    cardHasExpandableContent(row) {
      return learnerCardHasExpandableContent(row, {
        hasCompletionResult: (r) => Boolean(this.completionResult(r)),
      })
    },
    cardExpandAriaLabel(row) {
      return this.isCardExpanded(row)
        ? this.t('teacher.learner_card_collapse')
        : this.t('teacher.learner_card_expand')
    },
    taskAttemptCount(row) {
      return learnerTaskAttemptCount(row)
    },
    showCompactAttemptCount(row) {
      const count = this.taskAttemptCount(row)
      const progressVisible = this.showCardProgress(row)
        && (!this.cardHasExpandableContent(row) || this.isCardExpanded(row))
      return count > 0 && !(progressVisible && count === Number(row?.progress?.completed || 0))
    },
    taskAttemptCountLabel(row) {
      const n = this.taskAttemptCount(row)
      if (!n) return ''
      return learnerAssignmentActivityCount(row?.assignment, n, this.t.bind(this), this.formatterLocale)
    },
    submissionAttemptsLabel(item) {
      return learnerSubmissionAttemptsSummary(item, this.t.bind(this), this.formatterLocale)
    },
    selfAssessmentFeelingLabel(feeling) {
      const key = `dashboard.assignment_self_assessment_${feeling}`
      const label = this.t(key)
      return label && label !== key ? label : feeling
    },
    completedPerformanceLabel(row) {
      if (!this.isTeacherApproved(row)) return ''
      return learnerCompletedPerformanceLabel(
        row,
        this.t.bind(this),
        (key, count, params) => this.ldtp(key, count, params),
      )
    },
    performanceMetaClass(row) {
      const band = completionScoreBand(this.completionResult(row)?.accuracy_percent)
      if (band === 'high' || band === 'mid' || band === 'low') return `is-${band}`
      return 'is-passed'
    },
    openFeedbackDrawer() {
      this.feedbackDrawerOpen = true
    },
    closeFeedbackDrawer() {
      this.feedbackDrawerOpen = false
    },
    closeNavigationOverlays() {
      this.assignmentFiltersOpen = false
      this.closeAssignmentDetail()
      if (this.feedbackDrawerOpen) this.closeFeedbackDrawer()
      if (this.mistakeDrawerRow) this.closeMistakeDrawer()
      if (this.selectedSubmission) this.closeSubmission()
      if (this.selectedItem) this.selectedItem = null
      if (this.recitationReviewRow) this.recitationReviewRow = null
      if (this.playbackRow) this.playbackRow = null
      if (this.threadTask) this.$refs.taskThreadPanel?.close?.()
    },
    completionResult(row) {
      return row?.completion_result || null
    },
    completionHeadline(row) {
      const result = this.completionResult(row)
      if (!result) return ''
      if (result.headline_type === 'ai_score' && result.accuracy_percent !== null && result.accuracy_percent !== undefined) {
        return this.t('teacher.learner_completion_ai_score', { n: result.accuracy_percent })
      }
      return this.t('teacher.learner_completion_teacher_reviewed')
    },
    completionAiScoreRow(row) {
      const result = this.completionResult(row)
      if (!result || result.headline_type !== 'ai_score') return null
      if (result.accuracy_percent === null || result.accuracy_percent === undefined) return null
      return { percent: result.accuracy_percent }
    },
    completionAiScoreSummaryRow(row) {
      const result = this.completionResult(row)
      if (!result || result.headline_type !== 'ai_score') return null
      return completionAiScoreSummary(result, this.t.bind(this), (key, count, params) => this.ldtp(key, count, params))
    },
    completionAiScoreContext() {
      return this.t('teacher.learner_completion_ai_score_context')
    },
    scoreSummaryAddsDetail(row) {
      const summary = this.completionAiScoreSummaryRow(row)
      if (!summary?.label) return false
      return summary.label !== this.t('teacher.learner_ai_score_perfect')
    },
    completionLink(row) {
      return completionResultLink(this.completionResult(row), this.t.bind(this))
    },
    completionAttemptBundle(row) {
      return resolveLearnerCompletionAttempt(row)
    },
    completionMistakes(row) {
      return this.completionAttemptBundle(row).mistakes
    },
    completionFeedbackSegments(row) {
      return this.completionAttemptBundle(row).feedbackSegments || []
    },
    completionRecordingUrl(row) {
      return this.completionAttemptBundle(row).recordingUrl || ''
    },
    toggleMistakeDetails(row) {
      if (this.isMobileLayout) {
        if (this.mistakeDetailsExpanded(row)) {
          this.closeMistakeDrawer()
        } else {
          this.openMistakeDrawer(row)
        }
        return
      }
      const id = Number(row?.id)
      const opening = !this.mistakeDetailsExpanded(row)
      this.expandedMistakeDetailsId = opening ? id : null
      if (opening) this.expandTaskCard(id)
    },
    mistakeDetailsExpanded(row) {
      return Number(this.expandedMistakeDetailsId) === Number(row.id)
    },
    onCompletionLinkClick(row) {
      const link = this.completionLink(row)
      if (!link) return
      if (link.opensFeedback && !link.opensMistakeDetails) {
        this.openDetails(row)
        return
      }
      if (link.opensMistakeDetails) {
        if (this.isMobileLayout) {
          this.openMistakeDrawer(row)
          return
        }
        const next = this.mistakeDetailsExpanded(row) ? null : row.id
        this.expandedMistakeDetailsId = next
        if (next) this.expandTaskCard(row.id)
        return
      }
      this.openDetails(row)
    },
    openMistakeDrawer(row) {
      this.mistakeDrawerRow = row
    },
    closeMistakeDrawer() {
      this.mistakeDrawerRow = null
    },
    syncMobileLayout() {
      this.isMobileLayout = Boolean(this.mobileMedia?.matches)
      if (!this.isMobileLayout) {
        this.closeMistakeDrawer()
      } else {
        this.expandedMistakeDetailsId = null
      }
    },
    retryContextVisible(row) {
      if (this.isTeacherApproved(row)) return false
      return Boolean(row?.last_attempt?.attempt_number)
    },
    retryScoreLine(row) {
      const attempt = row?.last_attempt
      if (!attempt) return ''
      const score = attempt.accuracy_percent ?? '—'
      return this.t('teacher.learner_last_attempt_score', { n: attempt.attempt_number, score })
    },
    retryTeacherNote(row) {
      return String(row?.last_attempt?.teacher_note || '').trim()
    },
    isRetryNoteExpanded(row) {
      return Boolean(this.expandedRetryNotes[row.id])
    },
    toggleRetryNote(row) {
      this.expandedRetryNotes = { ...this.expandedRetryNotes, [row.id]: true }
    },
    displayDate(value) {
      const locale = this.$i18n?.locale?.value || 'en'
      return formatLearnerDisplayDate(value, this.t.bind(this), locale)
    },
    openAttemptPlayback(row) {
      this.detailItemId = null
      this.selectedSubmission = null
      this.playbackRow = row
    },
    openRecitationReview(row) {
      this.recitationReviewRow = learnerRecitationReviewRow(row)
    },
    openSubmissionDetail(item) {
      this.closeAssignmentDetail()
      this.selectedSubmission = item
    },
    openSubmissionForRow(row) {
      const match = (this.learning?.submissions || []).find((item) => Number(item.recipient_id) === Number(row.id))
      if (match) {
        this.openSubmissionDetail(match)
        return
      }
      this.openDetails(row)
    },
    closeSubmission() {
      this.selectedSubmission = null
    },
    assignmentHref(recipientId) {
      const row = this.assignments.find((item) => Number(item.id) === Number(recipientId))
      return row?.href || ''
    },
    submissionPracticeHref(item) {
      if (!item) return ''
      const href = item.practice_href || this.assignmentHref(item.recipient_id) || ''
      return item.review_state === 'approved' ? this.independentPracticeHref(href) : href
    },
    submissionPillClass(item) {
      if (item?.review_state === 'approved') return 'is-approved'
      if (item?.review_state === 'needs_correction') return 'is-correction'
      return 'is-submitted'
    },
    submissionStateLabel(item) {
      if (item?.review_state === 'approved') return this.t('dashboard.learning_status_completed')
      if (item?.review_state === 'needs_correction') return this.t('teacher.status_needs_correction')
      if (item?.review_state === 'reviewed') return this.t('learning.homework_status_reviewed')
      return this.t('dashboard.learning_awaiting_teacher')
    },
    independentPracticeHref(href) {
      if (!href) return ''
      try {
        const url = new URL(href, 'http://localhost')
        url.searchParams.delete('assignment_recipient')
        return `${url.pathname}${url.search}${url.hash}`
      } catch {
        return href
      }
    },
    submissionWhen(value) {
      if (!value) return this.t('teacher.unavailable')
      const date = new Date(value)
      if (Number.isNaN(date.getTime())) return this.t('teacher.unavailable')
      return date.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })
    },
    submissionRangeLabel(item) {
      if (item?.title) return item.title
      const parts = [item?.surah_name, item?.ayah_start, item?.ayah_end].filter((v) => v !== null && v !== undefined && v !== '')
      return parts.length ? parts.join(' · ') : this.t('teacher.unavailable')
    },
    cardToneClass(row) {
      if (this.needsCorrection(row)) return 'is-correction'
      return taskStateCardClass(resolveDisplayTaskState(row))
    },
    deadlineAccentClass(row) {
      const window = dueWindowForRow(row)
      if (window === 'today') return 'is-deadline-today'
      return ''
    },
    dueWindowHeadingLabel(id) {
      const keys = {
        overdue: 'teacher.task_filter_overdue',
        today: 'teacher.due_today',
        upcoming: 'teacher.learner_assignments_due_upcoming',
      }
      return keys[id] ? this.t(keys[id]) : ''
    },
    pillClass(row) {
      const tone = this.cardToneClass(row).replace('is-', '')
      return `is-${tone}`
    },
    compactMetaPrimary(row) {
      return this.taskTypeLabel(row)
    },
    taskTypeLabel(row) {
      return this.homeworkFamilyLabel(row)
    },
    homeworkFamily(row) {
      const assignment = row?.assignment
      if (!assignment) return 'memorisation'
      const type = resolveTeacherTaskType(assignment.kind, assignment.hifz_category, assignment.activity)
      if (type === 'recitation_check' || type === 'tajweed') return 'recitation'
      return 'memorisation'
    },
    homeworkFamilyLabel(row) {
      return this.homeworkFamily(row) === 'recitation'
        ? this.t('dashboard.student_type_recitation')
        : this.t('dashboard.activity_area_hifz')
    },
    homeworkFamilyIcon(row) {
      return this.homeworkFamily(row) === 'recitation' ? 'bi bi-mic' : 'bi bi-journal-bookmark'
    },
    detailPhase(row) {
      if (this.isTeacherApproved(row)) return 'completed'
      if (this.isSubmitted(row)) return 'submitted'
      if (this.needsCorrection(row)) return 'revision'
      return 'todo'
    },
    classFact(row) {
      const className = String(row?.group_name || '').trim()
      const school = String(row?.organisation_name || '').trim()
      if (className && school && className !== school) return { className, school }
      return { className: className || school, school: '' }
    },
    attemptFactLabel(row) {
      return learnerAttemptsFactLabel(row, this.t.bind(this))
    },
    listContextLine(row) {
      const teacher = this.teacherName(row)
      const className = this.classFact(row).className
      if (this.detailPhase(row) === 'submitted') return teacher
      return [teacher, className].filter(Boolean).join(', ')
    },
    submissionAssignmentRow(item) {
      return this.assignments.find((row) => Number(row.id) === Number(item?.recipient_id)) || null
    },
    submissionBanner(item) {
      const row = this.submissionAssignmentRow(item)
      if (!row) {
        return {
          family: 'status',
          icon: 'bi bi-send',
          title: this.submissionStateLabel(item),
          subtitle: item?.teacher_name || '',
        }
      }
      return {
        family: this.homeworkFamily(row),
        icon: this.homeworkFamilyIcon(row),
        title: this.homeworkFamilyLabel(row),
        subtitle: this.submissionStateLabel(item),
      }
    },
    submissionClassName(item) {
      const row = this.submissionAssignmentRow(item)
      return row ? this.classFact(row).className : ''
    },
    teacherName(row) {
      return String(row?.teacher_name || row?.assignment?.teacher_name || '').trim()
    },
    teacherMeta(row) {
      const teacher = this.teacherName(row)
      const group = String(row?.group_name || '').trim()
      const institution = String(row?.organisation_name || '').trim()
      return [teacher, group, institution].filter(Boolean).filter((value, index, list) => list.indexOf(value) === index).join(' · ')
    },
    assignmentStatusRationale(row) {
      if (!row) return ''
      if (this.isSubmitted(row)) {
        if (row?.workflow_state === 'correction_resubmitted') {
          return this.t('teacher.correction_resubmitted')
        }
        return this.t('dashboard.learning_teacher_will_review')
      }
      if (this.needsCorrection(row)) {
        return this.correctionNote(row)
      }
      return ''
    },
    detailAttempts(row) {
      const attempts = Array.isArray(row?.attempts) ? row.attempts : []
      return [...attempts].sort((a, b) => Number(b.n) - Number(a.n))
    },
    attemptKey(attempt) {
      return Number(attempt?.attempt_id) || Number(attempt?.n) || String(attempt?.completed_at || '')
    },
    attemptDate(attempt) {
      return this.displayDate(attempt?.completed_at)
    },
    cardStatusText(row) {
      if (row?.status === 'cancelled') return this.t('teacher.task_state_cancelled')
      if (row?.status === 'reassigned') return this.t('parent.homework_history_reassigned')
      if (this.isSubmitted(row)) return this.t('dashboard.learning_awaiting_teacher')
      if (this.isTeacherApproved(row)) return this.t('dashboard.learning_status_completed')
      const indicator = resolveHomeworkIndicator(row)
      if (indicator === 'reviewed') return this.t('learning.homework_status_reviewed')
      return this.t(homeworkStatusLabelKey(indicator))
    },
    cardMetaTail(row) {
      if (this.isTeacherApproved(row)) {
        const date = this.displayDate(row?.teacher_approved_at || row?.completed_at)
        return date ? { text: date, tone: 'success' } : { text: '', tone: 'neutral' }
      }
      if (this.isSubmitted(row)) {
        const date = this.displayDate(row?.student_submitted_at)
        if (row?.workflow_state === 'correction_resubmitted') {
          return { text: this.t('teacher.correction_resubmitted'), tone: 'submitted' }
        }
        return date ? { text: date, tone: 'neutral' } : { text: '', tone: 'neutral' }
      }
      if (resolveDisplayTaskState(row) !== TASK_STATE.DONE) {
        const due = learnerAssignmentDueMeta(row, {
          t: this.t.bind(this),
          formatDate: (value) => this.displayDate(value),
        })
        if (due.window === 'overdue') {
          const date = this.displayDate(row?.assignment?.due_at)
          return date
            ? { text: `${this.t('teacher.due')} ${date}`, tone: 'danger', window: 'overdue' }
            : { text: '', tone: 'danger', window: 'overdue' }
        }
        const status = this.cardStatusText(row)
        if (due.text && due.text !== status) {
          return { text: due.text, tone: due.tone, window: due.window }
        }
      }
      return { text: '', tone: 'neutral', window: 'none' }
    },
    dueUrgency(row) {
      return formatTaskDueUrgency(row?.assignment?.due_at, {
        done: resolveBaseTaskState(row) === TASK_STATE.DONE,
        t: this.t.bind(this),
      })
    },
    showCardProgress(row) {
      if (this.isTeacherApproved(row) || this.isSubmitted(row)) return false
      const completed = Number(row?.progress?.completed || 0)
      const target = Number(row?.progress?.target || 0)
      if (!target) return false
      if (completed === 0 && row?.status === 'pending') return false
      return Boolean(row?.progress)
    },
    showProgressBar(row) {
      const completed = Number(row?.progress?.completed || 0)
      const target = Number(row?.progress?.target || 0)
      return target > 0 && completed > 0 && completed < target
    },
    isPriorityCard(row, index) {
      if (index !== 0) return false
      if (this.isTeacherApproved(row) || this.isSubmitted(row)) return false
      return this.activeFilter === 'actionable'
    },
    hasInstruction(row) {
      if (this.isTeacherApproved(row) || this.isSubmitted(row)) return false
      return Boolean(this.instructionText(row) || this.instructionVoice(row)?.available || this.recitationDemoVoice(row)?.available)
    },
    instructionText(row) {
      return String(row?.assignment?.feedback || '').trim()
    },
    instructionVoice(row) {
      return row?.assignment?.voice_instructions?.instruction || null
    },
    recitationDemoVoice(row) {
      return row?.assignment?.voice_instructions?.recitation_demo || null
    },
    previousPassageFeedback(row) {
      const feedback = row?.previous_passage_feedback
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
    latestTeacherFeedback(row) {
      const previous = this.previousPassageFeedback(row)
      if (previous) return previous
      const note = this.correctionNote(row)
      if (!note) return null
      return {
        body: note,
        audio: null,
        created_at: row?.completion_evidence?.correction_requested_at || '',
        teacher_name: this.teacherName(row) || '',
      }
    },
    showCorrectionNote(row) {
      const note = this.correctionNote(row)
      if (!note) return false
      const latest = this.latestTeacherFeedback(row)
      return !latest || String(latest.body || '').trim() !== note
    },
    correctionWhen(row) {
      return this.displayDate(row?.completion_evidence?.correction_requested_at)
    },
    correctionNote(row) {
      if (!this.needsCorrection(row)) return ''
      const note = row?.completion_evidence?.correction_note
      if (typeof note === 'string' && note.trim()) return note.trim()
      return this.t('teacher.learner_correction_default')
    },
    archivedCorrectionNotes(row) {
      const reviews = Array.isArray(row?.completion_evidence?.reviews) ? row.completion_evidence.reviews : []
      const notes = reviews
        .filter((item) => item?.kind === 'correction' && String(item?.note || '').trim())
        .map((item) => ({ at: item.at || '', note: String(item.note).trim() }))
      if (this.needsCorrection(row) && notes.length) notes.pop()
      return notes.reverse()
    },
    closeDetails() {
      this.closeTaskThread()
    },
    isCompleted(row) {
      return this.isTeacherApproved(row) || row?.status === 'awaiting_confirmation' || row?.review_state === 'submitted'
    },
    isTeacherApproved(row) {
      return isLearnerTaskApproved(row)
    },
    isSubmitted(row) {
      return isLearnerSubmitted(row)
    },
    needsCorrection(row) {
      return learnerNeedsCorrection(row)
    },
    statusLabel(row) {
      return this.t(homeworkStatusLabelKey(resolveHomeworkIndicator(row)))
    },
    statusIcon(row) {
      if (this.needsCorrection(row)) return 'bi-arrow-counterclockwise'
      if (this.isTeacherApproved(row)) return 'bi-check2-circle'
      return taskStateIcon(resolveDisplayTaskState(row))
    },
    passageSurahTitle(row) {
      const name = String(row?.assignment?.surah_name || '').trim()
      return name || this.rangeLabel(row)
    },
    detailModalTitle(row) {
      const name = String(row?.assignment?.surah_name || '').trim()
      const assignment = row?.assignment
      const from = Number(assignment?.ayah_start || 0)
      const to = Number(assignment?.ayah_end || from)
      if (!name) return this.passageSurahTitle(row)
      if (!from) return name
      const range = from === to ? String(from) : `${from}\u2013${to}`
      return `${name} \u00b7 ${range}`
    },
    detailShowsCompletion(row) {
      if (this.detailPhase(row) !== 'completed' || !this.completionResult(row)) return false
      return Boolean(
        this.completionAiScoreRow(row)
        || this.completionRecordingUrl(row)
        || this.completionLink(row)?.opensMistakeDetails,
      )
    },
    detailIsRich(row) {
      if (!row) return false
      const notes = Array.isArray(row.mushaf_annotations) ? row.mushaf_annotations.length : 0
      if (notes) return true
      if (this.instructionText(row) || this.instructionVoice(row)?.available || this.recitationDemoVoice(row)?.available) return true
      if (this.latestTeacherFeedback(row) || this.correctionNote(row) || this.archivedCorrectionNotes(row).length) return true
      if (this.detailAttempts(row).length) return true
      if (this.detailShowsCompletion(row)) return true
      if (this.detailPhase(row) === 'revision' && this.retryContextVisible(row)) return true
      return false
    },
    showDetailCallout(row) {
      if (!this.detailStatusCallout(row)) return false
      const phase = this.detailPhase(row)
      if (phase === 'completed') return false
      if (phase === 'revision' && this.correctionNote(row)) return false
      return true
    },
    passageRangeSubtitle(row) {
      const assignment = row?.assignment
      if (!assignment) return ''
      const from = Number(assignment.ayah_start || 0)
      const to = Number(assignment.ayah_end || from)
      if (!from) return ''
      if (from === to) return this.t('dashboard.ayah_n', { n: from })
      return this.t('teacher.ayahs_range', { from, to })
    },
    passageLabel(row) {
      const title = this.passageSurahTitle(row)
      const range = this.passageRangeSubtitle(row)
      if (title && range && title !== range) return `${title}, ${range}`
      return title || range
    },
    submissionModalEyebrow(item) {
      const range = this.submissionRangeLabel(item)
      const label = this.submissionStateLabel(item)
      if (range && range !== item?.title) return `${range}, ${label}`
      return label
    },
    detailStatusCallout(row) {
      if (!row) return ''
      const phase = this.detailPhase(row)
      if (phase === 'submitted') {
        return this.assignmentStatusRationale(row) || this.t('dashboard.learning_teacher_will_review')
      }
      if (phase === 'completed' && this.isTeacherApproved(row)) {
        return this.t('dashboard.learning_modal_teacher_reviewed')
      }
      if (phase === 'revision' && this.correctionNote(row)) {
        return this.correctionNote(row)
      }
      if (phase === 'todo' && this.progressLabel(row)) {
        return assignmentCountsScoredChecks(row?.assignment)
          ? this.t('dashboard.learning_modal_help_word_checks')
          : this.t('dashboard.learning_modal_help_practice')
      }
      return ''
    },
    detailStatusCalloutTone(row) {
      const phase = this.detailPhase(row)
      if (phase === 'completed') return 'success'
      if (phase === 'revision') return 'warning'
      if (phase === 'submitted') return 'info'
      return 'neutral'
    },
    rangeLabel(row) {
      const assignment = row?.assignment
      if (!assignment) return ''
      const passage = this.passageLabel(row)
      const custom = String(assignment.title || '').trim()
      if (!custom) return passage
      return !passage || custom === passage ? custom : `${custom} · ${passage}`
    },
    kindLabel(row) {
      return this.taskTypeLabel(row)
    },
    kindIcon(row) {
      return row?.assignment?.kind === 'ai_recite' ? 'bi bi-mic' : 'bi bi-book'
    },
    progressLabel(row) {
      return row?.progress ? learnerAssignmentProgressLabel(row, this.t.bind(this), this.formatterLocale) : ''
    },
    requirementHelp(row) {
      return this.t(assignmentCountsScoredChecks(row?.assignment)
        ? 'teacher.learner_how_recite_works'
        : 'teacher.learner_how_practice_works')
    },
    progressPercent(row) {
      const completed = Number(row?.progress?.completed || 0)
      const target = Math.max(1, Number(row?.progress?.target || 1))
      return Math.max(0, Math.min(100, Math.round((completed / target) * 100)))
    },
    unreadTeacherMessages(row) {
      return (row?.messages || []).filter((message) => message.sender === 'teacher' && message.unread).length
    },
    taskFeedbackItems(row) {
      const id = Number(row?.id)
      if (!Number.isFinite(id)) return []
      return this.feedbackInboxMerged.filter((item) => Number(item.recipient_id) === id)
    },
    taskFeedbackUnread(row) {
      return this.taskFeedbackItems(row).filter((item) => item.unread).length
    },
    taskHasFeedback(row) {
      if (this.taskFeedbackItems(row).length > 0) return true
      return Boolean(this.completionLink(row)?.opensFeedback)
    },
    taskFeedbackAriaLabel(row) {
      const unread = this.taskFeedbackUnread(row)
      const base = this.t('teacher.learner_view_feedback')
      return unread ? `${base} · ${this.t('teacher.unread')} (${unread})` : base
    },
    openTaskFeedback(row) {
      const items = this.taskFeedbackItems(row)
      if (items.length) {
        this.expandTaskCard(row.id)
        this.openFeedbackFromPanel(items[0])
        return
      }
      this.openDetails(row)
    },
    chatTooltip(row) {
      const unread = this.taskThreadUnread(row)
      const base = this.t('teacher.learner_message_task_tooltip')
      return unread ? `${base} · ${this.t('teacher.unread')} (${unread})` : base
    },
    chatAriaLabel(row) {
      const unread = this.taskThreadUnread(row)
      const base = `${this.t('teacher.learner_message_task_tooltip')}: ${this.rangeLabel(row)}`
      return unread ? `${base}. ${this.t('teacher.unread')} (${unread})` : base
    },
    messageWhen(message) {
      return this.displayDate(message?.created_at)
    },
    canConfirm(row) {
      return Number(row?.progress?.activity_count || 0) >= Number(row?.progress?.target || 1)
    },
    showSecondaryDetailsAction(row) {
      const primary = this.primaryAction(row)
      if (!primary) return true
      return primary.emit !== 'details'
    },
    onPrimaryAction(row) {
      const action = this.primaryAction(row)
      if (!action) return
      if (action.emit === 'details') {
        if (this.isTeacherApproved(row) && this.taskHasFeedback(row)) {
          this.openAssignmentDetail(row)
          return
        }
        this.openSubmissionForRow(row)
        return
      }
      if (action.emit === 'complete') {
        this.$emit('complete', row)
        return
      }
      this.$emit('start', row)
    },
    taskFeedbackPreview(row) {
      const items = this.taskFeedbackItems(row)
      const body = items[0]?.preview || items[0]?.body || row?.completion_evidence?.teacher_note || ''
      const text = String(body || '').trim()
      if (!text) return ''
      return text.length > 120 ? `${text.slice(0, 117)}…` : text
    },
    rowNeedsAttention(row) {
      const due = this.cardMetaTail(row)
      const window = dueWindowForRow(row)
      const urgentWindow = window === 'overdue' || window === 'today'
      return due.tone === 'danger' || due.tone === 'warning' || due.tone === 'warn' || urgentWindow
        || this.taskFeedbackUnread(row) > 0 || this.taskThreadUnread(row) > 0
    },
    showInlineRowStatus(row) {
      return true
    },
    primaryAction(row) {
      if (['cancelled', 'reassigned'].includes(row?.status)) return null
      if (row?.teacher_access === false && !this.isTeacherApproved(row) && !this.isSubmitted(row)) return null
      if (this.isTeacherApproved(row)) {
        if (this.taskHasFeedback(row)) {
          return { label: this.t('teacher.learner_view_feedback'), icon: 'bi-chat-square-text', emit: 'details' }
        }
        if (!row?.href) return null
        return {
          label: this.t('dashboard.learning_practise_again'),
          icon: 'bi-arrow-counterclockwise',
          href: this.independentPracticeHref(row.href),
        }
      }
      if (this.isSubmitted(row)) {
        return { label: this.t('teacher.view_submission'), icon: 'bi-file-earmark-text', emit: 'details' }
      }
      if (this.needsCorrection(row)) {
        if (this.canConfirm(row)) {
          return { label: this.t('teacher.resubmit_correction'), icon: 'bi-send-check', emit: 'complete' }
        }
        const label = this.actionLabel(row)
        return { label, icon: this.actionIcon(row), emit: 'start' }
      }
      if (this.canConfirm(row) && !this.isSubmitted(row)) {
        return { label: this.t('teacher.learner_submit_homework'), icon: 'bi-send', emit: 'complete' }
      }
      const label = this.actionLabel(row)
      return { label, icon: this.actionIcon(row), emit: 'start' }
    },
    instructionPreview(row) {
      const text = this.instructionText(row)
      if (!text) return ''
      return text.length > 140 ? `${text.slice(0, 137)}…` : text
    },
    assignmentSessionSettings(row) {
      const settings = row?.assignment?.session_settings
      return settings && typeof settings === 'object' ? settings : {}
    },
    listenActionHref(row) {
      const href = row?.listen_href
      return typeof href === 'string' && href.trim() ? href : ''
    },
    recommendedReciterLine(row) {
      const settings = this.assignmentSessionSettings(row)
      const label = settings.reciter_label || settings.reciter
      if (!label) return ''
      if (settings.reciter && !settings.reciter_label && /^ar\./.test(settings.reciter)) {
        return this.t('teacher.assignment_reciter_unavailable')
      }
      return label
    },
    recommendedListeningLine(row) {
      const settings = this.assignmentSessionSettings(row)
      const parts = []
      if (settings.speed) parts.push(this.t('teacher.assignment_listening_speed_line', { speed: settings.speed }))
      if (settings.repetitions) {
        parts.push(this.t('teacher.assignment_listening_reps_line', { n: settings.repetitions }))
      }
      return parts.join(' · ')
    },
    dueLabel(row) {
      const value = this.dueValue(row)
      return value ? `${this.t('teacher.due')}: ${value}` : ''
    },
    dueValue(row) {
      return this.displayDate(row?.assignment?.due_at)
    },
    completedWhen(row) {
      const date = this.displayDate(row?.teacher_approved_at || row?.completed_at)
      return date ? this.t('teacher.learner_assignments_completed_at', { date }) : ''
    },
    metaLine(row) {
      const parts = [this.taskTypeLabel(row), this.progressLabel(row)].filter(Boolean)
      const tail = this.cardMetaTail(row)
      if (tail.text) parts.push(tail.text)
      return parts.join(' · ')
    },
    actionLabel(row) {
      if (this.isTeacherApproved(row)) return this.t('teacher.practice_again')
      if (this.needsCorrection(row)) return this.t('teacher.practise_correction')
      if (row?.progress?.resume_available || row?.status === 'in_progress' || row?.started_at) {
        return this.t('common.continue')
      }
      return this.t('teacher.start')
    },
    actionIcon(row) {
      return this.actionLabel(row) === this.t('common.continue') ? 'bi-play-circle' : 'bi-play'
    },
  },
}
</script>
