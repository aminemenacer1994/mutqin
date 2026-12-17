<template>
  <section class="teacher-progress" :aria-label="t('teacher.hifz_progress_title')">
    <section class="teacher-progress__summary" :aria-label="model.answer.headline">
      <header class="teacher-progress__summary-head">
        <div class="teacher-progress__chart-head">
          <h3 class="teacher-progress__status" :class="`is-${model.answer.trend}`">
            <i v-if="model.answer.trend === 'up'" class="bi bi-graph-up-arrow" aria-hidden="true"></i>
            <i v-else-if="model.answer.trend === 'down'" class="bi bi-graph-down-arrow" aria-hidden="true"></i>
            {{ model.answer.headline }}
          </h3>
          <p v-if="model.answer.detail">{{ model.answer.detail }}</p>
        </div>
        <div v-if="loadPeriodEvidence || passageOptions.length" class="teacher-progress__controls">
          <label v-if="passageOptions.length" class="teacher-progress__passage-filter">
            <span class="visually-hidden">{{ t('teacher.review_filter_label') }}</span>
            <select
              v-model="selectedPassageKey"
              class="teacher-progress__select"
              :aria-label="t('teacher.review_filter_label')"
            >
              <option value="">{{ t('teacher.learning_all_passages') }}</option>
              <option v-for="option in passageOptions" :key="option.key" :value="option.key">{{ option.label }}</option>
            </select>
          </label>
          <div v-if="loadPeriodEvidence" class="teacher-progress__window" role="group" :aria-label="t('teacher.hifz_period')">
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
      </header>

      <p v-if="nowPassages.length || model.nowDetail" class="teacher-progress__now">
        <span v-if="nowPassages.length" class="teacher-progress__now-line">
          <span class="teacher-progress__now-kicker">{{ t('teacher.progress_now_learning') }}</span>
          <span class="teacher-progress__now-passages">
            <strong v-for="passage in nowPassages" :key="passage">{{ passage }}</strong>
          </span>
        </span>
        <span v-if="model.nowDetail" class="teacher-progress__now-due">{{ model.nowDetail }}</span>
      </p>

      <p v-if="periodError" class="teacher-inline-feedback teacher-progress__alert" role="alert">
        {{ periodError }}
        <button type="button" class="btn btn-link" @click="loadPeriod">{{ t('teacher.progress_retry') }}</button>
      </p>
      <p v-else-if="periodLoading && !periodPayload" class="teacher-progress__now">{{ t('teacher.loading') }}</p>
    </section>

    <ul class="teacher-progress__metrics">
      <li v-for="card in model.cards" :key="card.key">
        <span>{{ card.label }}</span>
        <strong :class="card.tone">{{ card.value }}</strong>
        <small v-if="card.hint" :class="card.tone">{{ card.hint }}</small>
      </li>
    </ul>

    <section v-if="model.chart.coords.length > 1" class="teacher-progress__chart" :aria-label="t('teacher.progress_chart_title')">
      <div class="teacher-progress__chart-head">
        <h3>{{ t('teacher.progress_chart_title') }}</h3>
        <p>{{ t('teacher.progress_chart_help') }}</p>
      </div>
      <div class="teacher-progress__plot">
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
                  <stop offset="0%" stop-color="currentColor" stop-opacity="0.28" />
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
            <span v-if="activeChartPoint" class="teacher-progress__guide" :style="guideStyle(activeChartPoint)" aria-hidden="true"></span>
            <button
              v-for="(point, index) in model.chart.coords"
              :key="`${point.x}-${index}`"
              type="button"
              class="teacher-progress__point"
              :class="{ 'is-active': index === activeChartIndex }"
              :style="pointStyle(point, index)"
              :aria-label="pointLabel(point, index)"
              :aria-pressed="index === activeChartIndex ? 'true' : 'false'"
              :tabindex="index === activeChartIndex ? 0 : -1"
              @mouseenter="selectChartPoint(index)"
              @focus="selectChartPoint(index)"
              @click="selectChartPoint(index)"
              @keydown="onChartKey"
            >
              <span class="teacher-progress__point-dot"></span>
            </button>
            <div
              v-if="activeChartPoint"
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

    <section v-if="model.attention.length" class="teacher-progress__attention" :aria-label="t('teacher.progress_attention')">
      <h3>{{ t('teacher.progress_attention') }}</h3>
      <ul>
        <li v-for="item in model.attention" :key="item.key">
          <strong>{{ item.title }}</strong>
          <span v-if="item.detail">{{ item.detail }}</span>
        </li>
      </ul>
    </section>

    <TeacherRecitationImprovementSection
      v-if="loadPeriodEvidence"
      :passages="improvementPassages"
      :learner-name="learnerName"
      :time-zone="timeZone"
      :loading="periodLoading && !periodPayload"
    />
  </section>
</template>

<script>
import TeacherRecitationImprovementSection from './TeacherRecitationImprovementSection.vue'
import { i18nMixin } from '../../../mixins/i18nMixin'
import { learningApi } from '../../../scripts/api/learning'
import { startVisiblePoll } from '../../../scripts/teacher/pollWhenVisible'
import { teacherErrorMessage } from '../../../scripts/teacher/errors'
import {
  TEACHER_PROGRESS_DEFAULT_WINDOW,
  composeTeacherProgressView,
  listWordingPassageOptions,
  plainScoreChange,
  teacherProgressWindowRange,
} from '../../../scripts/teacher/teacherStudentProgressView.js'

export default {
  name: 'TeacherHifzProgress',
  components: { TeacherRecitationImprovementSection },
  mixins: [i18nMixin],
  props: {
    studentId: { type: [Number, String], required: true },
    learnerName: { type: String, default: '' },
    timeZone: { type: String, default: '' },
    hifz: { type: Object, default: null },
    learningStatus: { type: Object, default: null },
    lastTeacherAssessment: { type: Object, default: null },
    recommendations: { type: Array, default: () => [] },
    formatWhen: { type: Function, required: true },
    loadPeriodEvidence: { type: Boolean, default: true },
  },
  emits: ['assign'],
  data() {
    return {
      progressWindow: TEACHER_PROGRESS_DEFAULT_WINDOW,
      selectedPassageKey: '',
      periodPayload: null,
      periodLoading: false,
      periodError: '',
      periodRequestId: 0,
      chartPoint: null,
      areaGradientId: `teacher-progress-area-${Math.random().toString(36).slice(2, 9)}`,
      stopImprovementPoll: null,
    }
  },
  computed: {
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
    windowOptions() {
      return [
        { id: 'month', label: this.t('teacher.hifz_period_month_label') },
        { id: 'week', label: this.t('teacher.hifz_period_week_label') },
      ]
    },
    periodKey() {
      return this.loadPeriodEvidence ? `${this.studentId}:${this.progressWindow}` : ''
    },
    wordingPassages() {
      const wording = this.activeWording
      return Array.isArray(wording?.passages) ? wording.passages : []
    },
    improvementPassages() {
      const passages = this.periodPayload?.improvement?.passages
      return Array.isArray(passages) ? passages : []
    },
    activeWording() {
      if (this.loadPeriodEvidence && this.periodPayload?.wording) return this.periodPayload.wording
      return this.hifz?.wording_match || {}
    },
    passageOptions() {
      return listWordingPassageOptions(this.t.bind(this), this.wordingPassages)
    },
    nowPassages() {
      if (Array.isArray(this.model.nowPassages) && this.model.nowPassages.length) return this.model.nowPassages
      const line = String(this.model.now || '').trim()
      return line ? [line] : []
    },
    model() {
      return composeTeacherProgressView({
        hifz: this.hifz || {},
        period: this.loadPeriodEvidence ? this.periodPayload : null,
        learningStatus: this.learningStatus,
        lastAssessment: this.lastTeacherAssessment,
        recommendations: this.recommendations,
        selectedPassageKey: this.selectedPassageKey,
        t: this.t.bind(this),
        formatWhen: this.formatWhen,
      })
    },
  },
  watch: {
    studentId() {
      this.selectedPassageKey = ''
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
      this.stopImprovementPoll = startVisiblePoll(() => {
        if (this.studentId) this.loadPeriod({ quiet: true })
      }, 15000)
    }
  },
  beforeUnmount() {
    this.stopImprovementPoll?.()
    this.stopImprovementPoll = null
  },
  methods: {
    axisLabel(point, index) {
      if (point?.at) return this.formatWhen(point.at)
      return String(index + 1)
    },
    pointChange(index) {
      const coords = this.model.chart.coords
      if (!coords[index]) return ''
      if (index <= 0) return this.t('teacher.progress_chart_first')
      return plainScoreChange(this.t.bind(this), coords[index - 1].value, coords[index].value)
    },
    pointLabel(point, index) {
      return [`${point.value}%`, this.axisLabel(point, index), this.pointChange(index)].filter(Boolean).join(', ')
    },
    showAxisLabel(index) {
      const count = this.model.chart.coords.length
      if (count <= 4) return true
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
      const baseline = chart.ticks.find((tick) => tick.value === 0)?.y ?? chart.height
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
      const length = path.getTotalLength()
      const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
      path.classList.remove('is-ready')
      if (!length || reduce) {
        path.style.transition = 'none'
        path.style.strokeDasharray = 'none'
        path.style.strokeDashoffset = '0'
        path.classList.add('is-ready')
        return
      }
      path.style.transition = 'none'
      path.style.strokeDasharray = `${length}`
      path.style.strokeDashoffset = `${length}`
      path.classList.add('is-ready')
      requestAnimationFrame(() => {
        requestAnimationFrame(() => {
          if (this.$refs.chartLine !== path) return
          path.style.transition = 'stroke-dashoffset 900ms cubic-bezier(0.22, 1, 0.36, 1)'
          path.style.strokeDashoffset = '0'
        })
      })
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
