<template>
  <section class="teacher-class-performance" :aria-label="t('teacher.class_performance_title')">
    <header class="teacher-class-performance__head">
      <h2 class="teacher-class-performance__title">{{ t('teacher.class_performance_title') }}</h2>
      <p class="teacher-class-performance__hint">{{ t('teacher.class_performance_hint') }}</p>
    </header>
    <div class="teacher-class-performance__grid" role="list">
      <component
        :is="card.filter ? 'button' : 'div'"
        v-for="card in cards"
        :key="card.key"
        :type="card.filter ? 'button' : null"
        class="teacher-class-performance__card"
        :class="[`is-${card.tone}`, { 'is-selectable': Boolean(card.filter) }]"
        :aria-label="cardAria(card)"
        @click="card.filter && $emit('filter-status', card.filter)"
      >
        <strong class="teacher-class-performance__value">{{ card.value }}</strong>
        <span class="teacher-class-performance__label">{{ card.label }}</span>
      </component>
    </div>
    <div v-if="stageDistribution" class="teacher-class-performance__stages" role="group" :aria-label="t('teacher.stage_distribution')">
      <span class="teacher-class-performance__stages-label">{{ t('teacher.stage_distribution') }}</span>
      <ul class="teacher-class-performance__stage-list">
        <li v-for="stage in stageRows" :key="stage.key">
          <span>{{ stage.label }}</span>
          <strong>{{ stage.count }}</strong>
        </li>
      </ul>
    </div>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { performanceSummaryCards } from '../../scripts/teacher/classPerformance'

export default {
  name: 'TeacherClassPerformanceSummary',
  mixins: [i18nMixin],
  props: {
    summary: { type: Object, default: null },
    stageDistribution: { type: Object, default: null },
  },
  emits: ['filter-status'],
  computed: {
    cards() {
      return performanceSummaryCards(this.summary, this.t)
    },
    stageRows() {
      const dist = this.stageDistribution || {}
      const keys = [
        { key: 'learning', label: this.t('teacher.stage_learning') },
        { key: 'practising', label: this.t('teacher.stage_practising') },
        { key: 'revising', label: this.t('teacher.stage_revising') },
        { key: 'mastered', label: this.t('teacher.stage_mastered') },
      ]
      return keys.map((row) => ({ ...row, count: Number(dist[row.key] || 0) }))
    },
  },
  methods: {
    cardAria(card) {
      if (!card.filter) {
        return `${card.label}: ${card.value}`
      }
      return this.t('teacher.class_performance_filter_aria', { label: card.label, count: card.value })
    },
  },
}
</script>