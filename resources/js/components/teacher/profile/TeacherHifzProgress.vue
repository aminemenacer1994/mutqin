<template>
  <section
    class="teacher-progress teacher-progress--minimal"
    :class="{ 'teacher-progress--profile': profileLayout }"
    :aria-label="t('teacher.hifz_progress_title')"
    :aria-busy="periodLoading ? 'true' : 'false'"
  >
    <header class="teacher-progress__identity" :class="{ 'is-compact': profileLayout }">
      <div v-if="!profileLayout" class="teacher-progress__who">
        <ProfileAvatar
          v-if="studentName"
          class="teacher-progress__avatar"
          :name="studentName"
          :avatar-url="avatarUrl"
          :initials="avatarInitials"
          size="md"
        />
        <div class="teacher-progress__identity-copy">
          <h3 v-if="studentName">{{ studentName }}</h3>
          <p v-if="groupLabel">{{ groupLabel }}</p>
          <slot name="beta-tip" />
        </div>
      </div>
      <p v-else-if="groupLabel && !profileLayout" class="teacher-progress__group">{{ groupLabel }}</p>
      <div v-if="profileLayout" class="teacher-progress__beta"><slot name="beta-tip" /></div>
      <div v-if="loadPeriodEvidence" class="teacher-progress__controls">
        <div class="teacher-progress__window-scroll">
        <div class="teacher-progress__window" role="group" :aria-label="t('teacher.hifz_period')">
          <button
            v-for="option in windowOptions"
            :key="option.id"
            type="button"
            :class="{ 'is-active': progressWindow === option.id }"
            :aria-pressed="progressWindow === option.id ? 'true' : 'false'"
            @click="setProgressWindow(option.id)"
          >{{ option.label }}</button>
        </div>
        </div>
      </div>
      <p v-if="periodError" class="teacher-inline-feedback teacher-progress__alert" role="alert">
        {{ periodError }}
        <button type="button" class="btn btn-link" @click="loadPeriod">{{ t('teacher.progress_retry') }}</button>
      </p>
    </header>

    <section class="teacher-progress__period" :aria-label="t('teacher.progress_period_heading')">
      <ul class="teacher-progress__metrics teacher-progress__metrics--summary">
        <li
          v-for="card in rateCards"
          :key="card.key"
        >
          <span>{{ card.label }}</span>
          <strong :class="{ 'is-quiet': !card.available }">{{ card.value }}</strong>
          <small v-if="card.hint">{{ card.hint }}</small>
          <i
            v-if="card.bar != null"
            class="teacher-progress__bar"
            aria-hidden="true"
          ><b :style="{ width: `${card.bar}%` }"></b></i>
        </li>
      </ul>
      <component
        :is="latestCard?.attempt_id ? 'button' : 'article'"
        v-if="latestCard"
        class="teacher-progress__latest teacher-progress__panel"
        :class="{ 'is-empty': !latestCard.available, 'is-openable': Boolean(latestCard.attempt_id) }"
        :type="latestCard.attempt_id ? 'button' : undefined"
        :aria-label="latestCard.attempt_id ? `${latestCard.label}: ${latestCard.value}` : undefined"
        @click="latestCard.attempt_id ? openEvidence(latestCard) : undefined"
      >
        <span class="teacher-progress__latest-label">{{ latestCard.label }}</span>
        <template v-if="latestCard.available">
          <strong class="teacher-progress__latest-score">{{ latestCard.value }}</strong>
          <small v-if="latestCard.hint" class="teacher-progress__latest-hint">{{ latestCard.hint }}</small>
        </template>
        <div v-else class="teacher-progress__quiet">
          <i class="bi bi-mic" aria-hidden="true"></i>
          <div>
            <strong>{{ t('teacher.progress_latest_empty_title') }}</strong>
            <p>{{ t('teacher.progress_latest_empty_desc') }}</p>
          </div>
        </div>
        <i v-if="latestCard.attempt_id" class="bi bi-chevron-right teacher-progress__latest-go" aria-hidden="true"></i>
      </component>
    </section>

    <div class="teacher-progress__evidence">
      <section class="teacher-progress__chart teacher-progress__panel" :aria-label="t('teacher.progress_chart_title')">
        <div class="teacher-progress__chart-head">
          <div>
            <h3>{{ t('teacher.progress_chart_title') }}</h3>
            <p v-if="model.chart.label" class="teacher-progress__chart-passage">{{ passageHeading(model.chart.label) }}</p>
            <p v-if="model.chartMeta.sampleLabel" class="teacher-progress__chart-samples">{{ model.chartMeta.sampleLabel }}</p>
          </div>
          <p
            v-if="model.chartMeta.changeLabel"
            class="teacher-progress__chart-change"
            :class="model.chartMeta.changeTone"
          >{{ model.chartMeta.changeLabel }}</p>
        </div>
        <div v-if="model.chart.coords.length < 2" class="teacher-progress__chart-empty">
          <p v-if="model.chartMeta.oneScore != null" class="teacher-progress__now">
            <strong>{{ model.chartMeta.oneScore }}%</strong>
            {{ model.chartMeta.empty }}
          </p>
          <div v-else class="teacher-progress__quiet">
            <i class="bi bi-graph-up" aria-hidden="true"></i>
            <div>
              <strong>{{ model.chartEmptyTitle }}</strong>
              <p>{{ model.chartMeta.empty }}</p>
            </div>
          </div>
        </div>
        <div v-else class="teacher-progress__plot">
          <div class="teacher-progress__yaxis" aria-hidden="true" :style="{ height: `${model.chart.height}px` }">
            <span v-for="tick in model.chart.ticks" :key="tick.value" :style="{ top: `${(tick.y / model.chart.height) * 100}%` }">{{ tick.label }}</span>
          </div>
          <div class="teacher-progress__canvas">
            <div class="teacher-progress__stage" :style="{ height: `${model.chart.height}px` }">
              <svg
                class="teacher-progress__svg"
                :viewBox="`0 0 ${model.chart.width} ${model.chart.height}`"
                preserveAspectRatio="none"
                aria-hidden="true"
              >
                <defs>
                  <linearGradient :id="areaGradientId" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="currentColor" stop-opacity="0.12" />
                    <stop offset="100%" stop-color="currentColor" stop-opacity="0" />
                  </linearGradient>
                </defs>
                <g class="teacher-progress__grid">
                  <line
                    v-for="tick in model.chart.ticks"
                    :key="tick.value"
                    :x1="model.chart.padX"
                    :x2="model.chart.width - model.chart.padX"
                    :y1="tick.y"
                    :y2="tick.y"
                  />
                </g>
                <path class="teacher-progress__area" :d="model.chart.area" :fill="`url(#${areaGradientId})`" />
                <path ref="chartLine" class="teacher-progress__line" :d="model.chart.line" />
              </svg>
              <span v-if="showChartTip && activeChartPoint" class="teacher-progress__guide" :style="guideStyle(activeChartPoint)" aria-hidden="true"></span>
              <button
                v-for="(point, index) in model.chart.coords"
                :key="`${point.x}-${index}`"
                type="button"
                class="teacher-progress__point"
                :class="{ 'is-active': chartPoint != null && index === activeChartIndex }"
                :style="pointStyle(point, index)"
                :aria-label="pointLabel(point, index)"
                :aria-pressed="chartPoint != null && index === activeChartIndex ? 'true' : 'false'"
                :tabindex="index === (chartPoint == null ? 0 : activeChartIndex) ? 0 : -1"
                @mouseenter="selectChartPoint(index)"
                @focus="selectChartPoint(index)"
                @click="selectChartPoint(index)"
                @keydown="onChartKey"
              >
                <span class="teacher-progress__point-value">{{ point.value }}%</span>
                <span class="teacher-progress__point-dot"></span>
              </button>
              <div
                v-if="showChartTip && activeChartPoint"
                class="teacher-progress__tip"
                :class="tipClass(activeChartPoint)"
                :style="tipStyle(activeChartPoint)"
                aria-hidden="true"
              >
                <strong>{{ activeChartPoint.value }}%</strong>
                <span>{{ axisLabel(activeChartPoint, activeChartIndex) }}</span>
                <em>{{ pointChange(activeChartIndex) }}</em>
              </div>
            </div>
            <ol class="teacher-progress__axis">
              <li
                v-for="(point, index) in model.chart.coords"
                v-show="showAxisLabel(index)"
                :key="`label-${index}`"
                :style="axisStyle(point, index)"
              >{{ axisLabel(point, index) }}</li>
            </ol>
          </div>
        </div>
      </section>

      <section
        class="teacher-progress__attention teacher-progress__revision-block teacher-progress__panel"
        :aria-label="t('teacher.progress_needs_revision')"
      >
        <h3>{{ t('teacher.progress_needs_revision') }}</h3>
        <div v-if="!model.revisionRows.length" class="teacher-progress__quiet">
          <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
          <div>
            <strong>{{ model.revisionEmptyTitle }}</strong>
            <p>{{ model.revisionEmpty }}</p>
          </div>
        </div>
        <ul v-else class="teacher-progress__revision">
          <li v-for="item in model.revisionRows" :key="item.key">
            <button
              type="button"
              class="teacher-progress__revision-copy"
              :disabled="!item.attempt_id"
              @click="openEvidence(item)"
            >
              <strong>{{ item.label }}</strong>
              <span>{{ item.meta }}</span>
            </button>
            <button
              type="button"
              class="btn btn-outline-secondary btn-sm teacher-progress__assign"
              @click="$emit('assign', item)"
            >{{ t('teacher.progress_assign') }}</button>
          </li>
        </ul>
      </section>

      <section
        class="teacher-progress__assessments teacher-progress__panel"
        :aria-label="t('teacher.progress_recent_assessments')"
      >
        <header class="teacher-progress__assessments-head">
          <h3>{{ t('teacher.progress_recent_assessments') }}</h3>
        </header>
        <div v-if="!model.assessmentGroups.length" class="teacher-progress__quiet">
          <i class="bi bi-journal-text" aria-hidden="true"></i>
          <div>
            <strong>{{ model.assessmentsEmptyTitle }}</strong>
            <p>{{ model.assessmentsEmpty }}</p>
          </div>
        </div>
        <div v-for="group in model.assessmentGroups" :key="group.key" class="teacher-progress__assessment-group">
          <p v-if="group.passage" class="teacher-progress__assessment-meta"><span>{{ group.passage }}</span></p>
          <ul class="teacher-progress__assessment-rows">
            <li v-for="row in group.rows" :key="row.key">
              <button type="button" class="teacher-progress__assessment-row" @click="openAssessment(row)">
                <span>{{ row.dateLabel }}</span>
                <strong>{{ row.percent != null ? `${row.percent}%` : t('teacher.progress_no_data') }}</strong>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
              </button>
            </li>
          </ul>
        </div>
      </section>
    </div>
  </section>
</template>

<script>
import { i18nMixin } from '../../../mixins/i18nMixin'
import ProfileAvatar from '../../shared/ProfileAvatar.vue'
import { learningApi } from '../../../scripts/api/learning'
import { startVisiblePoll } from '../../../scripts/teacher/pollWhenVisible'
import { teacherErrorMessage } from '../../../scripts/teacher/errors'
import { formatUnambiguousDate } from '../../../utils/appDateTime.js'
import {
  TEACHER_PROGRESS_DEFAULT_WINDOW,
  composeTeacherProgressView,
  listWordingPassageOptions,
  plainScoreChange,
  teacherProgressWindowRange,
} from '../../../scripts/teacher/teacherStudentProgressView.js'

export default {
  name: 'TeacherHifzProgress',
  components: { ProfileAvatar },
  mixins: [i18nMixin],
  props: {
    studentId: { type: [Number, String], required: true },
    learnerName: { type: String, default: '' },
    studentName: { type: String, default: '' },
    groupName: { type: String, default: '' },
    avatarUrl: { type: String, default: '' },
    avatarInitials: { type: String, default: '' },
    timeZone: { type: String, default: '' },
    hifz: { type: Object, default: null },
    learningStatus: { type: Object, default: null },
    lastTeacherAssessment: { type: Object, default: null },
    recommendations: { type: Array, default: () => [] },
    formatWhen: { type: Function, required: true },
    loadPeriodEvidence: { type: Boolean, default: true },
    profileLayout: { type: Boolean, default: false },
  },
  emits: ['assign', 'review'],
  data() {
    return {
      progressWindow: TEACHER_PROGRESS_DEFAULT_WINDOW,
      selectedPassageKey: '',
      periodPayload: null,
      reportPayload: null,
      periodLoading: false,
      periodError: '',
      periodRequestId: 0,
      chartPoint: null,
      areaGradientId: `teacher-progress-area-${Math.random().toString(36).slice(2, 9)}`,
      stopPeriodPoll: null,
    }
  },
  computed: {
    summaryCards() {
      return this.model.summary || []
    },
    rateCards() {
      return this.summaryCards.filter((card) => card.key !== 'wording')
    },
    latestCard() {
      return this.summaryCards.find((card) => card.key === 'wording') || null
    },
    activeChartIndex() {
      const count = this.model.chart.coords.length
      if (!count) return -1
      const index = this.chartPoint
      if (index == null || index < 0 || index >= count) return count - 1
      return index
    },
    activeChartPoint() {
      return this.model.chart.coords[this.activeChartIndex] || null
    },
    showChartTip() {
      return this.chartPoint != null && Boolean(this.activeChartPoint)
    },
    windowOptions() {
      return [
        { id: 'day', label: this.t('teacher.hifz_period_day_label') },
        { id: 'week', label: this.t('teacher.hifz_period_week_label') },
        { id: 'month', label: this.t('teacher.hifz_period_month_label') },
        { id: 'quarter', label: this.t('teacher.hifz_period_quarter_label') },
      ]
    },
    groupLabel() {
      return String(this.groupName || '').trim()
    },
    periodKey() {
      return this.loadPeriodEvidence ? `${this.studentId}:${this.progressWindow}` : ''
    },
    comparisonPassages() {
      const passages = this.periodPayload?.improvement?.passages
      return Array.isArray(passages) ? passages : []
    },
    wordingPassages() {
      const wording = this.activeWording
      return Array.isArray(wording?.passages) ? wording.passages : []
    },
    activeWording() {
      if (this.loadPeriodEvidence && this.periodPayload?.wording) return this.periodPayload.wording
      return this.hifz?.wording_match || {}
    },
    passageOptions() {
      return listWordingPassageOptions(this.t.bind(this), this.wordingPassages)
    },
    model() {
      return composeTeacherProgressView({
        hifz: this.hifz || {},
        period: this.loadPeriodEvidence ? (this.periodPayload || (this.periodLoading && !this.periodPayload ? {} : null)) : null,
        report: this.loadPeriodEvidence ? this.reportPayload : null,
        learningStatus: this.learningStatus,
        lastAssessment: this.lastTeacherAssessment,
        recommendations: this.recommendations,
        selectedPassageKey: this.selectedPassageKey,
        improvementPassages: this.comparisonPassages,
        t: this.t.bind(this),
        formatWhen: this.shortWhen,
      })
    },
  },
  watch: {
    studentId() {
      this.selectedPassageKey = ''
      this.periodPayload = null
      this.reportPayload = null
    },
    periodKey: {
      immediate: true,
      handler(key) {
        if (key) this.loadPeriod()
      },
    },
    passageOptions(options) {
      if (this.selectedPassageKey && !options.some((row) => row.key === this.selectedPassageKey)) {
        this.selectedPassageKey = ''
      }
    },
    selectedPassageKey() {
      this.chartPoint = null
    },
    'model.chart.line'(line) {
      this.chartPoint = null
      if (line) this.$nextTick(() => this.drawChartLine())
    },
  },
  mounted() {
    this.$nextTick(() => this.drawChartLine())
    if (this.loadPeriodEvidence) {
      this.stopPeriodPoll = startVisiblePoll(() => {
        if (this.studentId) this.loadPeriod({ quiet: true })
      }, 15000)
    }
  },
  beforeUnmount() {
    this.stopPeriodPoll?.()
    this.stopPeriodPoll = null
  },
  methods: {
    shortWhen(value) {
      if (!value) return ''
      return formatUnambiguousDate(value, this.formatterLocale || 'en', this.timeZone, { withYear: false }) || this.formatWhen(value)
    },
    passageHeading(label) {
      return String(label || '').replace(' · ', ' · ')
    },
    openEvidence(item) {
      if (!item?.attempt_id) return
      this.$emit('review', item)
    },
    openAssessment(row) {
      if (!row?.attempt_id) return
      this.$emit('review', { attempt_id: row.attempt_id })
    },
    axisLabel(point, index) {
      if (point?.at) return this.shortWhen(point.at)
      return String(index + 1)
    },
    pointChange(index) {
      const coords = this.model.chart.coords
      if (!coords[index]) return ''
      if (index <= 0) return this.t('teacher.progress_chart_first')
      const baselineIndex = index === coords.length - 1 ? 0 : index - 1
      return plainScoreChange(this.t.bind(this), coords[baselineIndex].value, coords[index].value)
    },
    pointLabel(point, index) {
      return [`${point.value}%`, this.axisLabel(point, index), this.pointChange(index)].filter(Boolean).join(', ')
    },
    showAxisLabel(index) {
      const coords = this.model.chart.coords
      const count = coords.length
      if (!count) return false
      const labels = coords.map((point, pointIndex) => this.axisLabel(point, pointIndex))
      if (count <= 4) return true
      if (labels.every((label) => label === labels[0])) return index === 0 || index === count - 1
      if (index > 0 && labels[index] === labels[index - 1] && index !== count - 1) return false
      return index === 0 || index === count - 1 || index === this.activeChartIndex
    },
    pointStyle(point, index) {
      const chart = this.model.chart
      return {
        left: `${(point.x / chart.width) * 100}%`,
        top: `${(point.y / chart.height) * 100}%`,
        '--i': index,
      }
    },
    tipStyle(point) {
      const chart = this.model.chart
      return {
        left: `${(point.x / chart.width) * 100}%`,
        top: `${(point.y / chart.height) * 100}%`,
      }
    },
    tipClass(point) {
      const chart = this.model.chart
      const classes = []
      if (point.y < chart.height * 0.62) classes.push('is-below')
      const ratio = point.x / chart.width
      if (ratio < 0.28) classes.push('is-start')
      else if (ratio > 0.72) classes.push('is-end')
      const index = this.activeChartIndex
      const previous = chart.coords[index - 1]
      if (previous && point.value < previous.value) classes.push('is-down')
      else if (previous && point.value > previous.value) classes.push('is-up')
      return classes
    },
    guideStyle(point) {
      const chart = this.model.chart
      const baseline = chart.ticks.find((tick) => tick.value === chart.ticks[chart.ticks.length - 1]?.value)?.y ?? chart.height
      return {
        left: `${(point.x / chart.width) * 100}%`,
        top: `${(point.y / chart.height) * 100}%`,
        height: `${((baseline - point.y) / chart.height) * 100}%`,
      }
    },
    axisStyle(point, index) {
      const chart = this.model.chart
      const last = chart.coords.length - 1
      const shift = index === 0 ? '0' : index === last ? '-100%' : '-50%'
      return {
        left: `${(point.x / chart.width) * 100}%`,
        transform: `translateX(${shift})`,
      }
    },
    selectChartPoint(index) {
      this.chartPoint = index
    },
    onChartKey(event) {
      const count = this.model.chart.coords.length
      if (!count) return
      let next = this.activeChartIndex
      if (event.key === 'ArrowRight') next = Math.min(count - 1, next + 1)
      else if (event.key === 'ArrowLeft') next = Math.max(0, next - 1)
      else if (event.key === 'Home') next = 0
      else if (event.key === 'End') next = count - 1
      else return
      event.preventDefault()
      this.chartPoint = next
      this.$nextTick(() => {
        this.$el.querySelectorAll('.teacher-progress__point')[next]?.focus()
      })
    },
    drawChartLine() {
      const path = this.$refs.chartLine
      if (!path || typeof path.getTotalLength !== 'function') return
      path.style.transition = 'none'
      path.style.strokeDasharray = 'none'
      path.style.strokeDashoffset = '0'
      path.classList.add('is-ready')
    },
    setProgressWindow(id) {
      if (id === this.progressWindow) return
      this.progressWindow = id
    },
    async loadPeriod({ quiet = false } = {}) {
      if (!this.loadPeriodEvidence || !this.studentId) return
      const requestId = ++this.periodRequestId
      const range = teacherProgressWindowRange(this.progressWindow)
      if (!quiet) {
        this.periodLoading = true
        this.periodError = ''
      }
      try {
        const summary = await learningApi.getTeacherStudentReport(this.studentId, {
          from: range.from,
          to: range.to,
        })
        if (requestId !== this.periodRequestId) return
        this.reportPayload = summary || null
        this.periodPayload = summary?.hifz || null
        if (quiet) this.periodError = ''
      } catch (error) {
        if (requestId !== this.periodRequestId) return
        if (!quiet) {
          this.periodError = teacherErrorMessage(error, this.t.bind(this), { purpose: 'load' })
        }
      } finally {
        if (requestId === this.periodRequestId && !quiet) this.periodLoading = false
      }
    },
  },
}
</script>
