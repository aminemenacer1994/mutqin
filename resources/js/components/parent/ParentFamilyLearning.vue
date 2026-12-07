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
      class="parent-homework-status"
      role="group"
      :aria-label="t('parent.filter_status')"
    >
      <button
        v-for="item in statusFilters"
        :key="item.id"
        type="button"
        class="parent-homework-status__pill"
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
            <h2 :id="`parent-homework-group-${group.key}`" class="parent-homework-group__title">
              {{ groupTitle(group.key) }}
              <span class="parent-homework-group__count">{{ group.rows.length }}</span>
            </h2>
            <ul class="parent-tasks parent-homework-list">
              <li
                v-for="(item, index) in group.rows"
                :key="item.id"
                class="parent-task parent-homework-card"
                :style="{ '--parent-i': index }"
              >
                <article>
                  <button
                    type="button"
                    class="parent-homework-card__hit"
                    :aria-label="viewLabel(item)"
                    @click="openDetail(item)"
                  >
                    <span class="parent-homework-card__body">
                      <strong class="parent-homework-card__title" :dir="titleDir(item)">{{ taskTitle(item) }}</strong>
                      <small class="parent-homework-card__meta">{{ cardMeta(item) }}</small>
                    </span>
                    <span class="parent-status" :class="statusClass(item.display_status)">
                      <i :class="statusIcon(item.display_status)" aria-hidden="true"></i>
                      {{ statusLabel(item.display_status) }}
                    </span>
                    <i class="bi bi-chevron-right parent-homework-card__go" aria-hidden="true"></i>
                  </button>
                </article>
              </li>
            </ul>
          </section>
        </div>
      </template>
    </template>

    <TeacherDialog
      class="teacher-homework-detail parent-homework-detail"
      :class="{ 'is-studio': detailWide }"
      data-testid="parent-homework-detail-modal"
      :open="Boolean(active)"
      compact
      :title="active ? detailTitle(active) : ''"
      :title-dir="active && !active.child_name ? titleDir(active) : ''"
      :size="detailWide ? 'xl' : 'lg'"
      :close-label="t('parent.modal_close')"
      @close="closeDetail"
    >
      <template v-if="active" #pills>
        <span v-if="active.child_name" class="teacher-playback__crumb" :dir="titleDir(active)">{{ taskTitle(active) }}</span>
        <span class="teacher-badge" :class="`teacher-badge--${statusTone(active.display_status)}`">
          <i :class="statusIcon(active.display_status)" aria-hidden="true"></i>
          {{ statusLabel(active.display_status) }}
        </span>
        <span v-if="categoryLabel(active)" class="teacher-dialog__context">{{ categoryLabel(active) }}</span>
      </template>
      <template v-if="active">
        <div class="teacher-playback parent-homework-studio">
          <div class="teacher-playback__layout" :class="{ 'is-stacked': !detailWide }">
            <div v-if="detailWide" class="teacher-playback__main">
              <div class="teacher-playback__mushaf">
                <div class="teacher-playback__mushaf-body" dir="rtl">
                  <PublishedMushafPassage
                    part="page"
                    :annotations="active.mushaf_annotations || []"
                    :surah="passageSurah(active)"
                    :ayah-from="passageFrom(active)"
                    :ayah-to="passageTo(active)"
                    :title="t('parent.homework_mushaf_title')"
                  />
                </div>
              </div>
            </div>
            <aside class="teacher-playback__side" :aria-label="taskTitle(active)">
              <TeacherPlaybackSideSection
                v-if="reviewedAssessment(active)"
                v-model:open="panels.report"
                :title="t('parent.assessment_heading')"
                tone="wording"
              >
                <template v-if="reportScore(active) !== null" #bar-end>
                  <span class="teacher-playback__score teacher-playback__score--inline">{{ reportScore(active) }}%</span>
                </template>
                <ParentAssessmentCard :assessment="reviewedAssessment(active)" />
              </TeacherPlaybackSideSection>

              <TeacherPlaybackSideSection
                v-if="publishedFeedback(active)"
                v-model:open="panels.feedback"
                :title="t('parent.teacher_feedback')"
                tone="response"
              >
                <p v-if="publishedFeedback(active).body" dir="auto">{{ publishedFeedback(active).body }}</p>
                <TeacherAudioFeedbackPlayer
                  v-if="publishedFeedback(active).audio?.available && publishedFeedback(active).audio?.url"
                  :src="publishedFeedback(active).audio.url"
                  :duration-ms="publishedFeedback(active).audio.duration_ms"
                  compact
                />
                <p class="teacher-playback__hint">{{ t('parent.feedback_seen_hint') }}</p>
                <p v-if="feedbackSeen(active)" class="parent-homework-supervision-done" role="status">
                  <i class="bi bi-check2-circle" aria-hidden="true"></i>
                  {{ feedbackSeenLabel(active) }}
                </p>
              </TeacherPlaybackSideSection>

              <TeacherPlaybackSideSection
                v-if="hasInstructions(active)"
                v-model:open="panels.instructions"
                :title="t('parent.instructions')"
                tone="neutral"
              >
                <p v-if="active.instructions" dir="auto">{{ active.instructions }}</p>
                <p v-if="assignmentFeedback(active)" dir="auto">{{ assignmentFeedback(active) }}</p>
                <p v-if="termHelp(active)" class="teacher-playback__hint">{{ termHelp(active) }}</p>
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
              </TeacherPlaybackSideSection>

              <TeacherPlaybackSideSection
                v-if="hasMushafNotes(active)"
                v-model:open="panels.notes"
                :title="t('parent.homework_mushaf_title')"
                tone="mark"
              >
                <PublishedMushafPassage
                  part="notes"
                  :annotations="active.mushaf_annotations || []"
                  :surah="passageSurah(active)"
                  :ayah-from="passageFrom(active)"
                  :ayah-to="passageTo(active)"
                  :title="t('parent.homework_mushaf_title')"
                />
              </TeacherPlaybackSideSection>

              <TeacherPlaybackSideSection
                v-if="dialogFields(active).length"
                v-model:open="panels.details"
                :title="`${t('parent.modal_due')} · ${t('parent.modal_teacher')}`"
                tone="neutral"
              >
                <dl class="teacher-homework-detail__grid">
                  <div v-for="field in dialogFields(active)" :key="field.key">
                    <dt>{{ field.label }}</dt>
                    <dd :class="field.key === 'due' ? dueToneClass(active) : ''">{{ field.value }}</dd>
                  </div>
                </dl>
              </TeacherPlaybackSideSection>

              <TeacherPlaybackSideSection
                v-if="historyRows(active).length"
                v-model:open="panels.progress"
                :title="t('parent.homework_timeline')"
                tone="revision"
              >
                <ol class="parent-homework-timeline">
                  <li v-for="(step, index) in historyRows(active)" :key="`${step.label}-${index}`">
                    <span class="parent-homework-timeline__dot" aria-hidden="true"></span>
                    <div>
                      <strong>{{ step.label }}</strong>
                      <time v-if="step.when" :datetime="step.when">{{ step.whenLabel }}</time>
                    </div>
                  </li>
                </ol>
              </TeacherPlaybackSideSection>

              <TeacherPlaybackSideSection
                v-if="canAcknowledgeSupervision(active)"
                v-model:open="panels.practice"
                :title="t('parent.homework_supervision_title')"
                tone="response"
              >
                <p class="teacher-playback__hint">{{ t('parent.homework_supervision_hint') }}</p>
                <p v-if="supervisionAcknowledged(active)" class="parent-homework-supervision-done" role="status">
                  <i class="bi bi-check2-circle" aria-hidden="true"></i>
                  {{ supervisionAcknowledgedLabel(active) }}
                </p>
              </TeacherPlaybackSideSection>

              <p v-if="!detailHasContent(active) && !detailWide" class="teacher-homework-detail__note">{{ t('parent.task_no_note') }}</p>
            </aside>
          </div>
        </div>
      </template>
      <template v-if="active && dialogPrimaryAction" #footer>
        <button
          type="button"
          class="btn btn-primary"
          :disabled="acknowledging || feedbackAcking"
          @click="dialogPrimaryAction.handler"
        >
          {{ dialogPrimaryAction.label }}
        </button>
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
  homeworkDisplayStatusIcon,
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
  homeworkStatusBadgeTone,
  homeworkStatusLabelKey,
} from '../../scripts/learning/homeworkStatus'
import { groupHomeworkRows, historyLabelKey } from '../../scripts/parent/homeworkGroups'
import { homeworkDetailFields } from '../../scripts/parent/homeworkBreakdown'
import PublishedMushafPassage from '../shared/PublishedMushafPassage.vue'
import ParentAssessmentCard from './ParentAssessmentCard.vue'
import ParentChildLearningFilters from './ParentChildLearningFilters.vue'
import TeacherDialog from '../teacher/TeacherDialog.vue'
import TeacherEmpty from '../teacher/TeacherEmpty.vue'
import TeacherPlaybackSideSection from '../teacher/TeacherPlaybackSideSection.vue'
import TeacherAudioFeedbackPlayer from '../teacher/TeacherAudioFeedbackPlayer.vue'
import NetworkFallback from '../NetworkFallback.vue'
import { learningApi } from '../../scripts/api/learning'

export default {
  name: 'ParentFamilyLearning',
  components: {
    PublishedMushafPassage,
    ParentAssessmentCard,
    ParentChildLearningFilters,
    TeacherAudioFeedbackPlayer,
    TeacherDialog,
    TeacherEmpty,
    TeacherPlaybackSideSection,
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
      acknowledging: false,
      feedbackAcking: false,
      panels: {
        report: true,
        feedback: true,
        instructions: true,
        notes: false,
        details: true,
        progress: false,
        practice: true,
      },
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
    active(item) {
      if (item) this.resetPanels(item)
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
    dialogPrimaryAction() {
      const item = this.active
      if (!item) return null
      if (this.canAcknowledgeSupervision(item) && !this.supervisionAcknowledged(item)) {
        return {
          handler: () => this.acknowledgeSupervision(item),
          label: this.acknowledging
            ? this.t('parent.homework_supervision_saving')
            : this.t('parent.homework_supervision_confirm'),
        }
      }
      const published = this.publishedFeedback(item)
      if (published?.id && !published.seen) {
        return {
          handler: () => this.acknowledgeFeedbackSeen(item),
          label: this.feedbackAcking ? this.t('parent.feedback_seen_saving') : this.t('parent.feedback_mark_seen'),
        }
      }
      return null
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
    dueToneClass() {
      return ''
    },
    statusTone(status) {
      return homeworkStatusBadgeTone(homeworkIndicatorFromDisplayStatus(status))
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
    resetPanels(item) {
      const report = Boolean(this.reviewedAssessment(item))
      const feedback = Boolean(this.publishedFeedback(item))
      const notes = this.hasMushafNotes(item)
      const instructions = this.hasInstructions(item)
      this.panels = {
        report,
        feedback: !report && feedback,
        notes: !report && !feedback && notes,
        instructions: !report && !feedback && !notes && instructions,
        details: !report && !feedback && !notes && !instructions,
        progress: false,
        practice: false,
      }
    },
    openDetail(item) {
      this.active = item
      this.$emit('focus-cleared')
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
    statusIcon(status) {
      return homeworkDisplayStatusIcon(status)
    },
    canAcknowledgeSupervision(item) {
      if (!item) return false
      const status = item.display_status
      if (['completed', 'cancelled', 'reassigned'].includes(status)) return false
      return true
    },
    supervisionAcknowledged(item) {
      return Boolean(item?.supervision?.acknowledged)
    },
    supervisionAcknowledgedLabel(item) {
      const at = item?.supervision?.acknowledged_at
      return at
        ? this.t('parent.homework_supervision_done_when', { when: formatWhen(at) })
        : this.t('parent.homework_supervision_done')
    },
    feedbackSeen(item) {
      return Boolean(this.publishedFeedback(item)?.seen)
    },
    feedbackSeenLabel(item) {
      const at = this.publishedFeedback(item)?.seen_at
      return at
        ? this.t('parent.feedback_seen_done_when', { when: formatWhen(at) })
        : this.t('parent.feedback_seen_done')
    },
    async acknowledgeFeedbackSeen(item) {
      const published = this.publishedFeedback(item)
      if (!published?.id || !item?.child_id || this.feedbackAcking) return
      this.feedbackAcking = true
      try {
        const data = await learningApi.acknowledgeParentFeedbackSeen(item.child_id, published.id)
        const nextPublished = {
          ...published,
          seen: true,
          seen_at: data?.seen_at || new Date().toISOString(),
        }
        const next = { ...item, published_feedback: nextPublished }
        this.active = next
        this.$emit('feedback-seen-updated', {
          id: published.id,
          child_id: item.child_id,
          recipient_id: item.id,
          seen_at: nextPublished.seen_at,
        })
      } finally {
        this.feedbackAcking = false
      }
    },
    async acknowledgeSupervision(item) {
      if (!item?.child_id || !item?.id || this.acknowledging) return
      this.acknowledging = true
      try {
        const { supervision } = await learningApi.acknowledgeParentHomeworkSupervision(item.child_id, item.id)
        const next = { ...item, supervision: supervision || { acknowledged: true, acknowledged_at: new Date().toISOString() } }
        this.active = next
        this.$emit('supervision-updated', next)
      } catch {
        // Parent sees no change; they can retry from the same button.
      } finally {
        this.acknowledging = false
      }
    },
  },
}
</script>