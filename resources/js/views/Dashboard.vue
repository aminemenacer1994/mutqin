<template>
  <main id="mainContent" class="user-dashboard learner-workspace teacher-dashboard" :class="{ 'is-individual-experience': !studentPlatform }" data-platform-shell="student" :style="{ '--learner-header-height': `${learnerHeaderHeight}px` }" tabindex="-1">
    <div class="container user-dashboard__shell teacher-dashboard__shell">
      <TeacherWorkspaceSkeleton v-if="loading && !data" variant="learner-home" label-key="dashboard.loading" />

      <NetworkFallback
        v-else-if="error && !data"
        class="user-dashboard__error"
        page
        :kind="failureKind"
        :auto-retry-on-reconnect="false"
        home-href="/"
        @retry="reload(true)"
      />

      <NetworkFallback
        v-else-if="!data"
        class="user-dashboard__error"
        page
        kind="failure"
        :title="t('common.status.shellLoadFailedTitle')"
        :description="t('common.status.shellLoadFailedDesc')"
        home-href="/"
        @retry="reload(true)"
      />

      <template v-else>
        <div class="teacher-dashboard__layout" :class="{ 'is-individual-experience': !studentPlatform }">
          <TeacherNav
            variant="desktop"
            :items="studentNavItems"
            :badges="navBadges"
            :active-view="studentPane"
            :show-account="studentPlatform"
            :logout-url="auth.logout_url || ''"
            :csrf-token="auth.csrf_token || ''"
            nav-label-key="dashboard.jump_label"
            settings-label-key="dashboard.jump_profile"
            style="--dash-delay: 40ms"
            @select="openStudentNav"
          />
        <div class="teacher-dashboard__main dash-reveal" data-mobile-ptr-root style="--dash-delay: 80ms">

        <div v-show="studentPane === 'home'" class="dash-pane dash-home-pane teacher-view-stage">
        <header id="dash-home" class="teacher-hero learner-home__header" tabindex="-1">
          <div class="teacher-hero__row">
          <div class="teacher-hero__copy">
            <h1 class="teacher-hero__title">{{ greetingText }}</h1>
            <p v-if="homeWelcomeContext" class="teacher-meta">{{ homeWelcomeContext }}</p>
          </div>
          </div>
        </header>

        <p v-if="assignmentCompletionMessage" class="alert alert-success" role="status" aria-live="polite"><i class="bi bi-check2-circle" aria-hidden="true"></i>{{ assignmentCompletionMessage }}</p>

        <ConnectPrompt
          v-if="showLearnerConnectPrompt"
          storage-key="mutqin_connect_prompt_learner"
          :title="t('ui.connections_connect_title')"
          :body="t('ui.connections_prompt_learner')"
          :status="learnerConnectionStatus"
          :href="learnerConnectSettingsHref"
          :action-label="t('ui.connections_settings_manage')"
        />

        <div class="learner-home__stack">
          <section
            v-if="showHomeNextAction"
            class="learner-home__next-action"
            data-testid="dashboard-home-next-action"
            data-sandbox-tour="student-assignments"
            :aria-labelledby="homeNextActionTitleId"
          >
            <p :id="homeNextActionTitleId" class="learner-home__next-action-eyebrow">{{ t('dashboard.home_next_action') }}</p>
            <div
              class="learner-home__next-action-body"
              :class="{ 'learner-home__next-action-body--feedback': homeNextAction.kind === 'feedback' }"
            >
              <div class="learner-home__task-head">
                <span class="learner-home__task-icon" aria-hidden="true">
                  <i
                    class="bi"
                    :class="homeNextAction.kind === 'feedback' ? 'bi-chat-left-text' : (homeNextAction.row.assignment?.kind === 'ai_recite' ? 'bi-mic' : 'bi-book')"
                  ></i>
                </span>
                <div class="learner-home__task-copy">
                  <h2>
                    {{
                      homeNextAction.kind === 'feedback'
                        ? homeAttentionFeedbackTitle(homeNextAction.row)
                        : assignmentRangeLabel(homeNextAction.row)
                    }}
                  </h2>
                  <p v-if="homeNextAction.kind === 'assignment'">{{ assignmentNextActionMeta(homeNextAction.row) }}</p>
                  <p v-else class="learner-home__feedback-preview">{{ homeAttentionFeedbackPreview(homeNextAction.row) }}</p>
                </div>
                <span
                  class="teacher-badge learner-home__status"
                  :class="homeNextAction.kind === 'feedback' ? 'is-info' : `is-${assignmentTone(homeNextAction.row)}`"
                >
                  {{ homeNextAction.kind === 'feedback' ? t('teacher.unread') : assignmentStatusLabel(homeNextAction.row) }}
                </span>
              </div>
              <p
                v-if="homeNextAction.kind === 'assignment' && assignmentDue(homeNextAction.row).text"
                class="learner-home__due"
                :class="`is-${assignmentDue(homeNextAction.row).tone}`"
              >
                <i class="bi bi-calendar3" aria-hidden="true"></i>{{ assignmentDue(homeNextAction.row).text }}
              </p>
              <time
                v-else-if="homeNextAction.kind === 'feedback' && homeNextAction.row.created_at"
                class="teacher-meta"
                :datetime="homeNextAction.row.created_at"
              >{{ formatLearnerFeedbackWhen(homeNextAction.row.created_at) }}</time>
              <button
                v-if="homeNextAction.kind === 'assignment'"
                type="button"
                class="btn dash-btn dash-btn--primary learner-home__next-action-cta btn-primary"
                :disabled="Boolean(assignmentSavingId)"
                @click="taskReadyToSubmit(homeNextAction.row) ? promptSupportAssignmentCompletion(homeNextAction.row) : startSupportAssignment(homeNextAction.row)"
              >
                <i class="bi" :class="assignmentActionIcon(homeNextAction.row)" aria-hidden="true"></i>
                {{
                  assignmentSavingId === homeNextAction.row.id
                    ? t('teacher.loading')
                    : assignmentActionLabel(homeNextAction.row)
                }}
              </button>
              <button
                v-else
                type="button"
                class="btn dash-btn dash-btn--primary learner-home__next-action-cta btn-primary"
                @click="openHomeFeedback"
              >
                {{ t('dashboard.home_open_feedback') }}
              </button>
            </div>
          </section>

          <StudentContinueCard
            v-if="showHomeContinue && primaryContinueAction"
            :action="primaryContinueAction"
            :data-kind="primaryContinueAction.kind"
            data-testid="dashboard-primary-continue"
            data-sandbox-tour="student-practice"
          />

          <section
            v-if="!studentPlatform"
            class="teacher-pane learner-home__start-learning"
            data-testid="individual-home-start"
            :aria-labelledby="individualStartLearningHeadingId"
          >
            <header class="teacher-pane__head learner-home__section-head">
              <div class="teacher-pane__titles">
                <h2 :id="individualStartLearningHeadingId" class="teacher-pane__title">{{ t('dashboard.individual_home.start_learning') }}</h2>
              </div>
            </header>
            <div class="teacher-pane__body learner-home__start-grid">
              <a
                v-for="tool in individualHomeStartTools"
                :key="tool.key"
                class="learner-home__start-card"
                :data-tool="tool.key"
                :href="tool.href"
              >
                <span class="learner-home__start-step" aria-hidden="true">{{ tool.step }}</span>
                <span class="learner-home__task-icon" aria-hidden="true"><i class="bi" :class="tool.icon"></i></span>
                <span class="learner-home__start-copy">
                  <strong>{{ tool.label }}</strong>
                </span>
                <i class="bi bi-chevron-right learner-home__start-chevron" aria-hidden="true"></i>
              </a>
            </div>
          </section>

          <section
            v-if="!studentPlatform"
            class="teacher-pane learner-home__progress-summary"
            data-testid="individual-home-progress"
            :aria-labelledby="individualHomeProgressHeadingId"
          >
            <header class="teacher-pane__head learner-home__section-head">
              <div class="teacher-pane__titles">
                <h2 :id="individualHomeProgressHeadingId" class="teacher-pane__title">{{ t('dashboard.individual_home.my_progress') }}</h2>
              </div>
              <button type="button" class="btn btn-link dash-text-link" @click="openDashPane({ pane: 'progress' })">
                {{ t('dashboard.individual_home.view_progress') }}
              </button>
            </header>
            <div class="teacher-pane__body individual-progress__stats individual-progress__stats--three">
              <article class="individual-progress__stat individual-progress__stat--compact is-accent">
                <p class="individual-progress__stat-value">{{ individualHomeSummary.memorised }}</p>
                <p class="individual-progress__stat-label">{{ t('dashboard.individual_progress.ayahs_memorised') }}</p>
              </article>
              <article class="individual-progress__stat individual-progress__stat--compact is-success">
                <p class="individual-progress__stat-value">{{ individualHomeSummary.revised }}</p>
                <p class="individual-progress__stat-label">{{ t('dashboard.individual_progress.ayahs_revised') }}</p>
              </article>
              <article class="individual-progress__stat individual-progress__stat--compact is-warning">
                <p class="individual-progress__stat-value" :class="{ 'is-word': String(individualHomeSummary.lastActivity).length > 6 }">{{ individualHomeSummary.lastActivity }}</p>
                <p class="individual-progress__stat-label">{{ t('dashboard.individual_home.last_activity') }}</p>
              </article>
            </div>
          </section>

          <LearnerDailyChecklist
            v-if="showHomeDailyChecklist"
            :assignments="supportAssignments"
            :plan="homePlan"
            :time-zone="viewerTimeZone"
            :exclude-assignment-ids="homeNextAction?.kind === 'assignment' ? [homeNextAction.row.id] : []"
            :disabled-id="assignmentSavingId"
            data-sandbox-tour="student-daily-checklist"
            @open-assignment="onDailyChecklistOpen"
            @view-all="openDashPane({ pane: 'learning' })"
          />

          <section
            v-if="showHomeAttentionSection"
            class="teacher-pane learner-home__today"
            aria-labelledby="learner-home-today"
          >
            <header class="teacher-pane__head learner-home__section-head">
              <div class="teacher-pane__titles">
                <h2 id="learner-home-today" class="teacher-pane__title">{{ t('dashboard.home_attention') }}</h2>
              </div>
              <button type="button" class="btn btn-link dash-text-link" @click="openDashPane({ pane: 'learning' })">{{ t('dashboard.home_all_tasks') }}</button>
            </header>
            <div class="teacher-pane__body">
              <div v-if="supportLoading && !support" class="teacher-skeletons teacher-skeletons--inline" role="status" :aria-label="t('teacher.loading')"><div class="teacher-skeleton"></div><div class="teacher-skeleton"></div></div>
              <TeacherEmpty
                v-else-if="supportError"
                variant="error"
                :message="supportError"
                :action-label="t('common.retry')"
                @action="loadLearnerSupport"
              />
              <template v-else>
                <div
                  v-for="item in homeMoreAttentionRows"
                  :key="item.key"
                  class="learner-home__priority"
                  :class="{ 'learner-home__priority--feedback': item.kind === 'feedback' }"
                  :data-assignment-id="item.kind === 'assignment' ? item.row.id : undefined"
                >
                  <div class="learner-home__task-head">
                    <span class="learner-home__task-icon" aria-hidden="true">
                      <i class="bi" :class="item.kind === 'feedback' ? 'bi-chat-left-text' : (item.row.assignment?.kind === 'ai_recite' ? 'bi-mic' : 'bi-book')"></i>
                    </span>
                    <div class="learner-home__task-copy">
                      <h3>{{ item.kind === 'feedback' ? homeAttentionFeedbackTitle(item.row) : assignmentRangeLabel(item.row) }}</h3>
                      <p v-if="item.kind === 'assignment'">{{ assignmentNextActionMeta(item.row) }}</p>
                      <p v-else class="learner-home__feedback-preview">{{ homeAttentionFeedbackPreview(item.row) }}</p>
                    </div>
                    <span class="teacher-badge learner-home__status" :class="item.kind === 'feedback' ? 'is-info' : `is-${assignmentTone(item.row)}`">
                      {{ item.kind === 'feedback' ? t('teacher.unread') : assignmentStatusLabel(item.row) }}
                    </span>
                  </div>
                  <div class="learner-home__task-footer">
                    <span
                      v-if="item.kind === 'assignment' && assignmentDue(item.row).text"
                      class="learner-home__due"
                      :class="`is-${assignmentDue(item.row).tone}`"
                    ><i class="bi bi-calendar3" aria-hidden="true"></i>{{ assignmentDue(item.row).text }}</span>
                    <time v-else-if="item.kind === 'feedback' && item.row.created_at" :datetime="item.row.created_at">{{ formatLearnerFeedbackWhen(item.row.created_at) }}</time>
                    <button
                      v-if="item.kind === 'assignment'"
                      type="button"
                      class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm"
                      :disabled="Boolean(assignmentSavingId)"
                      @click="taskReadyToSubmit(item.row) ? promptSupportAssignmentCompletion(item.row) : startSupportAssignment(item.row)"
                    >
                      <i class="bi" :class="assignmentActionIcon(item.row)" aria-hidden="true"></i>
                      {{ assignmentSavingId === item.row.id ? t('teacher.loading') : assignmentActionLabel(item.row) }}
                    </button>
                    <button v-else type="button" class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" @click="openHomeFeedback">
                      {{ t('dashboard.home_open_feedback') }}
                    </button>
                  </div>
                </div>
              </template>
            </div>
          </section>

          <p
            v-else-if="showHomeNoAssignmentsNote"
            class="teacher-meta learner-home__no-assignments"
          >{{ t('dashboard.home_no_assignments_yet') }}</p>

          <section v-if="homeUpcomingTasks.length" class="teacher-pane learner-home__upcoming" aria-labelledby="home-upcoming-title">
            <header class="teacher-pane__head learner-home__section-head">
              <h2 id="home-upcoming-title" class="teacher-pane__title">{{ t('dashboard.home_upcoming') }}</h2>
              <button type="button" class="btn btn-link dash-text-link" @click="openDashPane({ pane: 'learning' })">{{ t('dashboard.home_all_tasks') }}</button>
            </header>
            <div class="teacher-pane__body">
              <button
                v-for="task in homeUpcomingTasks"
                :key="`upcoming-${task.id}`"
                type="button"
                class="learner-home__revision-row learner-home__revision-row--link"
                :data-assignment-id="task.id"
                :disabled="assignmentSavingId === task.id"
                @click="taskReadyToSubmit(task) ? promptSupportAssignmentCompletion(task) : startSupportAssignment(task)"
              >
                <span class="learner-home__revision-main">
                  <strong class="learner-home__revision-title">{{ assignmentRangeLabel(task) }}</strong>
                  <span class="learner-home__revision-meta">
                    <span class="learner-teacher__family" :class="`is-${homeAssignmentFamily(task)}`">
                      {{ homeAssignmentFamilyLabel(task) }}
                    </span>
                    <span v-if="assignmentTeacherLabel(task)" class="learner-home__revision-teacher">{{ assignmentTeacherLabel(task) }}</span>
                    <span v-if="homeAssignmentStageLabel(task)" class="learner-home__revision-stage">{{ homeAssignmentStageLabel(task) }}</span>
                  </span>
                </span>
                <span
                  v-if="assignmentDue(task).text"
                  class="learner-home__due"
                  :class="assignmentDue(task).tone ? `is-${assignmentDue(task).tone}` : ''"
                >{{ assignmentDue(task).text }}</span>
                <span class="teacher-badge learner-home__status" :class="`is-${assignmentTone(task)}`">{{ assignmentStatusLabel(task) }}</span>
                <i class="bi bi-chevron-right learner-home__revision-chevron" aria-hidden="true"></i>
              </button>
            </div>
          </section>

          <section v-if="secondaryRevisionAction" class="teacher-pane learner-home__needs-revision" aria-labelledby="home-revision-title">
            <header class="teacher-pane__head learner-home__section-head">
              <div>
                <h2 id="home-revision-title" class="teacher-pane__title">{{ t('dashboard.home_needs_revision') }}</h2>
              </div>
            </header>
            <div class="teacher-pane__body">
              <div class="learner-home__revision-row learner-home__needs-revision-row">
                <div class="learner-home__revision-main">
                  <strong class="learner-home__revision-title">{{ secondaryRevisionAction.title }}</strong>
                </div>
                <a class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm" :href="secondaryRevisionAction.href">{{ t('dashboard.review_now') }}</a>
              </div>
            </div>
          </section>

          <LearnerStudentNotifications
            v-if="studentPlatform"
            ref="homeStudentNotifications"
            hide-when-empty
            :compact="!homeNotificationsExpanded"
            :limit="3"
            @expand="homeNotificationsExpanded = true"
            @open="openStudentNotice"
            @unread-change="studentNoticeUnread = $event"
            @changed="onStudentNotificationsChanged('home')"
          />

        </div>
        </div>

        <div v-if="studentPlatform" v-show="studentPane === 'learning'" id="dash-welcome-heading" class="dash-pane teacher-view-stage" tabindex="-1">
        <TeacherPageHeader
          :title="t('dashboard.jump_learning')"
          :subtitle="t('dashboard.learning_page_hint')"
        />
        <div v-show="learningSection === 'homework'">
        <LearnerTeacherSection
          ref="learnerTeacherSection"
          v-if="showLearnerTeacherSection"
          :support="support"
          :loading="supportLoading && !support"
          :aria-busy="supportLoading ? 'true' : 'false'"
          :error="supportError"
          :saving-id="assignmentSavingId"
          :completion-message="assignmentCompletionMessage"
          :failed-item="assignmentFailedItem"
          :student-first-name="learnerFirstName"
          :on-send-note="sendSupportNote"
          @open-message="openCircleTeacherMessage"
          @start="startSupportAssignment"
          @complete="promptSupportAssignmentCompletion"
          @self-assess="openPostSubmissionAssessment"
          @view-completed="showCompletedAssignments"
          @dismiss-completion="dismissAssignmentCompletion"
          @support-thread-update="patchLearnerSupportThread"
          @open-progress="openStudentNav('progress')"
        >
          <template #learning-plan>
            <LearnerMyLearningPlan
              v-for="plan in learnerPlans"
              :key="plan?.id || 'current-plan'"
              :plan="plan"
              :assignments="support?.assignments || []"
              @continue="startSupportAssignment"
            />
          </template>
        </LearnerTeacherSection>
        <TeacherEmpty v-else inline class="dash-pane__empty" :message="t('dashboard.jump_learning_empty')" />
        </div>
        </div>

        <div v-if="!studentPlatform" v-show="studentPane === 'progress'" id="individual-progress-page" class="dash-pane teacher-view-stage" data-testid="individual-progress" tabindex="-1">
          <IndividualProgressPage
            ref="individualProgress"
            :pricing-url="auth.pricing_url || ''"
            :refresh-token="individualProgressTick"
            :initial-tab="individualProgressSection"
            @open-attempt="openSessionAnalysis('attempt', { id: $event })"
          />
        </div>

        <div v-if="studentPlatform" v-show="studentPane === 'progress'" class="dash-pane teacher-view-stage">
        <TeacherPageHeader
          :title="t('dashboard.jump_progress')"
          :subtitle="t('dashboard.nav_progress_hint')"
        />
        <header class="student-progress student-progress__chrome" data-testid="student-progress-hub">
          <nav class="nav nav-tabs teacher-tabs teacher-tabs--scroll student-progress__tabs" role="tablist" :aria-label="t('dashboard.progress_sections_label')">
            <button
              v-for="section in progressSections"
              :key="section.id"
              type="button"
              role="tab"
              class="nav-link teacher-tabs__tab"
              :class="{ 'is-active': progressActiveSection === section.id }"
              :id="`tab-${section.id}`"
              :aria-controls="section.id"
              :aria-selected="progressActiveSection === section.id"
              :tabindex="progressActiveSection === section.id ? 0 : -1"
              @click="selectProgressSection(section.id)"
              @keydown="onProgressTabKeydown($event, section.id)"
            >{{ section.label }}</button>
          </nav>
          <div class="student-progress__toolbar">
            <p class="student-progress__filter-hint">{{ t('dashboard.progress_window_filter_hint') }}</p>
            <div class="dash-range-toggle student-progress__window" role="group" :aria-label="t('dashboard.progress_window_label')">
              <button
                type="button"
                class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm"
                :class="{ 'is-active': progressWindow === 'week' }"
                :aria-pressed="progressWindow === 'week' ? 'true' : 'false'"
                @click="setProgressWindow('week')"
              >{{ t('dashboard.progress_week') }}</button>
              <button
                type="button"
                class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm"
                :class="{ 'is-active': progressWindow === 'month' }"
                :aria-pressed="progressWindow === 'month' ? 'true' : 'false'"
                @click="setProgressWindow('month')"
              >{{ t('dashboard.progress_month') }}</button>
              <button
                type="button"
                class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm"
                :class="{ 'is-active': progressWindow === 'custom' }"
                :aria-pressed="progressWindow === 'custom' ? 'true' : 'false'"
                @click="setProgressWindow('custom')"
              >{{ t('dashboard.progress_custom') }}</button>
            </div>
            <form
              v-if="progressWindow === 'custom'"
              class="student-progress__custom-range"
              :aria-label="t('dashboard.progress_custom_range_label')"
              @submit.prevent="applyProgressCustomRange"
            >
              <label>
                <span>{{ t('dashboard.progress_custom_from') }}</span>
                <input v-model="progressCustomFrom" class="form-control" type="date" required :max="progressCustomTo && progressCustomTo < progressToday ? progressCustomTo : progressToday">
              </label>
              <label>
                <span>{{ t('dashboard.progress_custom_to') }}</span>
                <input v-model="progressCustomTo" class="form-control" type="date" required :min="progressCustomFrom || undefined" :max="progressToday">
              </label>
              <button
                type="submit"
                class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm"
                :disabled="!progressCustomRangeValid || progressSnapshotLoading"
              >{{ t('dashboard.progress_custom_apply') }}</button>
            </form>
          </div>
        </header>
        <section
          v-show="progressActiveSection === 'dash-progress'"
          id="dash-progress"
          tabindex="-1"
          class="dash-section dash-section--flat dash-learning"
          aria-labelledby="dash-learning-heading"
        >
          <div class="dash-section__head dash-section__head--compact">
            <div class="dash-section__title">
              <span class="dash-section__icon dash-section__icon--activity" aria-hidden="true">
                <i class="bi bi-journal-bookmark" aria-hidden="true"></i>
              </span>
              <span class="dash-section__title-copy">
                <h2 id="dash-learning-heading">{{ t('dashboard.learning_title') }}</h2>
                <p class="dash-section__hint">{{ t('dashboard.progress_overview_hint') }} {{ progressOverviewPeriodLabel }}.</p>
              </span>
            </div>
          </div>
          <div id="dash-learning-body" class="dash-section__body dash-learning__body student-progress__overview">
            <p class="student-progress__lead">{{ progressOverviewLead }}</p>
            <section
              v-if="progressWeeklyLearningSummary"
              class="student-progress__weekly"
              data-testid="student-weekly-learning-summary"
              :aria-labelledby="progressWeeklySummaryHeadingId"
            >
              <div class="student-progress__weekly-head">
                <h3 :id="progressWeeklySummaryHeadingId" class="student-progress__subhead">{{ t('dashboard.progress_weekly_title') }}</h3>
                <p class="teacher-meta">{{ progressWeeklyLearningSummary.periodLabel }}</p>
              </div>
              <WorkspaceMetricGrid
                class="student-progress__weekly-stats"
                :cards="progressWeeklyLearningSummary.rows"
              />
              <p class="student-progress__hint student-progress__weekly-foot">{{ progressWeeklyLearningSummary.compareLine }}</p>
              <p class="teacher-meta student-progress__weekly-foot">{{ progressWeeklyLearningSummary.noteLine }}</p>
            </section>
            <TeacherKpiGrid :cards="progressOverviewStatCards" selectable @select="key => onProgressOverviewMetric(progressOverviewStatCards.find(card => card.key === key))" />
            <p v-if="progressOverviewNextStep" class="student-progress__next">
              <a
                v-if="progressOverviewNextStep.href"
                class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm"
                :href="progressOverviewNextStep.href"
              >{{ progressOverviewNextStep.label }}</a>
              <button
                v-else-if="progressOverviewNextStep.pane"
                type="button"
                class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm"
                @click="openStudentNav(progressOverviewNextStep.pane)"
              >{{ progressOverviewNextStep.label }}</button>
            </p>

            <div class="dash-analytics-entries" data-testid="basic-analytics-entry">
              <button
                type="button"
                class="dash-advanced-analytics__cta dash-basic-analytics__cta"
                @click="openBasicAnalytics"
              >
                <span class="dash-advanced-analytics__icon" aria-hidden="true">
                  <i class="bi bi-clipboard-data" aria-hidden="true"></i>
                </span>
                <span class="dash-advanced-analytics__copy">
                  <strong>{{ t('dashboard.basic_analytics.entry_cta') }}</strong>
                  <span class="teacher-meta dash-advanced-analytics__hint">{{ t('dashboard.basic_analytics.entry_hint') }}</span>
                </span>
                <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
              </button>

              <div
                class="dash-advanced-analytics"
                data-testid="advanced-analytics-entry"
              >
                <button
                  type="button"
                  class="dash-advanced-analytics__cta"
                  @click="openAdvancedAnalytics"
                >
                  <span class="dash-advanced-analytics__icon" aria-hidden="true">
                    <i class="bi bi-bar-chart-line" aria-hidden="true"></i>
                  </span>
                  <span class="dash-advanced-analytics__copy">
                    <strong>{{ canUseAdvancedAnalytics ? t('dashboard.advanced_analytics.entry_cta') : t('dashboard.advanced_analytics.upgrade_title') }}</strong>
                    <span class="teacher-meta dash-advanced-analytics__hint">{{ canUseAdvancedAnalytics ? t('dashboard.advanced_analytics.entry_hint') : t('dashboard.advanced_analytics.upgrade_hint') }}</span>
                  </span>
                  <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                </button>
              </div>
            </div>

            <section class="student-progress__panel" :aria-label="t('dashboard.progress_assignments_title')">
              <h3 class="student-progress__subhead">{{ t('dashboard.progress_assignments_title') }}</h3>
              <TeacherWorkspaceSkeleton v-if="!progressSnapshot && !progressSnapshotError" variant="metrics" label-key="dashboard.progress_loading" />
              <p v-else-if="progressSnapshotError" class="dash-section__hint" role="alert">
                {{ t('dashboard.progress_error') }}
                <button type="button" class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" @click="reloadProgressSnapshot()">{{ t('dashboard.retry') }}</button>
              </p>
              <p v-else-if="progressAssignmentsEmpty" class="dash-section__hint">{{ t('dashboard.progress_assignments_empty') }}</p>
              <template v-else>
                <WorkspaceMetricGrid class="student-progress__stats" :cards="progressAssignmentCards" />
                <p v-if="progressAssignmentRate" class="student-progress__hint">{{ progressAssignmentRate }}</p>
              </template>
            </section>

            <section
              v-if="progressPerformance"
              class="student-progress__panel student-progress__performance"
              data-testid="student-performance-overview"
              :aria-label="t('dashboard.progress_performance_title')"
            >
              <h3 class="student-progress__subhead">{{ t('dashboard.progress_performance_title') }}</h3>
              <p class="student-progress__lead">{{ progressPerformanceCompareLine }}</p>
              <p v-if="progressPerformanceWordingDelta" class="student-progress__hint">{{ progressPerformanceWordingDelta }}</p>
              <p v-if="progressPerformanceRecallLine" class="student-progress__hint">{{ progressPerformanceRecallLine }}</p>
              <p v-if="progressPerformanceAssessmentLine" class="student-progress__hint">{{ progressPerformanceAssessmentLine }}</p>
              <p v-if="progressPerformanceSupplementaryLine" class="student-progress__hint">{{ progressPerformanceSupplementaryLine }}</p>
              <WorkspaceMetricGrid
                class="student-progress__stats"
                :cards="progressPerformanceCards.map(card => ({ ...card, hint: card.empty ? '' : card.hint }))"
              />

              <section
                v-if="progressPerformanceTargets.length"
                class="student-progress__performance-focus"
                :aria-label="t('dashboard.progress_performance_targets')"
              >
                <h4 class="student-progress__subhead">{{ t('dashboard.progress_performance_targets') }}</h4>
                <ul class="teacher-mini-list" role="list">
                  <li v-for="row in progressPerformanceTargets" :key="row.key" role="listitem">
                    <strong>{{ row.label }}</strong>
                    <span class="teacher-kicker">{{ row.kind === 'plan' ? t('dashboard.progress_performance_target_plan') : t('dashboard.progress_performance_target_revision') }}</span>
                  </li>
                </ul>
              </section>

              <section
                v-if="progressPerformanceNeedsPractice.length"
                class="student-progress__performance-focus"
                :aria-label="t('dashboard.progress_performance_needs_practice')"
              >
                <h4 class="student-progress__subhead">{{ t('dashboard.progress_performance_needs_practice') }}</h4>
                <ul class="teacher-mini-list" role="list">
                  <li v-for="row in progressPerformanceNeedsPractice" :key="row.key" role="listitem">
                    <strong>{{ row.label }}</strong>
                    <span class="teacher-kicker">{{ progressNeedsPracticeKindLabel(row.kind) }}</span>
                  </li>
                </ul>
              </section>

              <details class="student-progress__details">
                <summary>{{ t('dashboard.progress_performance_tracks') }}</summary>
                <ul class="teacher-mini-list student-progress__track-list" role="list">
                  <li v-for="row in progressPerformanceTracks" :key="row.key" role="listitem">
                    <strong>{{ row.label }}</strong>
                    <span>{{ row.value }}</span>
                    <span v-if="row.percent != null">{{ t('dashboard.progress_assignments_rate', { n: row.percent }) }}</span>
                  </li>
                </ul>
              </details>

              <details v-if="progressPerformanceTrendBars.length" class="student-progress__details">
                <summary>{{ t('dashboard.progress_performance_trend') }}</summary>
                <ParentSimpleBarChart
                  :bars="progressPerformanceTrendBars"
                  :aria-label="t('dashboard.progress_performance_trend')"
                />
              </details>

              <details class="student-progress__details">
                <summary>{{ t('dashboard.progress_performance_actions') }}</summary>
                <ul class="teacher-mini-list" role="list">
                  <li v-for="action in progressPerformanceActions" :key="action.key" role="listitem">
                    <button type="button" class="btn btn-link dash-text-link" @click="openPerformanceAction(action)">
                      {{ action.label }}
                    </button>
                  </li>
                </ul>
              </details>

              <details class="student-progress__details">
                <summary>{{ t('dashboard.progress_performance_definitions') }}</summary>
                <ul class="teacher-mini-list student-progress__definitions" role="list">
                  <li v-for="row in progressPerformanceDefinitions" :key="row.key" role="listitem">
                    <strong>{{ row.label }}</strong>
                    <span>{{ row.formula }}</span>
                  </li>
                </ul>
              </details>
            </section>
          </div>
        </section>

        <section v-show="progressActiveSection === 'progress-memorisation'" id="progress-memorisation" class="dash-section dash-section--flat teacher-hifz" aria-labelledby="progress-memorisation-heading">
          <div class="dash-section__head dash-section__head--compact">
            <div class="dash-section__title">
              <span class="dash-section__title-copy">
                <h2 id="progress-memorisation-heading">{{ t('dashboard.progress_section_memorisation') }}</h2>
                <p class="dash-section__hint">{{ t('dashboard.progress_memorisation_hint') }}</p>
              </span>
            </div>
          </div>
          <div class="dash-section__body">
            <TeacherWorkspaceSkeleton v-if="!progressSnapshot && !progressSnapshotError" variant="metrics" label-key="dashboard.progress_loading" />
            <p v-else-if="progressSnapshotError" class="dash-section__hint" role="alert">{{ t('dashboard.progress_error') }}</p>
            <p v-else-if="progressMemorisationEmpty" class="dash-section__hint">{{ t('dashboard.progress_ranges_empty') }}</p>
            <template v-else>
              <div class="teacher-hifz__summary student-progress__hifz-summary">
                <section class="teacher-hifz__summary-section">
                  <header>
                    <span class="teacher-hifz__label">{{ t('dashboard.progress_memorised') }} · {{ t('teacher.metric_scope_all') }}</span>
                    <span class="teacher-hifz__count">{{ progressCoverage.memorised_ayahs || 0 }}</span>
                  </header>
                  <p class="teacher-kicker student-progress__stage-kicker">{{ t('dashboard.progress_self_tracked') }}</p>
                  <p v-if="progressCoverage.memorised_ayahs" class="teacher-hifz__quiet">{{ t('dashboard.progress_coverage', { n: progressCoverage.coverage_percent }) }}</p>
                </section>
                <section class="teacher-hifz__summary-section">
                  <header>
                    <span class="teacher-hifz__label">{{ t('dashboard.progress_learning') }} · {{ t('teacher.metric_scope_all') }}</span>
                    <span class="teacher-hifz__count">{{ progressCoverage.learning_ayahs || 0 }}</span>
                  </header>
                  <p class="teacher-kicker student-progress__stage-kicker">{{ t('teacher.hifz_sabaq') }} · {{ t('teacher.hifz_sabaq_help') }}</p>
                  <p class="teacher-hifz__lead">{{ progressRangeLine(progressCoverage.new_memorisation) || t('dashboard.progress_none_yet') }}</p>
                </section>
                <section class="teacher-hifz__summary-section">
                  <header>
                    <span class="teacher-hifz__label">{{ t('dashboard.progress_reviewing') }} · {{ t('teacher.metric_scope_all') }}</span>
                    <span class="teacher-hifz__count">{{ progressCoverage.reviewing_ayahs || 0 }}</span>
                  </header>
                  <p class="teacher-kicker student-progress__stage-kicker">
                    <template v-if="progressRangeLine(progressCoverage.recent_revision)">{{ t('teacher.hifz_sabqi') }}</template>
                    <template v-else-if="progressRangeLine(progressCoverage.older_revision)">{{ t('teacher.hifz_manzil') }}</template>
                    <template v-else>{{ t('teacher.hifz_sabqi') }} / {{ t('teacher.hifz_manzil') }}</template>
                  </p>
                  <p class="teacher-hifz__lead">{{ progressRangeLine(progressCoverage.recent_revision) || progressRangeLine(progressCoverage.older_revision) || t('dashboard.progress_none_yet') }}</p>
                </section>
              </div>
              <p class="teacher-hifz__quiet student-progress__inset">{{ t('dashboard.progress_newly_hint') }} {{ progressNewlyMemorised > 0 ? progressNewlyMemorised : '—' }} · {{ progressNumberScope }}</p>
              <p v-if="progressValidated.validated_ayahs" class="teacher-hifz__quiet student-progress__inset student-progress__validated">
                {{ t('dashboard.progress_validated') }}: {{ progressValidated.validated_ayahs }} · {{ t('teacher.metric_scope_all') }}
                <span class="teacher-kicker">{{ t('dashboard.progress_teacher_confirmed') }}</span>
              </p>
              <p v-else class="teacher-hifz__quiet student-progress__inset">{{ t('dashboard.progress_validated_empty') }}</p>
              <button
                v-if="progressHasRevisionHistory"
                type="button"
                class="btn btn-link dash-text-link student-progress__ranges"
                @click="progressRangesOpen = true"
              >{{ t('dashboard.progress_ranges_recent') }}</button>
              <TeacherDialog
                :open="progressRangesOpen"
                :title="t('dashboard.progress_ranges_recent')"
                :close-label="t('common.close')"
                @close="progressRangesOpen = false"
              >
                <p class="teacher-meta">{{ t('dashboard.progress_memorisation_hint') }}</p>
                <ul class="teacher-mini-list">
                  <li v-for="range in progressRevisionRanges" :key="`${range.surah_number}-${range.ayah_start}-${range.ayah_end}`">
                    <strong>{{ progressRangeLabel(range) }}</strong>
                    <span v-if="range.last_reviewed_at">{{ t('dashboard.progress_last_reviewed', { when: formatHistoryClock(range.last_reviewed_at) }) }}</span>
                  </li>
                </ul>
              </TeacherDialog>
              <div v-if="progressMemorisationRevisionInsights" class="student-progress__insights">
                <div v-if="progressWeakPassagesDisplay.length" class="student-progress__block">
                  <h4 class="teacher-subhead">{{ t('dashboard.progress_improve_weak') }}</h4>
                  <ul class="teacher-mini-list">
                    <li v-for="item in progressWeakPassagesDisplay" :key="item.id">
                      <strong>{{ item.label }}</strong>
                      <span v-if="item.count">{{ t('dashboard.progress_improve_times', { n: item.count }) }}</span>
                      <a class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" :href="reviewNowHref(item)">{{ t('dashboard.revisit_review') }}</a>
                    </li>
                  </ul>
                </div>
                <div v-if="progressAiRevision.length" class="student-progress__block">
                  <h4 class="teacher-subhead">{{ t('dashboard.progress_improve_ai') }}</h4>
                  <p class="dash-section__hint">{{ t('dashboard.progress_improve_ai_hint') }}</p>
                  <ul class="teacher-mini-list">
                    <li v-for="item in progressAiRevision" :key="`${item.surah_number}-${item.ayah_number}`">
                      <strong>{{ item.label }}</strong>
                      <span>{{ t('dashboard.progress_improve_ai_times', { n: item.difference_attempts }) }}</span>
                      <a
                        class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm"
                        data-testid="ai-revision-practice"
                        :href="feedbackPracticeHref(item)"
                      >{{ t('dashboard.progress_improve_practice') }}</a>
                    </li>
                  </ul>
                </div>
                <div v-if="progressRecurringMistakes.length" class="student-progress__block">
                  <h4 class="teacher-subhead">{{ t('dashboard.progress_improve_mistakes') }}</h4>
                  <ul class="teacher-mini-list">
                    <li v-for="item in progressRecurringMistakes" :key="item.id">
                      <strong>{{ item.label }}</strong>
                      <span>{{ t('dashboard.progress_improve_times', { n: item.count }) }}</span>
                      <span v-if="item.note">{{ item.note }}</span>
                    </li>
                  </ul>
                </div>
                <div v-if="progressCorrectedMistakes.length" class="student-progress__block">
                  <h4 class="teacher-subhead">{{ t('dashboard.progress_corrected_mistakes') }}</h4>
                  <ul class="teacher-mini-list">
                    <li v-for="item in progressCorrectedMistakes" :key="item.id">
                      <strong>{{ item.label }}</strong>
                      <span class="teacher-pill">{{ t('dashboard.progress_corrected_badge') }}</span>
                    </li>
                  </ul>
                </div>
              </div>
            </template>
          </div>
        </section>

        <section v-show="progressActiveSection === 'progress-recitation'" id="progress-recitation" class="dash-section dash-section--flat" aria-labelledby="progress-recitation-heading">
          <div class="dash-section__head dash-section__head--compact">
            <div class="dash-section__title">
              <span class="dash-section__title-copy">
                <h2 id="progress-recitation-heading">{{ t('dashboard.progress_section_recitation') }}</h2>
                <p class="dash-section__hint">{{ t('dashboard.progress_wording_not_tajweed') }}</p>
              </span>
            </div>
          </div>
          <div class="dash-section__body student-progress__split">
        <section class="student-progress__block student-progress__panel" :aria-label="t('dashboard.progress_recitation_wording')">
          <h3 class="student-progress__subhead">{{ t('dashboard.progress_recitation_wording') }}</h3>
          <p class="dash-section__hint">{{ progressWordingSummary }}</p>
          <ul v-if="progressWordingPassageRows.length" class="student-progress__wording-trends" role="list">
            <li v-for="row in progressWordingPassageRows" :key="row.key" class="student-progress__wording-row" role="listitem">
              <div class="student-progress__wording-row-head">
                <strong>{{ row.label }}</strong>
                <span class="teacher-pill student-progress__wording-direction" :class="row.directionClass">{{ row.directionLabel }}</span>
              </div>
              <div class="student-progress__wording-row-scores" aria-hidden="true">
                <span class="student-progress__wording-score">{{ row.first }}%</span>
                <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                <span class="student-progress__wording-score is-latest">{{ row.latest }}%</span>
              </div>
              <p class="student-progress__hint student-progress__wording-meta">
                <span v-if="row.sampleLabel">{{ row.sampleLabel }}</span>
                <time v-if="row.latestAt" :datetime="row.latestAt">{{ t('dashboard.progress_wording_latest', { when: formatHistoryClock(row.latestAt) }) }}</time>
              </p>
              <p class="visually-hidden">
                {{ t('dashboard.progress_wording_passage', { label: row.label, first: row.first, latest: row.latest }) }}
                <template v-if="row.sampleLabel">. {{ row.sampleLabel }}</template>
              </p>
            </li>
          </ul>
        </section>
          <details v-if="progressRecitationReconciliation" class="student-progress__details">
            <summary>{{ t('dashboard.progress_recitation_totals_aria') }}</summary>
            <p class="dash-section__hint">{{ progressRecitationReconciliation }}</p>
          </details>
        <div
          v-if="showMurajaahSection || showAiReciteSection"
          class="user-dashboard__review-row user-dashboard__review-row--secondary dash-review-workspace"
          data-testid="review-focus-workspace"
        >
        <header class="dash-review-workspace__head">
          <span class="dash-review-workspace__mark" aria-hidden="true">
            <i class="bi bi-bullseye"></i>
          </span>
          <span class="dash-review-workspace__copy">
            <h2>{{ t('dashboard.review_focus_title') }}</h2>
            <span>{{ t('dashboard.review_focus_summary') }}</span>
          </span>
        </header>
        <section
          v-if="showMurajaahSection"
          class="dash-section dash-section--flat dash-reveal dash-section--murajaah"
          :class="{
            'dash-section--empty': showMurajaahEmpty,
          }"
          aria-labelledby="dash-murajaah-heading"
          style="--dash-delay: 20ms"
        >
          <div class="dash-murajaah-block">
            <div class="dash-murajaah-block__head dash-murajaah-block__head--compact">
              <div class="dash-murajaah-block__head-main">
                <span class="dash-murajaah-block__title-row">
                  <span class="dash-section__icon dash-section__icon--review" aria-hidden="true">
                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                  </span>
                  <span class="dash-section__title-copy">
                    <h2 id="dash-murajaah-heading" class="dash-murajaah-block__title">
                      {{ t('dashboard.revisit_title') }}
                    </h2>
                  </span>
                </span>
              </div>
              <button
                v-if="showMurajaahViewAll"
                type="button"
                class="dash-glance-action dash-glance-action--ghost dash-murajaah-block__view-all"
                @click="openDrawer('murajaah')"
              >
                <i class="bi bi-list-ul" aria-hidden="true"></i>
                {{ t('dashboard.view_all_reviews') }}
              </button>
            </div>

            <div id="dash-murajaah-body">
            <div v-if="showMurajaahEmpty" class="dash-murajaah-block__empty dash-empty teacher-empty-panel">
              <TeacherEmpty
                :title="t('dashboard.revisit_empty_title')"
                :description="t('dashboard.revisit_empty_hint')"
                :action-label="t('common.status.startSession')"
                :action-href="memorisationUrl"
              />
            </div>

            <template v-else>
            <ul class="dash-murajaah-list dash-revisit" data-testid="next-to-revisit">
              <li v-for="(item, index) in revisitItems" :key="item.key">
                <article
                  class="dash-revisit__card dash-reveal"
                  :class="{
                    'is-priority': index === 0,
                  }"
                  :style="{ '--dash-delay': `${index * 50}ms` }"
                >
                  <header class="dash-revisit__head">
                    <div class="dash-revisit__head-copy">
                      <h3 class="dash-revisit__title">
                        {{ item.surah_name }} · {{ t('dashboard.ayah_n', { n: item.ayah_number }) }}
                      </h3>
                      <span v-if="index === 0" class="dash-revisit__priority-label">
                        {{ t('dashboard.revisit_start_here') }}
                      </span>
                      <span class="dash-revisit__summary">
                        <span
                          v-if="item.accuracy_percent != null"
                          class="dash-revisit__meta dash-revisit__meta--inline"
                        >
                          {{ t('dashboard.ai_match_plain', { n: item.accuracy_percent }) }}
                        </span>
                        <span class="dash-revisit__state" :class="`is-${item.assessment_state || 'not_assessed'}`">
                          {{ revisitStateLabel(item) }}
                        </span>
                      </span>
                      <span v-if="murajaahItemHint(item)" class="dash-revisit__reason">
                        {{ murajaahItemHint(item) }}
                      </span>
                    </div>
                    <a
                      class="btn dash-btn dash-btn--primary dash-btn--sm dash-murajaah-row__cta dash-revisit__cta-inline btn-primary btn-sm"
                      :href="reviewNowHref(item)"
                      @click="stashReviewContext(item)"
                    >
                      <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                      {{ t('dashboard.revisit_review') }}
                    </a>
                  </header>
                  <div class="dash-revisit__body">
                    <div class="dash-revisit__ayah">
                      <p
                        v-if="referenceLine(item).words.length"
                        class="dash-ayah"
                        lang="ar"
                        dir="rtl"
                      >
                        <span
                          v-for="(word, wordIndex) in referenceLine(item).words"
                          :key="`${item.key}-${wordIndex}`"
                          class="dash-word"
                          :class="`is-${word.state}`"
                        >
                          <span class="dash-word__text" :style="madaniWordStyle(word)">{{ word.text }}</span>
                          <span class="visually-hidden">{{ t(word.labelKey) }}</span>
                        </span>
                      </p>
                      <p v-else class="dash-revisit__missing">{{ t('dashboard.reference_unavailable') }}</p>
                    </div>
                    <footer class="dash-revisit__foot">
                      <div class="dash-revisit__stats">
                        <p
                          v-if="weakHistoryLine(item)"
                          class="dash-murajaah-row__history"
                          data-testid="dash-weak-history"
                        >{{ weakHistoryLine(item) }}</p>
                      </div>
                    </footer>
                  </div>
                </article>
              </li>
            </ul>
            </template>
            </div>
          </div>
        </section>

        <section
          v-if="showAiReciteSection"
          id="ai-recite-results"
          ref="aiReciteResults"
          class="dash-section dash-section--flat dash-ai-results dash-reveal"
          :class="{
            'dash-section--empty': !aiReciteLoading && !aiReciteError && (!aiReciteView || aiReciteView.empty),
          }"
          aria-labelledby="dash-ai-results-heading"
          style="--dash-delay: 40ms"
        >
          <div class="dash-section__head dash-section__head--compact">
            <div class="dash-section__title">
              <span class="dash-section__icon dash-section__icon--activity" aria-hidden="true">
                <i class="bi bi-mic" aria-hidden="true"></i>
              </span>
              <span class="dash-section__title-copy">
                <h2 id="dash-ai-results-heading">{{ t('dashboard.ai_recite.results_title') }}</h2>
              </span>
            </div>
          </div>

          <div id="dash-ai-results-body" class="dash-section__body">
            <div v-if="aiReciteLoading && !aiReciteStats" class="dash-ai-results__status dash-fb-skeleton" role="status">
              <span class="visually-hidden">{{ t('dashboard.loading') }}</span>
              <div class="dash-fb-skeleton__card" aria-hidden="true"></div>
              <div class="dash-fb-skeleton__card" aria-hidden="true"></div>
              <div class="dash-fb-skeleton__card" aria-hidden="true"></div>
            </div>
            <div v-else-if="aiReciteError && (!aiReciteView || aiReciteView.empty)" class="dash-ai-results__status">
              <p>{{ t('dashboard.ai_recite.stats_error_title') }}</p>
              <button type="button" class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" @click="loadAiReciteResults">
                {{ t('dashboard.retry') }}
              </button>
            </div>
            <div v-else-if="!aiReciteView || aiReciteView.empty" class="dash-ai-results__empty teacher-empty-panel">
              <TeacherEmpty
                icon="bi bi-mic"
                :title="t('dashboard.ai_recite.stats_empty_title')"
                :description="t('dashboard.ai_recite.results_empty_hint')"
                :action-label="t('dashboard.ai_recite.test_cta') || t('dashboard.open_practice')"
                :action-href="testRecitationHref"
              />
            </div>
            <template v-else>
              <p v-if="aiReciteSummaryLine" class="dash-ai-results__summary-line">{{ aiReciteSummaryLine }}</p>

              <p v-if="aiReciteHolding" class="dash-ai-results__holding">
                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                <span>
                  <strong>{{ t('dashboard.ai_recite.results_holding_title') }}</strong>
                  {{ t('dashboard.ai_recite.results_holding_hint') }}
                </span>
              </p>

              <div class="dash-ai-results__layout">
                <section
                  class="dash-ai-results__panel dash-ai-results__panel--list"
                  :aria-label="t('dashboard.ai_recite.recent_attempts')"
                >
                  <div v-if="aiReciteVisibleCards.length" class="dash-review-feed-scroll">
                    <ul class="dash-section__feed dash-ai-results__attempts dash-fb-cards">
                      <DashAiReciteAttemptCard
                        v-for="item in aiReciteVisibleCards"
                        :key="item.card_key"
                        :item="item"
                        :expanded="item.card_kind === 'attempt' && expandedAttemptId === item.id"
                        :loading="expandedAttemptId === item.id && expandedLoading"
                        :error="expandedAttemptId === item.id && expandedError"
                        :detail="expandedAttemptId === item.id ? expandedComparison : null"
                        :tone="aiAttemptTone(item)"
                        :title="aiCheckTitle(item)"
                        :range-label="ayahRangeLabel(item)"
                        :checked-label="aiCheckedLabel(item)"
                        :score-short="aiAttemptScoreShort(item)"
                        :percent-label="aiAttemptAccuracy(item)"
                        :review-href="reviewNowHref(attemptReviewItem(item))"
                        :check-again-href="checkAgainHref(item)"
                        :focus-href="focusReviewHref(item)"
                        :practice-href="feedbackPracticeHref(item)"
                        :review-item="attemptReviewItem(item)"
                        @toggle="toggleAttemptDetail(item)"
                        @retry="toggleAttemptDetail(item, true)"
                        @listen="openAnalysisForItem(item, 'attempt')"
                        @stash-review="stashReviewContext"
                        @open-assignment="openProgressAssignment"
                      />
                    </ul>
                  </div>
                  <p v-else class="dash-ai-results__muted">{{ t('dashboard.ai_recite.no_recent') }}</p>
                </section>
              </div>

              <button
                type="button"
                class="dash-ai-results__all-link"
                @click="openDrawer('ai_checks')"
              >
                {{ t('dashboard.ai_recite.view_all_checks') }}
                <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
              </button>
            </template>
          </div>
        </section>
        </div>
          </div>
        </section>

        <section v-show="progressActiveSection === 'progress-feedback'" v-if="showLearnerTeacherSection" id="progress-feedback" class="dash-section dash-section--flat" aria-labelledby="progress-feedback-heading">
          <div class="dash-section__head dash-section__head--compact">
            <div class="dash-section__title">
              <span class="dash-section__title-copy">
                <h2 id="progress-feedback-heading">{{ t('dashboard.progress_section_feedback') }}</h2>
                <p class="dash-section__hint">{{ t('dashboard.progress_feedback_hint') }}</p>
              </span>
            </div>
          </div>
          <div class="dash-section__body">
            <TeacherWorkspaceSkeleton v-if="!progressSnapshot && !progressSnapshotError" variant="metrics" label-key="dashboard.progress_loading" />
            <p v-else-if="progressSnapshotError" class="dash-section__hint" role="alert">{{ t('dashboard.progress_error') }}</p>
            <template v-else>
              <section class="student-progress__block student-progress__panel" :aria-label="t('dashboard.progress_teacher_assessments')">
                <h3 class="student-progress__subhead">{{ t('dashboard.progress_teacher_assessments') }}</h3>
                <p class="student-progress__hint">{{ t('dashboard.progress_teacher_tajweed_note') }}</p>
                <p v-if="progressTeacherAverage" class="dash-section__hint">{{ progressTeacherAverage }}</p>
                <TeacherEmpty
                  v-if="!progressTeacherAssessments.length"
                  inline
                  icon="bi bi-chat-square-quote"
                  :message="t('dashboard.progress_teacher_assessments_empty')"
                />
                <ul v-else class="teacher-mini-list">
                  <li v-for="item in progressTeacherAssessments" :key="item.id">
                    <strong>{{ item.label || item.teacher_name }}</strong>
                    <span v-if="item.tajweed_score != null">{{ t('dashboard.progress_teacher_score', { n: item.tajweed_score }) }}</span>
                    <span v-if="item.note">{{ item.note }}</span>
                    <button v-if="item.recipient_id" type="button" class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" @click="openProgressAssignment(item.recipient_id)">{{ t('dashboard.progress_feedback_open') }}</button>
                  </li>
                </ul>
              </section>
              <section class="student-progress__block student-progress__panel" :aria-label="t('dashboard.progress_section_feedback')">
                <h3 class="student-progress__subhead">{{ t('dashboard.progress_section_feedback') }}</h3>
                <TeacherEmpty
                  v-if="!progressFeedback.length"
                  inline
                  icon="bi bi-journal-text"
                  :message="t('dashboard.progress_feedback_empty')"
                />
                <ul v-else class="teacher-mini-list">
                  <li v-for="item in progressFeedback" :key="item.id">
                    <strong>{{ item.teacher_name || t('dashboard.progress_feedback_comment') }}</strong>
                    <span v-if="item.label">{{ item.label }}</span>
                    <span>{{ item.kind === 'reviewed_submission' ? t('dashboard.progress_feedback_reviewed') : (item.body || '') }}</span>
                    <time v-if="item.at" :datetime="item.at">{{ formatHistoryClock(item.at) }}</time>
                    <button v-if="item.recipient_id && showLearnerTeacherSection" type="button" class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" @click="openProgressAssignment(item.recipient_id)">{{ t('dashboard.progress_feedback_open') }}</button>
                  </li>
                </ul>
              </section>
            </template>
          </div>
        </section>

        <DashboardAchievementsWidget
          v-show="progressActiveSection === 'achievements'"
          v-if="achievementsWidget"
          :widget="achievementsWidget"
          :collapsed="isSectionCollapsed('achievements')"
          :title="t('dashboard.achievements.title')"
          :subtitle="t('dashboard.achievements.subtitle')"
          :subtitle-for="achievementSectionSubtitle"
          :view-all-label="t('dashboard.achievements.view_all')"
          :next-milestone-label="t('dashboard.achievements.section_next')"
          :earned-section-label="t('dashboard.achievements.section_earned')"
          :in-progress-section-label="t('dashboard.achievements.section_in_progress')"
          :summary-template="t('dashboard.achievements.summary_strip', { earned: '{earned}', total: '{total}' })"
          :expand-desc-label="t('dashboard.achievements.expand_desc')"
          :collapse-desc-label="t('dashboard.achievements.collapse_desc')"
          :empty-title="t('dashboard.achievements.empty_title')"
          :empty-hint="t('dashboard.achievements.empty_hint')"
          :locale="localeCode"
          :unlock-prefix="t('dashboard.achievements.unlocked_on')"
          :name-for="achievementName"
          :description-for="achievementDescription"
          :meaning-for="achievementMeaning"
          :how-for="achievementHowLabel"
          :status-for="achievementStatusLabel"
          :progress-for="achievementProgressLabel"
          :requirement-for="achievementRequirement"
          :tier-title-for="achievementTierTitle"
          :tier-hint-for="achievementTierHint"
          @toggle="toggleSection('achievements')"
          @view-all="openAchievementsDrawer"
        />
        </div>

        <div v-if="studentPlatform" v-show="studentPane === 'learning' && learningSection === 'history'" class="dash-pane teacher-view-stage">
        <section
          id="dash-activity"
          tabindex="-1"
          class="dash-section dash-section--flat dash-history student-activity__panel"
          aria-labelledby="dash-history-heading"
        >
          <h2 id="dash-history-heading" class="visually-hidden">{{ t('dashboard.jump_learning') }}</h2>
          <div id="dash-history-body">
          <div class="student-activity__toolbar">
            <WorkspaceFilterTabs
              class="student-activity__tabs"
              :label="t('dashboard.learning_history_type')"
              :items="activityPageTypes"
              :model-value="activityType"
              @update:model-value="setActivityType"
            />
          </div>
          <p v-if="activityKind === 'recitation'" class="student-activity__kind">
            {{ t('dashboard.activity_kind_recitation') }}
            <button type="button" class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" @click="clearActivityKind">{{ t('dashboard.activity_clear_filter') }}</button>
          </p>
          <p
            v-if="!historyLoading && !historyError && historyVisible.length"
            class="student-activity__meta"
            role="status"
            aria-live="polite"
          >{{ t('dashboard.drawer_count', { n: historyVisible.length }) }}</p>
          <div v-if="historyLoading" class="dash-history__skeleton" role="status" :aria-label="t('dashboard.loading')">
            <div v-for="n in 4" :key="n" class="teacher-skeleton dash-history__skeleton-row" aria-hidden="true"></div>
            <span class="visually-hidden">{{ t('dashboard.loading') }}</span>
          </div>
          <TeacherEmpty
            v-else-if="historyError"
            class="dash-history__status"
            variant="error"
            :message="t('dashboard.drawer_load_error')"
            :action-label="t('dashboard.retry')"
            @action="loadLearningHistory"
          />
          <div v-else-if="!historyGroups.length" class="dash-history__status student-activity__empty">
            <TeacherEmpty inline icon="bi bi-clock-history" :message="historyEmptyMessage" />
            <button
              v-if="activityPageFiltersActive"
              type="button"
              class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm"
              @click="clearActivityFilters"
            >{{ t('parent.filter_reset') }}</button>
          </div>
          <div v-else class="dash-history__groups">
            <section v-for="group in historyGroups" :key="group.key" class="dash-history__group">
              <h3>{{ group.label }}</h3>
              <ul class="dash-history__list">
                <li v-for="item in group.items" :key="historyListKey(item)">
                  <div class="student-activity__row" :class="historyRowToneClass(item)">
                  <a
                    v-if="historyEntryHref(item)"
                    class="dash-history__link student-activity__link"
                    :href="historyEntryHref(item)"
                    :title="historyActionHint(item)"
                  >
                    <span class="dash-history__mark student-activity__mark" :class="historyMarkClass(item)" aria-hidden="true">
                      <i :class="historyKindIcon(item)"></i>
                    </span>
                    <span class="dash-history__copy">
                      <span class="dash-history__kind">{{ historyKindLabel(item) }}</span>
                      <span v-if="historyTitle(item) && historyTitle(item) !== historyKindLabel(item)" class="dash-history__title" dir="auto">{{ historyTitle(item) }}</span>
                      <span v-else-if="historyFallbackContext(item)" class="dash-history__detail">{{ historyFallbackContext(item) }}</span>
                      <span
                        v-if="historyDetail(item)"
                        class="dash-history__detail"
                        :class="{ 'is-expanded': historyDetailExpandedId === historyListKey(item) }"
                      >{{ historyDetail(item) }}</span>
                      <button
                        v-if="historyDetailExpandable(item)"
                        type="button"
                        class="student-activity__detail-toggle"
                        @click.stop="toggleHistoryDetail(item)"
                      >{{ historyDetailExpandedId === historyListKey(item) ? t('memorisation.practiceTools.showLess') : t('dashboard.open') }}</button>
                      <span v-if="historyContextPills(item).length" class="student-activity__pills">
                        <span v-for="pill in historyContextPills(item)" :key="pill.key" class="teacher-fact" :class="pill.class">{{ pill.label }}</span>
                      </span>
                      <span v-if="historyRecordingBadge(item)" class="teacher-badge" :class="historyRecordingBadge(item).class">{{ historyRecordingBadge(item).label }}</span>
                    </span>
                    <time :datetime="item.occurred_at">{{ formatHistoryClock(item.occurred_at) }}</time>
                    <i class="bi bi-chevron-right dash-history__go" aria-hidden="true"></i>
                  </a>
                  <div v-else class="dash-history__link student-activity__link student-activity__link--static">
                    <span class="dash-history__mark student-activity__mark" :class="historyMarkClass(item)" aria-hidden="true">
                      <i :class="historyKindIcon(item)"></i>
                    </span>
                    <span class="dash-history__copy">
                      <span class="dash-history__kind">{{ historyKindLabel(item) }}</span>
                      <span v-if="historyTitle(item) && historyTitle(item) !== historyKindLabel(item)" class="dash-history__title" dir="auto">{{ historyTitle(item) }}</span>
                      <span v-else-if="historyFallbackContext(item)" class="dash-history__detail">{{ historyFallbackContext(item) }}</span>
                      <span
                        v-if="historyDetail(item)"
                        class="dash-history__detail"
                        :class="{ 'is-expanded': historyDetailExpandedId === historyListKey(item) }"
                      >{{ historyDetail(item) }}</span>
                      <button
                        v-if="historyDetailExpandable(item)"
                        type="button"
                        class="student-activity__detail-toggle"
                        @click="toggleHistoryDetail(item)"
                      >{{ historyDetailExpandedId === historyListKey(item) ? t('memorisation.practiceTools.showLess') : t('dashboard.open') }}</button>
                      <span v-if="historyContextPills(item).length" class="student-activity__pills">
                        <span v-for="pill in historyContextPills(item)" :key="pill.key" class="teacher-fact" :class="pill.class">{{ pill.label }}</span>
                      </span>
                      <span v-if="historyRecordingBadge(item)" class="teacher-badge" :class="historyRecordingBadge(item).class">{{ historyRecordingBadge(item).label }}</span>
                    </span>
                    <time :datetime="item.occurred_at">{{ formatHistoryClock(item.occurred_at) }}</time>
                  </div>
                  <div v-if="(item.can_resume === true && item.resume_href) || historyAssignmentTarget(item)" class="student-activity__actions">
                  <a
                    v-if="item.can_resume === true && item.resume_href"
                    class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm"
                    :href="item.resume_href"
                    @click.stop
                  >{{ t('dashboard.activity_resume') }}</a>
                  <button
                    v-if="historyAssignmentTarget(item)"
                    type="button"
                    class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm"
                    @click.stop="openActivityAssignment(item)"
                  >{{ historyFeedbackAction(item) ? t('dashboard.home_open_feedback') : t('dashboard.activity_open_task') }}</button>
                  </div>
                  </div>
                </li>
              </ul>
            </section>
            <TeacherPagination
              :current-page="historyPage"
              :page-count="historyPage + (historyHasMore ? 1 : 0)"
              :loading="historyLoading"
              :has-next="historyHasMore"
              :show-numbers="false"
              summary-mode="page"
              root-class="dash-history__pagination"
              @page="goHistoryPage($event)"
            />
          </div>
          </div>
        </section>

        </div>

        <div v-if="studentPlatform" v-show="studentPane === 'messages'" id="dash-messages" class="dash-pane teacher-view-stage" tabindex="-1">
          <TeacherPageHeader
            :title="t('dashboard.jump_messages')"
            :subtitle="t('dashboard.nav_messages_hint')"
          />
          <p v-if="messagingRestricted" class="teacher-meta">{{ t('dashboard.messaging_age_restricted') }}</p>
          <p v-else-if="auth.learner_teacher_section_enabled && !studentDirectThreads.length && !supportLoading" class="teacher-meta learner-messages__connections-hint">
            {{ t('ui.connections_settings_teachers_hint') }}
            <button type="button" class="btn btn-link dash-text-link" @click="openStudentConnectionsSettings">{{ t('ui.connections_settings_manage') }}</button>
          </p>
          <LearnerStudentNotifications
            v-if="messagingEnabled"
            ref="messagesStudentNotifications"
            hide-when-empty
            compact
            :limit="2"
            @expand="homeNotificationsExpanded = true; openStudentNav('home')"
            @open="openStudentNotice"
            @unread-change="studentNoticeUnread = $event"
            @changed="onStudentNotificationsChanged('messages')"
          />
          <LearnerStudentMessages
            v-if="messagingEnabled"
            ref="studentMessages"
            :threads="studentDirectThreads"
            :pending="supportLoading && !support"
            :error="supportError"
            :on-send="sendDirectTeacherMessage"
            :pick-teacher-id="messagesPickTeacherId"
            @threads-updated="onStudentMessagesThreadsUpdated"
            @open-assignment="openMessageAssignment"
          />
          <TeacherEmpty v-else inline class="dash-pane__empty" :message="t('dashboard.jump_learning_empty')" />
        </div>

        <div v-if="showLearnerSettings" id="dash-settings" class="dash-pane teacher-view-stage teacher-account-page" tabindex="-1">
          <LearnerSettingsSection
            ref="studentSettings"
            :focus="learnerSettingsFocus"
            :name="auth.name || ''"
            :email="auth.email || ''"
            :teacher-section-enabled="auth.learner_teacher_section_enabled === true"
            :parent-features-enabled="auth.parent_features_enabled === true"
            :circle="activeLearnerCircle"
            :circle-loading="learnerCircleLoading"
            :circle-error="learnerCircleError"
            :platform-switch-options="platformSwitchOptions"
            :platform-switch-url="auth.platform_switch_url || ''"
            :csrf-token="auth.csrf_token || ''"
            :logout-url="auth.logout_url || ''"
            @message="openCircleTeacherMessage"
            @learning="openStudentNav('learning')"
            @circle-updated="applyLearnerCirclePayload"
            @profile-updated="onStudentProfileUpdated"
            @open-section="openIndividualSettingsSection"
          />
        </div>
        </div>
        </div>

        <TeacherNav
          variant="mobile"
          :items="studentMobilePrimaryNav"
          :admin-items="studentMobileMoreNav"
          admin-label-key="teacher.nav_more"
          admin-icon="bi bi-three-dots"
          :badges="navBadges"
          :active-view="studentPane"
          :show-account="false"
          :logout-url="studentPlatform ? (auth.logout_url || '') : ''"
          :csrf-token="auth.csrf_token || ''"
          nav-label-key="dashboard.jump_label"
          settings-label-key="dashboard.jump_profile"
          @select="openStudentNav"
        />

      </template>
    </div>

    <TeacherDialog
      :open="drawerOpen"
      :title="drawerTitle"
      :eyebrow="drawerSubtitle"
      :close-label="t('dashboard.drawer_close')"
      size="lg"
      class="learner-utility-drawer"
      :class="drawerMode ? `learner-utility-drawer--${drawerMode}` : ''"
      @close="closeDrawer"
    >
      <template v-if="drawerCountLabel" #pills>
        <span class="teacher-meta">{{ drawerCountLabel }}</span>
      </template>
            <div class="dash-drawer__content">
              <div
                v-if="drawerMode === 'activity' && !drawerLoading && !drawerError"
                class="dash-drawer__filters"
              role="tablist"
              :aria-label="t('dashboard.drawer_activity_title')"
            >
              <button
                v-for="filter in activityFilters"
                :key="filter.key"
                type="button"
                role="tab"
                class="dash-drawer__filter"
                :class="{ 'is-active': activityFilter === filter.key }"
                :aria-selected="activityFilter === filter.key ? 'true' : 'false'"
                @click="activityFilter = filter.key"
              >
                {{ filter.label }}
              </button>
              </div>

              <div v-if="drawerLoading" class="dash-drawer__skeleton" role="status" :aria-label="t('dashboard.drawer_loading')">
                <div v-for="n in 4" :key="n" class="teacher-skeleton dash-drawer__skeleton-row" aria-hidden="true"></div>
                <span class="visually-hidden">{{ t('dashboard.drawer_loading') }}</span>
              </div>
            <div v-else-if="drawerError" class="dash-drawer__status dash-drawer__status--error" role="alert">
              <span class="dash-drawer__status-icon dash-drawer__status-icon--error" aria-hidden="true">
                <i class="bi bi-wifi-off"></i>
              </span>
              <p>{{ t('dashboard.drawer_load_error') }}</p>
              <button type="button" class="btn btn-outline-secondary btn-sm" @click="retryDrawer">
                {{ t('dashboard.retry') }}
              </button>
            </div>
            <div
              v-else-if="!visibleDrawerItems.length && drawerMode !== 'ai_checks' && drawerMode !== 'achievements'"
              class="dash-drawer__status dash-drawer__status--empty"
            >
              <span class="dash-drawer__status-icon" aria-hidden="true">
                <i class="bi bi-inbox"></i>
              </span>
              <p>{{ drawerEmptyMessage }}</p>
            </div>

            <ul v-else-if="drawerMode === 'activity'" class="dash-drawer__list">
              <li
                v-for="(item, index) in visibleDrawerItems"
                :key="item.id || `${item.type}-${item.occurred_at}`"
              >
                <div
                  class="dash-drawer__row dash-drawer__row--analysis dash-reveal"
                  :style="{ '--dash-delay': `${Math.min(index, 12) * 40}ms` }"
                >
                  <div class="dash-drawer__analysis-copy">
                    <span class="dash-drawer__type">{{ activityTypeLabel(item.type) }}</span>
                    <span v-if="activityAuthority(item)" class="dash-drawer__row-meta">{{ activityAuthority(item) }}</span>
                    <span class="dash-drawer__row-title">{{ activityTitle(item) }}</span>
                    <span v-if="activityOutcome(item)" class="dash-drawer__row-meta">{{ activityOutcome(item) }}</span>
                    <time class="dash-drawer__row-time" :datetime="item.occurred_at">
                      {{ formatActivityDate(item.occurred_at) }}
                    </time>
                  </div>
                  <div v-if="canViewAnalysis(item)" class="dash-drawer__analysis-actions">
                    <button
                      type="button"
                      class="btn btn-primary btn-sm dash-drawer__analysis-cta"
                      :disabled="isAnalysisLoading(item)"
                      @click="openAnalysisForItem(item)"
                    >
                      <i class="bi bi-graph-up" aria-hidden="true"></i>
                      {{ t('dashboard.view_analysis') }}
                    </button>
                  </div>
                </div>
              </li>
            </ul>

            <ul v-else-if="drawerMode === 'sessions'" class="dash-drawer__list">
              <li
                v-for="(item, index) in visibleDrawerItems"
                :key="`session-${item.id}`"
              >
                <div
                  class="dash-drawer__row dash-drawer__row--analysis dash-reveal"
                  :style="{ '--dash-delay': `${Math.min(index, 12) * 40}ms` }"
                >
                  <div class="dash-drawer__analysis-copy">
                    <span class="dash-drawer__type">{{ t('dashboard.activity_type_session') }}</span>
                    <span class="dash-drawer__row-title">
                      {{ item.surah_name || t('dashboard.not_started') }}
                      <template v-if="formatItemRange(item)"> · {{ formatItemRange(item) }}</template>
                    </span>
                    <span class="dash-drawer__row-meta">{{ sessionStatusLabel(item.status) }}</span>
                    <time class="dash-drawer__row-time" :datetime="item.occurred_at">
                      {{ formatActivityDate(item.occurred_at) }}
                    </time>
                  </div>
                  <div v-if="canViewAnalysis(item, 'session')" class="dash-drawer__analysis-actions">
                    <button
                      type="button"
                      class="btn btn-primary btn-sm dash-drawer__analysis-cta"
                      :disabled="isAnalysisLoading(item, 'session')"
                      @click="openAnalysisForItem(item, 'session')"
                    >
                      <i class="bi bi-graph-up" aria-hidden="true"></i>
                      {{ t('dashboard.view_analysis') }}
                    </button>
                  </div>
                </div>
              </li>
            </ul>

            <template v-else-if="drawerMode === 'ai_checks'">
              <div
                v-if="!drawerLoading && !drawerError"
                class="dash-drawer__filters dash-drawer__filters--stack"
              >
                <label class="dash-drawer__search">
                  <span class="visually-hidden">{{ t('dashboard.ai_history_search_label') }}</span>
                  <i class="bi bi-search" aria-hidden="true"></i>
                  <input
                    v-model="drawerAiSearch"
                    type="search"
                    class="dash-drawer__search-input"
                    :placeholder="t('dashboard.ai_history_search_placeholder')"
                    autocomplete="off"
                  />
                </label>
                <div class="dash-drawer__filters" role="tablist" :aria-label="t('dashboard.ai_history_filter_label')">
                  <button
                    v-for="filter in aiCheckBandFilters"
                    :key="filter.key"
                    type="button"
                    role="tab"
                    class="dash-drawer__filter"
                    :class="{ 'is-active': drawerAiBandFilter === filter.key }"
                    :aria-selected="drawerAiBandFilter === filter.key ? 'true' : 'false'"
                    @click="drawerAiBandFilter = filter.key"
                  >
                    {{ filter.label }}
                  </button>
                </div>
              </div>
              <p
                v-if="!drawerLoading && !drawerError && !visibleDrawerItems.length"
                class="dash-drawer__status dash-drawer__status--empty dash-drawer__status--inline"
              >
                {{ t('dashboard.ai_history_empty_filtered') }}
              </p>
              <ul v-else class="dash-drawer__list dash-drawer__list--ai-checks">
                <li v-for="(item, index) in visibleDrawerItems" :key="`ai-${item.id}`">
                  <div
                    class="dash-drawer__ai-check dash-reveal"
                    :style="{ '--dash-delay': `${Math.min(index, 12) * 40}ms` }"
                  >
                    <div class="dash-drawer__ai-check-card">
                      <component
                        :is="canViewAnalysis(item, 'attempt') ? 'button' : 'div'"
                        :type="canViewAnalysis(item, 'attempt') ? 'button' : undefined"
                        class="dash-drawer__ai-check-main"
                        :class="{ 'is-unavailable': !canViewAnalysis(item, 'attempt') }"
                        :disabled="canViewAnalysis(item, 'attempt') && isAnalysisLoading(item, 'attempt')"
                        :aria-label="canViewAnalysis(item, 'attempt') ? aiAttemptActionLabel(item) : undefined"
                        @click="canViewAnalysis(item, 'attempt') && openAnalysisForItem(item, 'attempt')"
                      >
                        <span
                          class="dash-drawer__ai-check-score"
                          :class="`is-${aiAttemptTone(item)}`"
                        >{{ aiAttemptScoreShort(item) }}</span>
                        <span class="dash-drawer__ai-check-copy">
                          <span class="dash-drawer__ai-check-title">
                            {{ aiCheckTitle(item) }}
                            <template v-if="formatItemRange(item)"> · {{ formatItemRange(item) }}</template>
                          </span>
                          <span class="dash-drawer__ai-check-meta">
                            <span v-if="aiBandLabel(item.band)">{{ aiBandLabel(item.band) }}</span>
                            <time :datetime="item.occurred_at">{{ formatActivityDate(item.occurred_at) }}</time>
                          </span>
                        </span>
                        <span class="dash-drawer__ai-check-action">{{ canViewAnalysis(item, 'attempt') ? t('dashboard.view_analysis') : t('dashboard.analysis_unavailable') }}</span>
                        <i
                          v-if="canViewAnalysis(item, 'attempt')"
                          class="dash-drawer__ai-check-go"
                          :class="isAnalysisLoading(item, 'attempt') ? 'bi bi-hourglass-split' : 'bi bi-chevron-right'"
                          aria-hidden="true"
                        ></i>
                      </component>
                      <div class="dash-drawer__ai-check-actions">
                        <a
                          v-if="aiCheckRevisionHref(item)"
                          class="btn btn-outline-secondary btn-sm"
                          :href="aiCheckRevisionHref(item)"
                        >
                          <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                          {{ t('dashboard.review_now') }}
                        </a>
                      </div>
                    </div>
                  </div>
                </li>
              </ul>
            </template>

            <div v-else-if="drawerMode === 'achievements'" class="dash-drawer__achievements">
              <AchievementsPanel
                mode="full"
                :items="achievementDrawerItems"
                :tiers="achievementDrawerTiers"
                :next="achievementDrawerNext"
                :active-tier="achievementDrawerActiveTier"
                :unlocked-count="achievementDrawerUnlockedCount"
                :total-count="achievementDrawerTotalCount"
                :locale="localeCode"
                :next-milestone-label="t('dashboard.achievements.section_next')"
                :earned-section-label="t('dashboard.achievements.section_earned')"
                :in-progress-section-label="t('dashboard.achievements.section_in_progress')"
                :summary-template="t('dashboard.achievements.summary_strip', { earned: '{earned}', total: '{total}' })"
                :expand-desc-label="t('dashboard.achievements.expand_desc')"
                :collapse-desc-label="t('dashboard.achievements.collapse_desc')"
                :name-for="achievementName"
                :description-for="achievementDescription"
                :meaning-for="achievementMeaning"
                :how-label-for="achievementHowLabel"
                :status-for="achievementStatusLabel"
                :progress-for="achievementProgressLabel"
                :requirement-for="achievementRequirement"
                :tier-title-for="achievementTierTitle"
                :tier-hint-for="achievementTierHint"
                :unlock-prefix="t('dashboard.achievements.unlocked_on')"
              />
            </div>
            <ul v-else-if="drawerMode === 'murajaah' || drawerMode === 'due'" class="dash-drawer__list dash-drawer__list--murajaah">
              <li v-for="(item, index) in visibleDrawerItems" :key="`${drawerMode}-${item.key}`">
                <div
                  class="dash-drawer__row dash-drawer__row--murajaah dash-reveal"
                  :style="{ '--dash-delay': `${Math.min(index, 12) * 40}ms` }"
                >
                  <div class="dash-drawer__murajaah-copy">
                    <div class="dash-drawer__murajaah-top">
                      <span class="dash-drawer__type">{{ drawerMode === 'due' ? t('dashboard.daily_revision_due') : t('dashboard.daily_revision_weak') }}</span>
                      <span
                        v-if="item.strength"
                        class="dash-strength dash-strength--compact"
                        :class="`dash-strength--${item.strength}`"
                      >
                        {{ strengthLabel(item) }}
                      </span>
                    </div>
                    <span class="dash-drawer__row-title dash-drawer__murajaah-ref">
                      <span v-if="index === 0 && item.strength === 'fragile'" class="dash-murajaah-priority">
                        {{ t('dashboard.revision_priority_start') }}
                      </span>
                      {{ item.surah_name }} · {{ t('dashboard.ayah_n', { n: item.ayah_number }) }}
                    </span>
                    <p class="dash-drawer__row-meta dash-drawer__murajaah-note">{{ murajaahItemHint(item) }}</p>
                  </div>
                  <div class="dash-drawer__murajaah-actions">
                    <a class="btn btn-primary btn-sm dash-drawer__murajaah-cta" :href="reviewNowHref(item)">
                      {{ t('dashboard.review_now') }}
                    </a>
                  </div>
                </div>
              </li>
            </ul>

            <ul v-else-if="drawerMode === 'hifz'" class="dash-drawer__list">
              <li v-for="(group, index) in visibleDrawerItems" :key="`hifz-${group.surah_number}`">
                <div
                  class="dash-drawer__group dash-reveal"
                  :style="{ '--dash-delay': `${Math.min(index, 12) * 40}ms` }"
                >
                  <div class="dash-drawer__group-head">
                    <span class="dash-drawer__row-title">{{ group.surah_name }}</span>
                    <span class="dash-drawer__row-meta">
                      {{ t('dashboard.drawer_hifz_memorised', { n: group.memorised_count }) }}
                      · {{ t('dashboard.drawer_hifz_in_progress', { n: group.learning_count }) }}
                    </span>
                  </div>
                  <p v-if="group.memorised_ayahs.length" class="dash-drawer__ayahs">
                    {{ group.memorised_ayahs.map((n) => t('dashboard.ayah_n', { n })).join(' · ') }}
                  </p>
                </div>
              </li>
            </ul>
            </div>
    </TeacherDialog>

    <TeacherDialog
      ref="selfAssessmentDialog"
      :open="Boolean(reflectionPrompt)"
      :title="t('dashboard.assignment_self_assessment_title')"
      :close-label="t('common.close')"
      :busy="reflectionSaving"
      :dirty="reflectionFeeling !== reflectionInitialFeeling || reflectionHelp !== reflectionInitialHelp"
      size="md"
      class="learner-self-assessment"
      @close="closeSelfAssessment"
    >
      <template #pills><span class="teacher-meta">{{ reflectionPrompt?.title }}</span></template>
        <div class="learner-self-assessment__body">
          <p class="learner-self-assessment__intro">{{ t('dashboard.assignment_self_assessment_intro') }}</p>
          <div class="learner-self-assessment__choices" role="radiogroup" :aria-label="t('dashboard.assignment_self_assessment_title')">
            <label
              v-for="option in reflectionFeelingOptions"
              :key="option"
              class="learner-self-assessment__choice"
              :class="{ 'is-selected': reflectionFeeling === option }"
            >
              <input v-model="reflectionFeeling" class="visually-hidden" type="radio" name="student-self-assessment" :value="option" />
              <i :class="reflectionFeelingIcon(option)" aria-hidden="true"></i>
              {{ t(`dashboard.assignment_self_assessment_${option}`) }}
            </label>
          </div>
          <label class="learner-self-assessment__comment">
            <span>{{ t('dashboard.assignment_self_assessment_comment') }}</span>
            <textarea v-model="reflectionHelp" class="form-control" rows="3" maxlength="500" :placeholder="t('dashboard.assignment_self_assessment_comment_placeholder')"></textarea>
            <small>{{ t('dashboard.assignment_self_assessment_score_note') }}</small>
          </label>
          <p v-if="supportError" class="learner-teacher__alert alert alert-danger" role="alert">{{ supportError }}</p>
        </div>
        <template #footer>
          <button
            type="button"
            class="btn btn-primary"
            :disabled="!reflectionFeeling || reflectionSaving"
            @click="reflectionPrompt.mode === 'before' ? submitSupportAssignment(true) : saveReflection()"
          >
            {{ reflectionPrompt.mode === 'before' ? t('dashboard.assignment_self_assessment_submit') : t('dashboard.assignment_self_assessment_save') }}
          </button>
          <button
            v-if="reflectionPrompt.mode === 'before'"
            type="button"
            class="btn btn-outline-secondary"
            :disabled="reflectionSaving"
            @click="submitSupportAssignment(false)"
          >{{ t('dashboard.assignment_self_assessment_submit_without') }}</button>
          <button v-else type="button" class="btn btn-outline-secondary" :disabled="reflectionSaving" @click="$refs.selfAssessmentDialog?.requestClose()">{{ t('dashboard.home_reflection_skip') }}</button>
        </template>
    </TeacherDialog>

    <SessionAnalysisModal
      :open="analysisModalOpen && analysisSourceKind !== 'attempt'"
      :loading="analysisLoading"
      :error="analysisError"
      :empty="!analysisLoading && !analysisError && analysisModalOpen && !analysisView?.hasContent"
      :analysis="analysisView"
      :title="t('memorisation.session_analytics_overview')"
      :close-label="t('common.close')"
      :loading-label="t('memorisation.preparing_analytics')"
      :error-title="t('memorisation.analyticsEmpty.modalErrorTitle')"
      :error-desc="t('memorisation.analyticsEmpty.modalErrorDesc')"
      :error-action-label="t('dashboard.retry')"
      error-action="retry"
      :empty-title="t('memorisation.analyticsEmpty.modalEmptyTitle')"
      :empty-desc="t('dashboard.analysis_empty_desc')"
      :ai-results-title="t('memorisation.recite_check_results')"
      :ai-results-subtitle="t('memorisation.saved_word_checks_for_this_session_range')"
      :words-title="t('dashboard.analysis_words_title')"
      :recitation-label="t('dashboard.analysis_recitation_label')"
      :correct-ayah-label="t('dashboard.analysis_correct_ayah_label')"
      :not-recited-label="t('dashboard.analysis_not_recited_label')"
      :recommendations-title="t('dashboard.analysis_recommendations_title')"
      :audio-title="t('dashboard.analysis_audio_title')"
      :no-recommendations="t('dashboard.analysis_no_recommendations')"
      :audio-unavailable="t('dashboard.analysis_audio_unavailable')"
      :audio-expired="t('dashboard.ai_recite.audio_expired')"
      :play-label="t('dashboard.ai_recite.play')"
      :pause-label="t('dashboard.ai_recite.pause')"
      :restart-label="t('dashboard.ai_recite.restart')"
      :memorisation-base-path="memorisationUrl"
      @close="closeSessionAnalysis"
      @retry="retrySessionAnalysis"
    />

    <BasicAnalyticsModal
      :open="basicAnalyticsOpen"
      :cards="basicAnalyticsCards"
      :progress-cards="basicAnalyticsProgressCards"
      :period-label="t('dashboard.learning_period', { days: chartDays })"
      @close="closeBasicAnalytics"
    />

    <AdvancedAnalyticsModal
      :open="advancedAnalyticsOpen"
      @close="closeAdvancedAnalytics"
    />

    <WorkspaceAiReciteResultModal
      v-if="analysisModalOpen && analysisSourceKind === 'attempt'"
      :theme="dashboardTheme"
      :open="analysisModalOpen"
      :loading="analysisLoading"
      :error="analysisError"
      :empty="!analysisLoading && !analysisError && analysisModalOpen && !analysisView?.hasContent"
      :view="analysisView"
      :title="analysisView?.headerTitle || t('memorisation.recite_check_results')"
      :subtitle="analysisView?.headerLead || ''"
      :close-label="t('common.close')"
      :try-again-label="t('memorisation.amd.tryAgain')"
      :your-result-label="t('memorisation.postSession.recommendation.yourResult')"
      :beta-badge-label="t('memorisation.postSession.recommendation.aiRecitationBeta')"
      :disclaimer-label="t('memorisation.amd.disclaimerShort') || t('memorisation.postSession.recommendation.aiDisclaimer')"
      :details-section-label="t('memorisation.postSession.recommendation.viewDetails')"
      :view-details-label="t('memorisation.postSession.recommendation.viewDetails')"
      :hide-details-label="t('memorisation.postSession.recommendation.hideDetails')"
      :result-stats-aria-label="t('memorisation.postSession.recommendation.resultStats')"
      :ai-results-aria-label="t('memorisation.a11y.aiMemorisationResult')"
      :colour-meter-aria-label="t('memorisation.aiCheck.colourMeterAria')"
      :audio-title="t('dashboard.analysis_audio_title')"
      :play-label="t('dashboard.ai_recite.play')"
      :pause-label="t('dashboard.ai_recite.pause')"
      :restart-label="t('dashboard.ai_recite.restart')"
      :error-title="t('memorisation.analyticsEmpty.modalErrorTitle')"
      :error-desc="t('memorisation.analyticsEmpty.modalErrorDesc')"
      :empty-title="t('memorisation.analyticsEmpty.modalEmptyTitle')"
      :empty-desc="t('dashboard.analysis_empty_desc')"
      :attempt-saved="true"
      save-state="saved"
      :saved-label="t('dashboard.ai_recite.attempt_saved') || 'Test has been saved.'"
      results-href=""
      :results-label="''"
      :show-back-to-progress="true"
      :back-to-progress-label="t('memorisation.back_to_progress') || 'Check progress'"
      :mutashabihat-title="t('memorisation.mutashabihat.driftTitle')"
      :mutashabihat-lead="t('memorisation.mutashabihat.driftLead')"
      :compare-differences-label="t('memorisation.mutashabihat.compareDifferences')"
      @close="closeSessionAnalysis"
      @try-again="retrySavedReciteAttempt"
      @back-to-progress="closeSessionAnalysis"
    />

    <AchievementUnlockToast
      :queue="achievementUnlockQueue"
      :kicker="t('dashboard.achievements.unlock_kicker')"
      :dismiss-label="t('common.close')"
      :title-for="achievementName"
      :message-for="achievementUnlockMessage"
      @acknowledge="acknowledgeAchievementUnlock"
    />

    <SessionVoiceAssistant
      v-if="auth.session_voice_enabled && sessionVoiceOpen"
      :theme="darkTheme ? 'dark' : 'light'"
      :memorisation-url="auth.memorisation_url || '/memorisation'"
      :phrase-hints="auth.session_voice_hints || []"
      @close="closeSessionVoice"
    />
  </main>
</template>

<script>
import { installMobileWorkspaceRefresh } from '../scripts/mobile/mobileWorkspaceRefresh'
import { learnerMobileRefreshBlocked, runLearnerMobileRefresh } from '../scripts/mobile/learnerMobileRefresh'
import { readCoarseMobileShell } from '../scripts/mobile/mobilePullRefresh'
import { defineAsyncComponent } from 'vue'
import { learningApi } from '../scripts/api/learning'
import NetworkFallback from '../components/NetworkFallback.vue'
import ConnectPrompt from '../components/ConnectPrompt.vue'
import TeacherNav from '../components/teacher/TeacherNav.vue'
import WorkspaceMetricGrid from '../components/shared/WorkspaceMetricGrid.vue'
import WorkspaceFilterTabs from '../components/shared/WorkspaceFilterTabs.vue'
import StudentContinueCard from '../components/dashboard/StudentContinueCard.vue'
import LearnerDailyChecklist from '../components/dashboard/LearnerDailyChecklist.vue'
import IndividualProgressPage from '../components/dashboard/IndividualProgressPage.vue'
import TeacherKpiGrid from '../components/teacher/TeacherKpiGrid.vue'
import TeacherEmpty from '../components/teacher/TeacherEmpty.vue'
import LearnerSettingsSection from '../components/teacher/LearnerSettingsSection.vue'
import LearnerStudentNotifications from '../components/teacher/LearnerStudentNotifications.vue'
import LearnerTeacherSection from '../components/teacher/LearnerTeacherSection.vue'
import TeacherDialog from '../components/teacher/TeacherDialog.vue'
import { applyAssignmentThreadUpdate } from '../scripts/teacher/learnerTaskThread.js'
import { startVisiblePoll } from '../scripts/teacher/pollWhenVisible'
import { latestLearnerHomeFeedback } from '../scripts/teacher/learnerHome.js'
import {
  buildHomeAttentionRows,
  homeAttentionAssignmentIds,
  homeAttentionTailRows,
  homeNextActionItem,
  homeUpcomingAssignments,
} from '../scripts/dashboard/studentHome.js'
import { buildStudentPracticeTools, practiceReturnHref, practiceToolHref, STUDENT_HOME_PRACTICE_TOOL_IDS } from '../scripts/dashboard/studentPractice.js'
import { assignmentInDailyChecklist } from '../scripts/dashboard/studentDailyChecklist.js'
import { isLearnerSubmitted, isLearnerTaskApproved, learnerPrimaryActionKey, mergeFeedbackReadState, persistFeedbackRead, readFeedbackReadMap } from '../scripts/teacher/learnerDashboard.js'
import { formatTaskDueUrgency, resolveDisplayTaskState, TASK_STATE, taskStateLabelKey } from '../scripts/teacher/taskState.js'
import { homeworkLearnerStatusClass, homeworkStatusLabelKey, resolveHomeworkIndicator } from '../scripts/learning/homeworkStatus.js'
import LearnerMyLearningPlan from '../components/teacher/LearnerMyLearningPlan.vue'
import { assignmentProgressLabel } from '../scripts/teacher/formatters.js'
import { formatAppDate, formatRelativeTime, unwrapLocale } from '../utils/i18nFormat.js'
import { formatMessageClock } from '../utils/appDateTime.js'
import { assignmentDisplayLabel } from '../scripts/teacher/taskTypes.js'
import { formatLearnerDisplayDate } from '../utils/learnerDisplayDate.js'
import DashAnimatedNumber from '../components/DashAnimatedNumber.vue'
import { buildSessionAnalysisView } from '../scripts/sessionAnalysis/buildSessionAnalysisView'
import { buildWorkspaceAiReciteResultView } from '../scripts/workspaceAiRecite/buildWorkspaceAiReciteResultView.js'
import { withStrictMadaniResultGlyphs } from '../scripts/workspaceAiRecite/strictMadaniResultView.js'
import { loadMadaniAyahGlyphs } from '../scripts/mushaf/madaniSnippetGlyphs.js'
import { classifyRequestFailure, subscribeNetworkStatus } from '../utils/networkStatus'
import { pushAppToast } from '../utils/appToast'
import { activeSessionSnapshotKey } from '../utils/mutqinStorageKeys'
import { progressBarDisplay } from '../utils/progressDisplay'
import { buildDashboardAiReciteStatsView } from '../scripts/dashboardAiRecite/buildStatsView'
import { loadAyah } from '../scripts/dashboardAiRecite/ayahText'
import { loadTeacherMadaniAyah, overlayMadaniGlyphs } from '../scripts/teacher/madaniDisplayWords.js'
import {
  buildAttemptAyahFeedback,
  feedbackInsightKey,
  resolveWordCounts,
} from '../scripts/dashboardAiRecite/attemptFeedback'
import {
  buildCheckAgainHref,
  buildReviewHref,
  compatibleAttemptDelta,
  paintReferenceWords,
  presentationTone as presentationToneForScore,
  stashPreviousAiCheck,
} from '../scripts/dashboard/progressView'
import DashAiReciteAttemptCard from '../components/dashboard/DashAiReciteAttemptCard.vue'
import TeacherPageHeader from '../components/teacher/TeacherPageHeader.vue'
import TeacherPagination from '../components/teacher/TeacherPagination.vue'
import TeacherWorkspaceSkeleton from '../components/teacher/TeacherWorkspaceSkeleton.vue'
import {
  activityActiveFilterCount,
  activityFiltersFromSearch,
  activityHistoryGroupLabel,
  dedupeActivityItems,
  syncActivityFiltersUrl,
} from '../scripts/dashboard/studentActivity.js'
import LearnerStudentMessages from '../components/teacher/LearnerStudentMessages.vue'
import { pickDashboardPrimaryKind } from '../scripts/dashboard/primaryAction'
import { learnerConnectionPhase, learnerHasLearningNetwork } from '../scripts/dashboard/learnerConnection'
import { learnerCircleCompactSummary } from '../scripts/dashboard/learnerCirclePresentation'
import {
  studentNavItems as buildStudentNavItems,
  individualNavItems as buildIndividualNavItems,
  studentMobilePrimaryNav as buildStudentMobilePrimaryNav,
  studentMobileMoreNav as buildStudentMobileMoreNav,
  normalizeStudentDashboardPane,
  normalizeIndividualDashboardPane,
  normalizeIndividualProfileSection,
  individualDashboardPaneFromLocation,
  individualDashboardUrlForPane,
  individualProfileSectionFromLocation,
  studentDashboardHistoryState,
  studentDashboardPaneFromHistory,
  studentDashboardPaneFromLocation,
  studentLearningSectionFromLocation,
  studentDashboardReturnHref,
  studentDashboardUrlForPane,
  progressWindowFromSearch,
  progressCustomRangeFromSearch,
} from '../scripts/dashboard/studentDashboardNavigation.js'
import { withMetricScope } from '../scripts/teacher/homeworkMonitor.js'
import {
  buildProgressOverviewGroups,
  filterWeakPassagesForDisplay,
  flattenProgressOverviewStats,
  inclusiveCalendarDays,
  mapWordingPassageRows,
  progressOverviewLeadLine,
  progressSectionDeepLinks,
  recitationChecksReconciliationNote,
  wordingTrendSummary,
} from '../scripts/dashboard/studentProgressView.js'
import { buildWeeklyLearningSummaryView } from '../scripts/dashboard/studentProgressWeeklySummary.js'
import {
  buildAssessmentProvenanceLine,
  buildLearningTargetRows,
  buildNeedsPracticeRows,
  buildPerformanceOverviewCards,
  buildRecallLine,
  buildSupplementaryMetricsLine,
  buildTrackRows,
  compactTrendBars,
  defaultProgressCustomRange,
  mapActionableLinks,
  needsPracticeKindLabel,
  performanceComparisonLine,
  performanceDeltaLabel,
} from '../scripts/dashboard/studentLearnerPerformanceView.js'
import { formatShortDate, todayIso } from '../scripts/advancedAnalytics/dateRange.js'
import ParentSimpleBarChart from '../components/parent/ParentSimpleBarChart.vue'
import { dailyMutqinHref, memorisationGoalHref } from '../scripts/session/sessionGoal'
import { feedbackPracticeHref as revisionHrefFromFeedback, practiceRevisionHref } from '../scripts/dashboardAiRecite/studentFeedback.js'
import {
  learnerAssignmentCategoryLabel,
  learnerHomeworkFamily,
  learnerHomeworkFamilyLabel,
  filterLearningAssignments,
} from '../scripts/dashboard/learnerLearningView.js'
import { hifzStageTerm } from '../scripts/mutqin/productGlossary.js'
import { recitationAccuracyBand } from '../scripts/engine/recitationThresholds.js'
import {
  clearAiAssessmentRetry,
  clearSessionCompletionRetry,
  consumeDashboardRefreshAfterSession,
  peekDashboardRefreshAfterSession,
  readAiAssessmentRetry,
  readSessionCompletionRetry,
} from '../scripts/session/postSessionDashboardFlow'
import { trackEvent as trackAckeeEvent, ACKEE_EVENTS } from '../scripts/analytics/ackee.js'
import { PRODUCT_EVENTS, trackProductEvent } from '../scripts/analytics/productEvents.js'
import DashboardAchievementsWidget from '../components/achievements/DashboardAchievementsWidget.vue'
import AchievementsPanel from '../components/achievements/AchievementsPanel.vue'
import AchievementUnlockToast from '../components/achievements/AchievementUnlockToast.vue'
/* Workspace + student pane styles ship in teacher-dashboard.css and student-dashboard.css (see layouts/app.blade.php). */
import '../components/achievements/achievements.css'
import './individual-progress.css'

const SessionAnalysisModal = defineAsyncComponent(() => import(
  /* webpackChunkName: "session-analysis-modal" */
  '../components/SessionAnalysisModal.vue'
))

const SessionVoiceAssistant = defineAsyncComponent(() => import(
  /* webpackChunkName: "session-voice-rt" */
  '../components/SessionVoiceAssistant.vue'
))

const WorkspaceAiReciteResultModal = defineAsyncComponent(() => import(
  /* webpackChunkName: "workspace-recite-result" */
  '../components/WorkspaceAiReciteResultModal.vue'
))

const BasicAnalyticsModal = defineAsyncComponent(() => import(
  /* webpackChunkName: "basic-analytics-modal" */
  '../components/basicAnalytics/BasicAnalyticsModal.vue'
))
const AdvancedAnalyticsModal = defineAsyncComponent(() => import(
  /* webpackChunkName: "advanced-analytics-modal" */
  '../components/advancedAnalytics/AdvancedAnalyticsModal.vue'
))

const METRIC_META = [
  { key: 'completed_sessions', tone: 'success', labelKey: 'metric_completed', hintKey: 'metric_completed_hint', drawer: 'sessions', icon: 'bi bi-journal-check' },
  { key: 'saved_sessions', tone: 'accent', labelKey: 'metric_saved', hintKey: 'metric_saved_hint', hrefPanel: 'saved', icon: 'bi bi-bookmark-heart' },
  { key: 'memorised_ayahs', tone: 'info', labelKey: 'metric_memorised', hintKey: 'metric_memorised_hint', altHintKey: 'metric_completed_ayahs_hint', drawer: 'hifz', icon: 'bi bi-stars' },
]

const DRAWER_TITLES = {
  activity: 'drawer_activity_title',
  sessions: 'drawer_sessions_title',
  ai_checks: 'drawer_ai_title',
  notes: 'drawer_notes_title',
  hifz: 'drawer_hifz_title',
  murajaah: 'drawer_murajaah_title',
  due: 'drawer_due_title',
  achievements: 'achievements.drawer_title',
}

const DRAWER_SUBTITLES = {
  activity: 'drawer_activity_subtitle',
  sessions: 'drawer_sessions_subtitle',
  ai_checks: 'drawer_ai_subtitle',
  notes: 'drawer_notes_subtitle',
  hifz: 'drawer_hifz_subtitle',
  murajaah: 'drawer_murajaah_subtitle',
  due: 'drawer_due_subtitle',
  achievements: 'achievements.drawer_subtitle',
}

const DRAWER_EMPTY = {
  activity: 'drawer_activity_empty',
  sessions: 'drawer_sessions_empty',
  ai_checks: 'drawer_ai_empty',
  notes: 'drawer_notes_empty',
  hifz: 'drawer_hifz_empty',
  murajaah: 'drawer_murajaah_empty',
  due: 'drawer_due_empty',
  achievements: 'achievements.empty_title',
}

const DRAWER_ICONS = {
  activity: 'bi bi-clock-history',
  sessions: 'bi bi-journal-check',
  ai_checks: 'bi bi-mic',
  notes: 'bi bi-journal-text',
  hifz: 'bi bi-journal-bookmark',
  murajaah: 'bi bi-arrow-repeat',
  due: 'bi bi-calendar-check',
  achievements: 'bi bi-award',
}

export default {
  name: 'UserDashboard',
  components: {
    NetworkFallback,
    ConnectPrompt,
    TeacherNav,
    WorkspaceMetricGrid,
    WorkspaceFilterTabs,
    TeacherKpiGrid,
    StudentContinueCard,
    LearnerDailyChecklist,
    IndividualProgressPage,
    TeacherEmpty,
    LearnerSettingsSection,
    LearnerTeacherSection,
    LearnerStudentNotifications,
    LearnerStudentMessages,
    TeacherPageHeader,
    TeacherPagination,
    TeacherWorkspaceSkeleton,
    TeacherDialog,
    LearnerMyLearningPlan,
    DashAnimatedNumber,
    DashAiReciteAttemptCard,
    SessionAnalysisModal,
    WorkspaceAiReciteResultModal,
    BasicAnalyticsModal,
    AdvancedAnalyticsModal,
    SessionVoiceAssistant,
    DashboardAchievementsWidget,
    AchievementsPanel,
    AchievementUnlockToast,
    ParentSimpleBarChart,
  },
  props: {
    auth: { type: Object, default: () => ({}) },
    initialData: { type: Object, default: null },
  },
  data() {
    const postSessionMarker = peekDashboardRefreshAfterSession()
    const forceFresh = !!postSessionMarker
    const initial = forceFresh ? null : this.sanitizePayload(this.initialData)
    return {
      data: initial,
      loading: !initial,
      error: false,
      failureKind: 'failure',
      chartDays: 30,
      individualProgressTick: 0,
      progressSnapshot: null,
      progressSnapshotLoading: false,
      progressSnapshotError: false,
      progressSnapshotRequest: 0,
      progressSnapshotCacheToken: '',
      progressPeriodWindow: 'month',
      progressCustomFrom: '',
      progressCustomTo: '',
      chartReady: true,
      reduceMotion: false,
      lastSyncedAt: initial?.meta?.generated_at || null,
      syncState: initial ? 'ready' : 'loading',
      lastDashboardFetchedAt: initial ? Date.now() : 0,
      lastChartFingerprint: '',
      dashboardQuietTtlMs: 45000,
      homeNotificationsExpanded: false,
      studentNoticeUnread: 0,
      postSessionCompletedSessionId: Number(postSessionMarker?.completedSessionId || 0) || null,
      visibilityHandler: null,
      focusHandler: null,
      escapeHandler: null,
      drawerMode: null,
      drawerItems: [],
      drawerLoading: false,
      drawerError: false,
      drawerRequestId: 0,
      dashboardRequestId: 0,
      activityFilter: 'all',
      drawerAiSearch: '',
      drawerAiBandFilter: 'all',
      darkTheme: false,
      themeObserver: null,
      activeSessionSnapshot: null,
      analysisModalOpen: false,
      analysisLoading: false,
      analysisError: false,
      analysisView: null,
      analysisSourceKind: null,
      analysisSourceId: null,
      analysisSourceKey: '',
      analysisRequestId: 0,
      basicAnalyticsOpen: false,
      advancedAnalyticsOpen: false,
      entitlementTick: 0,
      aiReciteStats: initial?.ai_recite_stats || null,
      aiReciteLoading: false,
      aiReciteError: false,
      aiReciteRequestId: 0,
      sessionVoiceOpen: false,
      achievementUnlockQueue: [],
      achievementDrawerItems: [],
      achievementDrawerTiers: [],
      achievementDrawerNext: null,
      achievementDrawerActiveTier: '',
      achievementDrawerUnlockedCount: null,
      achievementDrawerTotalCount: null,
      achievementNotifiedIds: {},
      support: null,
      supportLoading: false,
      supportRequestId: 0,
      supportError: '',
      learnerCircle: null,
      learnerCircleLoading: false,
      learnerCircleRequestId: 0,
      learnerCircleError: '',
      assignmentSavingId: 0,
      feedbackReadVersion: 0,
      messagesPickTeacherId: null,
      learnerRecordOpened: false,
      assignmentCompletionMessage: '',
      reflectionPrompt: null,
      reflectionFeeling: '',
      reflectionHelp: '',
      reflectionInitialFeeling: '',
      reflectionInitialHelp: '',
      reflectionSaving: false,
      assignmentCompletionTimer: null,
      assignmentFailedItem: null,
      historyItems: [],
      historyLoading: false,
      historyError: false,
      historyFilter: 'all',
      historyPage: 1,
      historyExpanded: false,
      historyPreviewCount: 5,
      historyPageSize: 20,
      historyPageHasMore: false,
      historyNextOffset: null,
      historyRequest: 0,
      historyLoadingMore: false,
      activityType: 'all',
      activityArea: 'all',
      activityStatus: 'all',
      activityFrom: '',
      activityTo: '',
      activityFiltersOpen: false,
      historyDetailExpandedId: '',
      progressRangesOpen: false,
      activityKind: '',
      revisitAyahText: {},
      expandedAttemptId: null,
      expandedLoading: false,
      expandedError: false,
      expandedComparison: null,
      expandedDetailCache: {},
      collapsedSections: { 'learning-connections': true },
      collapsedCards: {},
      progressActiveSection: 'dash-progress',
      individualProgressSection: 'overview',
      individualProfileSection: 'general',
      studentPane: typeof window === 'undefined'
        ? 'home'
        : (this.auth?.student_platform === true
          ? studentDashboardPaneFromLocation(window.location, 'home')
          : individualDashboardPaneFromLocation(window.location, 'home')),
      learningSection: typeof window === 'undefined'
        ? 'homework'
        : studentLearningSectionFromLocation(window.location),
      paneScrollPositions: {},
      dashboardPopstateHandler: null,
      dashboardPreviousScrollRestoration: null,
      learnerHeaderHeight: 76,
      learnerHeaderObserver: null,
      revisionSnoozingId: 0,
      revisionPrefsSaving: false,
      narrowLayout: false,
      activityLayoutMedia: null,
    }
  },
  computed: {
    dashboardTheme() {
      if (typeof document === 'undefined') return this.darkTheme ? 'dark' : 'light'
      return document.documentElement.getAttribute('data-theme') || (this.darkTheme ? 'dark' : 'light')
    },
    memorisationUrl() {
      return this.auth?.memorisation_url || '/memorisation'
    },
    studentPlatform() {
      return this.auth?.student_platform === true
    },
    learnerLearningNetworkConnected() {
      return learnerHasLearningNetwork({
        auth: this.auth,
        support: this.support,
        supportLoading: this.supportLoading,
      })
    },
    messagingEnabled() {
      return this.learnerLearningNetworkConnected
    },
    messagingRestricted() {
      const teachers = this.support?.circle?.teachers
      if (!Array.isArray(teachers) || !teachers.length) return false
      return teachers.every((teacher) => teacher.can_message === false)
    },
    studentDirectThreads() {
      const circleTeachers = Array.isArray(this.support?.circle?.teachers) ? this.support.circle.teachers : []
      const threadMap = new Map(
        (Array.isArray(this.support?.direct_threads) ? this.support.direct_threads : []).map((row) => [Number(row.teacher_id), row]),
      )
      const rows = circleTeachers.length
        ? circleTeachers.map((teacher) => {
          const thread = threadMap.get(Number(teacher.id))
          return {
            teacher_id: teacher.id,
            teacher_name: teacher.name || thread?.teacher_name,
            class_names: thread?.class_names || [],
            institution_name: thread?.institution_name || '',
            can_message: teacher.can_message,
            messages: thread?.messages || [],
            unread_count: thread?.unread_count,
          }
        })
        : (this.support?.direct_threads || [])
      return rows.filter((row) => row?.teacher_id)
    },
    studentNavItems() {
      if (!this.studentPlatform) return buildIndividualNavItems()
      return buildStudentNavItems({
        messaging: this.messagingEnabled,
      })
    },
    studentMobilePrimaryNav() {
      if (!this.studentPlatform) return buildIndividualNavItems()
      return buildStudentMobilePrimaryNav({
        messaging: this.messagingEnabled,
      })
    },
    studentMobileMoreNav() {
      if (!this.studentPlatform) return []
      return buildStudentMobileMoreNav({
        teacherSection: this.auth?.learner_teacher_section_enabled === true,
        savedSessionsHref: this.savedSessionsHref,
      })
    },
    showLearnerSettings() {
      if (this.studentPlatform) return this.studentPane === 'settings'
      return this.studentPane === 'profile'
    },
    learnerSettingsFocus() {
      if (this.studentPlatform) return ''
      return normalizeIndividualProfileSection(this.individualProfileSection, 'general')
    },
    individualStartAction() {
      return {
        kind: 'start',
        href: this.memorisationUrl,
        label: this.t('dashboard.home_your_practice'),
        title: this.t('dashboard.hero_section_hint'),
        cta: this.t('dashboard.cta_start'),
        icon: 'bi bi-book',
        ariaLabel: this.t('dashboard.hero_section_hint'),
      }
    },
    navBadges() {
      void this.feedbackReadVersion
      const raw = Array.isArray(this.support?.learning?.feedback_inbox) ? this.support.learning.feedback_inbox : []
      const threadTeachers = new Set(this.studentDirectThreads.map(thread => Number(thread.teacher_id)))
      const feedbackUnread = mergeFeedbackReadState(raw, readFeedbackReadMap()).filter((item) => item.unread && !threadTeachers.has(Number(item.teacher_id))).length
      const dmUnread = this.studentDirectThreads.reduce(
        (sum, thread) => sum + (thread.unread_count ?? (thread.messages || []).filter((message) => message.unread && message.sender === 'teacher').length),
        0,
      )
      const total = feedbackUnread + dmUnread
      const badges = {}
      if (total > 0) badges.messages = total
      const notices = Number(this.studentNoticeUnread || 0)
      if (notices > 0) {
        badges.home = notices
        if (this.messagingEnabled) badges.messages = Number(badges.messages || 0) + notices
      }
      return badges
    },
    freshMemoriseHref() {
      return memorisationGoalHref(this.memorisationUrl, 'memorise')
    },
    dailyMutqinEntryHref() {
      const practice = this.data?.daily_revision?.recommended_practice
        || this.data?.recommended_next
        || null
      const recommendation = Number(practice?.id || practice?.recommendation_id || 0)
      const surah = Number(
        practice?.surah_number
        || practice?.surah
        || this.journeyContinue?.surah_number
        || this.data?.continue?.surah_number
        || 0,
      )
      const from = Number(
        practice?.ayah_start
        || practice?.from
        || this.journeyContinue?.ayah_start
        || this.data?.continue?.ayah_start
        || 0,
      )
      const to = Number(
        practice?.ayah_end
        || practice?.to
        || this.journeyContinue?.ayah_end
        || this.data?.continue?.ayah_end
        || from
        || 0,
      )
      return dailyMutqinHref(this.memorisationUrl, {
        recommendation: recommendation || undefined,
        surah: surah || undefined,
        from: from || undefined,
        to: to || undefined,
      })
    },
    todaysFocusHint() {
      const focus = this.data?.retention?.todays_focus
      if (focus?.detail) {
        const label = String(focus.label || '').trim()
        const detail = String(focus.detail || '').trim()
        if (label && detail) return `${label}: ${detail}`
        return detail || label || ''
      }
      return ''
    },
    testRecitationHref() {
      return memorisationGoalHref(this.memorisationUrl, 'test')
    },
    revisePracticeHref() {
      return memorisationGoalHref(this.memorisationUrl, 'revise')
    },
    canUseAdvancedAnalytics() {
      void this.entitlementTick
      const level = typeof window !== 'undefined' ? window.mutqinEntitlements?.features?.analytics : null
      if (level) return level === 'advanced'
      return this.auth?.advanced_analytics_enabled === true
    },
    platformSwitchOptions() {
      const platforms = []
      platforms.push({ id: 'learner' })
      if (this.auth.teacher_dashboard_url) platforms.push({ id: 'teacher' })
      if (this.auth.parent_dashboard_url) platforms.push({ id: 'parent' })
      return platforms.length > 1 ? platforms : []
    },
    showLearnerTeacherSection() {
      return this.auth?.learner_teacher_section_enabled === true
        && this.learnerLearningNetworkConnected
    },
    activeLearnerCircle() {
      return this.support?.circle || this.learnerCircle
    },
    learnerTeachersClassesCount() {
      const circle = this.activeLearnerCircle
      const teachers = Array.isArray(circle?.teachers) ? circle.teachers.length : 0
      const memberships = Array.isArray(circle?.memberships)
        ? circle.memberships.filter((row) => row.status === 'pending' || row.status === 'approved').length
        : 0
      return teachers + memberships
    },
    learnerConnectionStatus() {
      const phase = learnerConnectionPhase(this.activeLearnerCircle)
      if (phase === 'connected') return this.t('ui.connections_status_connected')
      if (phase === 'pending') return this.t('ui.connections_status_partial')
      if (this.auth?.learner_teacher_section_enabled) return this.t('ui.connections_status_none')
      return ''
    },
    learnerConnectionPhaseLabel() {
      return learnerConnectionPhase(this.activeLearnerCircle)
    },
    learnerConnectionsHubSummary() {
      return learnerCircleCompactSummary(this.activeLearnerCircle, (key, params) => this.t(key, params))
    },
    learnerConnectSettingsHref() {
      if (typeof window === 'undefined') return '/dashboard?tab=settings'
      return studentDashboardReturnHref(window.location.href, 'settings')
    },
    showLearnerConnectPrompt() {
      return this.auth?.learner_teacher_section_enabled === true
        && this.studentPane === 'home'
        && !this.supportLoading
        && !this.learnerCircleLoading
        && learnerConnectionPhase(this.activeLearnerCircle) === 'none'
    },
    homeFeedback() {
      void this.feedbackReadVersion
      const item = this.showLearnerTeacherSection ? latestLearnerHomeFeedback(this.support) : null
      if (!item) return null
      return mergeFeedbackReadState([item], readFeedbackReadMap())[0] || null
    },
    homePlan() {
      return this.support?.learning_plan || null
    },
    supportAssignments() {
      return Array.isArray(this.support?.assignments) ? this.support.assignments : []
    },
    showHomeDailyChecklist() {
      return this.showLearnerTeacherSection && !this.supportLoading && !this.supportError && Boolean(this.support)
    },
    viewerTimeZone() {
      return this.support?.viewer_timezone || this.auth?.timezone || ''
    },
    learnerPlans() {
      const plans = this.support?.circle?.learning_plans
      if (Array.isArray(plans) && plans.length) return plans
      return [this.homePlan]
    },
    homeAttentionRows() {
      if (!this.showLearnerTeacherSection || !this.support) return []
      const unread = this.homeFeedback?.unread ? this.homeFeedback : null
      return buildHomeAttentionRows(this.support.assignments, unread)
    },
    homeNextAction() {
      if (!this.showLearnerTeacherSection || this.supportLoading || this.supportError || !this.support) return null
      return homeNextActionItem(this.homeAttentionRows)
    },
    homeMoreAttentionRows() {
      return homeAttentionTailRows(this.homeAttentionRows, this.homeNextAction)
        .filter((item) => item.kind !== 'assignment' || !assignmentInDailyChecklist(item.row, new Date(), this.viewerTimeZone))
    },
    homeRecentFeedback() {
      const feedback = this.homeFeedback
      if (!feedback) return null
      return this.homeAttentionRows.some((item) => item.kind === 'feedback') ? null : feedback
    },
    showHomeNextAction() {
      return !!this.homeNextAction
    },
    homeNextActionTitleId() {
      return 'learner-home-next-action'
    },
    homeContinueEyebrow() {
      return this.t('dashboard.home_your_practice')
    },
    homeUpcomingTasks() {
      if (!this.showLearnerTeacherSection || !this.support) return []
      return homeUpcomingAssignments(
        this.support.assignments,
        homeAttentionAssignmentIds(this.homeAttentionRows),
      )
    },
    showHomeAttentionSection() {
      if (!this.showLearnerTeacherSection) return false
      if (this.supportError) return true
      if (this.supportLoading && !this.support) return true
      return this.homeMoreAttentionRows.length > 0
    },
    showHomeNoAssignmentsNote() {
      if (!this.showLearnerTeacherSection || !this.support || this.supportLoading || this.supportError) return false
      if (this.homeAttentionRows.length || this.homeUpcomingTasks.length) return false
      const assignments = Array.isArray(this.support?.assignments) ? this.support.assignments : []
      return assignments.length === 0
    },
    isNewStudentHome() {
      return !this.hasMemorisationHistory
    },
    homeWelcomeContext() {
      if (this.showHomeNextAction) return ''
      const row = this.homeAttentionRows.find((item) => item.kind === 'assignment')?.row
        || this.homeUpcomingTasks[0]
      if (!row) return ''
      const title = this.assignmentRangeLabel(row)
      const due = this.assignmentDue(row)?.text
      return this.t('dashboard.home_welcome_next_due', { label: due ? `${title} · ${due}` : title })
    },
    homeStatCards() {
      return this.learningCards
        .slice(0, 4)
        .map((card) => ({
          ...card,
          icon: `bi ${card.icon}`,
          label: card.label,
          shortLabel: card.label,
          unitHint: card.hint,
        }))
    },
    showHomeStats() {
      return !!this.data && !this.isNewStudentHome && this.homeStatCards.length > 0
    },
    homePracticeTools() {
      return buildStudentPracticeTools({
        t: this.t.bind(this),
        base: this.memorisationUrl,
        pricingHref: String(this.auth?.pricing_url || '/pricing'),
        returnTab: 'home',
        toolIds: STUDENT_HOME_PRACTICE_TOOL_IDS,
      })
    },
    studentPracticeTools() {
      return buildStudentPracticeTools({
        t: this.t.bind(this),
        base: this.memorisationUrl,
        pricingHref: String(this.auth?.pricing_url || '/pricing'),
        returnTab: 'practice',
      })
    },
    practiceTranslator() {
      return this.t.bind(this)
    },
    practiceModeTools() {
      return ['mushaf', 'memorise', 'revise', 'recite'].map(id => {
        const tool = this.practiceToolById(id)
        return id === 'revise' && this.practiceRevisionTarget?.href
          ? { ...tool, href: this.practiceRevisionTarget.href }
          : tool
      }).filter(Boolean)
    },
    practiceSecondaryTools() {
      return ['listen', 'one', 'find', 'saved'].map(id => this.practiceToolById(id)).filter(Boolean)
    },
    practiceWeakSpots() {
      return this.sortMurajaahByUrgency(this.murajaahAllItems)
        .filter(item => item?.evidence === 'word_alignment' && Number(item?.flagged_count || 0) > 0 && item?.href)
        .slice(0, 2)
        .map(item => ({
          key: item.key || `${item.surah_number}:${item.ayah_number}`,
          title: `${item.surah_name} · ${this.t('dashboard.ayah_n', { n: item.ayah_number })}`,
          href: practiceReturnHref(item.href, 'practice'),
        }))
    },
    practiceRevisionTarget() {
      const spot = this.practiceWeakSpots[0]
      if (spot) return spot
      const target = this.revisionPrimaryTarget
      return target?.href ? { ...target, href: practiceReturnHref(target.href, 'practice') } : null
    },
    practiceTeacherCorrection() {
      const published = item => Array.isArray(item?.mushaf_annotations)
        && item.mushaf_annotations.some(mark => mark?.is_published !== false && !mark?.is_draft)
      const row = this.supportAssignments.find(item => item?.review_state === 'needs_correction' && published(item))
        || this.supportAssignments.find(published)
        || this.supportAssignments.find(item => item?.review_state === 'needs_correction')
      if (!row) return null
      const assignment = row.assignment || {}
      return {
        id: row.id,
        title: this.assignmentRangeLabel(row),
        surah: Number(assignment.surah_number || 0),
        from: Number(assignment.ayah_start || 0),
        to: Number(assignment.ayah_end || assignment.ayah_start || 0),
        annotations: Array.isArray(row.mushaf_annotations) ? row.mushaf_annotations.filter(mark => mark?.is_published !== false && !mark?.is_draft) : [],
      }
    },
    mushafReaderHref() {
      const base = String(this.memorisationUrl || '/memorisation').split('?')[0]
      return `${base}?view=madani_mushaf`
    },
    reflectionFeelingOptions() {
      return ['easy', 'manageable', 'difficult', 'need_help']
    },
    showHomeContinue() {
      if (!this.primaryContinueAction) return false
      if (!this.studentPlatform && this.primaryContinueAction.kind === 'fresh') return false
      return true
    },
    individualStartLearningHeadingId() {
      return 'individual-home-start-learning'
    },
    individualHomeProgressHeadingId() {
      return 'individual-home-progress'
    },
    individualHomeStartTools() {
      const base = this.memorisationUrl
      return [
        {
          key: 'memorise',
          step: '1',
          icon: 'bi-journal-bookmark',
          label: this.t('dashboard.individual_home.memorise'),
          hint: this.t('dashboard.individual_home.memorise_hint'),
          href: practiceToolHref(base, 'memorise', { returnTab: 'home' }),
        },
        {
          key: 'revise',
          step: '2',
          icon: 'bi-arrow-repeat',
          label: this.t('dashboard.individual_home.revise'),
          hint: this.t('dashboard.individual_home.revise_hint'),
          href: practiceToolHref(base, 'revise', { returnTab: 'home' }),
        },
        {
          key: 'recite',
          step: '3',
          icon: 'bi-mic',
          label: this.t('dashboard.individual_home.ai_check'),
          hint: this.t('dashboard.individual_home.ai_check_hint'),
          href: practiceToolHref(base, 'recite', { returnTab: 'home' }),
        },
      ]
    },
    individualHomeSummary() {
      const progress = this.data?.progress || {}
      const basic = this.data?.basic_analytics || {}
      const snapshot = this.data?.snapshot || {}
      const memorised = Number(
        progress.memorised_ayahs
        ?? progress.confirmed_ayahs
        ?? progress.memorised
        ?? basic.memorised_ayahs
        ?? snapshot.memorised_ayahs?.value
        ?? 0,
      ) || 0
      const revised = Number(
        progress.revised_ayahs
        ?? progress.unique_revised
        ?? basic.revised_ayahs
        ?? 0,
      ) || 0
      const lastAt = progress.last_activity_at
        || this.data?.continue?.last_activity_at
        || this.data?.activity?.[0]?.at
        || null
      let lastActivity = this.t('dashboard.individual_home.no_activity')
      if (lastAt) {
        const date = new Date(lastAt)
        if (!Number.isNaN(date.getTime())) {
          lastActivity = date.toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
        }
      }
      return { memorised, revised, lastActivity }
    },
    savedSessionsHref() {
      const base = this.memorisationUrl.split('?')[0]
      return `${base}?panel=saved`
    },
    ownerId() {
      return Number(this.auth?.id || 0)
    },
    greetingText() {
      const name = this.data?.welcome?.first_name
        || this.auth?.first_name
        || String(this.auth?.name || '').split(/\s+/)[0]
        || this.t('dashboard.dear_friend')
      return this.t('dashboard.greeting', { name })
    },
    learnerFirstName() {
      return this.data?.welcome?.first_name
        || this.auth?.first_name
        || String(this.auth?.name || '').split(/\s+/)[0]
        || ''
    },
    continueCta() {
      const key = this.data?.continue?.cta_key
      if (key) {
        const translated = this.t(`dashboard.${key}`)
        if (translated && translated !== `dashboard.${key}`) return translated
      }
      return this.data?.continue?.cta_label || this.t('dashboard.cta_start')
    },
    continueHref() {
      const href = String(this.data?.continue?.href || '').trim()
      return href || this.memorisationUrl
    },
    journey() {
      return this.data?.journey && typeof this.data.journey === 'object'
        ? this.data.journey
        : null
    },
    journeyHasStarted() {
      return !!this.journey?.has_started
    },
    hasMemorisationHistory() {
      if (this.journeyMemorisedCount > 0) return true
      if (Number(this.data?.snapshot?.completed_sessions?.value ?? 0) > 0) return true
      if (Number(this.data?.snapshot?.memorised_ayahs?.value ?? 0) > 0) return true
      if (this.data?.progress?.current_surah_number) return true
      const row = this.data?.continue
      return !!(row?.surah_number || row?.surah_name)
    },
    journeyContinue() {
      if (this.journey?.continue) return this.journey.continue
      if (this.hasMemorisationHistory && this.data?.continue) return this.data.continue
      return null
    },
    journeyContinueHref() {
      const href = String(this.journeyContinue?.href || this.continueHref || '').trim()
      return href || this.memorisationUrl
    },
    journeyContinueLabel() {
      if (this.isLiveContinueAction) return this.t('dashboard.return_session_label')
      return this.t('dashboard.journey_continue_label')
    },
    journeyContinueCta() {
      if (this.isLiveContinueAction) return this.t('dashboard.return_session_now')
      const key = this.journeyContinue?.cta_key
      if (key) {
        const translated = this.t(`dashboard.${key}`)
        if (translated && translated !== `dashboard.${key}`) return translated
      }
      return this.t('dashboard.journey_continue_cta')
    },
    journeyMemorisedCount() {
      return Math.max(
        Number(this.journey?.overall?.memorised_ayah_count ?? 0),
        Number(this.data?.progress?.memorised_ayah_count ?? 0),
        Number(this.data?.snapshot?.memorised_ayahs?.value ?? 0),
        Number(this.data?.snapshot?.completed_ayahs?.value ?? 0),
      )
    },
    journeyOverallPercent() {
      return Number(this.journey?.overall?.percent ?? 0)
    },
    journeyOverallDisplay() {
      return progressBarDisplay(this.journeyOverallPercent)
    },
    hifzLearningCount() {
      const progress = this.data?.progress || {}
      const cont = this.journeyContinue || {}
      const explicit = Math.max(
        Number(progress.learning_ayah_count ?? 0),
        Number(cont.learning_ayah_count ?? 0),
      )
      if (explicit > 0) return explicit
      const start = Number(progress.ayah_start || cont.ayah_start || 0)
      const end = Number(progress.ayah_end || cont.ayah_end || start)
      return start > 0 && end >= start ? (end - start + 1) : 0
    },
    hifzGlanceStats() {
      return [
        {
          key: 'memorised',
          label: this.t('dashboard.glance_memorised_label'),
          value: this.journeyMemorisedCount,
          icon: 'bi bi-stars',
        },
        {
          key: 'learning',
          label: this.t('dashboard.glance_learning_label'),
          value: this.hifzLearningCount,
          icon: 'bi bi-book-half',
        },
      ]
    },
    showJourneyOverall() {
      return this.journeyMemorisedCount > 0 || this.journeyOverallPercent > 0
    },
    journeyReview() {
      const review = this.journey?.review
      if (!review || !review.surah_name || !review.href) return null
      return review
    },
    currentlyLearningText() {
      const progress = this.data?.progress
      const cont = this.journeyContinue
      const surah = progress?.current_surah_name || cont?.surah_name || ''
      const start = Number(progress?.ayah_start || cont?.ayah_start || 0)
      const end = Number(progress?.ayah_end || cont?.ayah_end || start)
      if (start <= 0) return ''
      const range = start === end
        ? this.t('dashboard.ayah_n', { n: start })
        : this.t('dashboard.ayah_range', { start, end })
      if (surah) return `${surah} · ${range}`
      return this.t('dashboard.currently_learning_range', { range })
    },
    showMurajaahSection() {
      return this.revisitItems.length > 0
    },
    learningMetrics() {
      const metrics = this.data?.learning?.metrics
      const empty = {
        memorised: { value: null, period_days: null },
        revised: { value: null, period_days: this.chartDays },
        recited: { value: null, period_days: this.chartDays, repeats: null },
        ai_checks: { value: null, period_value: null },
      }
      return metrics && typeof metrics === 'object' ? { ...empty, ...metrics } : empty
    },
    progressWindow() {
      if (this.progressPeriodWindow === 'week') return 'week'
      if (this.progressPeriodWindow === 'custom') return 'custom'
      return 'month'
    },
    progressNumberScope() {
      if (this.progressWindow === 'week') return this.t('teacher.monitor_week')
      if (this.progressWindow === 'custom' && (this.progressSnapshot?.from || this.progressCustomFrom) && (this.progressSnapshot?.to || this.progressCustomTo)) {
        return this.t('dashboard.progress_performance_period_custom', {
          from: formatShortDate(String(this.progressSnapshot?.from || this.progressCustomFrom).slice(0, 10)),
          to: formatShortDate(String(this.progressSnapshot?.to || this.progressCustomTo).slice(0, 10)),
        })
      }
      return this.t('teacher.monitor_month')
    },
    progressToday() {
      return todayIso()
    },
    progressCustomRangeValid() {
      return Boolean(
        this.progressCustomFrom
        && this.progressCustomTo
        && this.progressCustomFrom <= this.progressCustomTo
        && this.progressCustomTo <= this.progressToday,
      )
    },
    progressSnapshotPeriodDays() {
      const days = Number(this.progressSnapshot?.period_days)
      if (Number.isFinite(days) && days > 0) return Math.round(days)
      if (this.progressWindow === 'week') return 7
      if (this.progressWindow === 'month') return 30
      return inclusiveCalendarDays(this.progressCustomFrom, this.progressCustomTo) || 30
    },
    progressOverviewPeriodLabel() {
      if (this.progressWindow === 'custom' && (this.progressSnapshot?.from || this.progressCustomFrom) && (this.progressSnapshot?.to || this.progressCustomTo)) {
        return this.t('dashboard.progress_performance_period_custom', {
          from: formatShortDate(String(this.progressSnapshot?.from || this.progressCustomFrom).slice(0, 10)),
          to: formatShortDate(String(this.progressSnapshot?.to || this.progressCustomTo).slice(0, 10)),
        })
      }
      return this.progressOverviewGroups.periodLabel
    },
    progressSections() {
      const sections = [
        { id: 'dash-progress', label: this.t('dashboard.progress_section_overview') },
        { id: 'progress-memorisation', label: this.t('dashboard.progress_section_memorisation') },
        { id: 'progress-recitation', label: this.t('dashboard.progress_section_recitation') },
      ]
      if (this.showLearnerTeacherSection) {
        sections.push({ id: 'progress-feedback', label: this.t('dashboard.progress_section_feedback') })
      }
      sections.push({ id: 'achievements', label: this.t('dashboard.progress_section_achievements') })
      return sections
    },
    progressPracticeMetrics() {
      const practice = this.progressSnapshot?.overview?.practice
      if (practice && typeof practice === 'object') return practice
      // Home's rolling window cannot stand in for an unloaded custom or
      // calendar period. Keep the genuine all-time total if it is available.
      return {
        memorised: this.learningMetrics.memorised,
        revised: { value: null, period_days: this.progressSnapshotPeriodDays },
        recited: { value: null, period_days: this.progressSnapshotPeriodDays },
        ai_checks: { value: this.learningMetrics.ai_checks?.value ?? null, period_value: null },
      }
    },
    progressOverviewGroups() {
      return buildProgressOverviewGroups(this.t, this.progressPracticeMetrics, {
        periodDays: this.progressSnapshotPeriodDays,
        scopeLabel: this.progressNumberScope,
      })
    },
    progressOverviewStatCards() {
      return flattenProgressOverviewStats(this.progressOverviewGroups)
    },
    progressOverviewLead() {
      if (this.progressSnapshotError) return this.t('dashboard.progress_error')
      if (!this.progressSnapshot) return this.t('dashboard.progress_loading')
      return progressOverviewLeadLine(this.t, this.progressPracticeMetrics, { periodDays: this.progressSnapshotPeriodDays })
    },
    progressWeeklySummaryHeadingId() {
      return 'student-weekly-learning-summary'
    },
    progressWeeklyLearningSummary() {
      const raw = this.progressSnapshot?.weekly_learning_summary
      if (!raw || typeof raw !== 'object') return null
      return buildWeeklyLearningSummaryView(this.t, raw)
    },
    progressSectionLinks() {
      return progressSectionDeepLinks(this.t, this.progressSections)
    },
    progressRecitationReconciliation() {
      return recitationChecksReconciliationNote(this.t, this.progressPracticeMetrics)
    },
    progressWeakPassagesDisplay() {
      return filterWeakPassagesForDisplay(this.progressWeakPassages)
    },
    progressMemorisationRevisionInsights() {
      return this.progressWeakPassagesDisplay.length > 0
        || this.progressAiRevision.length > 0
        || this.progressRecurringMistakes.length > 0
    },
    progressOverviewNextStep() {
      if (this.murajaahPreview.length) {
        const item = this.murajaahPreview[0]
        return {
          label: this.t('dashboard.progress_overview_next_revisit', { label: `${item.surah_name} · ${this.t('dashboard.ayah_n', { n: item.ayah_number })}` }),
          href: this.reviewNowHref(item),
        }
      }
      if (this.progressAssignmentDue) {
        return {
          label: this.t('dashboard.progress_overview_next_assignments'),
          pane: 'learning',
        }
      }
      if (!Number(this.progressPracticeMetrics?.ai_checks?.period_value || 0)) {
        return {
          label: this.t('dashboard.progress_recitation_next'),
          href: this.testRecitationHref,
        }
      }
      return null
    },
    progressAssignments() {
      return this.progressSnapshot?.overview?.assignments || null
    },
    progressAssignmentDue() {
      return Number(this.progressAssignments?.due || 0)
    },
    progressAssignmentsEmpty() {
      const counts = ['due', 'completed', 'submitted', 'missed'].map(key => this.progressAssignments?.[key])
      return counts.every(value => value != null && Number(value) === 0)
    },
    progressAssignmentCards() {
      const row = this.progressAssignments || {}
      const value = key => row[key] == null ? '—' : Number(row[key])
      return [
        {
          key: 'due',
          label: withMetricScope(this.t('dashboard.progress_assignments_due'), this.progressNumberScope),
          value: value('due'),
          hint: this.t('dashboard.progress_assignments_due_hint'),
        },
        {
          key: 'completed',
          label: withMetricScope(this.t('dashboard.progress_assignments_completed'), this.progressNumberScope),
          value: value('completed'),
          hint: this.t('dashboard.progress_assignments_completed_hint'),
        },
        {
          key: 'submitted',
          label: withMetricScope(this.t('dashboard.progress_assignments_submitted'), this.progressNumberScope),
          value: value('submitted'),
          hint: this.t('dashboard.progress_assignments_submitted_hint'),
        },
        {
          key: 'missed',
          label: withMetricScope(this.t('dashboard.progress_assignments_missed'), this.progressNumberScope),
          value: value('missed'),
          hint: this.t('dashboard.progress_assignments_missed_hint'),
        },
      ]
    },
    progressAssignmentRate() {
      const percent = this.progressAssignments?.completion_percent
      if (percent == null || this.progressAssignmentDue < 1) return ''
      return this.t('dashboard.progress_assignments_rate', { n: percent })
    },
    progressPerformance() {
      return this.progressSnapshot?.performance || null
    },
    progressPerformanceCompareLine() {
      return performanceComparisonLine(this.t, this.progressPerformance?.comparison)
    },
    progressPerformanceCards() {
      return buildPerformanceOverviewCards(this.t, this.progressPerformance, this.progressNumberScope)
    },
    progressPerformanceTracks() {
      return buildTrackRows(this.t, this.progressPerformance?.tracks, this.progressNumberScope)
    },
    progressPerformanceRecallLine() {
      return buildRecallLine(this.t, this.progressPerformance?.recall)
    },
    progressPerformanceActions() {
      return mapActionableLinks(this.t, this.progressPerformance?.actionable)
    },
    progressPerformanceTrendBars() {
      return compactTrendBars(this.progressPerformance?.trends?.activity)
    },
    progressPerformanceWordingDelta() {
      const overview = this.progressPerformance?.overview || {}
      return performanceDeltaLabel(
        this.t,
        overview.ai_word_match_average,
        overview.prior_ai_word_match_average,
        { suffix: '%' },
      )
    },
    progressPerformanceAssessmentLine() {
      return buildAssessmentProvenanceLine(this.t, this.progressPerformance?.assessments)
    },
    progressPerformanceSupplementaryLine() {
      return buildSupplementaryMetricsLine(
        this.t,
        this.progressPerformance?.coaching,
        this.progressPerformance?.progressive_hiding,
      )
    },
    progressPerformanceTargets() {
      return buildLearningTargetRows(this.progressPerformance?.targets)
    },
    progressPerformanceNeedsPractice() {
      return buildNeedsPracticeRows(this.progressPerformance?.needs_practice)
    },
    progressPerformanceDefinitions() {
      const rows = Array.isArray(this.progressPerformance?.metric_definitions)
        ? this.progressPerformance.metric_definitions
        : []
      return rows.slice(0, 6).map((row) => ({
        key: row.key,
        label: row.label,
        formula: row.formula,
      }))
    },
    progressCoverage() {
      return this.progressSnapshot?.memorisation?.coverage || {}
    },
    progressValidated() {
      return this.progressSnapshot?.memorisation?.validated_memorisation || {}
    },
    progressNewlyMemorised() {
      return Number(this.progressSnapshot?.memorisation?.newly_memorised_ayahs || 0)
    },
    progressMemorisationEmpty() {
      if (!this.progressSnapshot) return !this.progressSnapshotLoading
      const coverage = this.progressCoverage
      return !Number(coverage.memorised_ayahs || 0)
        && !Number(coverage.learning_ayahs || 0)
        && !Number(coverage.reviewing_ayahs || 0)
        && !this.progressNewlyMemorised
        && !Number(this.progressValidated.validated_ayahs || 0)
    },
    progressRevisionRanges() {
      const recent = this.progressCoverage.recent_revision?.items || []
      const older = this.progressCoverage.older_revision?.items || []
      return [...recent, ...older].slice(0, 8)
    },
    progressHasRevisionHistory() {
      return this.progressRevisionRanges.length > 0
    },
    progressWording() {
      return this.progressSnapshot?.recitation?.wording_match || null
    },
    progressWordingPassages() {
      return Array.isArray(this.progressWording?.passages) ? this.progressWording.passages : []
    },
    progressWordingPassageRows() {
      return mapWordingPassageRows(this.t, this.progressWordingPassages)
    },
    progressWordingSummary() {
      return wordingTrendSummary(this.t, this.progressWording)
    },
    progressTeacherAssessments() {
      return Array.isArray(this.progressSnapshot?.recitation?.teacher_assessments?.items)
        ? this.progressSnapshot.recitation.teacher_assessments.items
        : []
    },
    progressTeacherAverage() {
      const block = this.progressSnapshot?.recitation?.teacher_assessments
      if (!block || block.average == null || !Number(block.count || 0)) return ''
      return this.t('dashboard.progress_teacher_average', { n: block.average, count: block.count })
    },
    progressWeakPassages() {
      return Array.isArray(this.progressSnapshot?.improve?.weak_passages) ? this.progressSnapshot.improve.weak_passages : []
    },
    progressAiRevision() {
      const block = this.progressSnapshot?.improve?.ai_revision
      if (!block || block.is_tajweed || block.authority !== 'ai_suggestion') return []
      return Array.isArray(block.items) ? block.items : []
    },
    progressRecurringMistakes() {
      return (Array.isArray(this.progressSnapshot?.improve?.recurring_mistakes) ? this.progressSnapshot.improve.recurring_mistakes : [])
        .filter((item) => Number(item?.count || 0) >= 2)
    },
    progressCorrectedMistakes() {
      return Array.isArray(this.progressSnapshot?.improve?.corrected_mistakes)
        ? this.progressSnapshot.improve.corrected_mistakes
        : []
    },
    progressImproveEmpty() {
      return !this.progressWeakPassages.length && !this.progressRecurringMistakes.length && !this.progressAiRevision.length
    },
    progressFeedback() {
      return Array.isArray(this.progressSnapshot?.feedback) ? this.progressSnapshot.feedback : []
    },
    learningCards() {
      const metrics = this.learningMetrics
      const revisedHint = metrics.revised?.capped
        ? this.t('dashboard.learning_capped')
        : this.t('dashboard.learning_revised_hint')
      const recitedHint = Number(metrics.recited?.repeats || 0) > 0
        ? this.t('dashboard.learning_repeats', { n: metrics.recited.repeats })
        : this.t('dashboard.learning_recited_hint')
      const recitedNote = metrics.recited?.capped
        ? `${recitedHint} ${this.t('dashboard.learning_capped')}`
        : recitedHint
      const allTime = this.t('teacher.metric_scope_all')
      const activityScope = Number(this.chartDays) <= 7
        ? this.t('teacher.monitor_week')
        : this.t('dashboard.metric_scope_days', { days: this.chartDays })
      return [
        { key: 'memorised', value: metrics.memorised?.value ?? '—', label: withMetricScope(this.t('dashboard.learning_memorised'), allTime), hint: this.t('dashboard.learning_memorised_hint'), action: 'hifz', icon: 'bi-bookmark-check' },
        { key: 'revised', value: metrics.revised?.value ?? '—', label: withMetricScope(this.t('dashboard.learning_revised'), activityScope), hint: revisedHint, action: 'revision', icon: 'bi-arrow-repeat' },
        { key: 'recited', value: metrics.recited?.value ?? '—', label: withMetricScope(this.t('dashboard.learning_recited'), activityScope), hint: recitedNote, action: 'recitation', icon: 'bi-mic' },
        { key: 'ai_checks', value: metrics.ai_checks?.value ?? '—', label: withMetricScope(this.t('dashboard.learning_ai_checks'), allTime), hint: this.t('dashboard.learning_ai_checks_hint'), action: 'ai', icon: 'bi-stars' },
      ]
    },
    basicAnalyticsCards() {
      const basic = this.data?.basic_analytics
      if (!basic || basic.accuracy_basis !== 'ai_wording') {
        return this.learningCards.map((card) => ({
          key: card.key,
          icon: card.icon,
          title: card.label,
          value: String(card.value ?? 0),
          description: card.hint,
        }))
      }
      const accuracy = basic.ai_wording_accuracy
      return [
        { key: 'today', icon: 'bi-sun', title: this.t('dashboard.basic_analytics.today_title'), value: String(basic.today_sessions ?? 0), description: this.t('dashboard.basic_analytics.today_hint', { ayahs: basic.today_ayahs || 0 }) },
        { key: 'sessions', icon: 'bi-journal-check', title: this.t('dashboard.basic_analytics.sessions_title'), value: String(basic.total_sessions ?? 0), description: this.t('dashboard.basic_analytics.sessions_hint') },
        { key: 'wording', icon: 'bi-mic', title: this.t('dashboard.basic_analytics.wording_title'), value: accuracy == null ? '—' : `${accuracy}%`, description: this.t('dashboard.basic_analytics.wording_hint') },
        { key: 'weekly', icon: 'bi-calendar-week', title: this.t('dashboard.basic_analytics.weekly_title'), value: String(basic.weekly_sessions ?? 0), description: this.t('dashboard.basic_analytics.weekly_hint', { days: basic.weekly_active_days || 0 }) },
        { key: 'memorised', icon: 'bi-bookmark-check', title: this.t('dashboard.basic_analytics.memorised_title'), value: String(basic.memorised_ayahs ?? 0), description: this.t('dashboard.basic_analytics.memorised_hint') },
      ]
    },
    basicAnalyticsProgressCards() {
      return []
    },
    comparableSummary() {
      const summary = this.data?.learning?.comparable
      if (!summary || summary.average == null || Number(summary.attempts || 0) < 2) return null
      return summary
    },
    showMurajaahEmpty() {
      return this.murajaahPreview.length === 0
    },
    optionalReviewSuggestion() {
      if (this.murajaahPreview.length) return null
      const progress = this.data?.progress
      const cont = this.journeyContinue
      const surahName = progress?.current_surah_name || cont?.surah_name
      const start = Number(progress?.ayah_start || cont?.ayah_start || 0)
      if (!surahName || !(start > 0)) return null
      return {
        title: `${surahName} · ${this.t('dashboard.ayah_n', { n: start })}`,
        href: this.reviewNowHref({
          surah_number: Number(progress?.current_surah_number || cont?.surah_number || 0),
          ayah_number: start,
          href: cont?.href,
        }),
      }
    },
    showAiReciteSection() {
      return !!this.data
    },
    showPracticeMetrics() {
      return this.weeklyAnalytics.some((item) => Number(item.value ?? 0) > 0)
    },
    showWeeklySectionHint() {
      return this.showWeeklyEmpty || !this.showPracticeMetrics
    },
    earlyProgressMessage() {
      const pct = this.journeyOverallPercent
      if (pct <= 0 || pct > 10) return ''
      return this.t('dashboard.early_progress_message')
    },
    isSavedSessionContinue() {
      // Both a live paused/interrupted session and a deliberately ended-early
      // portion are saved work. Give each the same unambiguous return surface.
      if (this.liveReturnSession) return true
      const type = String(this.data?.continue?.action_type || '')
      return type === 'resume_session'
        || type === 'continue_session'
        || type === 'continue_incomplete'
    },
    savedSessionContinueSource() {
      if (this.liveReturnSession) return this.liveReturnSession
      if (this.isSavedSessionContinue) return this.data?.continue || {}
      return null
    },
    revisionPrimaryTarget() {
      const review = this.journeyReview
      if (review?.href) {
        const start = Number(review.ayah_start || review.ayah_number || 0)
        const end = Number(review.ayah_end || start)
        const range = start > 0
          ? (start === end
            ? this.t('dashboard.ayah_n', { n: start })
            : this.t('dashboard.ayah_range', { start, end }))
          : ''
        const item = this.matchingMurajaahItem(review)
        return {
          href: review.href,
          title: range ? `${review.surah_name} · ${range}` : review.surah_name,
          detail: this.revisionDetail(item, review),
          meta: item ? this.weakHistoryLine(item) : '',
        }
      }
      const item = this.murajaahPreview[0]
      if (!item) return null
      const href = this.reviewNowHref(item)
      if (!href) return null
      return {
        href,
        title: `${item.surah_name} · ${this.t('dashboard.ayah_n', { n: item.ayah_number })}`,
        detail: this.revisionDetail(item),
        meta: this.weakHistoryLine(item),
      }
    },
    showOptionalReviewAside() {
      const suggestion = this.optionalReviewSuggestion
      if (!suggestion?.href) return false
      return suggestion.href !== this.primaryContinueAction?.href
    },
    secondaryRevisionAction() {
      const primary = this.primaryContinueAction
      if (!primary || primary.kind === 'revise' || primary.kind === 'fresh') return null
      const review = this.revisionPrimaryTarget
      if (!review?.href || !review?.title) return null
      if (review.href === primary.href) return null
      return review
    },
    primaryContinueAction() {
      const journey = this.journeyMemorisationAction
      const review = this.revisionPrimaryTarget
      const row = this.journeyContinue || {}
      const kind = pickDashboardPrimaryKind({
        hasSaved: this.isSavedSessionContinue,
        review,
        journey,
        continueActionType: String(row.action_type || this.data?.continue?.action_type || ''),
        remembered: row.remembered_count,
        rangeTotal: row.range_ayah_count,
      })
      if (kind === 'saved') {
        const source = this.savedSessionContinueSource || {}
        const title = this.continueSessionTitle(source)
        return {
          kind: 'saved',
          href: String(source.href || this.continueHref || this.memorisationUrl).trim(),
          label: this.t('dashboard.saved_session_label'),
          title,
          hint: this.t('dashboard.saved_session_hint'),
          cta: this.t('dashboard.cta_continue'),
          icon: 'bi bi-bookmark-heart-fill',
          ariaLabel: `${this.t('dashboard.saved_session_label')}. ${title}. ${this.t('dashboard.saved_session_hint')}`,
        }
      }
      if (kind === 'revise' && review) {
        return {
          kind: 'revise',
          href: review.href,
          label: this.t('dashboard.journey_review_label'),
          title: review.title,
          hint: this.t('memorisation.sessionGoal.reviseHint'),
          cta: this.t('dashboard.journey_review_cta'),
          icon: 'bi bi-arrow-repeat',
          ariaLabel: `${this.t('dashboard.journey_review_label')}. ${review.title}. ${this.t('memorisation.sessionGoal.reviseHint')}`,
        }
      }
      if (kind === 'journey' && journey) {
        const why = String(
          this.journeyContinue?.why_summary
          || this.data?.continue?.why_summary
          || this.data?.recommended_next?.why_summary
          || '',
        ).trim()
        const focusHint = this.todaysFocusHint
        const continueLabel = this.t('dashboard.continue_memorising_label') || 'Continue memorising'
        return {
          kind: 'journey',
          href: this.dailyMutqinEntryHref,
          label: continueLabel,
          title: journey.title,
          hint: focusHint || why || null,
          range: (focusHint || why) ? null : this.continueRangeLabel(this.journeyContinue || this.data?.progress),
          cta: this.t('dashboard.cta_continue') || 'Continue',
          icon: 'bi bi-journal-bookmark',
          ariaLabel: `${continueLabel}. ${journey.title}`,
        }
      }
      const focusHint = this.todaysFocusHint
      const startLabel = this.t('dashboard.start_practising_label') || 'Start practising'
      const startTitle = this.t('dashboard.start_practising_title') || 'Al-Fatihah · Ayahs 1–5'
      return {
        kind: 'fresh',
        href: this.dailyMutqinEntryHref,
        label: startLabel,
        title: startTitle,
        hint: focusHint || this.t('dashboard.start_practising_hint') || this.t('memorisation.sessionGoal.freshHint'),
        cta: this.t('dashboard.cta_start') || 'Start',
        icon: 'bi bi-journal-bookmark',
        ariaLabel: `${startLabel}. ${startTitle}`,
      }
    },
    journeyMemorisationAction() {
      if (!this.journeyContinue) return null
      return {
        kind: 'memorisation',
        href: this.journeyContinueHref,
        title: this.journeyContinue.surah_name || this.t('dashboard.start_session'),
        label: this.journeyContinueLabel,
        cta: this.journeyContinueCta,
      }
    },
    murajaahAllItems() {
      const all = this.data?.weaknesses?.all_items
      if (Array.isArray(all) && all.length) return all
      const items = this.data?.weaknesses?.items
      return Array.isArray(items) ? items : []
    },
    revisitItems() {
      const items = this.data?.learning?.revisit
      if (Array.isArray(items)) return items.slice(0, 3)
      return this.sortMurajaahByUrgency(this.murajaahAllItems).slice(0, 3)
    },
    murajaahPreview() {
      return this.revisitItems
    },
    murajaahTotal() {
      const total = Number(this.data?.weaknesses?.total ?? 0)
      return total > 0 ? total : this.murajaahAllItems.length
    },
    murajaahSectionSubtitle() {
      if (this.murajaahPreview.length) {
        return this.t('dashboard.journey_murajaah_hint', { count: this.murajaahTotal })
      }
      return this.t('dashboard.strengthen_subtitle')
    },
    showMurajaahViewAll() {
      return this.murajaahTotal > this.murajaahPreview.length
    },
    isLiveContinueAction() {
      const type = String(this.data?.continue?.action_type || '')
      return type === 'resume_session' || type === 'continue_session'
    },
    liveReturnSession() {
      if (!this.isLiveContinueAction || !this.data?.continue) return null
      const snap = this.activeSessionSnapshot
      const base = this.data.continue
      const fromKey = String(snap?.activeVerseKey || snap?.activeKey || '')
      const snapAyah = Number(fromKey.split(':')[1] || 0)
      const lastAyah = Number(base.last_ayah || snapAyah || 0) || null
      return {
        ...base,
        surah_name: base.surah_name || null,
        last_ayah: lastAyah,
        last_activity_at: base.last_activity_at
          || (snap?.savedAt ? new Date(Number(snap.savedAt)).toISOString() : null),
      }
    },
    recommendedNext() {
      const next = this.data?.recommended_next
      if (!next || !next.surah_number || !next.ayah_start || !next.href) return null
      return next
    },
    dailyRevision() {
      const revision = this.data?.daily_revision
      return revision && typeof revision === 'object' ? revision : {}
    },
    dailyDueItems() {
      return Array.isArray(this.dailyRevision.due_items) ? this.dailyRevision.due_items : []
    },
    dailyDueAllItems() {
      const items = this.dailyRevision.due_all_items
      return Array.isArray(items) ? items : this.dailyDueItems
    },
    dailyWeakItems() {
      const items = this.dailyRevision.weak_items
      return Array.isArray(items) ? items : this.murajaahPreview
    },
    dailyWeakAllItems() {
      const items = this.dailyRevision.weak_all_items
      return Array.isArray(items) ? items : this.dailyWeakItems
    },
    dailyRecommendedPractice() {
      const item = this.dailyRevision.recommended_practice || this.recommendedNext
      return item?.surah_name && item?.ayah_start && item?.href ? item : null
    },
    dailyRecommendedRange() {
      const item = this.dailyRecommendedPractice
      if (!item) return ''
      const start = Number(item.ayah_start || 0)
      const end = Number(item.ayah_end || start)
      return start === end
        ? this.t('dashboard.ayah_n', { n: start })
        : this.t('dashboard.ayah_range', { start, end })
    },
    dailyDueCount() {
      const total = Number(this.dailyRevision.due_total)
      if (Number.isFinite(total) && total >= 0) return total
      return this.dailyDueAllItems.length
    },
    dailyWeakCount() {
      const total = Number(this.dailyRevision.weak_total)
      if (Number.isFinite(total) && total >= 0) return total
      return this.dailyWeakAllItems.length
    },
    revisionReminders() {
      const block = this.data?.revision_reminders
      return block && typeof block === 'object' ? block : {}
    },
    revisionOutstandingCount() {
      const n = Number(this.revisionReminders.outstanding_count)
      return Number.isFinite(n) && n > 0 ? n : 0
    },
    todaysRevisionItems() {
      return Array.isArray(this.revisionReminders.items) ? this.revisionReminders.items.slice(0, 3) : []
    },
    revisionReminderPrefs() {
      const prefs = this.revisionReminders.preferences
      return prefs && typeof prefs === 'object'
        ? {
            in_app: prefs.in_app !== false,
            email: prefs.email === true,
            snooze_hours: Number(prefs.snooze_hours) || 4,
          }
        : { in_app: true, email: false, snooze_hours: 4 }
    },
    showTodaysRevisionCard() {
      // Always show so reminder prefs and empty state are discoverable.
      return true
    },
    snapshotCards() {
      const snap = this.data?.snapshot || {}
      return METRIC_META.map((meta) => {
        const row = snap[meta.key] || {}
        const value = Number(row.value ?? 0)
        let labelKey = meta.labelKey
        let hintKey = meta.hintKey
        if (meta.key === 'memorised_ayahs' && value === 0) {
          labelKey = 'metric_completed_ayahs'
          hintKey = meta.altHintKey || meta.hintKey
        }
        const change = row.change_7d != null ? Number(row.change_7d) : null
        let deltaLabel = null
        if (change != null && change > 0) {
          deltaLabel = this.t('dashboard.change_7d', { n: change })
        }
        return {
          key: meta.key,
          tone: meta.tone,
          icon: meta.icon,
          label: this.t(`dashboard.${labelKey}`),
          hint: this.t(`dashboard.${hintKey}`),
          value,
          deltaLabel,
          drawer: meta.drawer || null,
          href: meta.hrefPanel === 'saved' ? this.savedSessionsHref : null,
        }
      })
    },
    showHeroHint() {
      return !!this.primaryContinueAction
    },
    murajaahSectionHint() {
      if (this.murajaahTotal > 1) {
        return this.t('dashboard.journey_murajaah_hint', { count: this.murajaahTotal })
      }
      return this.t('dashboard.murajaah_section_hint')
    },
    continueMetaText() {
      const progress = this.data?.progress
      if (!progress) return ''
      const parts = []
      const memorised = Number(progress.memorised_ayah_count ?? 0)
      const learning = Number(progress.learning_ayah_count ?? 0)
      if (memorised > 0) {
        parts.push(`${memorised} ${this.t('dashboard.legend_memorised').toLowerCase()}`)
      }
      if (learning > 0) {
        parts.push(`${learning} ${this.t('dashboard.legend_learning').toLowerCase()}`)
      }
      const start = Number(progress.ayah_start || 0)
      const end = Number(progress.ayah_end || 0)
      if (start > 0 && end >= start) {
        parts.push(this.t('dashboard.ayah_range', { start, end }))
      }
      return parts.join(' · ')
    },
    positionDetailText() {
      const progress = this.data?.progress
      if (!progress?.current_surah_number) return ''
      const parts = []
      const memorised = Number(progress.memorised_ayah_count ?? 0)
      const learning = Number(progress.learning_ayah_count ?? 0)
      const total = Number(progress.surah_ayah_count ?? 0)
      if (memorised > 0 || learning > 0) {
        parts.push(`${memorised} ${this.t('dashboard.legend_memorised').toLowerCase()} · ${learning} ${this.t('dashboard.legend_learning').toLowerCase()}`)
      }
      if (total > 0 && this.surahProgress) {
        parts.push(`${this.surahProgress.practised} / ${total} ${this.t('dashboard.surah_completion').toLowerCase()}`)
      }
      const start = Number(progress.ayah_start || 0)
      const end = Number(progress.ayah_end || 0)
      if (start > 0 && end >= start) {
        parts.push(this.t('dashboard.ayah_range', { start, end }))
      }
      return parts.join(' · ')
    },
    showWeeklyEmpty() {
      if (this.data?.chart?.is_empty) return true
      return !this.showPracticeMetrics
    },
    weeklyAnalytics() {
      const period = this.data?.chart?.period_summary || {}
      const week = this.data?.week_summary || {}
      const stats = period.is_empty === false || Number(period.sessions ?? 0) > 0
        ? period
        : week
      return [
        {
          key: 'week_sessions',
          label: this.t('dashboard.analytics_week_sessions'),
          hint: this.t('dashboard.analytics_week_sessions_hint'),
          value: Number(stats.sessions ?? 0),
          drawer: 'activity',
          filter: 'session',
          icon: 'bi bi-journal-check',
        },
        {
          key: 'week_ayahs',
          label: this.t('dashboard.analytics_week_ayahs'),
          hint: this.t('dashboard.analytics_week_ayahs_hint'),
          value: Number(stats.ayahs_practised ?? 0),
          drawer: 'activity',
          filter: 'all',
          icon: 'bi bi-book',
        },
        {
          key: 'active_days',
          label: this.t('dashboard.analytics_active_days'),
          hint: this.t('dashboard.analytics_active_days_hint'),
          value: Number(stats.active_days ?? 0),
          drawer: 'activity',
          filter: 'all',
          icon: 'bi bi-calendar-check',
        },
      ]
    },
    aiReciteView() {
      return buildDashboardAiReciteStatsView(this.aiReciteStats, this.t.bind(this))
    },
    aiReciteScore() {
      return this.aiReciteView?.score || null
    },
    aiReciteFacts() {
      const preferred = ['total', 'ayahs']
      const cards = this.aiReciteView?.cards || []
      return preferred
        .map((key) => cards.find((card) => card.key === key))
        .filter((card) => card && card.value && card.value !== '—')
    },
    aiReciteSummaryLine() {
      return this.aiReciteFacts.map((fact) => {
        const value = Number(fact.value)
        if (!Number.isFinite(value)) return ''
        if (fact.key === 'total') {
          return value === 1
            ? this.t('dashboard.ai_recite.summary_attempt_one')
            : this.t('dashboard.ai_recite.summary_attempts', { n: value })
        }
        if (fact.key === 'ayahs') {
          return value === 1
            ? this.t('dashboard.ai_recite.summary_ayah_one')
            : this.t('dashboard.ai_recite.summary_ayahs', { n: value })
        }
        return ''
      }).filter(Boolean).join(' · ')
    },
    aiReciteFocus() {
      return this.aiReciteView?.focus || []
    },
    aiReciteHolding() {
      return !!this.aiReciteView?.holding
    },
    aiRecitePreview() {
      return (this.aiReciteView?.recent || []).slice(0, 3)
    },
    aiReciteUnifiedCards() {
      const recent = this.aiRecitePreview.map((item) => ({
        ...item,
        card_kind: 'attempt',
        card_key: `attempt-${item.id}`,
      }))
      const covered = new Set(
        recent
          .filter((item) => Number(item.ayah_start) > 0 && Number(item.ayah_start) === Number(item.ayah_end))
          .map((item) => `${Number(item.surah_number)}:${Number(item.ayah_start)}`)
      )
      const focus = this.aiReciteFocus
        .filter((item) => !covered.has(`${Number(item.surah_number)}:${Number(item.ayah)}`))
        .map((item) => ({
          ...item,
          card_kind: 'focus',
          card_key: `focus-${item.key}`,
          id: item.key,
          accuracy_percent: item.accuracy,
          band: item.tone,
          ayah_start: item.ayah,
          ayah_end: item.ayah,
          ayah_number: item.ayah,
          occurred_at: item.last_attempted_at || '',
          has_word_alignment: false,
          flagged_word_count: 0,
          has_audio: false,
        }))
      return [...recent, ...focus]
    },
    aiReciteVisibleCards() {
      // Compact feedback lists attempts first (max 3). Focus rows stay available
      // only when there are no recent attempts to show.
      const cards = this.aiReciteUnifiedCards
      const attempts = cards.filter((item) => item.card_kind === 'attempt')
      if (attempts.length) return attempts
      return cards.filter((item) => item.card_kind === 'focus').slice(0, 3)
    },
    filteredHistory() {
      const items = Array.isArray(this.historyItems) ? this.historyItems : []
      return dedupeActivityItems(items)
    },
    historyVisible() {
      return this.filteredHistory
    },
    historyHasMore() {
      return this.historyPageHasMore === true
    },
    historyCanCollapse() {
      return this.historyExpanded === true
    },
    activityPageFiltersActive() {
      return this.activityType !== 'all'
        || this.activityArea !== 'all'
        || this.activityStatus !== 'all'
        || Boolean(this.activityFrom || this.activityTo || this.activityKind)
    },
    activityMoreFilterCount() {
      return activityActiveFilterCount({
        type: this.activityType,
        area: this.activityArea,
        status: this.activityStatus,
        from: this.activityFrom,
        to: this.activityTo,
        kind: this.activityKind,
      })
    },
    historyEmptyMessage() {
      if (this.activityPageFiltersActive) return this.t('dashboard.activity_filter_empty')
      return this.t('dashboard.history_empty')
    },
    historyGroups() {
      const groups = []
      this.historyVisible.forEach((item) => {
        const date = item.occurred_at ? new Date(item.occurred_at) : null
        const key = date && !Number.isNaN(date.getTime())
          ? `${date.getFullYear()}-${date.getMonth() + 1}-${date.getDate()}`
          : 'undated'
        let group = groups.find((entry) => entry.key === key)
        if (!group) {
          const bucket = activityHistoryGroupLabel(item.occurred_at)
          const label = bucket === 'today'
            ? this.t('common.relative.today')
            : (bucket === 'yesterday'
              ? this.t('dashboard.yesterday')
              : (this.formatAbsoluteDate(item.occurred_at) || key))
          group = { key, label, items: [] }
          groups.push(group)
        }
        group.items.push(item)
      })
      return groups
    },
    aiReciteImprovement() {
      const card = (this.aiReciteView?.cards || []).find((item) => item.key === 'improvement')
      if (!card?.value) return ''
      return this.t('dashboard.ai_recite.results_change', { value: card.value })
    },
    weeklyInsightText() {
      const week = this.data?.week_summary
      if (!week || week.is_empty) return ''
      const sessions = Number(week.sessions ?? 0)
      const activeDays = Number(week.active_days ?? 0)
      if (activeDays >= 2) {
        return this.t('dashboard.weekly_insight_active_days', { days: activeDays })
      }
      if (sessions >= 2) {
        return this.t('dashboard.weekly_insight_sessions', { sessions })
      }
      return ''
    },
    surahProgress() {
      const progress = this.data?.progress
      if (!progress?.current_surah_number) return null
      const display = progressBarDisplay(Number(progress.surah_completion_percent ?? 0))
      const total = Number(progress.surah_ayah_count || 0)
      const practised = Number(
        progress.surah_practised_ayah_count
        ?? ((progress.memorised_ayah_count || 0) + (progress.learning_ayah_count || 0))
      )
      return {
        value: display.percent,
        practised,
        total,
        fillWidth: display.fillWidth,
        hasProgress: display.hasProgress,
      }
    },
    secondaryCompletion() {
      // Range/plan bars stay below; surah progress lives under the surah name.
      const progress = this.data?.progress
      if (!progress) return null
      if (progress.range_completion_percent != null) {
        return this.completionBar(this.t('dashboard.range_completion'), progress.range_completion_percent)
      }
      if (progress.active_plan_completion_percent != null) {
        return this.completionBar(this.t('dashboard.plan_completion'), progress.active_plan_completion_percent)
      }
      return null
    },
    chartPalette() {
      const root = typeof document !== 'undefined' ? document.documentElement : null
      const read = (name, fallback) => {
        if (!root || typeof getComputedStyle !== 'function') return fallback
        const value = getComputedStyle(root).getPropertyValue(name).trim()
        return value || fallback
      }
      const accent = read('--accent', '#8b5e3c')
      const accentStrong = read('--accent-strong', '#765035')
      const text = read('--text', '#1f1a17')
      const textMuted = read('--text-muted', '#554c45')
      const surfaceStrong = read('--surface-strong', '#ffffff')
      const border = read('--border', 'rgba(78, 58, 38, 0.24)')
      const success = read('--success', '#2d6a4f')
      const successStrong = read('--success-strong', '#245a42')

      if (this.darkTheme) {
        return {
          ayahs: success,
          ayahsHover: successStrong,
          sessions: accent,
          sessionsHover: accentStrong,
          muted: textMuted,
          ink: text,
          tooltipBg: read('--surface-strong', '#121212'),
          tooltipBorder: border,
          grid: `color-mix(in srgb, ${border} 35%, transparent)`,
        }
      }
      return {
        ayahs: success,
        ayahsHover: successStrong,
        sessions: accent,
        sessionsHover: accentStrong,
        muted: textMuted,
        ink: text,
        tooltipBg: surfaceStrong,
        tooltipBorder: border,
        grid: `color-mix(in srgb, ${border} 35%, transparent)`,
      }
    },
    chartInstanceKey() {
      const points = this.data?.chart?.points || []
      const first = points[0]?.date || 'none'
      const last = points[points.length - 1]?.date || 'none'
      return `chart-${this.chartDays}-${points.length}-${first}-${last}`
    },
    chartSummaryText() {
      const chart = this.data?.chart || {}
      const key = String(chart.summary_key || '').trim()
      if (!key) return ''
      const params = chart.summary_params && typeof chart.summary_params === 'object'
        ? chart.summary_params
        : {
            days: this.chartDays,
            ayahs: 0,
            sessions: 0,
            active_days: 0,
          }
      const translated = this.t(`dashboard.${key}`, params)
      return translated === `dashboard.${key}` ? String(chart.summary || '') : translated
    },
    chartData() {
      const points = this.data?.chart?.points || []
      const palette = this.chartPalette
      return {
        labels: points.map((point) => this.shortDate(point.date)),
        datasets: [
          {
            label: this.t('dashboard.chart_ayahs'),
            data: points.map((point) => Number(point.primary || point.ayahs_memorised || 0)),
            backgroundColor: palette.ayahs,
            hoverBackgroundColor: palette.ayahsHover,
            borderRadius: 6,
            maxBarThickness: this.chartDays === 7 ? 22 : 14,
            categoryPercentage: 0.82,
            barPercentage: 0.92,
          },
          {
            label: this.t('dashboard.chart_sessions'),
            data: points.map((point) => Number(point.secondary || point.sessions_completed || 0)),
            backgroundColor: palette.sessions,
            hoverBackgroundColor: palette.sessionsHover,
            borderRadius: 6,
            maxBarThickness: this.chartDays === 7 ? 22 : 14,
            categoryPercentage: 0.82,
            barPercentage: 0.92,
          },
        ],
      }
    },
    chartOptions() {
      const points = this.data?.chart?.points || []
      const palette = this.chartPalette
      return {
        responsive: true,
        maintainAspectRatio: false,
        animation: this.reduceMotion ? false : { duration: 480, easing: 'easeOutQuart' },
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: {
            display: true,
            labels: {
              boxWidth: 10,
              boxHeight: 10,
              color: palette.ink,
              font: { size: 11, weight: '500' },
              padding: 10,
              usePointStyle: true,
              pointStyle: 'rectRounded',
            },
          },
          tooltip: {
            backgroundColor: palette.tooltipBg,
            titleColor: palette.ink,
            bodyColor: palette.ink,
            borderColor: palette.tooltipBorder,
            borderWidth: 1,
            padding: 10,
            cornerRadius: 10,
            displayColors: false,
            titleFont: { weight: '500', size: 12 },
            filter: (item) => item.datasetIndex === 0,
            callbacks: {
              title: (items) => {
                const index = items?.[0]?.dataIndex ?? 0
                const point = points[index] || {}
                const ayahs = Number(point.primary ?? point.ayahs_memorised ?? 0)
                const sessions = Number(point.secondary ?? point.sessions_completed ?? 0)
                return this.t('dashboard.chart_tooltip', {
                  date: this.tooltipDate(point.date),
                  ayahs,
                  sessions,
                })
              },
              label: () => null,
            },
          },
        },
        scales: {
          x: {
            grid: { display: false },
            ticks: {
              maxRotation: 0,
              autoSkip: true,
              maxTicksLimit: this.chartDays === 7 ? 7 : 6,
              color: palette.muted,
              font: { size: 10, weight: '400' },
            },
          },
          y: {
            beginAtZero: true,
            ticks: {
              precision: 0,
              color: palette.muted,
              font: { size: 10, weight: '400' },
            },
            grid: { color: palette.grid },
          },
        },
      }
    },
    drawerOpen() {
      return !!this.drawerMode
    },
    achievementsWidget() {
      return this.data?.achievements || null
    },
    localeCode() {
      return document.documentElement?.lang || 'en'
    },
    drawerTitleId() {
      return 'dash-drawer-title'
    },
    drawerTitle() {
      const key = DRAWER_TITLES[this.drawerMode]
      return key ? this.t(`dashboard.${key}`) : ''
    },
    drawerSubtitle() {
      const key = DRAWER_SUBTITLES[this.drawerMode]
      return key ? this.t(`dashboard.${key}`) : ''
    },
    drawerIcon() {
      return DRAWER_ICONS[this.drawerMode] || ''
    },
    drawerCountLabel() {
      if (this.drawerMode === 'achievements') return ''
      if (this.drawerLoading || this.drawerError) return ''
      const count = this.visibleDrawerItems.length
      if (count <= 0) return ''
      return this.t('dashboard.drawer_count', { n: count })
    },
    drawerEmptyMessage() {
      if (
        this.drawerMode === 'activity'
        && this.activityFilter !== 'all'
        && this.drawerItems.length
        && !this.visibleDrawerItems.length
      ) {
        return this.t('dashboard.activity_filter_empty')
      }
      const key = DRAWER_EMPTY[this.drawerMode]
      return key ? this.t(`dashboard.${key}`) : ''
    },
    activityFilters() {
      return [
        { key: 'all', label: this.t('dashboard.activity_filter_all') },
        { key: 'session', label: this.t('dashboard.activity_filter_sessions') },
        { key: 'ai_check', label: this.t('dashboard.activity_filter_ai') },
      ]
    },
    activityPageTypes() {
      return [
        { key: 'all', label: this.t('dashboard.activity_filter_all') },
        { key: 'session', label: this.t('dashboard.activity_filter_sessions') },
        { key: 'assignment', label: this.t('dashboard.activity_type_assignments') },
        { key: 'ai_check', label: this.t('dashboard.activity_filter_ai') },
        { key: 'teacher_review', label: this.t('dashboard.activity_filter_notes') },
      ]
    },
    activityPageAreas() {
      return [
        { key: 'all', label: this.t('dashboard.activity_filter_all') },
        { key: 'nazra', label: this.t('dashboard.activity_area_nazra') },
        { key: 'hifz', label: this.t('dashboard.activity_area_hifz') },
        { key: 'tajweed', label: this.t('dashboard.activity_area_tajweed') },
        { key: 'revision', label: this.t('dashboard.activity_area_revision') },
      ]
    },
    activityPageStatuses() {
      return [
        { key: 'all', label: this.t('dashboard.activity_filter_all') },
        { key: 'completed', label: this.t('dashboard.activity_status_completed') },
        { key: 'saved', label: this.t('dashboard.activity_status_saved') },
        { key: 'interrupted', label: this.t('dashboard.activity_status_interrupted') },
        { key: 'awaiting_review', label: this.t('dashboard.activity_status_awaiting') },
        { key: 'reviewed', label: this.t('dashboard.activity_status_reviewed') },
        { key: 'no_result', label: this.t('dashboard.activity_status_no_result') },
      ]
    },
    activityFiltersActive() {
      return this.activityMoreFilterCount > 0
    },
    activityFilterButtonLabel() {
      return this.t('dashboard.activity_more_filters')
    },
    aiCheckBandFilters() {
      return [
        { key: 'all', label: this.t('dashboard.ai_history_filter_all') },
        { key: 'weak', label: this.t('dashboard.drawer_result_weak') },
        { key: 'mixed', label: this.t('dashboard.drawer_result_mixed') },
        { key: 'strong', label: this.t('dashboard.drawer_result_strong') },
      ]
    },
    visibleDrawerItems() {
      if (this.drawerMode === 'ai_checks') {
        let items = Array.isArray(this.drawerItems) ? [...this.drawerItems] : []
        const q = String(this.drawerAiSearch || '').trim().toLowerCase()
        if (q) {
          items = items.filter((item) => {
            const name = String(item?.surah_name || '').toLowerCase()
            const surah = String(item?.surah_number || '')
            const range = String(this.formatItemRange(item) || '').toLowerCase()
            const accuracy = String(item?.accuracy_percent ?? '')
            return name.includes(q) || surah.includes(q) || range.includes(q) || accuracy.includes(q)
          })
        }
        if (this.drawerAiBandFilter !== 'all') {
          items = items.filter((item) => String(item?.band || '').toLowerCase() === this.drawerAiBandFilter)
        }
        return items
      }
      if (this.drawerMode === 'murajaah' || this.drawerMode === 'due') {
        return this.sortMurajaahByUrgency(this.drawerItems)
      }
      if (this.drawerMode !== 'activity' || this.activityFilter === 'all') {
        return this.drawerItems.filter((item) => String(item?.type || '').toLowerCase() !== 'note')
      }
      return this.drawerItems.filter((item) => {
        const type = String(item?.type || '').toLowerCase()
        if (type === 'note') return false
        if (this.activityFilter === 'session') {
          return type === 'session' || type.startsWith('session_')
        }
        if (this.activityFilter === 'ai_check') {
          return type === 'ai_check' || type === 'ai_recite'
        }
        return true
      })
    },
    weekSummaryText() {
      const week = this.data?.week_summary
      if (!week || week.is_empty) {
        return this.t('dashboard.week_summary_empty')
      }
      return this.t('dashboard.week_summary', {
        sessions: Number(week.sessions || 0),
        ai_checks: Number(week.ai_checks || 0),
        ayahs: Number(week.ayahs_practised || 0),
      })
    },
  },
  async mounted() {
    this._onEntitlementsRefreshed = () => { this.entitlementTick += 1 }
    window.addEventListener('mutqin:entitlements-refreshed', this._onEntitlementsRefreshed)
    this.initialiseDashboardNavigation()
    this.syncNarrowLayout()
    if (typeof window !== 'undefined' && window.matchMedia) {
      this.activityLayoutMedia = window.matchMedia('(max-width: 767.98px)')
      this.activityLayoutMedia.addEventListener('change', this.syncNarrowLayout)
    }
    this.syncLearnerHeaderHeight()
    const learnerHeader = document.querySelector('.app-navbar')
    if (learnerHeader && typeof ResizeObserver !== 'undefined') {
      this.learnerHeaderObserver = new ResizeObserver(() => this.syncLearnerHeaderHeight())
      this.learnerHeaderObserver.observe(learnerHeader)
    }
    const postSessionArrival = consumeDashboardRefreshAfterSession()
    this.reduceMotion = typeof window !== 'undefined'
      && window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches
    this.syncTheme()
    if (typeof MutationObserver !== 'undefined' && typeof document !== 'undefined') {
      this.themeObserver = new MutationObserver(() => {
        this.syncTheme()
        this.chartReady = false
        this.$nextTick(() => { this.chartReady = true })
      })
      this.themeObserver.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-theme', 'class'],
      })
    }

    this.refreshActiveSessionSnapshot()
    this.loadLearnerSupport()
    this.loadLearnerCircle()
    if (postSessionArrival) {
      if (postSessionArrival.saveFailed) {
        this.$nextTick(() => this.showToast(this.t('memorisation.sync.status.failed'), 'error'))
      }
      await this.retryPendingPostSessionWrites()
      await Promise.allSettled([
        this.fetchDashboard(this.chartDays, { initial: true, force: true }),
        this.loadAiReciteResults(),
      ])
    } else if (!this.data) {
      this.fetchDashboard(this.chartDays, { initial: true })
    }
    // When SSR/initial payload exists, skip an immediate quiet refetch —
    // visibility/focus handlers cover staleness with a TTL.

    this.visibilityHandler = () => {
      if (document.visibilityState === 'visible') {
        this.refreshActiveSessionSnapshot()
        this.loadLearnerSupport({ quiet: true })
        this.fetchDashboard(this.chartDays, { quiet: true })
      }
    }
    this.stopAssignmentLiveRefresh = startVisiblePoll(() => {
      this.loadLearnerSupport({ quiet: true })
    }, 15000)
    // Focus often fires with visibilitychange; TTL inside fetchDashboard
    // dedupes the double-hit without dropping intentional refreshes.
    this.focusHandler = () => {
      if (document.visibilityState === 'visible') {
        this.fetchDashboard(this.chartDays, { quiet: true })
      }
    }
    this.escapeHandler = (event) => {
      if (event.key !== 'Escape') return
      if (this.analysisModalOpen) return
      if (this.drawerOpen) this.closeDrawer()
    }
    document.addEventListener('visibilitychange', this.visibilityHandler)
    window.addEventListener('focus', this.focusHandler)
    document.addEventListener('keydown', this.escapeHandler)
    this.unsubscribeNetwork = subscribeNetworkStatus((online) => {
      if (!online) return
      if (readSessionCompletionRetry() || readAiAssessmentRetry()) {
        void this.retryPendingPostSessionWrites().then(() => this.reload(true))
        return
      }
      if (this.error && !this.data) this.reload(true)
    })
    if (!postSessionArrival) this.loadAiReciteResults()
    if (typeof window !== 'undefined') this.applyActivityFiltersFromLocation(window.location.search)
    this.loadLearningHistory()
    this.hydrateRevisitAyahs()
    this.scrollToAiReciteResults()
    this.enqueueAchievementUnlocks(this.data?.achievements?.pending_unlocks)
    this.openAchievementsFromHash()
    trackAckeeEvent(ACKEE_EVENTS.PROGRESS_DASHBOARD_VIEWED)

    this._disposeMobileWorkspaceRefresh = installMobileWorkspaceRefresh({
      enabled: () => readCoarseMobileShell(),
      isBlocked: () => learnerMobileRefreshBlocked(this),
      refresh: () => runLearnerMobileRefresh(this),
      onNativeReloadRestore: () => runLearnerMobileRefresh(this),
    })
  },
  beforeUnmount() {
    if (this._onEntitlementsRefreshed) {
      window.removeEventListener('mutqin:entitlements-refreshed', this._onEntitlementsRefreshed)
    }
    this.stopAssignmentLiveRefresh?.()
    this.stopAssignmentLiveRefresh = null
    this._disposeMobileWorkspaceRefresh?.()
    this._disposeMobileWorkspaceRefresh = null
    this.activityLayoutMedia?.removeEventListener?.('change', this.syncNarrowLayout)
    this.learnerHeaderObserver?.disconnect()
    this.supportRequestId += 1
    try { this._dashboardAbort?.abort?.() } catch (_) { /* ignore */ }
    if (typeof this.unsubscribeNetwork === 'function') this.unsubscribeNetwork()
    if (this.visibilityHandler) document.removeEventListener('visibilitychange', this.visibilityHandler)
    if (this.focusHandler) window.removeEventListener('focus', this.focusHandler)
    if (this.escapeHandler) document.removeEventListener('keydown', this.escapeHandler)
    if (this.dashboardPopstateHandler) window.removeEventListener('popstate', this.dashboardPopstateHandler)
    if (this.dashboardPreviousScrollRestoration && window.history) {
      window.history.scrollRestoration = this.dashboardPreviousScrollRestoration
    }
    if (this.themeObserver) this.themeObserver.disconnect()
    clearTimeout(this.assignmentCompletionTimer)
  },
  methods: {
    practiceToolById(id) {
      return this.studentPracticeTools.find(tool => tool.key === id)
    },
    t(key, params) {
      if (typeof this.$t === 'function') return this.$t(key, params)
      return key
    },
    syncProgressSectionFromLocation() {
      const url = new URL(window.location.href)
      const requested = url.searchParams.get('progress_section') || url.hash.slice(1)
      this.progressActiveSection = this.progressSections.some(section => section.id === requested) ? requested : 'dash-progress'
    },
    selectProgressSection(id) {
      if (!this.progressSections.some(section => section.id === id)) return
      this.progressActiveSection = id
      const url = new URL(window.location.href)
      url.searchParams.set('progress_section', id)
      url.hash = ''
      window.history.pushState(window.history.state, '', `${url.pathname}${url.search}`)
    },
    onProgressTabKeydown(event, id) {
      if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return
      event.preventDefault()
      const ids = this.progressSections.map(section => section.id)
      const direction = document.documentElement.dir === 'rtl' ? -1 : 1
      const delta = event.key === 'ArrowRight' ? direction : -direction
      const index = event.key === 'Home' ? 0 : event.key === 'End' ? ids.length - 1 : (ids.indexOf(id) + delta + ids.length) % ids.length
      this.selectProgressSection(ids[index])
      this.$nextTick(() => document.getElementById(`tab-${ids[index]}`)?.focus())
    },
    dashboardPaneNormalize(pane, fallback = 'home') {
      return this.studentPlatform
        ? normalizeStudentDashboardPane(pane, fallback)
        : normalizeIndividualDashboardPane(pane, fallback)
    },
    dashboardHistoryState(pane, scrollY = 0) {
      return studentDashboardHistoryState(
        typeof window === 'undefined' ? null : window.history.state,
        pane,
        scrollY,
        this.studentPlatform ? normalizeStudentDashboardPane : normalizeIndividualDashboardPane,
      )
    },
    dashboardUrlForPane(pane, options = {}) {
      if (typeof window === 'undefined') return ''
      if (!this.studentPlatform) {
        return individualDashboardUrlForPane(window.location, pane, {
          progressWindow: options.progressWindow || null,
          profileSection: options.profileSection || null,
        })
      }
      return studentDashboardUrlForPane(window.location, pane, options)
    },
    initialiseDashboardNavigation() {
      if (typeof window === 'undefined' || !window.history) return
      if (!this.studentPlatform) {
        this.individualProfileSection = individualProfileSectionFromLocation(window.location, 'general')
        const hash = String(window.location.hash || '').replace(/^#/, '')
        const requested = new URLSearchParams(window.location.search).get('section') || hash
        const progressTabs = {
          overview: 'overview',
          memorisation: 'learning',
          revision: 'learning',
          learning: 'learning',
          ai: 'recitation',
          'ai-recite': 'recitation',
          weak: 'recitation',
          'weak-areas': 'recitation',
          recitation: 'recitation',
          achievements: 'insights',
          analytics: 'insights',
          insights: 'insights',
        }
        if (progressTabs[requested] && !['general', 'subscription', 'preferences', 'security'].includes(requested)) {
          this.individualProgressSection = progressTabs[requested]
          this.studentPane = 'progress'
        }
      }
      let pane = this.studentPlatform
        ? studentDashboardPaneFromLocation(window.location, this.studentPane)
        : individualDashboardPaneFromLocation(window.location, this.studentPane)
      const urlWindow = progressWindowFromSearch(window.location.search)
      if (urlWindow === 'custom') {
        const range = progressCustomRangeFromSearch(window.location.search)
        const defaults = defaultProgressCustomRange()
        this.progressPeriodWindow = 'custom'
        this.progressCustomFrom = range.from || defaults.from
        this.progressCustomTo = range.to || defaults.to
      } else if (urlWindow) {
        this.progressPeriodWindow = urlWindow
        this.chartDays = urlWindow === 'week' ? 7 : 30
      }
      if (pane === 'messages' && !this.messagingEnabled) pane = 'home'
      this.learningSection = studentLearningSectionFromLocation(window.location)
      this.studentPane = pane
      this.syncProgressSectionFromLocation()
      if (pane === 'progress') {
        if (this.progressPeriodWindow === 'custom') {
          this.loadProgressSnapshot('custom', {
            force: true,
            from: this.progressCustomFrom,
            to: this.progressCustomTo,
          })
        } else {
          this.loadProgressSnapshot(this.progressLoadWindow())
        }
      }
      const storedScroll = Number(window.history.state?.studentDashboardScrollY)
      const scrollY = Number.isFinite(storedScroll) ? storedScroll : Number(window.scrollY || 0)
      this.paneScrollPositions = { ...this.paneScrollPositions, [pane]: scrollY }
      this.dashboardPreviousScrollRestoration = window.history.scrollRestoration
      window.history.scrollRestoration = 'manual'
      window.history.replaceState(
        this.dashboardHistoryState(pane, scrollY),
        '',
        this.dashboardUrlForPane(pane, {
          learningSection: pane === 'learning' ? this.learningSection : null,
          progressWindow: pane === 'progress' ? this.progressWindow : null,
          progressFrom: pane === 'progress' && this.progressWindow === 'custom' ? this.progressCustomFrom : null,
          progressTo: pane === 'progress' && this.progressWindow === 'custom' ? this.progressCustomTo : null,
          profileSection: pane === 'profile' ? this.learnerSettingsFocus : null,
        }),
      )
      this.dashboardPopstateHandler = event => this.onDashboardHistoryNavigation(event)
      window.addEventListener('popstate', this.dashboardPopstateHandler)
    },
    dashboardPaneTop() {
      if (typeof window === 'undefined') return 0
      const top = this.$el?.getBoundingClientRect?.().top
      return Math.max(0, Number(window.scrollY || 0) + (Number.isFinite(top) ? top : 0) - 12)
    },
    rememberDashboardPaneScroll(pane = this.studentPane) {
      if (typeof window === 'undefined') return 0
      const scrollY = Math.max(0, Number(window.scrollY || 0))
      this.paneScrollPositions = { ...this.paneScrollPositions, [this.dashboardPaneNormalize(pane)]: scrollY }
      return scrollY
    },
    replaceDashboardHistoryEntry(pane = this.studentPane) {
      if (typeof window === 'undefined' || !window.history) return
      const scrollY = this.rememberDashboardPaneScroll(pane)
      window.history.replaceState(
        this.dashboardHistoryState(pane, scrollY),
        '',
        this.dashboardUrlForPane(pane, {
          learningSection: pane === 'learning' ? this.learningSection : null,
          progressWindow: pane === 'progress' ? this.progressWindow : null,
          progressFrom: pane === 'progress' && this.progressWindow === 'custom' ? this.progressCustomFrom : null,
          progressTo: pane === 'progress' && this.progressWindow === 'custom' ? this.progressCustomTo : null,
          profileSection: pane === 'profile' ? this.learnerSettingsFocus : null,
        }),
      )
    },
    syncProgressWindowUrl(progressWin = this.progressWindow) {
      if (typeof window === 'undefined' || !window.history || this.studentPane !== 'progress') return
      const safe = progressWin === 'week' ? 'week' : progressWin === 'custom' ? 'custom' : 'month'
      const urlRange = progressCustomRangeFromSearch(window.location.search)
      const sameWindow = progressWindowFromSearch(window.location.search) === safe
      const sameCustom = safe !== 'custom'
        || (urlRange.from === this.progressCustomFrom && urlRange.to === this.progressCustomTo)
      if (sameWindow && sameCustom) return
      window.history.replaceState(
        window.history.state,
        '',
        studentDashboardUrlForPane(window.location, 'progress', {
          progressWindow: safe,
          progressFrom: safe === 'custom' ? this.progressCustomFrom : null,
          progressTo: safe === 'custom' ? this.progressCustomTo : null,
        }),
      )
    },
    restoreDashboardPaneScroll(pane, requestedScroll = null) {
      if (typeof window === 'undefined') return
      const saved = Number(requestedScroll)
      const cached = Number(this.paneScrollPositions[pane])
      const top = requestedScroll !== null && requestedScroll !== undefined && Number.isFinite(saved)
        ? saved
        : (Number.isFinite(cached) ? cached : this.dashboardPaneTop())
      window.requestAnimationFrame(() => {
        window.scrollTo({ top: Math.max(0, top), left: 0, behavior: 'instant' })
      })
    },
    focusDashboardPaneHeading(pane) {
      if (typeof document === 'undefined') return
      const targetId = {
        home: 'dash-home',
        learning: this.learningSection === 'history' ? 'dash-activity' : 'dash-welcome-heading',
        progress: this.studentPlatform ? this.progressActiveSection : 'individual-progress-page',
        messages: 'dash-messages',
        settings: 'dash-settings',
        profile: 'dash-settings',
      }[pane]
      const target = targetId ? document.getElementById(targetId) : null
      if (!target) return
      target.tabIndex = -1
      target.focus({ preventScroll: true })
    },
    navigateDashboardPane(pane, options = {}) {
      let next = this.dashboardPaneNormalize(pane, 'home')
      if (next === 'messages' && !this.messagingEnabled) next = 'home'
      const previous = this.studentPane
      const previousSection = this.learningSection
      if (next === 'learning') this.learningSection = 'homework'
      const previousProfileSection = this.individualProfileSection
      const profileSection = next === 'profile'
        ? normalizeIndividualProfileSection(options.profileSection || this.individualProfileSection, 'general')
        : null
      const profileSectionChanged = next === 'profile'
        && previous === next
        && Boolean(options.profileSection)
        && profileSection !== previousProfileSection
      if (next === 'profile' && profileSection) this.individualProfileSection = profileSection
      const sectionChanged = (next === 'learning' && previous === next && this.learningSection !== previousSection)
        || profileSectionChanged
      if (next === previous) {
        if (!sectionChanged) {
          if (options.focus) this.$nextTick(() => this.focusDashboardPaneHeading(next))
          return false
        }
      }
      if (options.history !== 'none' && !sectionChanged) this.replaceDashboardHistoryEntry(previous)
      const nextScroll = Number.isFinite(Number(options.scrollY))
        ? Number(options.scrollY)
        : this.paneScrollPositions[next]
      this.$refs.learnerTeacherSection?.closeNavigationOverlays?.()
      this.studentPane = next
      if (next === 'progress' && !this.studentPlatform) {
        this.individualProgressTick += 1
      }
      if (next === 'progress' && this.studentPlatform) {
        if (this.progressPeriodWindow === 'custom' && this.progressCustomRangeValid) {
          this.loadProgressSnapshot('custom', {
            force: true,
            from: this.progressCustomFrom,
            to: this.progressCustomTo,
          })
        } else {
          this.loadProgressSnapshot(this.progressLoadWindow())
        }
      }
      if (next === 'learning' && this.learningSection === 'history') {
        this.loadLearningHistory()
      }
      if (next === 'settings') this.loadLearnerCircle()
      if (typeof window !== 'undefined' && window.history && options.history !== 'none') {
        const method = options.history === 'replace' ? 'replaceState' : 'pushState'
        const stateScroll = Number.isFinite(Number(nextScroll)) ? Number(nextScroll) : this.dashboardPaneTop()
        window.history[method](
          this.dashboardHistoryState(next, stateScroll),
          '',
          this.dashboardUrlForPane(next, {
            clearContextHash: options.clearContextHash !== false,
            learningSection: next === 'learning' ? this.learningSection : null,
            progressWindow: next === 'progress' ? this.progressWindow : null,
            progressFrom: next === 'progress' && this.progressWindow === 'custom' ? this.progressCustomFrom : null,
            progressTo: next === 'progress' && this.progressWindow === 'custom' ? this.progressCustomTo : null,
            profileSection,
          }),
        )
      }
      if (next === 'learning' && this.learningSection === 'history' && options.history !== 'none') this.syncActivityFiltersInHistory()
      this.$nextTick(() => {
        if (options.restoreScroll !== false) this.restoreDashboardPaneScroll(next, nextScroll)
        if (options.focus) this.focusDashboardPaneHeading(next)
      })
      return true
    },
    onDashboardHistoryNavigation(event) {
      this.syncProgressSectionFromLocation()
      if (typeof window === 'undefined') return
      this.rememberDashboardPaneScroll(this.studentPane)
      const urlWindow = progressWindowFromSearch(window.location.search)
      if (urlWindow === 'custom') {
        const range = progressCustomRangeFromSearch(window.location.search)
        const defaults = defaultProgressCustomRange()
        this.progressPeriodWindow = 'custom'
        this.progressCustomFrom = range.from || defaults.from
        this.progressCustomTo = range.to || defaults.to
      } else if (urlWindow) {
        this.progressPeriodWindow = urlWindow
        this.chartDays = urlWindow === 'week' ? 7 : 30
      }
      let next = this.studentPlatform
        ? studentDashboardPaneFromHistory(event?.state, window.location, 'home')
        : (event?.state?.studentDashboardPane
          ? normalizeIndividualDashboardPane(event.state.studentDashboardPane, 'home')
          : individualDashboardPaneFromLocation(window.location, 'home'))
      if (next === 'messages' && !this.messagingEnabled) next = 'home'
      this.learningSection = studentLearningSectionFromLocation(window.location)
      this.$refs.learnerTeacherSection?.closeNavigationOverlays?.()
      this.studentPane = next
      if (next === 'progress') {
        if (this.progressPeriodWindow === 'custom') {
          this.loadProgressSnapshot('custom', {
            force: true,
            from: this.progressCustomFrom,
            to: this.progressCustomTo,
          })
        } else {
          this.loadProgressSnapshot(this.progressLoadWindow())
        }
      }
      if (next === 'learning' && this.learningSection === 'history') {
        this.applyActivityFiltersFromLocation(window.location.search)
        this.loadLearningHistory()
      }
      const scrollY = Number(event?.state?.studentDashboardScrollY)
      this.$nextTick(() => {
        if (window.location.hash === '#ai-recite-results') {
          this.scrollToAiReciteResults({ fromHistory: true })
          return
        }
        this.restoreDashboardPaneScroll(next, Number.isFinite(scrollY) ? scrollY : null)
      })
    },
    openStudentNav(id) {
      if (id === 'teachers') {
        this.openStudentConnectionsSettings()
        return
      }
      if (!this.studentPlatform && id === this.studentPane && (id === 'progress' || id === 'profile')) {
        if (id === 'progress') this.$refs.individualProgress?.backMobileView?.()
        if (id === 'profile') this.$refs.studentSettings?.backMobileProfile?.()
        return
      }
      this.openDashPane({ pane: id })
    },
    openIndividualSettingsSection(id) {
      const section = normalizeIndividualProfileSection(id, 'general')
      this.navigateDashboardPane('profile', {
        focus: true,
        history: 'push',
        clearContextHash: true,
        profileSection: section,
      })
    },
    openDashPane(item) {
      this.navigateDashboardPane(item?.pane || 'home', {
        focus: true,
        history: 'push',
        clearContextHash: true,
      })
    },
    setLearningSection() {
      const nextSection = 'homework'
      if (this.studentPane === 'learning' && this.learningSection === nextSection) return
      this.learningSection = nextSection
      if (this.studentPane !== 'learning') {
        this.navigateDashboardPane('learning', {
          history: 'push',
          focus: true,
          learningSection: nextSection,
        })
        return
      }
      if (typeof window !== 'undefined' && window.history) {
        window.history.pushState(
          studentDashboardHistoryState(window.history.state, 'learning', this.dashboardPaneTop()),
          '',
          studentDashboardUrlForPane(window.location, 'learning', { learningSection: nextSection }),
        )
      }
      this.$nextTick(() => this.focusDashboardPaneHeading('learning'))
    },
    historyFeedbackAction(item) {
      const type = String(item?.type || '').toLowerCase()
      return type === 'teacher_review' || type === 'teacher_feedback' || type === 'teacher_finding' || type === 'note'
    },
    syncLearnerHeaderHeight() {
      const header = document.querySelector('.app-navbar')
      this.learnerHeaderHeight = Math.ceil(header?.getBoundingClientRect().height || 0)
    },
    assignmentRangeLabel(task) {
      const assignment = task?.assignment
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
    assignmentTeacherLabel(task) {
      const name = String(task?.teacher_name || task?.assignment?.teacher_name || '').trim()
      return name ? this.t('dashboard.home_teacher_named', { name }) : ''
    },
    assignmentNextActionMeta(task) {
      const parts = [this.assignmentTypeLabel(task), this.assignmentTeacherLabel(task)].filter(Boolean)
      return parts.join(' · ')
    },
    homeAssignmentFamily(task) {
      return learnerHomeworkFamily(task)
    },
    homeAssignmentFamilyLabel(task) {
      return learnerHomeworkFamilyLabel(this.homeAssignmentFamily(task), this.t.bind(this))
    },
    homeAssignmentStageLabel(task) {
      const activity = task?.assignment?.activity
      if (!['hifz', 'revision'].includes(activity)) return ''
      const stage = hifzStageTerm(this.t.bind(this), task?.assignment?.hifz_category)
      return stage || ''
    },
    assignmentUpcomingMeta(task) {
      const parts = [this.assignmentTypeLabel(task), this.assignmentTeacherLabel(task)].filter(Boolean)
      return parts.join(' · ')
    },
    assignmentTypeLabel(task) {
      return learnerAssignmentCategoryLabel(task?.assignment, this.t.bind(this))
    },
    assignmentProgressText(task) {
      return task?.progress
        ? assignmentProgressLabel(task, this.t.bind(this), unwrapLocale(this.$i18n?.locale?.value ?? this.$i18n?.locale))
        : ''
    },
    assignmentStatusLabel(task) {
      if (task?.workflow_state === 'practice_completed') return this.t('teacher.practice_completed')
      if (task?.workflow_state === 'practice_required') return this.t('teacher.practice_required')
      if (task?.review_state === 'needs_correction') {
        return this.t(homeworkStatusLabelKey('in_progress'))
      }
      return this.t(homeworkStatusLabelKey(resolveHomeworkIndicator(task)))
    },
    assignmentTone(task) {
      if (task?.review_state === 'needs_correction') return 'warning'
      if (resolveDisplayTaskState(task) === TASK_STATE.CANCELLED) return 'neutral'
      return homeworkLearnerStatusClass(resolveHomeworkIndicator(task))
    },
    assignmentDue(task) {
      const dueAt = task?.assignment?.due_at
      const due = formatTaskDueUrgency(dueAt, { t: this.t.bind(this) })
      if (due.daysRemaining !== null && due.daysRemaining < 0 && resolveDisplayTaskState(task) === TASK_STATE.OVERDUE) {
        return { ...due, text: this.t('teacher.task_due_on', { date: formatLearnerDisplayDate(dueAt, this.t.bind(this), this.localeCode) }) }
      }
      return due
    },
    taskReadyToSubmit(task) {
      return Number(task?.progress?.activity_count || 0) >= Number(task?.progress?.target || 1)
    },
    assignmentActionIcon(task) {
      if (this.taskReadyToSubmit(task)) return 'bi-check2-circle'
      return learnerPrimaryActionKey(task) === 'start' ? 'bi-play-fill' : 'bi-arrow-repeat'
    },
    assignmentActionLabel(task) {
      if (this.taskReadyToSubmit(task)) {
        return task?.review_state === 'needs_correction'
          ? this.t('teacher.resubmit_correction')
          : this.t('teacher.mark_complete')
      }
      if (task?.review_state === 'needs_correction') return this.t('teacher.practise_correction')
      const key = learnerPrimaryActionKey(task)
      if (key === 'resume') return this.t('common.resume')
      if (key === 'redo') return this.t('teacher.coaching_practise_again')
      return this.t('teacher.learner_upcoming_start')
    },
    revisionDue(task) {
      return formatTaskDueUrgency(task?.assignment?.due_at, { t: this.t.bind(this) })
    },
    openTeacherMessage(teacherId) {
      this.openCircleTeacherMessage(teacherId)
    },
    openMessageFeedback(item) {
      if (!item) return
      if (item.id) {
        persistFeedbackRead(item.id)
        this.feedbackReadVersion += 1
      }
      const stayOnMessages = this.studentPane === 'messages'
      if (!stayOnMessages) {
        this.navigateDashboardPane('learning', { history: 'push', restoreScroll: true })
      }
      this.$nextTick(() => {
        this.$refs.learnerTeacherSection?.openFeedbackFromPanel(item)
      })
    },
    onStudentNotificationsChanged(source) {
      const target = source === 'home' ? this.$refs.messagesStudentNotifications : this.$refs.homeStudentNotifications
      target?.refreshNotifications?.()
    },
    async openStudentNotice(item) {
      this.$refs.homeStudentNotifications?.refreshNotifications?.()
      this.$refs.messagesStudentNotifications?.refreshNotifications?.()
      const href = String(item?.href || '').trim()
      if (!href) return
      if (href.startsWith('/memorisation')) {
        window.location.assign(href)
        return
      }
      try {
        const url = new URL(href, window.location.origin)
        const tab = url.searchParams.get('tab')
        const assignmentId = url.searchParams.get('assignment_recipient') || url.searchParams.get('assignment')
        const feedbackId = url.searchParams.get('feedback') || (item?.teacher_note_id ? String(item.teacher_note_id) : '')
        if (tab) this.navigateDashboardPane(tab, { history: 'push', focus: true })
        else if (assignmentId || feedbackId) this.navigateDashboardPane('learning', { history: 'push', focus: true })
        if (feedbackId && this.auth?.learner_learning_network_connected) {
          await this.loadLearnerSupport()
        }
        this.$nextTick(() => {
          if (feedbackId) {
            const row = (this.support?.learning?.feedback_inbox || []).find((r) => String(r.id) === String(feedbackId))
            if (row) this.openMessageFeedback(row)
            else if (item?.teacher_note_id) this.openMessageFeedback({ id: item.teacher_note_id })
          } else if (assignmentId) {
            this.$refs.learnerTeacherSection?.openAssignmentById?.(assignmentId)
          }
        })
      } catch (_) {
        window.location.assign(href)
      }
    },
    openLinkedLearnerRecord() {
      if (this.learnerRecordOpened || typeof window === 'undefined') return
      const params = new URLSearchParams(window.location.search)
      const feedbackId = params.get('feedback')
      const assignmentId = params.get('assignment_recipient') || params.get('assignment')
      const teacherId = params.get('teacher')
      if (!feedbackId && !assignmentId && !teacherId) return
      this.learnerRecordOpened = true
      if (teacherId && !feedbackId && !assignmentId) {
        this.openCircleTeacherMessage(Number(teacherId))
        return
      }
      if (feedbackId) {
        const item = (this.support?.learning?.feedback_inbox || []).find((row) => String(row.id) === String(feedbackId))
        if (item) this.openMessageFeedback(item)
        return
      }
      this.navigateDashboardPane('learning', { history: 'replace', focus: true })
      this.$nextTick(() => {
        this.$refs.learnerTeacherSection?.openAssignmentById(assignmentId)
      })
    },
    homeAttentionFeedbackTitle(item) {
      return item?.task_title || item?.passage?.label || item?.teacher_name || this.t('dashboard.home_recent_feedback')
    },
    homeAttentionFeedbackPreview(item) {
      if (item?.preview || item?.body) return item.preview || item.body
      if (item?.audio?.available) return this.t('teacher.voice_note')
      return ''
    },
    formatLearnerFeedbackWhen(value) {
      return formatLearnerDisplayDate(value, this.t.bind(this), this.localeCode)
    },
    openHomeFeedback() {
      const feedback = this.homeFeedback
      if (!feedback) return
      if (feedback.id) {
        persistFeedbackRead(feedback.id)
        this.feedbackReadVersion += 1
      }
      this.navigateDashboardPane('learning', { history: 'push', restoreScroll: true })
      this.$nextTick(() => {
        document.getElementById('dash-welcome-heading')?.focus({ preventScroll: true })
        this.$refs.learnerTeacherSection?.openFeedbackFromPanel(feedback)
      })
    },
    revisionRangeLabel(item) {
      const start = Number(item?.ayah_start || 0)
      const end = Number(item?.ayah_end || start)
      if (!start) return ''
      return start === end
        ? this.t('dashboard.todays_revision_ayah_one', { n: start })
        : this.t('dashboard.todays_revision_ayah_range', { start, end })
    },
    revisionDueLabel(item) {
      const bucket = String(item?.bucket || '')
      if (bucket === 'overdue') return this.t('dashboard.todays_revision_overdue')
      if (bucket === 'due_today') return this.t('dashboard.todays_revision_due_today')
      if (item?.due_local_date) {
        return `${this.t('dashboard.todays_revision_upcoming')} · ${item.due_local_date}`
      }
      return this.t('dashboard.todays_revision_upcoming')
    },
    async snoozeRevisionReminder(item) {
      const id = Number(item?.id || 0)
      if (!id || this.revisionSnoozingId) return
      this.revisionSnoozingId = id
      try {
        await learningApi.snoozeRevisionReminder(id)
        await this.reload(true)
      } catch (err) {
        this.showToast?.(this.t('common.tryAgain') || 'Try again', 'error')
      } finally {
        this.revisionSnoozingId = 0
      }
    },
    async setRevisionReminderPref(key, value) {
      if (this.revisionPrefsSaving) return
      this.revisionPrefsSaving = true
      try {
        const next = {
          ...this.revisionReminderPrefs,
          [key]: !!value,
        }
        await learningApi.updateRevisionReminderPreferences({
          revision_reminders: {
            in_app: next.in_app,
            email: next.email,
            snooze_hours: next.snooze_hours,
          },
        })
        if (this.data?.revision_reminders) {
          this.data = {
            ...this.data,
            revision_reminders: {
              ...this.data.revision_reminders,
              preferences: {
                ...(this.data.revision_reminders.preferences || {}),
                in_app: next.in_app,
                email: next.email,
                snooze_hours: next.snooze_hours,
              },
            },
          }
        }
      } catch (err) {
        this.showToast?.(this.t('common.tryAgain') || 'Try again', 'error')
      } finally {
        this.revisionPrefsSaving = false
      }
    },
    isSectionCollapsed(key) {
      return !!this.collapsedSections?.[key]
    },
    toggleSection(key) {
      this.collapsedSections = {
        ...this.collapsedSections,
        [key]: !this.collapsedSections?.[key],
      }
    },
    isCardCollapsed(key) {
      if (Object.prototype.hasOwnProperty.call(this.collapsedCards || {}, key)) {
        return !!this.collapsedCards[key]
      }
      // Keep the most urgent revisit open so its evidence and next action are visible.
      if (String(key).startsWith('revisit:')) {
        return key !== `revisit:${this.revisitItems?.[0]?.key}`
      }
      return false
    },
    toggleCard(key) {
      const currentlyCollapsed = this.isCardCollapsed(key)
      this.collapsedCards = {
        ...this.collapsedCards,
        [key]: !currentlyCollapsed,
      }
    },
    toggleRevisitCard(itemKey) {
      const key = `revisit:${itemKey}`
      const currentlyCollapsed = this.isCardCollapsed(key)
      const next = { ...this.collapsedCards }
      // Mobile: only one ayah expanded at a time.
      if (currentlyCollapsed && this.isNarrowViewport()) {
        ;(this.revisitItems || []).forEach((item) => {
          next[`revisit:${item.key}`] = true
        })
      }
      next[key] = !currentlyCollapsed
      this.collapsedCards = next
      if (currentlyCollapsed) {
        this.hydrateRevisitAyahs()
      }
    },
    isNarrowViewport() {
      if (typeof window === 'undefined' || !window.matchMedia) return true
      return window.matchMedia('(max-width: 767.98px)').matches
    },
    syncNarrowLayout() {
      this.narrowLayout = this.isNarrowViewport()
      if (!this.narrowLayout) this.activityFiltersOpen = false
    },
    expandHistory() {
      if (!this.historyPageHasMore || this.historyLoadingMore) return
      this.loadLearningHistory({ append: true })
    },
    collapseHistory() {
      this.historyExpanded = false
      this.historyPage = 1
      this.loadLearningHistory()
    },
    openSessionVoice() {
      if (!this.auth?.session_voice_enabled || this.sessionVoiceOpen) return
      this.sessionVoiceOpen = true
    },
    closeSessionVoice() {
      this.sessionVoiceOpen = false
    },
    continueRangeLabel(source = {}) {
      const surah = String(source?.surah_name || source?.current_surah_name || '').trim()
      const start = Number(source?.ayah_start || 0)
      const end = Number(source?.ayah_end || start)
      if (start <= 0) return ''
      const range = start === end
        ? this.t('dashboard.ayah_n', { n: start })
        : this.t('dashboard.ayah_range', { start, end })
      if (surah) {
        return this.t('dashboard.currently_learning_with_surah', { surah, range })
      }
      if (start === end) {
        return this.t('dashboard.currently_learning_range', {
          range,
        })
      }
      return this.t('dashboard.currently_learning_range', {
        range,
      })
    },
    continueSessionTitle(source = {}) {
      const surah = String(source?.surah_name || '').trim()
      const start = Number(source?.ayah_start || 0)
      const end = Number(source?.ayah_end || start)
      if (!surah && start <= 0) return this.t('dashboard.start_session')
      const range = start <= 0
        ? ''
        : (start === end
          ? this.t('dashboard.ayah_n', { n: start })
          : this.t('dashboard.ayah_range', { start, end }))
      if (surah && range) return `${surah} · ${range}`
      return surah || range
    },
    murajaahPrimaryMeta(source = {}) {
      const start = Number(source.ayah_start || source.ayah_number || 0)
      const end = Number(source.ayah_end || start || 0)
      if (start > 0 && end >= start) {
        return this.t('dashboard.ayah_range', { start, end })
      }
      if (start > 0) {
        return this.t('dashboard.last_ayah', { n: start })
      }
      return ''
    },
    activeSessionSnapshotKey() {
      return activeSessionSnapshotKey(this.ownerId > 0 ? this.ownerId : null)
    },
    refreshActiveSessionSnapshot() {
      if (typeof sessionStorage === 'undefined') {
        this.activeSessionSnapshot = null
        return
      }
      try {
        const raw = sessionStorage.getItem(this.activeSessionSnapshotKey())
        this.activeSessionSnapshot = raw ? JSON.parse(raw) : null
      } catch {
        this.activeSessionSnapshot = null
      }
    },
    goToLiveSession() {
      const href = this.continueHref
      if (!href) return
      window.location.assign(href)
    },
    cssVar(name, fallback = '') {
      if (typeof window === 'undefined') return fallback
      return getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback
    },
    sanitizePayload(payload) {
      if (!payload || typeof payload !== 'object') return null
      const owner = Number(payload?.meta?.owner_id || 0)
      if (this.ownerId && owner && owner !== this.ownerId) return null
      return this.withoutCompletedSavedSession(payload)
    },
    withoutCompletedSavedSession(payload) {
      const completedId = Number(this.postSessionCompletedSessionId || 0)
      if (completedId <= 0) return payload
      const matches = (entry) => Number(entry?.session_id || entry?.id || 0) === completedId
      if (!matches(payload?.continue) && !matches(payload?.journey?.continue)) return payload

      const next = { ...payload }
      if (matches(next.continue)) next.continue = null
      if (next.journey && matches(next.journey.continue)) {
        next.journey = { ...next.journey, continue: null }
      }
      return next
    },
    activityTitle(item) {
      if (!item) return ''
      const type = String(item.type || '').toLowerCase()
      const name = item.surah_name
        || (type.startsWith('session') ? this.t('dashboard.activity_type_session') : '')
        || (type === 'ai_check' || type === 'ai_recite' ? this.t('dashboard.activity_type_ai_check') : '')
        || (type === 'note' ? this.t('dashboard.activity_type_note') : '')
        || (type === 'assessment' ? this.t('dashboard.activity_type_assessment') : '')
        || (type === 'recommendation' ? this.t('dashboard.activity_type_recommendation') : '')
        || (type === 'ayah_memorised' ? this.t('dashboard.activity_type_memorised') : '')
      const range = this.formatItemRange(item)
      if (name && range) return `${name} · ${range}`
      if (name) return name
      if (range) return range
      return item.title || item.context || ''
    },
    activityOutcome(item) {
      if (!item) return ''
      const key = String(item.outcome_key || '').toLowerCase()
      const params = item.outcome_params && typeof item.outcome_params === 'object'
        ? item.outcome_params
        : {}

      if (key === 'session_completed') return this.t('dashboard.drawer_status_range_complete')
      if (key === 'session_ended_early') return this.t('dashboard.drawer_status_ended_early')
      if (key === 'session_saved') return this.t('dashboard.activity_outcome_saved')
      if (key === 'session_interrupted') return this.t('dashboard.activity_interrupted')
      if (key === 'session_resumed') return this.t('dashboard.activity_outcome_resumed')
      if (key === 'ai_result') {
        const band = String(params.band || '').toLowerCase()
        let bandLabel = ''
        if (band === 'strong') bandLabel = this.t('dashboard.drawer_result_strong')
        else if (band === 'mixed') bandLabel = this.t('dashboard.drawer_result_mixed')
        else if (band === 'weak') bandLabel = this.t('dashboard.drawer_result_weak')
        const parts = []
        if (bandLabel) parts.push(bandLabel)
        if (params.accuracy != null && params.accuracy !== '') {
          const accuracy = Number(params.accuracy)
          parts.push(Number.isFinite(accuracy)
            ? `${Math.round(accuracy)}% ${this.t('dashboard.ai_recite.wording_match')}`
            : this.t('dashboard.drawer_accuracy', { n: params.accuracy }))
        }
        if (item.authority === 'ai_word_match') parts.push(this.t('dashboard.activity_word_match_not_tajweed'))
        return parts.join(' · ') || this.t('dashboard.activity_type_ai_check')
      }
      if (key === 'ai_check') return this.t('dashboard.activity_type_ai_check')
      if (key === 'ai_no_result') return this.t('dashboard.activity_ai_no_result')
      if (key === 'note_body') return String(params.body || item.outcome || '')
      if (key === 'note_saved') return this.t('dashboard.activity_note_saved')
      if (key === 'assessment_completed') return this.t('dashboard.activity_outcome_assessment')
      if (key === 'recommendation_ready') return this.t('dashboard.activity_outcome_recommendation')
      if (key === 'ayah_memorised') return this.t('dashboard.activity_outcome_memorised')
      return item.outcome || ''
    },
    activityTypeLabel(type) {
      const key = String(type || '').toLowerCase()
      if (key === 'session' || key.startsWith('session_')) return this.t('dashboard.activity_type_session')
      if (key === 'ai_check' || key === 'ai_recite') return this.t('dashboard.activity_type_ai_check')
      if (key === 'note') return this.t('dashboard.activity_type_note')
      if (key === 'assessment') return this.t('dashboard.activity_type_assessment')
      if (key === 'recommendation') return this.t('dashboard.activity_type_recommendation')
      if (key === 'ayah_memorised') return this.t('dashboard.activity_type_memorised')
      if (key === 'assignment') return this.t('dashboard.activity_type_assignment')
      if (key === 'teacher_feedback') return this.t('dashboard.activity_type_feedback')
      if (key === 'teacher_finding') return this.t('dashboard.activity_type_finding')
      if (key === 'self_assessment') return this.t('dashboard.activity_type_reflection')
      if (key === 'milestone') return this.t('dashboard.activity_type_milestone')
      if (key === 'improvement') return this.t('dashboard.activity_type_improvement')
      return ''
    },
    activityAuthority(item) {
      if (item?.authority === 'ai_word_match') return this.t('dashboard.activity_authority_ai')
      if (item?.authority === 'teacher' && item?.verified_mistake) return this.t('dashboard.activity_authority_teacher')
      if (item?.type === 'self_assessment') return this.t('dashboard.activity_authority_student')
      return ''
    },
    ayahRangeLabel(row) {
      if (!row) return ''
      const start = Number(row.ayah_start || row.current_ayah_start || 0)
      const end = Number(row.ayah_end || row.current_ayah_end || 0)
      if (start > 0 && end > 0 && start !== end) {
        return this.t('dashboard.ayah_range', { start, end })
      }
      if (start > 0) return this.t('dashboard.ayah_n', { n: start })
      if (end > 0) return this.t('dashboard.ayah_n', { n: end })
      return ''
    },
    formatItemRange(item) {
      return this.ayahRangeLabel({
        ayah_start: item?.ayah_start,
        ayah_end: item?.ayah_end,
      })
    },
    formatRelative(value) {
      if (!value) return ''
      const date = new Date(value)
      if (Number.isNaN(date.getTime())) return ''
      const minutes = Math.round((Date.now() - date.getTime()) / 60000)
      if (minutes < 1) return this.t('dashboard.just_now')
      if (minutes < 60) return this.t('dashboard.minutes_ago', { n: minutes })
      const hours = Math.round(minutes / 60)
      if (hours < 24) return this.t('dashboard.hours_ago', { n: hours })
      const days = Math.round(hours / 24)
      if (days === 1) return this.t('dashboard.yesterday')
      if (days < 8) return this.t('dashboard.days_ago', { n: days })
      return this.formatAbsoluteDate(date)
    },
    formatAbsoluteDate(value) {
      return formatAppDate(value, this.localeCode)
    },
    formatActivityDate(value) {
      return formatRelativeTime(value, this.t.bind(this), this.localeCode)
    },
    shortDate(value) {
      if (!value) return ''
      const date = new Date(value)
      if (Number.isNaN(date.getTime())) return String(value)
      return date.toLocaleDateString([], { month: 'short', day: 'numeric' })
    },
    tooltipDate(value) {
      if (!value) return ''
      const date = new Date(`${value}T12:00:00`)
      if (Number.isNaN(date.getTime())) return this.shortDate(value)
      return date.toLocaleDateString([], { day: 'numeric', month: 'short' })
    },
    syncTheme() {
      if (typeof document === 'undefined') {
        this.darkTheme = false
        return
      }
      this.darkTheme = document.documentElement.getAttribute('data-theme') === 'dark'
    },
    murajaahStrengthRank(item) {
      const key = String(item?.strength || '').toLowerCase()
      if (key === 'fragile') return 0
      if (key === 'building') return 1
      if (key === 'strong') return 2
      return 3
    },
    sortMurajaahByUrgency(items) {
      const list = Array.isArray(items) ? [...items] : []
      return list.sort((a, b) => {
        const strengthDelta = this.murajaahStrengthRank(a) - this.murajaahStrengthRank(b)
        if (strengthDelta !== 0) return strengthDelta
        const historyRank = (item) => {
          const status = String(item?.history_status || '').toLowerCase()
          if (status === 'active') return 0
          if (status === 'improving') return 1
          if (status === 'resolved') return 2
          return 3
        }
        const statusDelta = historyRank(a) - historyRank(b)
        if (statusDelta !== 0) return statusDelta
        return Number(b?.history_attempts || 0) - Number(a?.history_attempts || 0)
      })
    },
    aiCheckTitle(item) {
      const name = String(item?.surah_name || '').trim()
      if (name) return name
      const surah = Number(item?.surah_number || 0)
      if (surah > 0) {
        return this.t('dashboard.surah_number_label', { n: surah }) || `Surah ${surah}`
      }
      return this.t('dashboard.ai_check_unknown_surah')
    },
    aiCheckRevisionHref(item) {
      const surah = Number(item?.surah_number || 0)
      const start = Number(item?.ayah_start || item?.ayah_end || 0)
      if (!(surah > 0 && start > 0)) return ''
      return this.reviewNowHref({
        surah_number: surah,
        ayah_number: start,
      })
    },
    reviewNowHref(item) {
      return buildReviewHref(this.memorisationUrl, {
        ...item,
        href: undefined,
        surah_number: item?.surah_number,
        ayah_number: item?.ayah_number || item?.ayah_start,
        ayah_end: item?.ayah_end || item?.ayah_number || item?.ayah_start,
      })
    },
    checkAgainHref(item) {
      return buildCheckAgainHref(this.memorisationUrl, item)
    },
    stashReviewContext(item) {
      stashPreviousAiCheck(typeof sessionStorage === 'undefined' ? null : sessionStorage, item)
    },
    madaniWordStyle(word) {
      if (!word?.fontFamily) return undefined
      return { fontFamily: word.fontFamily, fontWeight: 400 }
    },
    referenceLine(item) {
      const stored = this.revisitAyahText[item?.key] || {}
      const painted = paintReferenceWords(stored.text || '', item?.words || [], item?.ayah_number)
      return {
        words: overlayMadaniGlyphs(painted.words, stored.glyphs),
        source: stored.glyphs?.length ? 'madani' : 'unavailable',
      }
    },
    revisitStateLabel(item) {
      const state = String(item?.assessment_state || 'not_assessed')
      if (state === 'skipped') return this.t('dashboard.revisit_skipped')
      if (state === 'flagged') return this.t('dashboard.revisit_from_check')
      if (item?.evidence === 'due_revision') return this.t('dashboard.revisit_due')
      return this.t('dashboard.revisit_not_assessed')
    },
    presentationTone(score) {
      return presentationToneForScore(score)
    },
    formatPoints(value) {
      const n = Number(value)
      if (!Number.isFinite(n)) return ''
      const rounded = Math.round(n)
      return `${rounded > 0 ? '+' : ''}${rounded}`
    },
    onProgressOverviewMetric(metric) {
      this.onLearningMetric(metric)
    },
    openIndividualProgressStat(card) {
      const action = card?.action
      if (action === 'hifz' || action === 'revision') {
        this.selectProgressSection('progress-memorisation')
        return
      }
      if (action === 'recitation' || action === 'ai') {
        this.selectProgressSection('progress-recitation')
      }
    },
    onLearningMetric(metric) {
      if (metric?.action === 'hifz') this.openDrawer('hifz')
      if (metric?.action === 'revision' || metric?.action === 'recitation') {
        this.activityArea = 'all'
        this.activityStatus = 'all'
        this.activityType = 'all'
        this.activityKind = metric.action === 'recitation' ? 'recitation' : ''
        this.historyPage = 1
        this.setLearningSection()
      }
      if (metric?.action === 'ai') {
        this.$el?.querySelector('#ai-recite-results')?.scrollIntoView?.({ block: 'start' })
      }
    },
    applyActivityFiltersFromLocation(search = window.location?.search) {
      const parsed = activityFiltersFromSearch(search)
      this.activityType = parsed.type
      this.activityArea = parsed.area
      this.activityStatus = parsed.status
      this.activityFrom = parsed.from
      this.activityTo = parsed.to
      this.activityKind = parsed.kind
      this.historyPage = parsed.page
    },
    syncActivityFiltersInHistory() {
      if (typeof window === 'undefined' || !window.history || this.studentPane !== 'learning' || this.learningSection !== 'history') return
      const nextUrl = syncActivityFiltersUrl(window.location, {
        type: this.activityType,
        area: this.activityArea,
        status: this.activityStatus,
        from: this.activityFrom,
        to: this.activityTo,
        kind: this.activityKind,
        page: this.historyPage,
      })
      if (`${window.location.pathname}${window.location.search}${window.location.hash}` === nextUrl) return
      window.history.replaceState(window.history.state, '', nextUrl)
    },
    activityHistoryScrollTop() {
      if (typeof window === 'undefined') return
      const top = document.getElementById('dash-activity')?.getBoundingClientRect?.().top
      if (!Number.isFinite(top)) return
      window.scrollTo({ top: Math.max(0, window.scrollY + top - 12), left: 0, behavior: 'smooth' })
    },
    goHistoryPage(page) {
      const next = Math.max(1, Number(page) || 1)
      if (next === this.historyPage) return
      if (next < this.historyPage || this.historyHasMore || next === 1) {
        this.historyPage = next
        this.loadLearningHistory()
        this.syncActivityFiltersInHistory()
        this.$nextTick(() => this.activityHistoryScrollTop())
      }
    },
    setActivityType(key) {
      this.activityType = key || 'all'
      this.activityKind = ''
      this.historyPage = 1
      this.syncActivityFiltersInHistory()
      this.loadLearningHistory()
    },
    setActivityArea(key) {
      this.activityArea = key || 'all'
      this.activityKind = ''
      this.historyPage = 1
      this.syncActivityFiltersInHistory()
      this.loadLearningHistory()
    },
    setActivityStatus(key) {
      this.activityStatus = key || 'all'
      this.historyPage = 1
      this.syncActivityFiltersInHistory()
      this.loadLearningHistory()
    },
    setActivityFrom(value) {
      this.activityFrom = String(value || '')
      this.historyPage = 1
      this.syncActivityFiltersInHistory()
      this.loadLearningHistory()
    },
    setActivityTo(value) {
      this.activityTo = String(value || '')
      this.historyPage = 1
      this.syncActivityFiltersInHistory()
      this.loadLearningHistory()
    },
    clearActivityKind() {
      this.activityKind = ''
      this.historyPage = 1
      this.syncActivityFiltersInHistory()
      this.loadLearningHistory()
    },
    clearActivityFilters() {
      this.activityType = 'all'
      this.activityArea = 'all'
      this.activityStatus = 'all'
      this.activityFrom = ''
      this.activityTo = ''
      this.activityKind = ''
      this.historyPage = 1
      this.activityFiltersOpen = false
      this.syncActivityFiltersInHistory()
      this.loadLearningHistory()
    },
    historyListKey(item) {
      return String(item?.id || `${item?.type || 'item'}-${item?.occurred_at || ''}`)
    },
    historyFallbackContext(item) {
      const title = this.historyTitle(item)
      const kind = this.historyKindLabel(item)
      if (title && title !== kind) return ''
      const context = this.activityTitle(item)
      if (context && context !== kind) return context
      const activityLabel = this.historyActivityLabel(item)
      if (activityLabel) return activityLabel
      if (item?.occurred_at) return this.formatActivityDate(item.occurred_at)
      return ''
    },
    historyRowToneClass(item) {
      const type = String(item?.type || '').toLowerCase()
      if (type === 'ai_check' || type === 'ai_recite') return 'student-activity__row--ai'
      if (type === 'teacher_feedback' || type === 'teacher_finding') return 'student-activity__row--teacher'
      return 'student-activity__row--practice'
    },
    historyMarkClass(item) {
      const kind = String(item?.practice_kind || 'session')
      const type = String(item?.type || '').toLowerCase()
      const extra = type === 'ai_check' || type === 'ai_recite'
        ? 'student-activity__mark--ai'
        : (type === 'teacher_feedback' || type === 'teacher_finding'
          ? 'student-activity__mark--teacher'
          : 'student-activity__mark--practice')
      return [`is-${kind}`, extra]
    },
    historyRecordingBadge(item) {
      const type = String(item?.type || '').toLowerCase()
      if (type !== 'ai_check' && type !== 'ai_recite') return null
      if (item?.recording_available === true) {
        return { label: this.t('dashboard.activity_recording_kept'), class: 'teacher-badge--good' }
      }
      if (item?.recording_available === false) {
        return { label: this.t('teacher.reviews_recording_none'), class: 'teacher-badge--muted' }
      }
      return null
    },
    historyDetailExpandable(item) {
      const detail = String(this.historyDetail(item) || '')
      return detail.length > 120
    },
    toggleHistoryDetail(item) {
      const key = this.historyListKey(item)
      this.historyDetailExpandedId = this.historyDetailExpandedId === key ? '' : key
    },
    historyEntryHref(item) {
      const type = String(item?.type || '').toLowerCase()
      if (['assignment', 'milestone', 'teacher_feedback', 'teacher_finding', 'improvement'].includes(type)) {
        return ''
      }
      const surah = Number(item?.surah_number || 0)
      const from = Number(item?.ayah_start || item?.ayah_number || 0)
      const to = Number(item?.ayah_end || from || 0)
      const base = String(this.memorisationUrl || '/memorisation').split('?')[0]
      if (surah > 0 && from > 0) {
        const params = new URLSearchParams({
          surah: String(surah),
          from: String(from),
          to: String(Math.max(from, to)),
          return: 'dashboard',
          return_tab: 'activity',
        })
        const kind = String(item?.practice_kind || '')
        if (kind === 'revision') params.set('goal', 'revise')
        if (kind === 'recitation') params.set('ai_check', '1')
        return `${base}?${params.toString()}`
      }
      const raw = String(item?.href || '').trim()
      if (!raw) return ''
      try {
        const url = new URL(raw, 'http://localhost')
        if (!(Number(url.searchParams.get('surah') || 0) > 0)) return ''
        url.searchParams.set('return', 'dashboard')
        url.searchParams.set('return_tab', 'activity')
        return `${url.pathname}${url.search}`
      } catch (_) {
        return ''
      }
    },
    historyActivityLabel(item) {
      const activity = String(item?.outcome_params?.activity || '').toLowerCase()
      const keys = {
        hifz: 'dashboard.activity_area_hifz',
        revision: 'dashboard.activity_area_revision',
        nazra: 'dashboard.activity_area_nazra',
        tajweed: 'dashboard.activity_area_tajweed',
        recite: 'dashboard.student_type_recitation',
        ai_recite: 'dashboard.student_type_recitation',
        recitation: 'dashboard.student_type_recitation',
        memorisation: 'dashboard.activity_area_hifz',
        new: 'dashboard.activity_area_hifz',
      }
      const key = keys[activity]
      if (!key) return ''
      const label = this.t(key)
      return label && label !== key ? label : ''
    },
    historyKindLabel(item) {
      const type = String(item?.type || '').toLowerCase()
      if ((type === 'ai_check' || type === 'ai_recite') && item?.activity_status === 'no_result') return this.t('dashboard.activity_ai_recording_attempt')
      if (type === 'ai_check' || type === 'ai_recite') return this.t('dashboard.history_ai_wording_check')
      if (type === 'ayah_memorised') return this.t('dashboard.history_memorisation_recorded')
      if (type === 'assignment' || type === 'milestone') {
        const activityLabel = this.historyActivityLabel(item)
        if (activityLabel) return activityLabel
      }
      if (type === 'teacher_feedback') return this.t('dashboard.activity_type_feedback')
      if (type === 'teacher_finding') return this.t('dashboard.activity_type_finding')
      if (type === 'self_assessment') return this.t('dashboard.activity_type_reflection')
      if (type && type !== 'session' && !type.startsWith('session_')) {
        const label = this.activityTypeLabel(type)
        if (label) return label
      }
      const practiceLabel = this.historyActivityLabel(item)
      if (practiceLabel) return practiceLabel
      const kind = String(item?.practice_kind || '')
      if (kind === 'memorisation') return this.t('dashboard.history_memorisation_practice')
      if (kind === 'revision') return this.t('dashboard.history_filter_revision')
      if (kind === 'recitation') return this.t('dashboard.history_filter_recitation')
      if (kind === 'note') return this.t('dashboard.activity_type_note')
      return this.t('dashboard.history_unspecified')
    },
    historyDetail(item) {
      const type = String(item?.type || '').toLowerCase()
      const params = item?.outcome_params && typeof item.outcome_params === 'object' ? item.outcome_params : {}
      if ((type === 'ai_check' || type === 'ai_recite' || item?.authority === 'ai_word_match') && params.accuracy != null && params.accuracy !== '') {
        const accuracy = Number(params.accuracy)
        if (Number.isFinite(accuracy) && accuracy >= 0 && accuracy <= 100) {
          return `${Math.round(accuracy)}% ${this.t('dashboard.ai_recite.wording_match')}`
        }
      }
      if (type === 'session' || type.startsWith('session_')) return this.activityOutcome(item)
      if (type === 'assignment' || type === 'milestone') {
        const count = Number(params.submissions || 0)
        if (count === 1) return this.t('teacher.learner_submission_count_one', { n: 1 })
        if (count > 1) return this.t('teacher.learner_submission_count_other', { n: count })
      }
      if (type === 'self_assessment') {
        const feeling = String(params.feeling || '')
        const feelingKey = feeling ? `dashboard.assignment_self_assessment_${feeling}` : ''
        const feelingLabel = feelingKey ? this.t(feelingKey) : ''
        const help = String(params.help || '').trim()
        const knownFeeling = feelingLabel && feelingLabel !== feelingKey ? feelingLabel : ''
        return [knownFeeling, help].filter(Boolean).join(' · ')
      }
      if (type === 'teacher_feedback') return String(params.body || '').trim()
      if (type === 'teacher_finding') {
        const focus = String(params.focus || '')
        const finding = String(params.finding || '')
        const focusKey = focus ? `teacher.focus_${focus}` : ''
        const findingKey = finding ? `teacher.finding_${finding}` : ''
        const focusLabel = focusKey ? this.t(focusKey) : ''
        const findingLabel = findingKey ? this.t(findingKey) : ''
        const detail = [
          findingLabel && findingLabel !== findingKey ? findingLabel : '',
          focusLabel && focusLabel !== focusKey ? focusLabel : '',
        ].filter(Boolean).join(' · ')
        if (detail) return detail
        if (item?.verified_mistake) return this.activityAuthority(item)
      }
      return ''
    },
    historyKindIcon(item) {
      const type = String(item?.type || '').toLowerCase()
      if (type === 'ai_check' || type === 'ai_recite') return 'bi bi-stars'
      if (type === 'teacher_feedback' || type === 'teacher_finding') return 'bi bi-chat-left-text'
      if (type === 'assignment' || type === 'milestone') return 'bi bi-clipboard-check'
      const kind = String(item?.practice_kind || '')
      if (kind === 'revision') return 'bi bi-arrow-repeat'
      if (kind === 'recitation') return 'bi bi-mic'
      if (kind === 'note') return 'bi bi-pencil'
      return 'bi bi-journal-bookmark'
    },
    historyTitle(item) {
      const surah = String(item?.surah_name || '').trim()
      const range = this.formatItemRange(item)
      if (surah && range) return `${surah} · ${range}`
      if (surah) return surah
      if (range && /^\d/.test(range)) return this.t('dashboard.history_ayahs', { range })
      if (range) return range
      return this.activityTitle(item)
    },
    historyActionHint(item) {
      if (!this.historyEntryHref(item)) return ''
      const kind = String(item?.practice_kind || '')
      if (kind === 'revision') return this.t('dashboard.history_open_revision')
      if (kind === 'recitation') return this.t('dashboard.history_open_recitation')
      if (kind === 'memorisation') return this.t('dashboard.history_open_memorisation')
      return this.t('dashboard.history_open_session')
    },
    formatHistoryClock(value) {
      return formatMessageClock(value, this.localeCode)
    },
    feedbackPracticeHref(item) {
      return revisionHrefFromFeedback(this.memorisationUrl, item)
    },
    focusReviewHref(item) {
      const surah = Number(item?.surah_number || 0)
      const ayah = Number(item?.ayah || item?.ayah_number || 0)
      if (!(surah > 0 && ayah > 0)) return ''
      return practiceRevisionHref(this.memorisationUrl, {
        surah_number: surah,
        ayah_start: ayah,
        ayah_end: ayah,
      })
    },
    focusToneLabel(item) {
      const tone = String(item?.tone || this.aiAttemptTone(item) || '').toLowerCase()
      if (tone === 'weak') return this.t('dashboard.ai_band_weak')
      if (tone === 'mixed') return this.t('dashboard.ai_band_mixed')
      if (tone === 'strong') return this.t('dashboard.ai_band_strong')
      return ''
    },
    flaggedWordLabel(count) {
      const n = Number(count || 0)
      if (n === 1) return this.t('dashboard.ai_flagged_words_one')
      return this.t('dashboard.ai_flagged_words', { n })
    },
    revisitWhy(item) {
      const hint = this.murajaahItemHint(item)
      const generic = this.t('dashboard.murajaah_hint_default')
      if (hint && hint !== generic) return hint
      const state = String(item?.assessment_state || '')
      if (state === 'flagged') return this.t('dashboard.revisit_why_flagged')
      if (state === 'skipped') return this.t('dashboard.revisit_why_skipped')
      if (item?.evidence === 'due_revision') return this.t('dashboard.revisit_why_due')
      return this.t('dashboard.revisit_why_default')
    },
    historyContextPills(item) {
      const pills = []
      const type = String(item?.type || '').toLowerCase()
      if (type === 'ai_check' || type === 'ai_recite') {
        if (item?.teacher_review_status === 'pending') {
          pills.push({
            key: 'teacher-pending',
            label: this.t('dashboard.activity_teacher_pending'),
            class: 'student-activity__pill--teacher',
          })
        }
        if (item?.teacher_review_status === 'reviewed') {
          pills.push({
            key: 'teacher-reviewed',
            label: this.t('dashboard.activity_teacher_reviewed'),
            class: 'student-activity__pill--teacher',
          })
        }
      }
      const teacher = String(item?.teacher_name || '').trim()
      if (teacher && (type === 'teacher_feedback' || type === 'teacher_finding')) {
        pills.push({ key: `teacher-${teacher}`, label: teacher, class: 'student-activity__pill--teacher' })
      }
      return pills
    },
    historyAssignmentTarget(item) {
      const type = String(item?.type || '').toLowerCase()
      if (!['assignment', 'milestone', 'teacher_feedback', 'teacher_finding', 'improvement'].includes(type)) {
        return 0
      }
      return Number(item?.recipient_id || item?.assignment_id || 0)
    },
    openActivityAssignment(item) {
      const id = this.historyAssignmentTarget(item)
      if (id > 0) this.openProgressAssignment(id)
    },
    async loadLearningHistory(options = {}) {
      const append = options?.append === true
      const requestId = ++this.historyRequest
      if (append) this.historyLoadingMore = true
      else {
        this.historyLoading = true
        this.historyExpanded = false
      }
      this.historyError = false
      try {
        const offset = append
          ? (this.historyNextOffset || 0)
          : Math.max(0, (Math.max(1, Number(this.historyPage) || 1) - 1) * this.historyPageSize)
        const page = await learningApi.getActivityLog(this.historyPageSize, {
          paged: true,
          offset,
          type: this.activityType !== 'all' ? this.activityType : undefined,
          area: this.activityArea !== 'all' ? this.activityArea : undefined,
          status: this.activityStatus !== 'all' ? this.activityStatus : undefined,
          kind: this.activityKind || undefined,
          from: this.activityFrom || undefined,
          to: this.activityTo || undefined,
        })
        if (requestId !== this.historyRequest) return
        const items = Array.isArray(page?.items) ? page.items : []
        this.historyItems = [...new Map([...(append ? this.historyItems : []), ...items].map(item => [item.id, item])).values()]
        this.historyPageHasMore = page?.has_more === true
        this.historyNextOffset = page?.next_offset ?? null
        if (append) this.historyExpanded = true
        if (this.studentPane === 'learning' && this.learningSection === 'history') this.syncActivityFiltersInHistory()
      } catch (error) {
        console.error('Learning history fetch failed', error)
        if (requestId === this.historyRequest) this.historyError = true
      } finally {
        if (requestId === this.historyRequest) {
          this.historyLoading = false
          this.historyLoadingMore = false
        }
      }
    },
    async hydrateRevisitAyahs() {
      const items = this.revisitItems
      await Promise.all(items.map(async (item) => {
        const key = item.key
        if (!key || this.revisitAyahText[key]?.glyphs) return
        try {
          const [ayah, glyphs] = await Promise.all([
            loadAyah(item.surah_number, item.ayah_number).catch(() => null),
            loadTeacherMadaniAyah(item.surah_number, item.ayah_number).catch(() => []),
          ])
          this.revisitAyahText = {
            ...this.revisitAyahText,
            [key]: {
              text: ayah?.text || '',
              glyphs,
              source: glyphs.length ? 'madani' : 'unavailable',
            },
          }
        } catch (_) {
          this.revisitAyahText = { ...this.revisitAyahText, [key]: { text: '', glyphs: [], source: 'unavailable' } }
        }
      }))
    },
    attemptReviewItem(item) {
      const detail = this.expandedAttemptId === item?.id ? this.expandedComparison : null
      const words = []
      ;(detail?.ayahs || []).forEach((ayah) => {
        ;(ayah.stored || []).forEach((word) => {
          words.push({ ...word, ayah: ayah.number })
        })
      })
      return {
        ...item,
        ayah_number: item.ayah_start,
        words,
        attempt_id: item.id,
      }
    },
    aiCheckedLabel(item) {
      if (!item?.occurred_at) return ''
      const when = this.formatActivityDate(item.occurred_at)
      if (!when) return ''
      return this.t('dashboard.ai_recite.checked_at', { when })
    },
    async toggleAttemptDetail(item, force = false) {
      if (!force && this.expandedAttemptId === item.id) {
        this.expandedAttemptId = null
        this.expandedComparison = null
        return
      }
      this.expandedAttemptId = item.id
      this.expandedError = false

      const cached = !force ? this.expandedDetailCache[item.id] : null
      if (cached) {
        this.expandedComparison = cached
        this.expandedLoading = false
        return
      }

      this.expandedLoading = true
      this.expandedComparison = null
      try {
        const payload = await learningApi.getAiReciteAttemptAnalysis(item.id)
        const attempt = payload?.ai_attempt || {}
        const words = Array.isArray(attempt.word_statuses) ? attempt.word_statuses : []
        const built = await buildAttemptAyahFeedback({
          surahNumber: item.surah_number,
          ayahStart: item.ayah_start,
          ayahEnd: item.ayah_end,
          wordStatuses: words,
          loadAyahText: loadAyah,
          maxAyahs: 6,
        })
        const previous = (this.aiReciteView?.recent || []).find((other) => (
          other.id !== item.id
          && other.surah_number === item.surah_number
          && other.ayah_start === item.ayah_start
          && other.ayah_end === item.ayah_end
        ))
        const delta = compatibleAttemptDelta(item, previous)
        const counts = resolveWordCounts({
          ...item,
          word_counts: attempt.word_counts || item.word_counts,
          color_counts: attempt.color_counts || item.color_counts,
          has_word_alignment: words.length > 0,
        }) || resolveWordCounts(item)
        const insightKey = feedbackInsightKey(counts, { incomplete: built.incomplete })
        const detail = {
          ayahs: built.ayahs,
          incomplete: built.incomplete,
          counts,
          insightKey: `dashboard.ai_recite.${insightKey}`,
          delta,
          samePassageWithoutModel: !delta && !!previous,
          recurring: [],
        }
        this.expandedDetailCache = {
          ...this.expandedDetailCache,
          [item.id]: detail,
        }
        this.expandedComparison = detail
      } catch (error) {
        console.error('AI check detail failed', error)
        this.expandedError = true
      } finally {
        this.expandedLoading = false
      }
    },
    strengthLabel(item) {
      const key = String(item?.strength || '').toLowerCase()
      if (key === 'fragile') return this.t('dashboard.strength_fragile')
      if (key === 'building') return this.t('dashboard.strength_building')
      if (key === 'strong') return this.t('dashboard.strength_strong')
      return item?.strength_label || ''
    },
    weakHistoryStatusLabel(item) {
      const status = String(item?.history_status || '').toLowerCase()
      if (status === 'improving') return this.t('dashboard.weak_history_status_improving')
      if (status === 'resolved') return this.t('dashboard.weak_history_status_resolved')
      if (status === 'active') return this.t('dashboard.weak_history_status_active')
      return ''
    },
    matchingMurajaahItem(review) {
      if (!review) return null
      const surah = Number(review.surah_number || 0)
      const ayah = Number(review.ayah_start || review.ayah_number || 0)
      return this.murajaahAllItems.find((item) => {
        if (surah && Number(item.surah_number) !== surah) return false
        if (!ayah) return true
        const itemAyah = Number(item.ayah_number || item.ayah_start || 0)
        return !itemAyah || itemAyah === ayah
      }) || null
    },
    revisionDetail(item, review = null) {
      if (item) {
        const hint = this.murajaahItemHint(item)
        if (hint) return hint
      }
      const strength = String(review?.strength || '').toLowerCase()
      if (strength) return this.murajaahItemHint({ strength })
      if (review?.phrase) return this.t('dashboard.murajaah_hint_phrase')
      return this.t('dashboard.revisit_why_due')
    },
    murajaahItemHint(item) {
      if (!item) return ''
      const key = String(item.explanation_key || '').trim()
      if (key === 'weak_explain_phrase' && item.phrase) {
        return this.t('dashboard.murajaah_hint_phrase')
      }
      if (key === 'weak_explain_ai') return this.t('dashboard.murajaah_hint_ai')
      if (key === 'weak_explain_plan') return this.t('dashboard.murajaah_hint_plan')
      if (key === 'weak_explain_history') return this.t('dashboard.murajaah_hint_history')
      const strength = String(item.strength || '').toLowerCase()
      if (strength === 'fragile') return this.t('dashboard.murajaah_hint_fragile')
      if (strength === 'building') return this.t('dashboard.murajaah_hint_building')
      if (strength === 'strong') return this.t('dashboard.murajaah_hint_strong')
      return this.t('dashboard.murajaah_hint_default')
    },
    weakHistoryLine(item) {
      if (!item) return ''
      const attempts = Number(item.history_attempts || 0)
      const parts = []
      if (attempts === 1) {
        parts.push(this.t('dashboard.weak_history_attempts_one', { n: 1 }))
      } else if (attempts > 1) {
        parts.push(this.t('dashboard.weak_history_attempts', { n: attempts }))
      }
      const status = this.weakHistoryStatusLabel(item)
      if (status && String(item.history_status || '') !== 'active') {
        parts.push(status)
      }
      const when = this.formatActivityDate(item.last_identified_at || item.detected_at)
      if (when && attempts > 0) {
        parts.push(this.t('dashboard.weak_history_last', { when }))
      }
      return parts.filter(Boolean).join(' · ')
    },
    completionBar(label, value) {
      const display = progressBarDisplay(value)
      return {
        label,
        value: display.percent,
        fillWidth: display.fillWidth,
        hasProgress: display.hasProgress,
      }
    },
    sessionStatusLabel(status) {
      if (status === 'ended_early') return this.t('dashboard.drawer_status_ended_early')
      if (status === 'completed') return this.t('dashboard.drawer_status_range_complete')
      return this.t('dashboard.drawer_status_completed')
    },
    aiBandLabel(band) {
      const key = String(band || '').toLowerCase()
      if (key === 'strong') return this.t('dashboard.drawer_result_strong')
      if (key === 'mixed') return this.t('dashboard.drawer_result_mixed')
      if (key === 'weak') return this.t('dashboard.drawer_result_weak')
      return key ? key.charAt(0).toUpperCase() + key.slice(1) : ''
    },
    async loadAiReciteResults() {
      const requestId = ++this.aiReciteRequestId
      this.aiReciteLoading = true
      this.aiReciteError = false
      try {
        const stats = await learningApi.getDashboardAiReciteStats()
        if (requestId !== this.aiReciteRequestId) return
        this.aiReciteStats = await this.hydrateAiRecitePreviewGlyphs(stats)
        if (requestId !== this.aiReciteRequestId) return
        this.scrollToAiReciteResults()
      } catch (error) {
        console.error('AI Recite results fetch failed', error)
        if (requestId !== this.aiReciteRequestId) return
        this.aiReciteError = true
      } finally {
        if (requestId === this.aiReciteRequestId) this.aiReciteLoading = false
      }
    },
    async hydrateAiRecitePreviewGlyphs(stats) {
      // Dashboard previews must stay on shaped Unicode Arabic — never QCF page
      // glyphs. Presentation-form fonts break joining in list rows.
      if (!stats || !Array.isArray(stats.recent_attempts)) return stats
      const recentAttempts = stats.recent_attempts.map((item) => {
        const weakWords = Array.isArray(item?.weak_words) ? item.weak_words : []
        const ayah = Number(
          weakWords[0]?.ayahNumber
          ?? weakWords[0]?.ayah_number
          ?? item?.ayah_start
          ?? 0,
        )
        const parts = weakWords
          .filter((word) => Number(word?.ayahNumber ?? word?.ayah_number ?? ayah) === ayah)
          .map((word) => {
            const text = String(word?.text || word?.word || word?.target_word || '').trim()
            return text
              ? {
                text,
                plainText: text,
                tone: 'incorrect',
                weak: true,
                madaniGlyph: false,
                fontFamily: '',
              }
              : null
          })
          .filter(Boolean)
          .slice(0, 4)
        return { ...item, madani_preview: parts }
      })
      return { ...stats, recent_attempts: recentAttempts }
    },
    madaniPartStyle() {
      return {
        fontFamily: 'var(--dash-font-ar, "Noto Naskh Arabic", "Amiri", "Geeza Pro", serif)',
        letterSpacing: '0',
      }
    },
    scrollToAiReciteResults(options = {}) {
      if (typeof window === 'undefined' || window.location.hash !== '#ai-recite-results') return
      this.navigateDashboardPane('progress', {
        history: options.fromHistory ? 'none' : 'replace',
        restoreScroll: false,
        clearContextHash: false,
      })
      this.$nextTick(() => {
        const el = this.$refs.aiReciteResults
        if (!el || typeof el.scrollIntoView !== 'function') return
        el.scrollIntoView({
          behavior: this.reduceMotion ? 'auto' : 'smooth',
          block: 'start',
        })
      })
    },
    aiAttemptAccuracy(item) {
      if (item?.feedback?.valid === false) return '—'
      const stored = item?.feedback?.wording?.percent
      const accuracy = stored == null ? Number(item?.accuracy_percent) : Number(stored)
      if (!Number.isFinite(accuracy) || accuracy < 0) return '—'
      return this.t('dashboard.drawer_accuracy', { n: accuracy })
    },
    aiAttemptScoreShort(item) {
      if (item?.feedback?.valid === false) return '—'
      const stored = item?.feedback?.wording?.percent
      const accuracy = stored == null ? Number(item?.accuracy_percent) : Number(stored)
      if (!Number.isFinite(accuracy) || accuracy < 0) return '—'
      return `${Math.round(accuracy)}%`
    },
    aiAttemptTone(item) {
      const band = String(item?.band || '').toLowerCase()
      if (['strong', 'mixed', 'weak'].includes(band)) return band
      const accuracy = Number(item?.accuracy_percent)
      if (!Number.isFinite(accuracy)) return 'neutral'
      return recitationAccuracyBand(accuracy)
    },
    aiAttemptActionLabel(item) {
      const parts = [
        this.aiCheckTitle(item),
        this.ayahRangeLabel(item),
        this.aiAttemptAccuracy(item),
        this.formatActivityDate(item.occurred_at),
        this.t('dashboard.ai_recite.results_open'),
      ].filter(Boolean)
      return parts.join(', ')
    },
    aiResultLabel(item) {
      const band = String(item?.band || '').toLowerCase()
      let bandLabel = ''
      if (band === 'strong') bandLabel = this.t('dashboard.drawer_result_strong')
      else if (band === 'mixed') bandLabel = this.t('dashboard.drawer_result_mixed')
      else if (band === 'weak') bandLabel = this.t('dashboard.drawer_result_weak')
      else bandLabel = band ? band.charAt(0).toUpperCase() + band.slice(1) : ''

      const accuracy = Number(item?.accuracy_percent)
      if (Number.isFinite(accuracy) && accuracy >= 0) {
        const pct = this.t('dashboard.drawer_accuracy', { n: accuracy })
        return bandLabel ? `${bandLabel} · ${pct}` : pct
      }
      return bandLabel || '—'
    },
    noteHeading(item) {
      const surah = Number(item?.surah_number || 0)
      const ayah = Number(item?.ayah_number || 0)
      const ref = surah > 0 && ayah > 0 ? `${surah}:${ayah}` : ''
      const title = String(item?.title || '').trim()
      if (title && ref) return `${ref} · ${title}`
      if (title) return title
      return ref || this.t('dashboard.metric_notes')
    },
    noteSnippet(item) {
      const body = String(item?.body || '').replace(/\s+/g, ' ').trim()
      if (!body) return ''
      return body.length > 96 ? `${body.slice(0, 96)}…` : body
    },
    onMetricActivate(event, metric) {
      if (metric?.href) return
      event?.preventDefault?.()
      if (metric?.drawer) this.openDrawer(metric.drawer)
    },
    onAnalyticActivate(item) {
      if (!item?.drawer) return
      this.openDrawer(item.drawer)
      if (item.filter) {
        this.activityFilter = item.filter
      }
    },
    async openDrawer(mode) {
      if (!mode || mode === 'notes') return
      this.drawerMode = mode
      this.drawerItems = []
      this.drawerError = false
      this.activityFilter = 'all'
      this.drawerAiSearch = ''
      this.drawerAiBandFilter = 'all'

      if (mode === 'murajaah') {
        this.drawerItems = this.dailyWeakAllItems
        this.drawerLoading = false
        this.drawerError = false
        return
      }

      if (mode === 'due') {
        this.drawerItems = this.dailyDueAllItems
        this.drawerLoading = false
        this.drawerError = false
        return
      }

      this.drawerLoading = true
      const requestId = ++this.drawerRequestId
      try {
        let items = []
        if (mode === 'achievements') {
          const payload = await learningApi.getAchievements()
          if (requestId !== this.drawerRequestId) return
          this.achievementDrawerItems = Array.isArray(payload?.items) ? payload.items : []
          this.achievementDrawerTiers = Array.isArray(payload?.tiers) ? payload.tiers : []
          this.achievementDrawerNext = payload?.next || null
          const summary = payload?.summary
          const drawerItems = Array.isArray(payload?.items) ? payload.items : []
          this.achievementDrawerUnlockedCount = Number(
            summary?.unlocked_count ?? drawerItems.filter((item) => item?.state === 'unlocked').length,
          )
          this.achievementDrawerTotalCount = Number(summary?.total_count ?? drawerItems.length)
          this.achievementDrawerActiveTier = String(payload?.next?.tier || payload?.active_tier || this.achievementsWidget?.active_tier || 'beginner')
          this.enqueueAchievementUnlocks(payload?.pending_unlocks)
          trackProductEvent(PRODUCT_EVENTS.ACHIEVEMENT_VIEWED, {
            unlock_source: 'dashboard_drawer',
          }, { onceKey: 'achievement_viewed:drawer' })
          trackProductEvent(PRODUCT_EVENTS.ACHIEVEMENT_PROGRESS_VIEWED, {
            unlock_source: 'dashboard_drawer',
          }, { onceKey: 'achievement_progress_viewed:drawer' })
          this.drawerItems = this.achievementDrawerItems
        } else if (mode === 'activity') {
          items = await learningApi.getActivityLog()
        } else if (mode === 'sessions') {
          items = await learningApi.getSessionHistory()
        } else if (mode === 'ai_checks') {
          items = await learningApi.getAiReciteAttempts()
        } else if (mode === 'hifz') {
          const progress = await learningApi.getProgress({ limit: 1000 })
          items = this.groupHifzProgress(progress)
        }
        if (requestId !== this.drawerRequestId) return
        if (mode !== 'achievements') {
          this.drawerItems = Array.isArray(items) ? items : []
        }
      } catch (error) {
        console.error('Dashboard drawer fetch failed', error)
        if (requestId !== this.drawerRequestId) return
        this.drawerError = true
        this.drawerItems = []
      } finally {
        if (requestId === this.drawerRequestId) this.drawerLoading = false
      }
    },
    closeDrawer() {
      this.drawerRequestId += 1
      this.drawerMode = null
      this.drawerItems = []
      this.drawerLoading = false
      this.drawerError = false
      this.activityFilter = 'all'
      this.drawerAiSearch = ''
      this.drawerAiBandFilter = 'all'
    },
    retryDrawer() {
      if (!this.drawerMode) return
      this.openDrawer(this.drawerMode)
    },
    analysisTargetForItem(item, fallbackKind = '') {
      const kind = String(item?.analysis_kind || fallbackKind || '').toLowerCase()
      const sourceId = Number(item?.source_id || 0)
      const rowId = Number(item?.id || 0)
      if (kind === 'attempt') {
        return { kind: 'attempt', id: sourceId > 0 ? sourceId : rowId }
      }
      if (kind === 'session') {
        return { kind: 'session', id: sourceId > 0 ? sourceId : rowId }
      }
      const type = String(item?.type || '').toLowerCase()
      if (type === 'ai_check' || type === 'ai_recite') {
        return { kind: 'attempt', id: sourceId > 0 ? sourceId : rowId }
      }
      if (type === 'session' || type.startsWith('session_')) {
        return { kind: 'session', id: sourceId > 0 ? sourceId : rowId }
      }
      if (fallbackKind === 'attempt' || fallbackKind === 'session') {
        return { kind: fallbackKind, id: sourceId > 0 ? sourceId : rowId }
      }
      return null
    },
    canViewAnalysis(item, fallbackKind = '') {
      const target = this.analysisTargetForItem(item, fallbackKind)
      if (!target?.id) return false
      if (target.kind === 'attempt') return item?.has_analysis !== false
      return item?.has_analysis === true
    },
    analysisItemKey(item, fallbackKind = '') {
      const target = this.analysisTargetForItem(item, fallbackKind)
      if (!target?.id) return ''
      return `${target.kind}:${target.id}`
    },
    isAnalysisLoading(item, fallbackKind = '') {
      return this.analysisLoading && this.analysisSourceKey === this.analysisItemKey(item, fallbackKind)
    },
    openAnalysisForItem(item, fallbackKind = '') {
      const target = this.analysisTargetForItem(item, fallbackKind)
      if (!target?.id) return
      this.openSessionAnalysis(target.kind, { id: target.id })
    },
    sessionAnalysisKey(item) {
      return this.analysisItemKey(item, 'session')
    },
    attemptAnalysisKey(item) {
      return this.analysisItemKey(item, 'attempt')
    },
    openSessionAnalysis(kind, item) {
      const id = Number(item?.id || item?.source_id || 0)
      if (id <= 0) return
      this.analysisSourceKind = kind === 'attempt' ? 'attempt' : 'session'
      this.analysisSourceId = id
      this.analysisSourceKey = this.analysisSourceKind === 'attempt'
        ? this.attemptAnalysisKey(item)
        : this.sessionAnalysisKey(item)
      this.analysisView = null
      if (this.drawerOpen) this.closeDrawer()
      this.analysisError = false
      this.analysisLoading = true
      this.analysisModalOpen = true
      this.fetchSessionAnalysis()
    },
    openBasicAnalytics() {
      this.basicAnalyticsOpen = true
    },
    closeBasicAnalytics() {
      this.basicAnalyticsOpen = false
    },
    openAdvancedAnalytics() {
      if (!this.canUseAdvancedAnalytics) {
        if (typeof window !== 'undefined' && window.mutqinEntitlements?.upgrade_prompt !== false) {
          window.dispatchEvent(new CustomEvent('mutqin:upgrade-required', {
            detail: { feature: 'advanced_analytics', minTier: 'premium' },
          }))
        }
        return
      }
      this.advancedAnalyticsOpen = true
    },
    closeAdvancedAnalytics() {
      this.advancedAnalyticsOpen = false
    },
    closeSessionAnalysis() {
      this.analysisRequestId += 1
      this.analysisModalOpen = false
      this.analysisLoading = false
      this.analysisError = false
      this.analysisView = null
      this.analysisSourceKind = null
      this.analysisSourceId = null
      this.analysisSourceKey = ''
    },
    retrySessionAnalysis() {
      if (!this.analysisSourceId || !this.analysisSourceKind) return
      this.analysisError = false
      this.analysisView = null
      this.analysisLoading = true
      this.fetchSessionAnalysis()
    },
    async fetchSessionAnalysis() {
      const kind = this.analysisSourceKind
      const id = Number(this.analysisSourceId || 0)
      if (!kind || id <= 0) return
      const requestId = ++this.analysisRequestId
      this.analysisLoading = true
      this.analysisError = false
      this.analysisView = null
      try {
        const payload = kind === 'attempt'
          ? await learningApi.getAiReciteAttemptAnalysis(id)
          : await learningApi.getSessionAnalysis(id)
        if (requestId !== this.analysisRequestId) return
        if (kind === 'attempt') {
          const session = payload?.session || {}
          const view = buildWorkspaceAiReciteResultView({
            submitData: payload,
            assessment: payload?.assessment,
            aiAttempt: payload?.ai_attempt,
            audioUrl: payload?.audio?.url || '',
            surahNumber: Number(session.surah_number || payload?.assessment?.surah_number || 0),
            surahName: session.surah_name || payload?.assessment?.surah_name || '',
            rangeStart: Number(session.ayah_start || payload?.assessment?.start_ayah || 0),
            rangeEnd: Number(session.ayah_end || payload?.assessment?.end_ayah || 0),
          }, this.t.bind(this))
          // Readable Unicode first; Madani metadata may enrich without blanking.
          this.analysisView = withStrictMadaniResultGlyphs(view)
          const painted = await this.hydrateSavedReciteMadaniGlyphs(view)
          if (requestId !== this.analysisRequestId) return
          this.analysisView = painted
        } else {
          this.analysisView = buildSessionAnalysisView(payload, this.t.bind(this), { includeRecommendations: false })
        }
        this.analysisError = false
      } catch (error) {
        console.error('Session analysis fetch failed', error)
        if (requestId !== this.analysisRequestId) return
        this.analysisError = true
        this.analysisView = null
      } finally {
        if (requestId === this.analysisRequestId) this.analysisLoading = false
      }
    },
    async hydrateSavedReciteMadaniGlyphs(view) {
      const rows = Array.isArray(view?.focusAyahRows) ? view.focusAyahRows : []
      const weakItems = Array.isArray(view?.infoArchitecture?.weakAreas?.items)
        ? view.infoArchitecture.weakAreas.items
        : []
      const chapter = Number(view?.surahNumber || 0)
      const ayahs = [...new Set(
        [...rows, ...weakItems].map((row) => Number(row?.ayah)).filter((n) => n > 0),
      )]
      const byAyah = {}
      await Promise.all((chapter ? ayahs : []).map(async (ayah) => {
        try {
          const glyphs = await loadMadaniAyahGlyphs(chapter, ayah)
          if (glyphs?.length) byAyah[ayah] = glyphs
        } catch {
          // Strict view hides Arabic when Madani glyphs are unavailable.
        }
      }))
      return withStrictMadaniResultGlyphs(view, byAyah)
    },
    retrySavedReciteAttempt() {
      const view = this.analysisView || {}
      const surah = Number(view.surahNumber || 0)
      const from = Number(view.rangeStart || 0)
      const to = Math.max(from, Number(view.rangeEnd || from))
      if (!(surah > 0 && from > 0)) return
      const base = this.memorisationUrl.split('?')[0]
      const params = new URLSearchParams({
        surah: String(surah),
        from: String(from),
        to: String(to),
        ai_check: '1',
        return: 'dashboard',
      })
      window.location.assign(`${base}?${params.toString()}`)
    },
    groupHifzProgress(rows) {
      const list = Array.isArray(rows) ? rows : []
      const groups = new Map()
      list.forEach((row) => {
        const surah = Number(row?.surah_number || 0)
        const ayah = Number(row?.ayah_number || 0)
        if (surah <= 0 || ayah <= 0) return
        const status = String(row?.status || '').toLowerCase()
        if (!groups.has(surah)) {
          groups.set(surah, {
            surah_number: surah,
            surah_name: row?.surah_name || `Surah ${surah}`,
            memorised_count: 0,
            learning_count: 0,
            memorised_ayahs: [],
          })
        }
        const group = groups.get(surah)
        if (status === 'memorised' || status === 'mastered') {
          group.memorised_count += 1
          group.memorised_ayahs.push(ayah)
        } else if (status === 'learning' || status === 'reviewing') {
          group.learning_count += 1
        }
      })

      return Array.from(groups.values())
        .map((group) => ({
          ...group,
          memorised_ayahs: group.memorised_ayahs.sort((a, b) => a - b),
        }))
        .sort((a, b) => a.surah_number - b.surah_number)
    },
    reload(force = false) {
      this.fetchDashboard(this.chartDays, { force, announce: force })
      this.loadAiReciteResults()
      this.loadLearnerSupport()
      this.loadLearnerCircle()
    },
    async retryPendingPostSessionWrites() {
      const sessionRetry = readSessionCompletionRetry()
      const assessmentRetry = readAiAssessmentRetry()
      const tasks = []

      if (sessionRetry?.payload) {
        tasks.push(
          learningApi.endSession(sessionRetry.payload)
            .then(() => clearSessionCompletionRetry())
            .catch(() => null),
        )
      }
      if (assessmentRetry?.payload) {
        tasks.push(
          learningApi.createMemorisationAssessment(assessmentRetry.payload)
            .then(() => clearAiAssessmentRetry())
            .catch(() => null),
        )
      }

      if (tasks.length) await Promise.allSettled(tasks)
    },
    async loadLearnerSupport(options = {}) {
      const quiet = options.quiet === true
      if (this.assignmentSavingId) return
      if (this.auth?.learner_teacher_section_enabled !== true) return
      if (!this.auth?.learner_learning_network_connected) return
      const requestId = ++this.supportRequestId
      if (!(quiet && this.support)) this.supportLoading = true
      try {
        const payload = await learningApi.getLearnerSupport()
        if (requestId !== this.supportRequestId) return
        this.applyLearnerSupport(payload)
        this.supportError = ''
        this.$nextTick(() => this.openLinkedLearnerRecord())
      } catch (error) {
        if (requestId !== this.supportRequestId) return
        if (quiet && this.support) return
        this.support = this.support || { assignments: [], feedback: [] }
        this.supportError = error?.response?.data?.message || this.t('teacher.learner_assignments_load_failed')
      } finally {
        if (requestId === this.supportRequestId) this.supportLoading = false
      }
    },
    applyLearnerSupport(payload) {
      if (!payload || typeof payload !== 'object') return
      this.support = payload
      if (payload.circle) this.learnerCircle = payload.circle
    },
    applyLearnerCirclePayload(payload) {
      if (!payload || typeof payload !== 'object') return
      if (payload.circle) {
        this.learnerCircle = payload.circle
        if (this.support) this.support = { ...this.support, circle: payload.circle }
        return
      }
      this.applyLearnerSupport(payload)
      if (this.auth?.learner_learning_network_connected) {
        void this.loadLearnerSupport()
      }
    },
    async loadLearnerCircle() {
      if (this.auth?.learner_teacher_section_enabled !== true) return
      const requestId = ++this.learnerCircleRequestId
      this.learnerCircleLoading = true
      try {
        const payload = await learningApi.getLearnerCircle()
        if (requestId !== this.learnerCircleRequestId) return
        if (payload?.circle) {
          this.learnerCircle = payload.circle
          if (this.support) this.support = { ...this.support, circle: payload.circle }
        }
        this.learnerCircleError = ''
      } catch (error) {
        if (requestId !== this.learnerCircleRequestId) return
        this.learnerCircleError = error?.response?.data?.message || this.t('teacher.action_failed')
      } finally {
        if (requestId === this.learnerCircleRequestId) this.learnerCircleLoading = false
      }
    },
    openStudentConnectionsSettings() {
      this.openStudentNav('settings')
      this.$refs.studentSettings?.selectSection('teachers')
      this.$nextTick(() => {
        const target = document.getElementById('learner-settings-connections')
        target?.scrollIntoView({ behavior: 'smooth', block: 'start' })
      })
    },
    onStudentProfileUpdated(account) {
      if (!account) return
      this.auth.name = account.name || this.auth.name
      this.auth.email = account.email || this.auth.email
    },
    openCircleTeacherMessage(teacherId) {
      this.openStudentNav('messages')
      this.$nextTick(() => this.openStudentTeacherThread(teacherId))
    },
    openStudentTeacherThread(teacherId) {
      if (this.studentPane === 'messages') {
        this.messagesPickTeacherId = Number(teacherId) || null
        this.$nextTick(() => {
          this.$refs.studentMessages?.openTeacherById?.(teacherId)
          this.messagesPickTeacherId = null
        })
        return
      }
      this.$refs.learnerTeacherSection?.openTeacherThread(teacherId)
    },
    onStudentMessagesThreadsUpdated(payload) {
      if (payload?.refreshSupport) {
        this.loadLearnerSupport(true)
        return
      }
      const teacherId = Number(payload?.teacherId || 0)
      const messages = payload?.messages
      if (!teacherId || !Array.isArray(messages)) return
      const directThreads = (this.support?.direct_threads || []).map((row) => (
        Number(row.teacher_id) === teacherId ? { ...row, messages, unread_count: payload.unread_count ?? row.unread_count } : row
      ))
      this.support = { ...this.support, direct_threads: directThreads }
    },
    openMessageAssignment(assignment) {
      const recipientId = Number(assignment?.recipient_id || assignment?.id || 0)
      if (!recipientId) return
      const open = () => this.$refs.learnerTeacherSection?.openAssignmentById?.(recipientId)
      if (this.studentPane === 'messages') {
        this.navigateDashboardPane('learning', { history: 'push', restoreScroll: true })
        this.$nextTick(open)
        return
      }
      open()
    },
    onDailyChecklistOpen(row) {
      if (!row?.id) return
      if (this.taskReadyToSubmit(row)) {
        this.promptSupportAssignmentCompletion(row)
        return
      }
      this.startSupportAssignment(row)
    },
    async startSupportAssignment(item) {
      if (this.auth?.learner_teacher_section_enabled !== true || !item?.id || item.teacher_access === false || this.assignmentSavingId) return
      this.supportRequestId += 1
      this.supportLoading = false
      this.supportError = ''
      this.assignmentSavingId = Number(item?.id || 0)
      try {
        const payload = await learningApi.startLearnerAssignment(item.id)
        if (payload?.recipient && Array.isArray(this.support?.assignments)) {
          const next = this.support.assignments.map((row) => (
            row.id === payload.recipient.id ? { ...row, ...payload.recipient } : row
          ))
          this.support = { ...this.support, assignments: next }
        }
        if (payload?.href) {
          window.location.assign(payload.href)
          return
        }
        this.showToast(this.t('teacher.action_failed'), 'error')
      } catch (error) {
        this.supportError = error?.response?.data?.message || this.t('teacher.action_failed')
        this.showToast(this.supportError, 'error')
      } finally {
        this.assignmentSavingId = 0
      }
    },
    promptSupportAssignmentCompletion(item) {
      if (!item?.id || item.teacher_access === false || this.assignmentSavingId) return
      this.supportError = ''
      this.reflectionFeeling = item?.self_assessment?.feeling || ''
      this.reflectionHelp = item?.self_assessment?.note || item?.self_assessment?.help_request || ''
      this.reflectionInitialFeeling = this.reflectionFeeling
      this.reflectionInitialHelp = this.reflectionHelp
      this.reflectionPrompt = {
        mode: 'before',
        item,
        recipientId: Number(item.id),
        title: this.assignmentSelfAssessmentTitle(item),
        surah_number: item.assignment?.surah_number || null,
        ayah_start: item.assignment?.ayah_start || null,
        ayah_end: item.assignment?.ayah_end || null,
      }
    },
    openPostSubmissionAssessment(submission) {
      if (!submission?.recipient_id || this.reflectionSaving) return
      this.supportError = ''
      this.reflectionFeeling = submission?.self_assessment?.feeling || ''
      this.reflectionHelp = submission?.self_assessment?.note || submission?.self_assessment?.help_request || ''
      this.reflectionInitialFeeling = this.reflectionFeeling
      this.reflectionInitialHelp = this.reflectionHelp
      this.reflectionPrompt = {
        mode: 'after',
        recipientId: Number(submission.recipient_id),
        title: submission.title || '',
        surah_number: submission.assigned_range?.surah || null,
        ayah_start: submission.assigned_range?.from || null,
        ayah_end: submission.assigned_range?.to || null,
      }
    },
    closeSelfAssessment(force = false) {
      if (this.reflectionSaving && !force) return
      this.reflectionPrompt = null
      this.reflectionFeeling = ''
      this.reflectionHelp = ''
      this.reflectionInitialFeeling = ''
      this.reflectionInitialHelp = ''
    },
    reflectionFeelingIcon(feeling) {
      return {
        easy: 'bi bi-emoji-smile',
        manageable: 'bi bi-hand-thumbs-up',
        difficult: 'bi bi-exclamation-circle',
        need_help: 'bi bi-person-raised-hand',
      }[feeling] || 'bi bi-circle'
    },
    assignmentSelfAssessmentTitle(item) {
      const assignment = item?.assignment || {}
      const range = assignment.ayah_start === assignment.ayah_end
        ? assignment.ayah_start
        : `${assignment.ayah_start || ''}–${assignment.ayah_end || ''}`
      const passage = [assignment.surah_name, range].filter(Boolean).join(' · ')
      const custom = String(assignment.title || '').trim()
      if (!custom) return passage
      if (!passage || custom === passage) return custom
      return `${custom} · ${passage}`
    },
    selfAssessmentPayload() {
      const comment = String(this.reflectionHelp || '').trim()
      return {
        feeling: this.reflectionFeeling,
        comment,
        note: comment,
        help_request: comment,
      }
    },
    async submitSupportAssignment(includeAssessment) {
      const item = this.reflectionPrompt?.item
      if (!item || this.reflectionSaving || (includeAssessment && !this.reflectionFeeling)) return
      this.reflectionSaving = true
      await this.completeSupportAssignment(item, includeAssessment ? this.selfAssessmentPayload() : null)
      this.reflectionSaving = false
    },
    async completeSupportAssignment(item, assessment = null) {
      if (this.auth?.learner_teacher_section_enabled !== true || !item?.id || this.assignmentSavingId) return
      this.supportRequestId += 1
      this.supportLoading = false
      this.supportError = ''
      this.assignmentCompletionMessage = ''
      this.assignmentFailedItem = null
      this.assignmentSavingId = Number(item?.id || 0)
      try {
        this.support = await learningApi.completeLearnerAssignment(item.id, assessment)
        const updated = (Array.isArray(this.support?.assignments) ? this.support.assignments : [])
          .find((row) => Number(row?.id) === Number(item.id))
        const approved = updated && isLearnerTaskApproved(updated) && !isLearnerSubmitted(updated)
        this.assignmentCompletionMessage = this.t(approved
          ? 'teacher.learner_assignments_completed_success'
          : 'teacher.learner_assignments_submitted_success')
        this.closeSelfAssessment(true)
        clearTimeout(this.assignmentCompletionTimer)
        this.assignmentCompletionTimer = setTimeout(() => this.dismissAssignmentCompletion(), 5000)
      } catch (error) {
        this.supportError = error?.response?.data?.message || this.t('teacher.action_failed')
        this.assignmentFailedItem = item
      } finally {
        this.assignmentSavingId = 0
      }
    },
    homeTaskTypeFor(task) {
      return assignmentDisplayLabel(task?.assignment, this.t.bind(this))
    },
    async saveReflection() {
      if (!this.reflectionPrompt || !this.reflectionFeeling || this.reflectionSaving) return
      this.reflectionSaving = true
      try {
        await learningApi.saveLearnerSelfAssessment({
          ...this.selfAssessmentPayload(),
          teacher_assignment_recipient_id: this.reflectionPrompt.recipientId,
          surah_number: this.reflectionPrompt.surah_number,
          ayah_start: this.reflectionPrompt.ayah_start,
          ayah_end: this.reflectionPrompt.ayah_end,
        })
        await this.loadLearnerSupport(true)
        this.showToast(this.t('dashboard.home_reflection_saved'))
        this.closeSelfAssessment(true)
      } catch (error) {
        this.supportError = error?.response?.data?.message || this.t('teacher.action_failed')
      } finally {
        this.reflectionSaving = false
      }
    },
    async sendSupportNote(item, body, recording = null, clientMessageId = null) {
      if (this.auth?.learner_teacher_section_enabled !== true) return null
      this.supportRequestId += 1
      this.supportLoading = false
      const payload = await learningApi.sendLearnerAssignmentMessage(item.id, body, recording, clientMessageId)
      const message = payload?.message || null
      if (message && item?.id) {
        this.supportRequestId += 1
        this.supportLoading = false
        this.support = applyAssignmentThreadUpdate(this.support, {
          taskId: item.id,
          append: message,
          threadUnreadCount: 0,
        })
      }
      return message
    },
    patchLearnerSupportThread(payload) {
      this.support = applyAssignmentThreadUpdate(this.support, payload)
    },
    async sendDirectTeacherMessage(teacherId, body, clientMessageId = null) {
      if (this.auth?.learner_teacher_section_enabled !== true) return null
      const payload = await learningApi.sendLearnerTeacherMessage(teacherId, body, clientMessageId)
      return payload?.message || null
    },
    showCompletedAssignments() {
      this.assignmentCompletionMessage = ''
      this.navigateDashboardPane('learning', { history: 'push', restoreScroll: true })
      this.$nextTick(() => this.$refs.learnerTeacherSection?.setFilter('done'))
    },
    dismissAssignmentCompletion() {
      clearTimeout(this.assignmentCompletionTimer)
      this.assignmentCompletionTimer = null
      this.assignmentCompletionMessage = ''
    },
    setChartDays(days) {
      const next = days === 7 ? 7 : 30
      if (next === this.chartDays && this.data?.chart?.days === next && !this.loading) return
      this.chartDays = next
      this.chartReady = false
      this.fetchDashboard(next)
      if (this.studentPane === 'progress' && this.progressPeriodWindow !== 'custom') {
        this.progressPeriodWindow = next === 7 ? 'week' : 'month'
        this.loadProgressSnapshot(this.progressPeriodWindow, { force: true })
      }
    },
    progressNeedsPracticeKindLabel(kind) {
      return needsPracticeKindLabel(this.t, kind)
    },
    progressLoadWindow() {
      if (this.progressPeriodWindow === 'week') return 'week'
      if (this.progressPeriodWindow === 'custom') return 'custom'
      return 'month'
    },
    reloadProgressSnapshot() {
      if (this.progressWindow === 'custom' && this.progressCustomRangeValid) {
        this.loadProgressSnapshot('custom', {
          force: true,
          from: this.progressCustomFrom,
          to: this.progressCustomTo,
        })
        return
      }
      this.loadProgressSnapshot(this.progressLoadWindow(), { force: true })
    },
    setProgressWindow(window) {
      if (window === 'custom') {
        this.progressPeriodWindow = 'custom'
        if (!this.progressCustomFrom || !this.progressCustomTo) {
          const defaults = defaultProgressCustomRange()
          this.progressCustomFrom = defaults.from
          this.progressCustomTo = defaults.to
        }
        if (this.studentPane === 'progress' && this.progressCustomRangeValid) {
          this.loadProgressSnapshot('custom', {
            force: true,
            from: this.progressCustomFrom,
            to: this.progressCustomTo,
          })
        }
        this.$nextTick(() => this.syncProgressWindowUrl('custom'))
        return
      }
      this.progressPeriodWindow = window === 'week' ? 'week' : 'month'
      this.setChartDays(window === 'week' ? 7 : 30)
      if (this.studentPane === 'progress') {
        this.loadProgressSnapshot(this.progressPeriodWindow, { force: true })
      }
      this.$nextTick(() => this.syncProgressWindowUrl(this.progressPeriodWindow))
    },
    applyProgressCustomRange() {
      if (!this.progressCustomRangeValid || this.progressSnapshotLoading) return
      this.progressPeriodWindow = 'custom'
      this.loadProgressSnapshot('custom', {
        force: true,
        from: this.progressCustomFrom,
        to: this.progressCustomTo,
      })
      this.syncProgressWindowUrl('custom')
    },
    openPerformanceAction(action) {
      if (!action || typeof action !== 'object') return
      if (action.href) {
        window.location.href = action.href
        return
      }
      if (action.section) {
        this.selectProgressSection(action.section)
        return
      }
      if (action.pane) {
        this.openStudentNav(action.pane)
      }
    },
    async loadProgressSnapshot(window = 'month', options = {}) {
      if (!this.studentPlatform) return
      const safeWindow = window === 'week' ? 'week' : window === 'custom' ? 'custom' : 'month'
      const from = options.from || this.progressCustomFrom
      const to = options.to || this.progressCustomTo
      const cacheToken = safeWindow === 'custom' ? `${safeWindow}:${from}:${to}` : safeWindow
      if (!options.force && this.progressSnapshotCacheToken === cacheToken && !this.progressSnapshotError) return
      const requestId = ++this.progressSnapshotRequest
      this.progressSnapshotLoading = true
      this.progressSnapshotError = false
      this.progressSnapshot = null
      try {
        const apiOptions = safeWindow === 'custom' ? { from, to } : {}
        const payload = await learningApi.getProgressSnapshot(safeWindow, apiOptions)
        if (requestId !== this.progressSnapshotRequest) return
        this.progressSnapshot = payload
        this.progressSnapshotCacheToken = cacheToken
        if (safeWindow === 'custom') this.progressPeriodWindow = 'custom'
      } catch (_) {
        if (requestId !== this.progressSnapshotRequest) return
        this.progressSnapshotError = true
      } finally {
        if (requestId === this.progressSnapshotRequest) this.progressSnapshotLoading = false
      }
    },
    openProgressAssignment(recipientId) {
      this.navigateDashboardPane('learning', { history: 'push', focus: true, restoreScroll: true })
      this.$nextTick(() => this.$refs.learnerTeacherSection?.openAssignmentById?.(recipientId))
    },
    progressRangeLabel(range) {
      if (!range) return ''
      const end = range.ayah_end !== range.ayah_start ? `–${range.ayah_end}` : ''
      return `${range.surah_name} · ${range.ayah_start}${end}`
    },
    progressRangeLine(bucket) {
      const items = bucket?.items || []
      if (!items.length) return ''
      const shown = items.slice(0, 3).map((range) => this.progressRangeLabel(range))
      if (bucket.omitted) shown.push(this.t('dashboard.progress_more_ranges', { n: bucket.omitted }))
      return shown.join(', ')
    },
    async fetchDashboard(days = this.chartDays, options = {}) {
      const { quiet = false, initial = false, force = false, announce = false } = options
      const safeDays = days === 7 ? 7 : 30
      if (
        quiet
        && !force
        && this.data
        && this.lastDashboardFetchedAt
        && (Date.now() - this.lastDashboardFetchedAt) < this.dashboardQuietTtlMs
      ) {
        return
      }
      const requestId = ++this.dashboardRequestId
      try { this._dashboardAbort?.abort?.() } catch (_) { /* ignore */ }
      this._dashboardAbort = typeof AbortController !== 'undefined'
        ? new AbortController()
        : null
      if (!quiet) {
        this.loading = true
        this.syncState = 'loading'
      }
      try {
        const payload = await learningApi.getDashboard(safeDays, {
          signal: this._dashboardAbort?.signal,
          fresh: force,
        })
        if (requestId !== this.dashboardRequestId) return
        const sanitized = this.sanitizePayload(payload)
        if (!sanitized) throw new Error('Dashboard payload owner mismatch')
        const chartFingerprint = JSON.stringify({
          days: sanitized?.chart?.days,
          points: sanitized?.chart?.points,
          summary: sanitized?.chart?.summary,
        })
        const chartChanged = chartFingerprint !== this.lastChartFingerprint
        this.data = sanitized
        if (sanitized?.ai_recite_stats && !this.aiReciteStats) {
          this.aiReciteStats = sanitized.ai_recite_stats
        }
        this.hydrateRevisitAyahs()
        this.error = false
        this.failureKind = 'failure'
        this.lastSyncedAt = sanitized?.meta?.generated_at || new Date().toISOString()
        this.lastDashboardFetchedAt = Date.now()
        this.syncState = 'ready'
        if (sanitized?.chart?.days === 7 || sanitized?.chart?.days === 30) {
          this.chartDays = sanitized.chart.days
        } else {
          this.chartDays = safeDays
        }
        if (this.studentPane === 'progress' && !this.studentPlatform) {
          this.individualProgressTick += 1
        }
        if (this.studentPane === 'progress' && this.studentPlatform && this.progressPeriodWindow !== 'custom') {
          this.loadProgressSnapshot(this.progressLoadWindow())
        }
        // Remount Chart.js only when the series actually changed.
        if (chartChanged || !quiet) {
          this.lastChartFingerprint = chartFingerprint
          this.chartReady = false
          await this.$nextTick()
        }
        if (requestId === this.dashboardRequestId) {
          this.chartReady = true
          this.refreshActiveSessionSnapshot()
          this.scrollToAiReciteResults()
          this.enqueueAchievementUnlocks(sanitized?.achievements?.pending_unlocks)
          if (announce) this.showToast(this.t('dashboard.updated'))
        }
      } catch (error) {
        if (
          error?.code === 'ERR_CANCELED'
          || error?.name === 'CanceledError'
          || error?.name === 'AbortError'
        ) {
          return
        }
        console.error('Dashboard fetch failed', error)
        if (requestId !== this.dashboardRequestId) return
        if (initial || !this.data) {
          this.failureKind = classifyRequestFailure(error)
          this.error = true
          this.data = null
        }
        this.syncState = 'error'
        if (announce) this.showToast(this.t('dashboard.load_error'), 'error')
        this.chartReady = true
      } finally {
        if (requestId === this.dashboardRequestId) {
          this.loading = false
        }
      }
    },
    showToast(message, kind = 'success') {
      const text = String(message || '').trim()
      if (!text) return
      pushAppToast({ message: text, kind })
    },
    achievementName(item) {
      const id = item?.id || item
      return this.t(`dashboard.achievements.items.${id}.name`)
    },
    achievementDescription(item) {
      const id = item?.id || item
      return this.t(`dashboard.achievements.items.${id}.description`)
    },
    achievementMeaning(item) {
      if (!item?.id) return ''
      if (item.state === 'unlocked') {
        return this.t(`dashboard.achievements.items.${item.id}.unlock`)
      }
      const key = `dashboard.achievements.items.${item.id}.meaning`
      const value = this.t(key)
      return value === key ? this.achievementDescription(item) : value
    },
    achievementHowLabel(item) {
      if (!item?.id) return ''
      const key = `dashboard.achievements.items.${item.id}.how`
      const value = this.t(key)
      return value === key ? '' : value
    },
    achievementUnlockMessage(item) {
      const id = item?.id || item
      return this.t(`dashboard.achievements.items.${id}.unlock`)
    },
    achievementStatusLabel(item) {
      if (!item) return ''
      if (item.state === 'plan_locked' || item.detail === 'plan_locked') {
        return this.t('dashboard.achievements.status_plan_locked')
      }
      if (item.detail === 'path_locked' || item.path_open === false) {
        return this.t('dashboard.achievements.status_locked_path')
      }
      if (item.is_next && item.state !== 'unlocked') return this.t('dashboard.achievements.status_next')
      if (item.state === 'unlocked') return this.t('dashboard.achievements.status_unlocked')
      if (item.state === 'in_progress') return this.t('dashboard.achievements.status_in_progress')
      return this.t('dashboard.achievements.status_locked')
    },
    achievementSectionSubtitle(widget) {
      if (!widget) return this.t('dashboard.achievements.subtitle')
      if (widget.next?.id) {
        return this.t('dashboard.achievements.subtitle_next', {
          name: this.achievementName(widget.next),
        })
      }
      const unlocked = Number(widget.unlocked_count || 0)
      const total = Number(widget.total_count || 0)
      if (unlocked > 0) {
        return this.t('dashboard.achievements.subtitle_done', { unlocked, total })
      }
      return this.t('dashboard.achievements.subtitle')
    },
    achievementTierTitle(tier) {
      const id = tier?.id || 'beginner'
      return this.t(`dashboard.achievements.tiers.${id}.name`)
    },
    achievementTierHint(tier) {
      const id = tier?.id || 'beginner'
      if (tier?.complete) {
        return this.t(`dashboard.achievements.tiers.${id}.complete_hint`)
      }
      return this.t(`dashboard.achievements.tiers.${id}.hint`)
    },
    achievementProgressLabel(item) {
      if (!item || item.state === 'unlocked') return ''
      if ((item.target || 0) <= 0) return ''
      const current = item.current || 0
      const target = item.target || 0
      const unit = item.unit || this.achievementUnitFor(item.id)
      const keyMap = {
        session: 'progress_session',
        streak: 'progress_streak',
        day: 'progress_day',
        surah: 'progress_surah',
        revision: 'progress_revision',
        check: 'progress_check',
        improvement: 'progress_improvement',
        week: 'progress_week',
        ayah: 'progress_ayah',
      }
      const key = keyMap[unit] || 'progress_generic'
      return this.t(`dashboard.achievements.${key}`, { current, target })
    },
    achievementUnitFor(id) {
      const map = {
        first_steps: 'session',
        checker: 'check',
        consistent: 'streak',
        memoriser: 'session',
        explorer: 'surah',
        dedicated: 'day',
        reviser: 'revision',
        growing: 'improvement',
        focused: 'week',
        steadfast: 'day',
        revision_first: 'revision',
        ayahs_10: 'ayah',
        ayahs_50: 'ayah',
        ayahs_100: 'ayah',
        ayahs_500: 'ayah',
        surah_1: 'surah',
        surah_5: 'surah',
        surah_10: 'surah',
        surah_20: 'surah',
        revision_50: 'revision',
        revision_100: 'revision',
        checks_20: 'check',
        checks_50: 'check',
        checks_100: 'check',
      }
      return map[id] || 'session'
    },
    achievementRemainingLabel(item) {
      if (!item || item.state === 'unlocked') return ''
      if (item.id === 'focused' && item.detail === 'goal_unset') {
        return this.t('dashboard.achievements.focused_set_goal')
      }
      const remaining = Math.max(0, (item.target || 0) - (item.current || 0))
      if (remaining <= 0) return ''
      const unit = item.unit || this.achievementUnitFor(item.id)
      if (unit === 'ayah') return this.t('dashboard.achievements.remaining_ayahs', { n: remaining })
      if (unit === 'surah') return this.t('dashboard.achievements.remaining_surahs', { n: remaining })
      if (unit === 'check') return this.t('dashboard.achievements.remaining_attempts', { n: remaining })
      if (unit === 'improvement') {
        if (item.detail === 'insufficient_data') {
          return this.t('dashboard.achievements.remaining_attempts', { n: remaining })
        }
        return this.t('dashboard.achievements.remaining_improvement')
      }
      if (unit === 'streak' || unit === 'day' || unit === 'week') {
        return this.t('dashboard.achievements.remaining_days', { n: remaining })
      }
      return this.t('dashboard.achievements.remaining_sessions', { n: remaining })
    },
    achievementRequirement(item) {
      if (!item || item.state === 'unlocked' || item.state === 'in_progress') return ''
      if (typeof window !== 'undefined' && window.mutqinEntitlements?.override === 'super_admin') return ''
      if (item.state === 'plan_locked' || item.detail === 'plan_locked') {
        return this.t('dashboard.achievements.plan_locked')
      }
      if (item.detail === 'path_locked' || item.path_open === false) {
        return this.t('dashboard.achievements.path_locked')
      }
      if (item.id === 'focused' && (item.detail === 'goal_unset' || !(item.target > 0))) {
        return this.t('dashboard.achievements.focused_set_goal')
      }
      return this.achievementHowLabel(item) || this.t(`dashboard.achievements.items.${item.id}.requirement`)
    },
    isAchievementsDesktopLayout() {
      if (typeof window === 'undefined' || !window.matchMedia) return false
      return window.matchMedia('(min-width: 900px)').matches
    },
    revealAchievementsSection() {
      if (this.isSectionCollapsed('achievements')) {
        this.toggleSection('achievements')
      }
      this.$nextTick(() => {
        const el = document.getElementById('achievements')
        if (el && typeof el.scrollIntoView === 'function') {
          el.scrollIntoView({ behavior: 'smooth', block: 'start' })
        }
      })
    },
    openAchievementsFromHash() {
      if (typeof window === 'undefined') return
      if (window.location.hash !== '#achievements') return
      this.$nextTick(() => {
        void this.openAchievementsDrawer()
      })
    },
    enqueueAchievementUnlocks(pending) {
      if (!this.studentPlatform) return
      const list = Array.isArray(pending) ? pending : []
      if (!list.length) return
      const existing = new Set(this.achievementUnlockQueue.map((item) => item.id))
      list.forEach((item) => {
        if (!item?.id || existing.has(item.id) || this.achievementNotifiedIds[item.id]) return
        this.achievementUnlockQueue.push(item)
        existing.add(item.id)
      })
    },
    async acknowledgeAchievementUnlock(achievementId) {
      if (!achievementId) return
      this.achievementNotifiedIds = { ...this.achievementNotifiedIds, [achievementId]: true }
      this.achievementUnlockQueue = this.achievementUnlockQueue.filter((item) => item.id !== achievementId)
      try {
        await learningApi.acknowledgeAchievements([achievementId])
      } catch (error) {
        console.error('Achievement acknowledge failed', error)
      }
    },
    async openAchievementsDrawer() {
      if (!this.studentPlatform) return
      if (this.isAchievementsDesktopLayout()) {
        this.revealAchievementsSection()
        return
      }
      await this.openDrawer('achievements')
    },
  },
}
</script>
