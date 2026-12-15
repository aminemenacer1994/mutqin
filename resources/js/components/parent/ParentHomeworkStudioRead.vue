<template>
  <div class="teacher-playback">
    <div class="teacher-playback__layout">
      <div class="teacher-playback__main" :aria-label="passageTitle">
        <div class="teacher-playback__stage">
          <div class="teacher-playback__player" :class="{ 'is-playing': playing, 'is-empty': !hasAudio }">
            <audio
              v-if="hasAudio"
              ref="player"
              :src="recordingUrl"
              preload="metadata"
              @loadedmetadata="onMetadata"
              @timeupdate="onTimeUpdate"
              @play="playing = true"
              @pause="playing = false"
              @ended="playing = false"
              @error="audioError = true"
            ></audio>
            <div v-if="hasAudio && !audioError" class="teacher-playback__transport" role="group" :aria-label="t('parent.recording_label')">
              <button
                type="button"
                class="teacher-playback__play"
                :aria-label="playing ? t('teacher.pause_recording') : t('teacher.play_recording')"
                @click="togglePlayback"
              >
                <i class="bi" :class="playing ? 'bi-pause-fill' : 'bi-play-fill'" aria-hidden="true"></i>
              </button>
              <div class="teacher-playback__seek">
                <input
                  type="range"
                  min="0"
                  :max="trackEnd"
                  step="0.01"
                  :value="currentTime"
                  :disabled="seekMax <= 0"
                  :aria-label="t('teacher.audio_position')"
                  :aria-valuetext="progressLabel"
                  @input="onSeek"
                >
                <p class="teacher-playback__times">
                  <span>{{ formatTime(currentTime) }}</span>
                  <span>{{ formatTime(trackEnd) }}</span>
                </p>
              </div>
              <div v-if="audioReady" class="teacher-playback__tools">
                <button type="button" :aria-label="t('teacher.learner_playback_speed')" @click="cyclePlaybackSpeed">
                  {{ t('teacher.learner_playback_speed') }} <strong>{{ playbackRate }}×</strong>
                </button>
              </div>
            </div>
            <p v-if="hasAudio && !audioError && !audioReady" class="teacher-playback__hint" role="status">{{ t('teacher.recording_state_loading') }}</p>
            <div v-if="hasAudio && audioError" class="teacher-playback__missing">
              <p><i class="bi bi-exclamation-circle" aria-hidden="true"></i><strong>{{ t('teacher.recording_state_unavailable') }}</strong></p>
              <p>{{ t('teacher.recording_play_failed') }}</p>
            </div>
            <div v-else-if="!hasAudio" class="teacher-playback__missing">
              <p>
                <i class="bi bi-mic" aria-hidden="true"></i>
                <strong>{{ t('teacher.recording_state_not_recorded') }}</strong>
                <span>{{ t('teacher.recording_unavailable_short') }}</span>
              </p>
            </div>
          </div>
        </div>

        <div class="teacher-playback__mushaf parent-homework-studio__mushaf">
          <div class="teacher-playback__mushaf-body" dir="rtl">
            <TeacherMushafMarkingWorkspace
              v-if="hasPassage"
              interaction-mode="reading"
              page-layout-mode="one"
              :surah="passageSurah"
              :ayah-from="passageFrom"
              :ayah-to="passageTo"
              :annotation-overlays="mushafOverlays"
              :max-word-size="26"
            />
          </div>
        </div>
      </div>

      <aside class="teacher-playback__side" :aria-label="t('teacher.playback_step_check')">
        <TeacherPlaybackSideSection
          v-model:open="sideOpen.wording"
          :title="t('teacher.playback_wording_summary')"
          tone="wording"
          :aria-label="t('teacher.playback_wording_summary')"
        >
          <p v-if="checkerScore" class="teacher-playback__score">{{ checkerScore }}</p>
          <p class="teacher-playback__hint">{{ t('teacher.playback_ai_wording_only') }}</p>
          <div v-if="hasPassage" class="published-mushaf-colour-guide parent-homework-studio__colours">
            <p class="published-mushaf-colour-guide__help">{{ t('parent.ayah_colour_help') }}</p>
            <ul class="published-mushaf-colour-codes" :aria-label="t('parent.ayah_colour_help')">
              <li
                v-for="code in wordColourGuide"
                :key="code.key"
                class="published-mushaf-colour-codes__item"
                :class="`is-${code.key}`"
              >
                <span class="published-mushaf-colour-codes__swatch" aria-hidden="true"></span>
                <span>{{ code.label }}</span>
              </li>
            </ul>
          </div>
          <div class="teacher-playback__summary" :aria-label="t('teacher.playback_wording_summary')">
            <dl v-if="hasWordCheck" class="teacher-playback__summary-counts">
              <div class="is-correct" :class="{ 'is-empty': !summary.counts.correct }">
                <dt>{{ t('teacher.playback_matched_count') }}</dt>
                <dd>{{ summary.counts.correct }}</dd>
              </div>
              <div class="is-uncertain" :class="{ 'is-empty': !summary.counts.uncertain, 'is-active': attentionFilter === 'uncertain' && summary.counts.uncertain > 0 }">
                <dt aria-hidden="true">{{ t('teacher.playback_uncertain_count') }}</dt>
                <dd aria-hidden="true">{{ summary.counts.uncertain }}</dd>
                <button
                  type="button"
                  class="teacher-playback__count-hit"
                  :aria-pressed="attentionFilter === 'uncertain'"
                  :aria-label="t('teacher.playback_uncertain_count')"
                  :disabled="summary.counts.uncertain === 0"
                  @click="toggleAttention('uncertain')"
                ></button>
              </div>
              <div class="is-flagged" :class="{ 'is-empty': !summary.counts.flagged, 'is-active': attentionFilter === 'flagged' && summary.counts.flagged > 0 }">
                <dt aria-hidden="true">{{ t('teacher.playback_flagged_count') }}</dt>
                <dd aria-hidden="true">{{ summary.counts.flagged }}</dd>
                <button
                  type="button"
                  class="teacher-playback__count-hit"
                  :aria-pressed="attentionFilter === 'flagged'"
                  :aria-label="t('teacher.playback_flagged_count')"
                  :disabled="summary.counts.flagged === 0"
                  @click="toggleAttention('flagged')"
                ></button>
              </div>
              <div class="is-skipped" :class="{ 'is-empty': !summary.counts.skipped, 'is-active': attentionFilter === 'skipped' && summary.counts.skipped > 0 }">
                <dt aria-hidden="true">{{ t('teacher.playback_skipped_count') }}</dt>
                <dd aria-hidden="true">{{ summary.counts.skipped }}</dd>
                <button
                  type="button"
                  class="teacher-playback__count-hit"
                  :aria-pressed="attentionFilter === 'skipped'"
                  :aria-label="t('teacher.playback_skipped_count')"
                  :disabled="summary.counts.skipped === 0"
                  @click="toggleAttention('skipped')"
                ></button>
              </div>
            </dl>
            <p v-else class="teacher-empty-line">{{ t('teacher.playback_no_assessment') }}</p>
          </div>
        </TeacherPlaybackSideSection>

        <TeacherPlaybackSideSection
          v-model:open="sideOpen.attention"
          :title="t('teacher.playback_attention_title')"
          tone="attention"
          :aria-label="t('teacher.playback_attention_title')"
        >
          <ul v-if="filteredAttention.length" class="teacher-playback__attention-rows">
            <li v-for="item in filteredAttention" :key="item.key" class="teacher-playback__attention-row">
              <ul class="teacher-playback__words">
                <li>
                  <button type="button" :class="attentionTone(item)" disabled>
                    {{ attentionLabel(item) }}
                  </button>
                </li>
              </ul>
            </li>
          </ul>
          <p v-else class="teacher-empty-line">{{ attentionEmptyLabel }}</p>
        </TeacherPlaybackSideSection>

        <TeacherPlaybackSideSection
          v-if="feedbackCopy || feedbackAudio || extraFeedbackSegments.length"
          v-model:open="sideOpen.feedback"
          :title="t('parent.teacher_feedback')"
          tone="response"
          :aria-label="t('parent.teacher_feedback')"
        >
          <p v-if="feedbackCopy" dir="auto">{{ feedbackCopy }}</p>
          <TeacherAudioFeedbackPlayer
            v-if="feedbackAudio"
            :src="feedbackAudio.url"
            :duration-ms="feedbackAudio.duration_ms"
            compact
          />
          <ul v-if="extraFeedbackSegments.length" class="teacher-playback__history">
            <li v-for="(segment, index) in extraFeedbackSegments" :key="segment.id || index">
              <p v-if="segment.body" dir="auto">{{ segment.body }}</p>
              <TeacherAudioFeedbackPlayer
                v-if="segment.audio?.available && segment.audio?.url"
                :src="segment.audio.url"
                :duration-ms="segment.audio.duration_ms"
                compact
              />
            </li>
          </ul>
        </TeacherPlaybackSideSection>

        <TeacherPlaybackSideSection
          v-if="assignmentFields.length || hasInstructions"
          v-model:open="sideOpen.details"
          :title="t('parent.instructions')"
          tone="neutral"
          :aria-label="t('parent.instructions')"
        >
          <StudentModalFactGrid v-if="assignmentFields.length">
            <StudentModalFact
              v-for="field in assignmentFields"
              :key="field.key"
              :label="field.label"
              :value="field.value"
            />
          </StudentModalFactGrid>
          <p v-if="instructionText" dir="auto">{{ instructionText }}</p>
          <TeacherAudioFeedbackPlayer
            v-if="voiceInstruction?.available && voiceInstruction?.url"
            :src="voiceInstruction.url"
            :duration-ms="voiceInstruction.duration_ms"
            compact
            :play-label="t('teacher.assignment_voice_instruction_label')"
            :pause-label="t('teacher.pause_recording')"
          />
          <TeacherAudioFeedbackPlayer
            v-if="recitationDemo?.available && recitationDemo?.url"
            :src="recitationDemo.url"
            :duration-ms="recitationDemo.duration_ms"
            compact
            :play-label="t('teacher.assignment_recitation_demo_label')"
            :pause-label="t('teacher.pause_recording')"
          />
        </TeacherPlaybackSideSection>

        <TeacherPlaybackSideSection
          v-if="mushafNoteRows.length"
          v-model:open="sideOpen.mushaf"
          :title="t('parent.homework_mushaf_title')"
          tone="neutral"
          :aria-label="t('parent.homework_mushaf_title')"
        >
          <PublishedMushafPassage
            part="notes"
            :annotations="item.mushaf_annotations || []"
            :surah="passageSurah"
            :ayah-from="passageFrom"
            :ayah-to="passageTo"
            :title="t('parent.homework_mushaf_title')"
          />
        </TeacherPlaybackSideSection>
      </aside>
    </div>
  </div>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import {
  assignmentRecitationDemo,
  assignmentVoiceInstruction,
  publishedHomeworkFeedback,
  sharedReviewedAssessment,
  visibleAssignmentFeedback,
} from '../../scripts/parent/familyLearning'
import { homeworkDetailFields } from '../../scripts/parent/homeworkBreakdown'
import {
  parentAssessmentSummary,
  parentAttentionWords,
  parentMushafOverlays,
  parentPublishedAnnotationRows,
} from '../../scripts/parent/homeworkPlayback'
import { passageLabel } from '../../scripts/parent/dashboard'
import PublishedMushafPassage from '../shared/PublishedMushafPassage.vue'
import StudentModalFact from '../dashboard/studentModals/StudentModalFact.vue'
import StudentModalFactGrid from '../dashboard/studentModals/StudentModalFactGrid.vue'
import TeacherAudioFeedbackPlayer from '../teacher/TeacherAudioFeedbackPlayer.vue'
import TeacherMushafMarkingWorkspace from '../teacher/TeacherMushafMarkingWorkspace.vue'
import TeacherPlaybackSideSection from '../teacher/TeacherPlaybackSideSection.vue'

export default {
  name: 'ParentHomeworkStudioRead',
  components: {
    PublishedMushafPassage,
    StudentModalFact,
    StudentModalFactGrid,
    TeacherAudioFeedbackPlayer,
    TeacherMushafMarkingWorkspace,
    TeacherPlaybackSideSection,
  },
  mixins: [i18nMixin],
  props: {
    item: { type: Object, required: true },
  },
  data() {
    return {
      playing: false,
      audioError: false,
      audioReady: false,
      currentTime: 0,
      duration: 0,
      playbackRate: 1,
      speeds: [0.5, 0.75, 1, 1.25],
      attentionFilter: null,
      sideOpen: {
        wording: true,
        attention: true,
        feedback: true,
        details: false,
        mushaf: false,
      },
    }
  },
  computed: {
    assessment() {
      return this.item?.latest_assessment || null
    },
    summary() {
      return parentAssessmentSummary(this.assessment)
    },
    hasWordCheck() {
      if (this.reviewWords.length > 0) return true
      const { counts } = this.summary
      return Object.values(counts).some((value) => value > 0) || this.summary.score != null
    },
    wordColourGuide() {
      return [
        { key: 'matched', label: this.t('parent.ayah_colour_green') },
        { key: 'uncertain', label: this.t('parent.ayah_colour_yellow') },
        { key: 'flagged', label: this.t('parent.ayah_colour_red') },
        { key: 'missing', label: this.t('parent.ayah_colour_grey') },
      ]
    },
    attentionEmptyLabel() {
      const key = {
        uncertain: 'teacher.playback_no_uncertain',
        skipped: 'teacher.playback_no_skipped',
        flagged: 'teacher.playback_no_flags',
      }[this.attentionFilter] || 'teacher.playback_no_flags'
      return this.t(key)
    },
    checkerScore() {
      if (this.summary.score == null) return ''
      return `${this.summary.score}%`
    },
    passageSurah() {
      return Number(this.item?.assignment?.surah_number || 0)
    },
    passageFrom() {
      return Number(this.item?.assignment?.ayah_start || 0)
    },
    passageTo() {
      return Number(this.item?.assignment?.ayah_end || this.item?.assignment?.ayah_start || 0)
    },
    hasPassage() {
      return this.passageSurah > 0 && this.passageFrom > 0
    },
    passageTitle() {
      return passageLabel(this.item?.assignment || {}) || this.t('parent.nav_learning')
    },
    reviewWords() {
      const words = this.assessment?.words
      return Array.isArray(words) ? words : []
    },
    mushafOverlays() {
      return parentMushafOverlays({
        surah: this.passageSurah,
        annotations: this.item?.mushaf_annotations || [],
        reviewWords: this.reviewWords,
      })
    },
    mushafNoteRows() {
      return parentPublishedAnnotationRows(this.item?.mushaf_annotations || [])
    },
    recordingUrl() {
      const assessment = this.assessment
      if (!assessment?.has_recording || !assessment?.recording_url) return ''
      return assessment.recording_url
    },
    hasAudio() {
      return Boolean(this.recordingUrl)
    },
    seekMax() {
      return this.duration > 0 ? this.duration : this.currentTime
    },
    trackEnd() {
      return this.seekMax > 0 ? this.seekMax : 1
    },
    progressLabel() {
      return `${this.formatTime(this.currentTime)} / ${this.formatTime(this.seekMax)}`
    },
    attentionWords() {
      return parentAttentionWords(this.assessment)
    },
    filteredAttention() {
      if (!this.attentionFilter) return this.attentionWords
      const key = this.attentionFilter === 'skipped' ? 'missing' : this.attentionFilter
      return this.attentionWords.filter((row) => row.category === key)
    },
    assignmentFields() {
      return homeworkDetailFields(this.t, this.item).filter((field) => ['due', 'teacher', 'hifz'].includes(field.key))
    },
    instructionText() {
      const text = String(this.item?.instructions || '').trim()
      if (!text || text === this.feedbackCopy) return ''
      return text
    },
    hasInstructions() {
      return Boolean(this.instructionText || this.voiceInstruction || this.recitationDemo)
    },
    feedbackCopy() {
      const published = String(this.publishedFeedback?.body || '').trim()
      if (published) return published
      const note = String(this.reviewedAssessment?.teacher_note || '').trim()
      if (note) return note
      return String(visibleAssignmentFeedback(this.item) || '').trim()
    },
    publishedFeedback() {
      return publishedHomeworkFeedback(this.item)
    },
    reviewedAssessment() {
      return sharedReviewedAssessment(this.item)
    },
    feedbackAudio() {
      const audio = this.publishedFeedback?.audio
      if (audio?.available && audio?.url) return audio
      return null
    },
    extraFeedbackSegments() {
      const primary = this.feedbackCopy
      const audioUrl = this.feedbackAudio?.url || ''
      const segments = this.reviewedAssessment?.feedback_segments
      if (!Array.isArray(segments)) return []
      return segments.filter((segment) => {
        const text = String(segment?.body || '').trim()
        const url = segment?.audio?.available ? segment.audio.url : ''
        if (text && text === primary && (!url || url === audioUrl)) return false
        if (!text && (!url || url === audioUrl)) return false
        return Boolean(text || url)
      })
    },
    voiceInstruction() {
      return assignmentVoiceInstruction(this.item)
    },
    recitationDemo() {
      return assignmentRecitationDemo(this.item)
    },
  },
  watch: {
    item() {
      this.resetPlayback()
      this.attentionFilter = null
    },
    recordingUrl() {
      this.resetPlayback()
    },
  },
  methods: {
    resetPlayback() {
      this.playing = false
      this.audioError = false
      this.audioReady = false
      this.currentTime = 0
      this.duration = 0
      this.playbackRate = 1
      const player = this.$refs.player
      if (player) {
        player.pause()
        player.currentTime = 0
      }
    },
    toggleAttention(filter) {
      this.attentionFilter = this.attentionFilter === filter ? null : filter
      this.sideOpen.attention = true
    },
    attentionTone(item) {
      if (item.category === 'uncertain') return 'is-uncertain'
      if (item.category === 'missing') return 'is-skipped'
      return 'is-flagged'
    },
    attentionLabel(item) {
      if (item.ayah && item.wordIndex != null) {
        return this.t('parent.homework_mushaf_word', { ayah: item.ayah, word: item.wordIndex + 1 })
      }
      if (item.ayah) return this.t('teacher.ayah_n', { n: item.ayah })
      return this.t('teacher.unavailable')
    },
    async togglePlayback() {
      const player = this.$refs.player
      if (!player || !this.hasAudio) return
      if (player.paused) {
        try {
          await player.play()
        } catch {
          this.playing = false
        }
      } else {
        player.pause()
      }
    },
    onMetadata() {
      this.audioReady = true
      this.duration = Number(this.$refs.player?.duration) || 0
      if (this.$refs.player) this.$refs.player.playbackRate = this.playbackRate
    },
    onTimeUpdate() {
      const player = this.$refs.player
      if (!player) return
      this.currentTime = player.currentTime
      if (this.duration <= 0 && player.duration > 0) this.duration = player.duration
    },
    onSeek(event) {
      const time = Number(event.target.value)
      if (!Number.isFinite(time)) return
      this.currentTime = time
      if (this.$refs.player) this.$refs.player.currentTime = time
    },
    cyclePlaybackSpeed() {
      const index = Math.max(0, this.speeds.indexOf(this.playbackRate))
      this.playbackRate = this.speeds[(index + 1) % this.speeds.length]
      if (this.$refs.player) this.$refs.player.playbackRate = this.playbackRate
    },
    formatTime(value) {
      const seconds = Math.max(0, Math.floor(Number(value) || 0))
      return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`
    },
  },
}
</script>