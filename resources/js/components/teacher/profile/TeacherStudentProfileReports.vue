<template>
  <section class="teacher-stack teacher-progress-reports" :class="{ 'teacher-progress-reports--embedded': embedded }">
    <div class="teacher-progress-reports__toolbar card">
      <div class="card-body teacher-progress-reports__toolbar-inner">
        <header v-if="!embedded" class="teacher-progress-reports__intro">
          <h3>{{ t('teacher.progress_reports_title') }}</h3>
        </header>

        <div class="teacher-progress-reports__composer">
          <label class="teacher-progress-reports__field">
            <span>{{ t('teacher.progress_reports_period_type') }}</span>
            <select id="progress-report-period-type" v-model="periodType" class="form-select form-select-sm">
              <option value="week">{{ t('teacher.progress_reports_period_week') }}</option>
              <option value="month">{{ t('teacher.progress_reports_period_month') }}</option>
              <option value="custom">{{ t('teacher.progress_reports_period_custom') }}</option>
            </select>
          </label>
          <template v-if="periodType === 'custom'">
            <label class="teacher-progress-reports__field">
              <span>{{ t('teacher.progress_reports_from') }}</span>
              <input v-model="from" type="date" class="form-control form-control-sm" />
            </label>
            <label class="teacher-progress-reports__field">
              <span>{{ t('teacher.progress_reports_to') }}</span>
              <input v-model="to" type="date" class="form-control form-control-sm" />
            </label>
          </template>
          <button type="button" class="btn btn-primary btn-sm teacher-progress-reports__prepare" :disabled="busy" @click="createDraft">
            <i class="bi bi-file-earmark-plus" aria-hidden="true"></i>
            {{ t('teacher.progress_reports_create_draft') }}
          </button>
        </div>
      </div>
    </div>

    <p v-if="error" class="teacher-inline-feedback" role="alert">{{ error }}</p>
    <p v-if="message" class="teacher-progress-reports__notice" role="status">{{ message }}</p>

    <div v-if="loading" class="teacher-loading-inline" role="status">{{ t('teacher.loading') }}</div>

    <div v-else class="teacher-progress-reports__workspace">
      <article v-if="active" class="teacher-progress-reports__detail card">
        <header class="card-body teacher-progress-reports__hero">
          <div class="teacher-progress-reports__hero-copy">
            <div class="teacher-progress-reports__title-row">
              <h4>{{ active.period_label }}</h4>
              <span class="teacher-progress-reports__pill" :class="`is-${active.status}`">
                {{ t(`teacher.progress_reports_status_${active.status}`) }}
              </span>
            </div>
            <label v-if="reports.length > 1" class="teacher-progress-reports__report-picker">
              <span class="visually-hidden">{{ t('teacher.progress_reports_open_report') }}</span>
              <select class="form-select form-select-sm" :value="activeId" @change="onReportPick">
                <option v-for="row in reports" :key="row.id" :value="row.id">
                  {{ row.period_label }} · {{ t(`teacher.progress_reports_status_${row.status}`) }}
                </option>
              </select>
            </label>
          </div>
          <div class="teacher-progress-reports__actions">
            <a
              v-if="pdfDownloadHref"
              class="btn btn-outline-secondary btn-sm"
              :href="pdfDownloadHref"
              :aria-label="t('teacher.progress_reports_download_pdf')"
            >
              <i class="bi bi-download" aria-hidden="true"></i>
              {{ t('teacher.progress_reports_download_pdf') }}
            </a>
            <button v-if="active.status === 'draft'" type="button" class="btn btn-outline-secondary btn-sm" :disabled="busy" @click="refreshDraft">
              <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
              {{ t('teacher.progress_reports_refresh') }}
            </button>
            <button v-if="active.status === 'draft'" type="button" class="btn btn-primary btn-sm" :disabled="busy" @click="approve(true)">
              <i class="bi bi-check2-circle" aria-hidden="true"></i>
              {{ t('teacher.progress_reports_approve_share') }}
            </button>
          </div>
        </header>

        <div v-if="overviewStats.length" class="card-body teacher-progress-reports__overview">
          <div v-for="fact in overviewStats" :key="fact.id" class="teacher-progress-reports__stat">
            <span>{{ fact.label }}</span>
            <strong>{{ fact.value }}</strong>
          </div>
        </div>
        <div v-if="chartPanels.length" class="card-body teacher-progress-reports__insight">
          <section v-for="panel in chartPanels" :key="panel.key" class="teacher-progress-reports__chart-compact">
            <h5>{{ panel.title }}</h5>
            <ParentSimpleBarChart :bars="panel.bars" :aria-label="panel.title" />
          </section>
        </div>
      </article>
    </div>
  </section>
</template>

<script>
import { teacherErrorMessage } from '../../../scripts/teacher/errors'
import { shallowRef } from 'vue'
import { i18nMixin } from '../../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../../mixins/teacherViewportMixin'
import { learningApi } from '../../../scripts/api/learning'
import ParentSimpleBarChart from '../../parent/ParentSimpleBarChart.vue'

export default {
  name: 'TeacherStudentProfileReports',
  components: { ParentSimpleBarChart },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    studentId: { type: Number, required: true },
    embedded: { type: Boolean, default: false },
  },
  data() {
    const uid = Math.random().toString(36).slice(2, 9)
    return {
      loading: false,
      busy: false,
      error: '',
      message: '',
      reports: shallowRef([]),
      active: null,
      activeId: null,
      periodType: 'month',
      from: '',
      to: '',
      notes: '',
      notesId: `teacher-progress-notes-${uid}`,
    }
  },
  computed: {
    payload() {
      return this.active?.payload || {}
    },
    summary() {
      return this.payload.summary || {}
    },
    progressFacts() {
      const facts = []
      const homework = this.payload.assignments?.plain
      if (homework) facts.push({ id: 'homework', label: this.t('teacher.task_filter_completed'), value: homework })
      const categories = this.payload.categories || {}
      const memorisation = categories.memorisation || categories.sabaq
      if (memorisation && Number(memorisation.assigned || 0) > 0) {
        facts.push({
          id: 'memorisation',
          label: this.t('teacher.progress_reports_memorisation'),
          value: `${memorisation.completed || 0}/${memorisation.assigned}`,
        })
      }
      const revision = categories.sabqi || categories.manzil
      if (revision && Number(revision.assigned || 0) > 0) {
        facts.push({
          id: 'revision',
          label: this.t('teacher.activity_revision'),
          value: `${revision.completed || 0}/${revision.assigned}`,
        })
      }
      const attendance = this.summary.attendance || {}
      if (attendance.rate_percent != null && Number(attendance.total || 0) > 0) {
        facts.push({
          id: 'attendance',
          label: this.t('teacher.nav_attendance'),
          value: this.t('teacher.attendance_rate_percent', { rate: attendance.rate_percent }),
        })
      }
      const feedback = this.strengths.map((item) => (typeof item === 'string' ? item : item?.label)).filter(Boolean).join(' · ')
      if (feedback) facts.push({ id: 'feedback', label: this.t('teacher.feedback'), value: feedback })
      const recitation = Number(this.summary.scored_checks || 0) >= 2 ? this.wordingMetric(this.summary) : ''
      if (recitation) facts.push({ id: 'recitation', label: this.t(this.mobileShell ? 'teacher.mobile_word_check' : 'teacher.ai_word_match'), value: recitation })
      return facts
    },
    overviewStats() {
      return this.progressFacts.filter((fact) => !['homework', 'feedback'].includes(fact.id))
    },
    chartPanels() {
      const panels = []
      const bar = (key, label, value, tone) => ({
        key,
        label,
        value: Number(value || 0),
        display: String(Number(value || 0)),
        tone,
      })
      const categories = this.payload.categories || {}
      const memorisation = categories.memorisation || categories.sabaq
      if (memorisation && Number(memorisation.assigned || 0) > 0) {
        const done = Number(memorisation.completed || 0)
        const open = Math.max(0, Number(memorisation.assigned || 0) - done)
        panels.push({
          key: 'memorisation',
          title: this.t('teacher.progress_reports_memorisation'),
          bars: [
            bar('done', this.t('teacher.task_filter_completed'), done, 'ok'),
            bar('open', this.t('parent.reports_chart_open'), open, 'neutral'),
          ].filter((row) => row.value > 0),
        })
      }
      const revision = categories.sabqi || categories.manzil
      if (revision && Number(revision.assigned || 0) > 0) {
        const done = Number(revision.completed || 0)
        const open = Math.max(0, Number(revision.assigned || 0) - done)
        panels.push({
          key: 'revision',
          title: this.t('teacher.activity_revision'),
          bars: [
            bar('done', this.t('teacher.task_filter_completed'), done, 'ok'),
            bar('open', this.t('parent.reports_chart_open'), open, 'neutral'),
          ].filter((row) => row.value > 0),
        })
      }
      const attendance = this.summary.attendance || {}
      const attendanceBars = [
        bar('present', this.t('teacher.attendance_present'), attendance.present, 'ok'),
        bar('late', this.t('teacher.attendance_late'), attendance.late, 'warn'),
        bar('absent', this.t('teacher.attendance_absent'), attendance.absent, 'warn'),
        bar('excused', this.t('teacher.attendance_excused'), attendance.excused, 'neutral'),
      ].filter((row) => row.value > 0)
      if (attendanceBars.length) {
        panels.push({
          key: 'attendance',
          title: this.t('teacher.nav_attendance'),
          bars: attendanceBars,
        })
      }
      return panels
    },
    contextLine() {
      const parts = []
      const attendance = this.summary.attendance || {}
      if (attendance.rate_percent != null && Number(attendance.total || 0) > 0) {
        parts.push(this.t('teacher.attendance_rate_percent', { rate: attendance.rate_percent }))
      } else if (this.attendanceEmpty) {
        parts.push(this.t('teacher.report_attendance_empty'))
      }
      const homework = this.payload.assignments?.plain
      if (homework) parts.push(homework)
      return parts.join(' ')
    },
    strengths() {
      return Array.isArray(this.payload.strengths) ? this.payload.strengths : []
    },
    targets() {
      return Array.isArray(this.payload.next_targets) ? this.payload.next_targets : []
    },
    attendanceEmpty() {
      const attendance = this.summary.attendance || {}
      return !['present', 'absent', 'late', 'excused'].some((key) => Number(attendance[key] || 0) > 0)
    },
    wordingLine() {
      const wording = this.payload.wording || {}
      if (!wording.plain) return ''
      return wording.plain
    },
    pdfDownloadHref() {
      if (!this.activeId) return ''
      return `/api/teacher/progress-reports/${this.activeId}/download`
    },
  },
  mounted() {
    this.loadList()
  },
  methods: {
    wordingMetric(summary) {
      const checks = Number(summary?.scored_checks || 0)
      const average = summary?.ai_word_match_average
      if (average == null || checks < 2) return this.t('teacher.recite_not_assessed')
      return `${average}%`
    },
    evidenceShort(key) {
      const map = {
        teacher_verified: this.t('teacher.progress_reports_evidence_teacher'),
        automated: this.t('teacher.progress_reports_evidence_automated'),
        unassessed: this.t('teacher.progress_reports_evidence_unassessed'),
      }
      return map[key] || key
    },
    async loadList(selectId = null) {
      this.loading = true
      this.error = ''
      try {
        const data = await learningApi.getTeacherStudentProgressReports(this.studentId)
        this.reports = Array.isArray(data.reports) ? data.reports : []
        const id = selectId || this.activeId || this.reports[0]?.id
        if (id) await this.openReport(id)
      } catch (err) {
        this.error = teacherErrorMessage(err, this.t.bind(this))
      } finally {
        this.loading = false
      }
    },
    onReportPick(event) {
      const id = Number(event.target?.value)
      if (id) this.openReport(id)
    },
    async openReport(id) {
      this.activeId = id
      this.error = ''
      try {
        const data = await learningApi.getTeacherStudentProgressReport(id)
        this.active = data.report || null
        this.notes = this.active?.teacher_notes || ''
      } catch (err) {
        this.error = teacherErrorMessage(err, this.t.bind(this))
      }
    },
    async createDraft() {
      this.busy = true
      this.error = ''
      this.message = ''
      try {
        const body = { period_type: this.periodType }
        if (this.periodType === 'custom') {
          body.from = this.from
          body.to = this.to
        }
        const data = await learningApi.createTeacherStudentProgressReport(this.studentId, body)
        this.message = this.t('teacher.progress_reports_draft_ready')
        await this.loadList(data.report?.id)
      } catch (err) {
        this.error = teacherErrorMessage(err, this.t.bind(this))
      } finally {
        this.busy = false
      }
    },
    async refreshDraft() {
      if (!this.activeId) return
      this.busy = true
      this.error = ''
      try {
        const data = await learningApi.refreshTeacherStudentProgressReport(this.activeId)
        this.active = data.report
        this.message = this.t('teacher.progress_reports_refreshed')
      } catch (err) {
        this.error = teacherErrorMessage(err, this.t.bind(this))
      } finally {
        this.busy = false
      }
    },
    async saveNotes() {
      if (!this.activeId) return
      this.busy = true
      this.error = ''
      try {
        const data = await learningApi.updateTeacherStudentProgressReport(this.activeId, { teacher_notes: this.notes })
        this.active = data.report
        this.message = this.t('teacher.progress_reports_notes_saved')
      } catch (err) {
        this.error = teacherErrorMessage(err, this.t.bind(this))
      } finally {
        this.busy = false
      }
    },
    async approve(shareWithParents) {
      if (!this.activeId) return
      this.busy = true
      this.error = ''
      try {
        const data = await learningApi.approveTeacherStudentProgressReport(this.activeId, { share_with_parents: shareWithParents })
        this.message = this.t('teacher.progress_reports_approved')
        await this.loadList(data.report?.id)
      } catch (err) {
        this.error = teacherErrorMessage(err, this.t.bind(this))
      } finally {
        this.busy = false
      }
    },
  },
}
</script>