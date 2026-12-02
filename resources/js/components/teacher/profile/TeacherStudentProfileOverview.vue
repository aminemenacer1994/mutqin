<template>
  <div class="teacher-profile-overview">
    <div v-if="revision || aiSummary" class="teacher-priority-strip">
    <section v-if="revision" class="teacher-priority-card teacher-priority-card--revision" :aria-label="t('teacher.profile_smart_revision')">
      <header class="teacher-priority-card__head">
        <div class="teacher-priority-card__copy">
          <p class="teacher-priority-card__kicker">{{ t('teacher.profile_smart_revision') }}</p>
          <p class="teacher-priority-card__lead">
            <strong class="teacher-priority-card__title">{{ revision.label }}</strong>
            <span class="teacher-priority-card__sep" aria-hidden="true">·</span>
            <span class="teacher-priority-card__reason">{{ revisionWhy }}</span>
          </p>
        </div>
        <span class="teacher-priority-card__status">{{ revisionStatus }}</span>
      </header>
      <p v-if="revisionError" class="alert alert-danger mb-0 teacher-priority-card__alert" role="alert">{{ revisionError }}</p>
      <div class="teacher-priority-card__foot">
        <div class="teacher-priority-card__actions">
          <button
            v-if="revision.teacher_assignment_id"
            type="button"
            class="btn btn-primary btn-sm"
            @click="$emit('change-section', 'tasks')"
          >{{ t('teacher.tab_homework') }}</button>
          <button
            v-else
            type="button"
            class="btn btn-primary btn-sm"
            :disabled="revisionBusy || archived"
            @click="editRevision"
          >{{ t('teacher.playback_assign_revision') }}</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="revisionBusy" @click="dismissRevision">{{ t('teacher.suggestion_dismiss') }}</button>
        </div>
        <p v-if="!revision.teacher_assignment_id" class="teacher-priority-card__hint">{{ t('teacher.profile_revision_confirm') }}</p>
        <p v-else-if="revisionExtra" class="teacher-priority-card__hint">{{ t('teacher.profile_revision_more', { count: revisionExtra }) }}</p>
      </div>
    </section>

    <TeacherAssignmentSuggestion
      v-if="profileSuggestion"
      prominent
      :suggestion="profileSuggestion"
      :busy="reviewSuggestionBusy"
      :error="reviewSuggestionError"
      @use="openProfileSuggestion('use')"
      @edit="openProfileSuggestion('edit')"
      @dismiss="dismissVisibleSuggestion"
    />

    <section v-if="aiSummary" class="teacher-priority-card teacher-priority-card--check" :aria-label="t('teacher.ai_summary_title')">
      <header class="teacher-priority-card__head">
        <div class="teacher-priority-card__copy">
          <p class="teacher-priority-card__kicker"><i class="bi bi-soundwave" aria-hidden="true"></i> {{ t('teacher.ai_summary_title') }}</p>
          <p class="teacher-priority-card__lead">
            <strong class="teacher-priority-card__title">{{ aiSummaryLine }}</strong>
            <span class="teacher-priority-card__sep" aria-hidden="true">·</span>
            <span class="teacher-priority-card__reason">{{ aiSummaryLead }}</span>
          </p>
        </div>
        <button type="button" class="btn btn-primary btn-sm teacher-priority-card__review" @click="$emit('change-section', 'progress')">
          <i class="bi bi-play-circle" aria-hidden="true"></i>
          {{ aiSummaryActionLabel }}
        </button>
      </header>
      <p class="teacher-priority-card__hint teacher-priority-card__hint--solo">{{ t('teacher.ai_summary_note') }}</p>
    </section>
    </div>

    <section v-if="hasAssessment" class="teacher-profile-sheet" :aria-label="t('teacher.profile_assessment_title')">
      <header class="teacher-profile-sheet__head">
        <div class="teacher-profile-sheet__copy">
          <strong>{{ t('teacher.profile_assessment_title') }}</strong>
          <p v-if="assessmentLine">{{ assessmentLine }}</p>
          <p v-else>{{ t('teacher.profile_no_teacher_assessment') }}</p>
        </div>
      </header>
      <p v-if="assessmentNote" class="mb-2">{{ assessmentNote }}</p>
      <p v-if="confidenceLine" class="mb-0">{{ confidenceLine }}</p>
    </section>

    <section v-if="attention.length" class="teacher-profile-sheet" :aria-label="t('teacher.profile_attention_title')">
      <header class="teacher-profile-sheet__head">
        <div class="teacher-profile-sheet__copy">
          <strong>{{ t('teacher.profile_attention_title') }}</strong>
        </div>
        <button type="button" class="btn btn-outline-secondary btn-sm" @click="$emit('change-section', 'tasks')">{{ t('teacher.tab_homework') }}</button>
      </header>
      <ul class="teacher-activity-list">
        <li v-for="row in attention" :key="row.key">
          <span class="teacher-activity-list__copy">
            <strong>{{ row.label }}</strong>
            <small>{{ row.meta }}</small>
          </span>
        </li>
      </ul>
    </section>

    <dl v-if="stats.length" class="teacher-metric-grid">
      <div v-for="fact in stats" :key="fact.key" class="teacher-metric">
        <dt>{{ fact.label }}</dt>
        <dd>
          <strong>{{ fact.value }}</strong>
          <span>{{ fact.hint }}</span>
        </dd>
      </div>
    </dl>

    <section v-if="activity.length" class="teacher-profile-sheet" :aria-label="t('teacher.profile_activity_title')">
      <header class="teacher-profile-sheet__head">
        <div class="teacher-profile-sheet__copy">
          <strong>{{ t('teacher.profile_activity_title') }}</strong>
        </div>
        <button type="button" class="btn btn-outline-secondary btn-sm" @click="$emit('change-section', 'progress')">{{ t('teacher.tab_progress') }}</button>
      </header>
      <ul class="teacher-activity-list teacher-profile-activity">
        <li v-for="row in activity" :key="row.id">
          <span class="teacher-profile-activity__icon" :class="activityTone(row)" aria-hidden="true">
            <i :class="activityIcon(row)"></i>
          </span>
          <span class="teacher-activity-list__copy">
            <strong>{{ activityTitle(row) }}</strong>
            <small>
              <span v-if="isAiActivity(row)" class="teacher-profile-activity__tag">{{ t('teacher.ai_assessment_title') }}</span>
              {{ historyMeta(row) }}
            </small>
          </span>
          <time v-if="row.occurred_at" class="teacher-profile-activity__time" :datetime="row.occurred_at">{{ formatWhen(row.occurred_at) }}</time>
        </li>
      </ul>
    </section>

    <TeacherEmpty
      v-if="showQuiet"
      class="teacher-profile-quiet"
      icon="bi bi-grid"
      :title="t('teacher.profile_overview_empty_title')"
      :description="t('teacher.profile_overview_empty')"
      :action-label="archived ? '' : t('teacher.profile_assign_homework')"
      @action="$emit('assign-revision', profile.student)"
    />
  </div>
</template>

<script>
import { i18nMixin } from '../../../mixins/i18nMixin'
import { learningApi } from '../../../scripts/api/learning'
import { teacherSuggestionMixin } from '../../../scripts/teacher/suggestionHost'
import TeacherAssignmentSuggestion from '../TeacherAssignmentSuggestion.vue'
import TeacherEmpty from '../TeacherEmpty.vue'

export default {
  name: 'TeacherStudentProfileOverview',
  components: { TeacherAssignmentSuggestion, TeacherEmpty },
  mixins: [i18nMixin, teacherSuggestionMixin],
  props: {
    profile: { type: Object, required: true },
    formatWhen: { type: Function, required: true },
  },
  emits: ['assign-revision', 'change-section', 'open-plans', 'prefill-recommendation'],
  data() {
    return {
      revision: null,
      revisionExtra: 0,
      revisionBusy: false,
      revisionError: '',
    }
  },
  computed: {
    archived() {
      return this.profile?.student?.is_archived === true
    },
    summary() {
      return this.profile?.payload?.profile_summary || null
    },
    hifz() {
      return this.profile?.meta?.hifz || {}
    },
    teaching() {
      return this.profile?.payload?.teaching || {}
    },
    profileSuggestion() {
      return this.suggestionMatches(this.profile?.student?.id) ? this.reviewSuggestion : null
    },
    stats() {
      const summary = this.summary
      if (!summary) return []
      const facts = []
      if (summary.attendance_percent !== null && summary.attendance_percent !== undefined && Number(summary.attendance_total) > 0) {
        facts.push({
          key: 'attendance',
          label: this.t('teacher.profile_stat_attendance'),
          value: `${summary.attendance_percent}%`,
          hint: this.t('teacher.profile_stat_attendance_hint', { count: Number(summary.attendance_total) }),
        })
      }
      const stars = summary.teacher_stars
      if (stars && Number(stars.count) > 0 && stars.source === 'teacher_assessment') {
        const average = Number(stars.average)
        facts.push({
          key: 'stars',
          label: this.t('teacher.profile_stat_stars'),
          value: Number.isInteger(average) ? String(average) : average.toFixed(1),
          hint: this.t('teacher.profile_stat_stars_hint', { count: Number(stars.count) }),
        })
      }
      return facts.slice(0, 3)
    },
    attention() {
      const items = []
      const overdue = (this.teaching.upcoming || []).filter((row) => row.overdue)
      overdue.slice(0, 3).forEach((row) => {
        items.push({ key: `overdue-${row.id}`, label: row.label, meta: this.t('teacher.task_filter_overdue') })
      })
      if (!overdue.length && Number(this.profile?.payload?.metrics?.assignments?.overdue || 0) > 0) {
        items.push({
          key: 'overdue-count',
          label: this.t('teacher.task_filter_overdue'),
          meta: String(this.profile.payload.metrics.assignments.overdue),
        })
      }
      ;(this.hifz.weak_passages || []).slice(0, 3).forEach((row) => {
        items.push({
          key: `weak-${row.id}`,
          label: row.label,
          meta: this.t('teacher.profile_attention_weak', { count: Number(row.count || 0) }),
        })
      })
      const observations = this.teaching.practice_areas?.teacher_observations || []
      observations.slice(0, 2).forEach((row) => {
        items.push({
          key: `mistake-${row.id}`,
          label: row.label,
          meta: this.t('teacher.profile_attention_repeat', { count: Number(row.count || 0) }),
        })
      })
      return items.slice(0, 5)
    },
    latestAssessment() {
      const row = this.summary?.latest_assessment
      return row && row.source === 'teacher' ? row : null
    },
    assessmentLine() {
      const row = this.latestAssessment
      if (!row || row.tajweed_score === null || row.tajweed_score === undefined) return ''
      const when = row.assessed_at ? this.formatWhen(row.assessed_at) : ''
      const score = this.t('teacher.profile_assessment_score', { score: row.tajweed_score })
      return when ? `${score} · ${when}` : score
    },
    assessmentNote() {
      return this.latestAssessment?.note || ''
    },
    aiSummary() {
      const meta = this.profile?.meta || {}
      if (typeof meta.ai_success_rate !== 'number' || Number(meta.ai_attempts || 0) < 1) return null
      const pending = (this.profile?.payload?.attempts || []).filter((attempt) => {
        if (attempt.review?.has_revision) return false
        if (attempt.review?.status === 'reviewed') return false
        return true
      }).length
      return { score: meta.ai_success_rate, count: Number(meta.ai_attempts || 0), pending }
    },
    aiSummaryLine() {
      if (!this.aiSummary) return ''
      return this.t('teacher.ai_summary_line', this.aiSummary)
    },
    aiSummaryLead() {
      if (!this.aiSummary) return ''
      const pending = Number(this.aiSummary.pending || 0)
      if (pending > 0) {
        return this.t(pending === 1 ? 'teacher.ai_summary_lead_pending_one' : 'teacher.ai_summary_lead_pending', { n: pending })
      }
      return this.t('teacher.ai_summary_lead_ok')
    },
    aiSummaryActionLabel() {
      const pending = Number(this.aiSummary?.pending || 0)
      if (pending > 0) return this.t('teacher.ai_summary_action_review', { n: pending })
      return this.t('teacher.playback_open')
    },
    confidenceLine() {
      const row = (this.profile?.payload?.self_assessments || [])[0]
      if (!row?.feeling) return ''
      return this.t('teacher.profile_student_confidence', { feeling: this.reflectionFeeling(row.feeling) })
    },
    hasAssessment() {
      return Boolean(this.assessmentLine || this.assessmentNote || this.confidenceLine)
    },
    activity() {
      return [...(this.profile?.payload?.learning_history || [])]
        .sort((a, b) => (Date.parse(b.occurred_at) || 0) - (Date.parse(a.occurred_at) || 0) || Number(b.id) - Number(a.id))
        .slice(0, 5)
    },
    showQuiet() {
      return !this.revision
        && !this.profileSuggestion
        && !this.aiSummary
        && !this.hasAssessment
        && !this.attention.length
        && !this.stats.length
        && !this.activity.length
    },
    revisionStatus() {
      if (this.revision?.teacher_assignment_id) return this.t('teacher.plan_recommendation_assigned')
      if (this.revision?.status === 'accepted') return this.t('teacher.profile_revision_status_accepted')
      return this.t('teacher.profile_revision_status_pending')
    },
    revisionWhy() {
      const row = this.revision
      if (!row) return ''
      const evidence = row.evidence || {}
      const marked = Array.isArray(evidence.annotation_ids) ? evidence.annotation_ids.length : 0
      const count = Number(evidence.count || marked || 0)
      if (row.reason_code === 'teacher_mushaf_annotation') {
        return this.pluralCount('teacher.profile_revision_why_mark', Math.max(count, 1))
      }
      if (row.reason_code === 'ai_word_match') {
        return this.pluralCount('teacher.profile_revision_why_wording', Math.max(count, 1))
      }
      const key = {
        teacher_confirmed_difficulty: 'teacher.profile_revision_why_confirmed',
        teacher_memorisation_finding: 'teacher.profile_revision_why_finding',
        teacher_tajweed_finding: 'teacher.profile_revision_why_finding',
        teacher_pronunciation_finding: 'teacher.profile_revision_why_finding',
        previous_revision: 'teacher.profile_revision_why_followup',
        previous_feedback: 'teacher.profile_revision_why_feedback',
        plan_goal: 'teacher.profile_revision_why_plan',
        outstanding_assignment: 'teacher.profile_revision_why_overdue',
      }[row.reason_code]
      return this.t(key || 'teacher.profile_revision_why_generic')
    },
  },
  watch: {
    'profile.student.id'() {
      this.refreshSmart()
    },
  },
  mounted() {
    this.holdReviewSuggestion()
    this.refreshSmart()
  },
  beforeUnmount() {
    this.releaseReviewSuggestion()
  },
  methods: {
    refreshSmart() {
      const id = Number(this.profile?.student?.id)
      if (!id) {
        this.revision = null
        this.revisionExtra = 0
        return
      }
      this.queueReviewSuggestion(id)
      this.loadRevision(id)
    },
    async loadRevision(studentId) {
      this.revisionError = ''
      try {
        const data = await learningApi.syncTeacherRevisionRecommendations(studentId)
        const rows = (Array.isArray(data?.recommendations) ? data.recommendations : [])
          .filter((row) => row.status === 'pending' || row.status === 'accepted')
        this.revision = this.pickRevision(rows)
        this.revisionExtra = this.revision ? Math.max(0, rows.length - 1) : 0
      } catch {
        this.revision = null
        this.revisionExtra = 0
      }
    },
    pickRevision(rows) {
      const score = (row) => {
        const pending = row.status === 'pending' ? 0 : 2
        const teacher = row.teacher_confirmed ? 0 : 1
        return pending + teacher
      }
      return [...rows].sort((a, b) => score(a) - score(b))[0] || null
    },
    openProfileSuggestion(mode) {
      this.openSuggestionDraft(mode)
      this.releaseReviewSuggestion()
    },
    editRevision() {
      if (!this.revision || this.archived) return
      this.$emit('prefill-recommendation', this.revision)
    },
    async dismissRevision() {
      if (!this.revision || this.revisionBusy) return
      this.revisionBusy = true
      this.revisionError = ''
      try {
        await learningApi.dismissTeacherRevisionRecommendation(this.revision.id)
        this.revision = null
        this.revisionExtra = 0
        const id = Number(this.profile?.student?.id)
        if (id) this.loadRevision(id)
      } catch (error) {
        this.revisionError = error?.response?.data?.message || this.t('teacher.action_failed')
      } finally {
        this.revisionBusy = false
      }
    },
    isAiActivity(row) {
      return row?.authority === 'ai_word_match' || row?.type === 'ai_check' || row?.type === 'ai_recite'
    },
    activityTitle(row) {
      const name = row?.surah_name || row?.title || ''
      const start = Number(row?.ayah_start)
      const end = Number(row?.ayah_end)
      if (!name || !Number.isFinite(start) || start <= 0) return name
      if (!Number.isFinite(end) || end <= start) return `${name} · ${start}`
      return `${name} · ${start}–${end}`
    },
    activityIcon(row) {
      if (this.isAiActivity(row)) return 'bi bi-stars'
      if (row?.authority === 'teacher' || row?.type === 'teacher_review') return 'bi bi-patch-check'
      if (row?.type === 'note') return 'bi bi-sticky'
      if (row?.outcome_key === 'ayah_memorised') return 'bi bi-journal-check'
      if (row?.outcome_key === 'session_saved') return 'bi bi-bookmark'
      if (row?.type === 'session') return 'bi bi-check2-circle'
      return 'bi bi-circle'
    },
    activityTone(row) {
      if (this.isAiActivity(row)) return 'is-ai'
      if (row?.authority === 'teacher') return 'is-teacher'
      return ''
    },
    historyMeta(row) {
      if (this.isAiActivity(row)) {
        const accuracy = row?.outcome_params?.accuracy
        if (accuracy !== null && accuracy !== undefined && accuracy !== '') {
          return this.t('teacher.ai_assessment_score', { n: accuracy })
        }
        return ''
      }
      if (row?.type === 'self_assessment') return this.t('teacher.reflection_not_verified')
      if (row?.authority === 'teacher') return this.t('dashboard.activity_authority_teacher')
      return row?.outcome || ''
    },
    reflectionFeeling(feeling) {
      const key = {
        easy: 'dashboard.home_reflection_easy',
        manageable: 'dashboard.home_reflection_manageable',
        difficult: 'dashboard.home_reflection_difficult',
        need_help: 'dashboard.assignment_self_assessment_need_help',
      }[feeling]
      return key ? this.t(key) : feeling
    },
  },
}
</script>
