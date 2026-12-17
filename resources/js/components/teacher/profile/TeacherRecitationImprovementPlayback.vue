<template>
  <div class="teacher-hear-difference__detail" :class="[`is-${row.tone}`, { 'is-active': active }]">
    <ul
      v-if="row.showCounts"
      class="teacher-progress__metrics"
      role="group"
      :aria-label="compareAriaLabel"
    >
      <li>
        <span>{{ t('dashboard.progress_recitation_improvement_before') }}</span>
        <strong>{{ row.baselineMistakes }}</strong>
        <small>
          {{ mistakeLabel(row.baselineMistakes) }}<template v-if="row.baselineDateShort"> · <time :datetime="row.baselineAt">{{ row.baselineDateShort }}</time></template>
        </small>
        <AudioClip
          v-if="active && row.baselineAudio"
          timeline
          :src="row.baselineAudio"
          :duration-ms="row.baselineDurationMs || 0"
          :play-label="playLabel('before')"
          :pause-label="pauseLabel('before')"
          :position-label="t('dashboard.progress_recitation_improvement_position')"
        />
      </li>
      <li v-if="row.showLatest">
        <span>{{ t('dashboard.progress_recitation_improvement_now') }}</span>
        <strong :class="nowTone">{{ row.latestMistakes }}</strong>
        <small>
          {{ mistakeLabel(row.latestMistakes) }}<template v-if="row.latestDateShort"> · <time :datetime="row.latestAt">{{ row.latestDateShort }}</time></template>
        </small>
        <AudioClip
          v-if="active && row.latestAudio"
          timeline
          :src="row.latestAudio"
          :duration-ms="row.latestDurationMs || 0"
          :play-label="playLabel('now')"
          :pause-label="pauseLabel('now')"
          :position-label="t('dashboard.progress_recitation_improvement_position')"
        />
      </li>
    </ul>

    <template v-else-if="row.hasAnyAudio || row.statusDetail">
      <p v-if="row.statusDetail" class="teacher-hear-difference__status-note">{{ row.statusDetail }}</p>
      <ul v-if="row.hasAnyAudio" class="teacher-progress__metrics">
        <li v-if="row.baselineAudio">
          <span>{{ t('dashboard.progress_recitation_improvement_before') }}</span>
          <small v-if="row.baselineDateShort"><time :datetime="row.baselineAt">{{ row.baselineDateShort }}</time></small>
          <AudioClip
            v-if="active"
            timeline
            :src="row.baselineAudio"
            :duration-ms="row.baselineDurationMs || 0"
            :play-label="playLabel('before')"
            :pause-label="pauseLabel('before')"
            :position-label="t('dashboard.progress_recitation_improvement_position')"
          />
        </li>
        <li v-if="row.showLatest && row.latestAudio">
          <span>{{ t('dashboard.progress_recitation_improvement_now') }}</span>
          <small v-if="row.latestDateShort"><time :datetime="row.latestAt">{{ row.latestDateShort }}</time></small>
          <AudioClip
            v-if="active"
            timeline
            :src="row.latestAudio"
            :duration-ms="row.latestDurationMs || 0"
            :play-label="playLabel('now')"
            :pause-label="pauseLabel('now')"
            :position-label="t('dashboard.progress_recitation_improvement_position')"
          />
        </li>
      </ul>
    </template>
  </div>
</template>

<script>
import AudioClip from '../../AudioClip.vue'
import { i18nMixin } from '../../../mixins/i18nMixin'

export default {
  name: 'TeacherRecitationImprovementPlayback',
  components: { AudioClip },
  mixins: [i18nMixin],
  props: {
    row: { type: Object, required: true },
    active: { type: Boolean, default: false },
  },
  computed: {
    compareAriaLabel() {
      return this.row?.difference
        || this.t('dashboard.progress_recitation_improvement_aria')
    },
    nowTone() {
      if (this.row?.tone === 'fewer') return 'is-up'
      if (this.row?.tone === 'more') return 'is-down'
      return ''
    },
  },
  methods: {
    mistakeLabel(count) {
      return Number(count) === 1
        ? this.t('dashboard.progress_recitation_improvement_mistake_one')
        : this.t('dashboard.progress_recitation_improvement_mistakes')
    },
    playLabel(which) {
      return this.t('dashboard.progress_recitation_improvement_play_side', {
        side: this.t(`dashboard.progress_recitation_improvement_${which}`),
      })
    },
    pauseLabel(which) {
      return this.t('dashboard.progress_recitation_improvement_pause_side', {
        side: this.t(`dashboard.progress_recitation_improvement_${which}`),
      })
    },
  },
}
</script>
