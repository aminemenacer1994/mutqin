<template>
  <section class="teacher-recite-compare" :aria-label="t('dashboard.progress_recitation_improvement_aria')">
    <h3>{{ t('dashboard.progress_recitation_improvement_aria') }}</h3>
    <p v-if="!row">{{ t('dashboard.progress_recitation_improvement_empty') }}</p>
    <template v-else>
      <p v-if="passageLabel" class="teacher-recite-compare__passage">{{ passageLabel }}</p>
      <div class="teacher-recite-compare__pair">
        <article class="is-before">
          <h4>{{ t('dashboard.progress_recitation_improvement_before') }}</h4>
          <time v-if="row.baselineAtLabel">{{ row.baselineAtLabel }}</time>
          <p v-if="row.showCounts">{{ mistakeLabel(row.baselineMistakes) }}</p>
          <AudioClip
            v-if="row.baselineAudio"
            :src="row.baselineAudio"
            timeline
            :duration-ms="row.baselineDurationMs || 0"
            :play-label="t('dashboard.progress_recitation_improvement_listen')"
            :pause-label="t('common.pause')"
          />
          <p v-else>{{ t('dashboard.progress_recitation_improvement_no_audio') }}</p>
        </article>
        <article v-if="row.showLatest" class="is-current">
          <h4>{{ t('dashboard.progress_recitation_improvement_now') }}</h4>
          <time v-if="row.latestAtLabel">{{ row.latestAtLabel }}</time>
          <p v-if="row.showCounts">{{ mistakeLabel(row.latestMistakes) }}</p>
          <AudioClip
            v-if="row.latestAudio"
            :src="row.latestAudio"
            timeline
            :duration-ms="row.latestDurationMs || 0"
            :play-label="t('dashboard.progress_recitation_improvement_listen')"
            :pause-label="t('common.pause')"
          />
          <p v-else>{{ t('dashboard.progress_recitation_improvement_no_audio') }}</p>
        </article>
      </div>
      <p v-if="row.difference" class="teacher-recite-compare__result">{{ row.difference }}</p>
      <p v-else-if="row.statusDetail" class="teacher-recite-compare__result">{{ row.statusDetail }}</p>
    </template>
  </section>
</template>

<script>
import AudioClip from '../../AudioClip.vue'
import { i18nMixin } from '../../../mixins/i18nMixin'
import { unwrapLocale } from '../../../utils/i18nFormat.js'
import {
  mapRecitationImprovementRows,
  primaryRecitationImprovementPassage,
} from '../../../scripts/dashboard/studentProgressView.js'

export default {
  name: 'TeacherRecitationComparison',
  components: { AudioClip },
  mixins: [i18nMixin],
  props: {
    passages: { type: Array, default: () => [] },
    timeZone: { type: String, default: '' },
    learnerName: { type: String, default: '' },
  },
  computed: {
    row() {
      const passage = primaryRecitationImprovementPassage(this.passages)
      if (!passage) return null
      return mapRecitationImprovementRows(this.t.bind(this), [passage], {
        locale: unwrapLocale(this.$i18n?.locale),
        timeZone: this.timeZone,
        name: this.learnerName,
      })[0] || null
    },
    passageLabel() {
      return [this.row?.surahLabel, this.row?.ayahLabel].filter(Boolean).join(' · ')
    },
  },
  methods: {
    mistakeLabel(count) {
      const total = Number(count || 0)
      const word = this.t(total === 1
        ? 'dashboard.progress_recitation_improvement_mistake_one'
        : 'dashboard.progress_recitation_improvement_mistakes')
      return `${total} ${word}`
    },
  },
}
</script>
