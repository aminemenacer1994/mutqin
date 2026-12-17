<template>
  <div class="audio-clip" :class="{ 'is-playing': playing, 'is-loading': loading, 'has-error': error, 'is-timeline': timeline }">
    <audio
      ref="audioEl"
      preload="none"
      @timeupdate="onTimeUpdate"
      @playing="onPlaying"
      @pause="onPause"
      @ended="onEnded"
      @error="onError"
      @canplay="onCanPlay"
      @loadedmetadata="onMeta"
      @durationchange="onMeta"
      @loadstart="loading = true"
    ></audio>
    <button
      type="button"
      class="audio-clip__toggle"
      :disabled="error || (!src && !loadedSrc)"
      :aria-label="toggleAriaLabel"
      :title="toggleAriaLabel"
      @click="toggle"
    >
      <i class="bi" :class="playing ? 'bi-pause-fill' : 'bi-play-fill'" aria-hidden="true"></i>
    </button>
    <template v-if="timeline && knownDurationSeconds > 0">
      <input
        type="range"
        class="audio-clip__scrub"
        min="0"
        :max="knownDurationSeconds"
        step="0.1"
        :value="Math.min(currentTime, knownDurationSeconds)"
        :style="{ '--clip-progress': `${progressPercent}%` }"
        :aria-label="positionLabelResolved"
        :aria-valuemin="0"
        :aria-valuemax="Math.round(knownDurationSeconds)"
        :aria-valuenow="Math.round(currentTime)"
        :aria-valuetext="`${formatPaddedClock(currentTime) || '00:00'} / ${durationLabel}`"
        @input="seek"
      >
      <span class="audio-clip__duration">{{ durationLabel }}</span>
    </template>
    <span class="audio-clip__state visually-hidden" aria-live="polite">{{ liveMessage }}</span>
    <span v-if="error" class="audio-clip__error" role="status">{{ errorLabelResolved }}</span>
  </div>
</template>

<script>
import { bindAudioSource, formatPaddedClock, playAudioElement } from '@/scripts/audio/recordingPlayback.js'
import { claimClipPlayback, releaseClipPlayback } from '../scripts/audio/singleClipPlayback.js'

export default {
  name: 'AudioClip',
  props: {
    src: { type: String, default: '' },
    start: { type: Number, default: null },
    end: { type: Number, default: null },
    playLabel: { type: String, default: '' },
    pauseLabel: { type: String, default: '' },
    loadingLabel: { type: String, default: '' },
    errorLabel: { type: String, default: '' },
    timeline: { type: Boolean, default: false },
    durationMs: { type: Number, default: 0 },
    positionLabel: { type: String, default: '' },
  },
  data() {
    return {
      playing: false,
      loading: false,
      error: false,
      loadedSrc: '',
      liveMessage: '',
      currentTime: 0,
      mediaDuration: 0,
      loadPromise: null,
    }
  },
  computed: {
    segmentStart() {
      const value = Number(this.start)
      return Number.isFinite(value) && value >= 0 ? value : 0
    },
    segmentEnd() {
      const value = Number(this.end)
      return Number.isFinite(value) && value > this.segmentStart ? value : null
    },
    toggleAriaLabel() {
      if (this.loading) return this.loadingLabelResolved
      if (this.error) return this.errorLabelResolved
      return this.playing ? this.pauseLabelResolved : this.playLabelResolved
    },
    playLabelResolved() {
      return this.playLabel || 'Play'
    },
    pauseLabelResolved() {
      return this.pauseLabel || 'Pause'
    },
    loadingLabelResolved() {
      return this.loadingLabel || 'Loading audio'
    },
    errorLabelResolved() {
      return this.errorLabel || 'Audio unavailable'
    },
    knownDurationSeconds() {
      const fromFile = Number(this.mediaDuration)
      if (Number.isFinite(fromFile) && fromFile > 0) return fromFile
      const ms = Number(this.durationMs)
      if (Number.isFinite(ms) && ms > 0) return ms / 1000
      return 0
    },
    durationLabel() {
      return formatPaddedClock(this.knownDurationSeconds)
    },
    progressPercent() {
      const total = this.knownDurationSeconds
      if (!total) return 0
      return Math.min(100, Math.max(0, (this.currentTime / total) * 100))
    },
    positionLabelResolved() {
      return this.positionLabel || 'Recording position'
    },
  },
  watch: {
    src() {
      this.resetPlayer()
    },
  },
  beforeUnmount() {
    this.stopPlayback(true)
  },
  methods: {
    formatPaddedClock,
    resetPlayer() {
      this.loadPromise = null
      this.stopPlayback(true)
      this.loadedSrc = ''
      this.currentTime = 0
      this.mediaDuration = 0
      this.error = false
      this.loading = false
      const audio = this.$refs.audioEl
      if (audio) {
        audio.removeAttribute('src')
        try {
          audio.load()
        } catch {
          // ignore
        }
      }
    },
    stopPlayback(silent = false) {
      const audio = this.$refs.audioEl
      if (audio && !audio.paused) {
        audio.pause()
      }
      releaseClipPlayback(this.stopPlayback)
      this.playing = false
      if (!silent) {
        this.liveMessage = this.pauseLabelResolved
      }
    },
    async ensureSourceLoaded() {
      if (!this.src) {
        this.error = true
        return false
      }
      if (this.loadedSrc === this.src) return true
      if (this.loadPromise) return this.loadPromise
      const audio = this.$refs.audioEl
      if (!audio) return false
      this.loading = true
      this.error = false
      this.loadPromise = (async () => {
        try {
          const result = await bindAudioSource(audio, this.src)
          this.loadedSrc = this.src
          const duration = Number(result?.duration)
          if (Number.isFinite(duration) && duration > 0) this.mediaDuration = duration
          return true
        } catch {
          this.error = true
          return false
        } finally {
          this.loading = false
          this.loadPromise = null
        }
      })()
      return this.loadPromise
    },
    async toggle() {
      if (this.playing) {
        this.stopPlayback()
        return
      }
      const ready = await this.ensureSourceLoaded()
      if (!ready) return
      const audio = this.$refs.audioEl
      if (!audio) return
      claimClipPlayback(this.stopPlayback)
      try {
        audio.currentTime = this.segmentStart
        await playAudioElement(audio)
        this.playing = true
        this.liveMessage = this.playLabelResolved
      } catch {
        this.error = true
        releaseClipPlayback(this.stopPlayback)
      }
    },
    async seek(event) {
      const raw = Number(event.target.value)
      if (!Number.isFinite(raw)) return
      const limit = this.knownDurationSeconds
      const next = limit > 0 ? Math.min(Math.max(0, raw), limit) : 0
      this.currentTime = next
      const ready = await this.ensureSourceLoaded()
      if (!ready) return
      const audio = this.$refs.audioEl
      if (!audio) return
      try {
        audio.currentTime = next
      } catch {
        // The file may not be seekable yet.
      }
    },
    onMeta() {
      const next = Number(this.$refs.audioEl?.duration)
      if (Number.isFinite(next) && next > 0) this.mediaDuration = next
    },
    onTimeUpdate() {
      const audio = this.$refs.audioEl
      if (!audio) return
      this.currentTime = Number(audio.currentTime) || 0
      if (!this.playing) return
      const end = this.segmentEnd
      if (end !== null && audio.currentTime >= end) {
        audio.pause()
        audio.currentTime = this.segmentStart
        this.onEnded()
      }
    },
    onPlaying() {
      this.playing = true
      this.loading = false
    },
    onPause() {
      if (!this.$refs.audioEl?.ended) {
        this.playing = false
      }
    },
    onEnded() {
      this.playing = false
      this.currentTime = 0
      releaseClipPlayback(this.stopPlayback)
      this.liveMessage = this.pauseLabelResolved
    },
    onError() {
      this.error = true
      this.loading = false
      this.playing = false
      releaseClipPlayback(this.stopPlayback)
    },
    onCanPlay() {
      this.loading = false
    },
  },
}
</script>

<style scoped>
.audio-clip {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
}

.audio-clip__toggle {
  inline-size: var(--dash-tap, 2.75rem);
  block-size: var(--dash-tap, 2.75rem);
  min-inline-size: 2.75rem;
  min-block-size: 2.75rem;
}

.audio-clip__error {
  font-size: 0.6875rem;
  color: var(--danger, #a84638);
}

.audio-clip.is-loading .audio-clip__toggle {
  opacity: 0.72;
}

.audio-clip.is-timeline {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  width: 100%;
  min-width: 0;
}

.audio-clip.is-timeline .audio-clip__toggle {
  width: 2rem;
  height: 2rem;
  min-width: 2rem;
  min-height: 2rem;
  border: 1px solid var(--teacher-line, var(--dash-border, currentColor));
  border-radius: 999px;
  background: color-mix(in srgb, var(--dash-card-bg, #fff) 88%, transparent);
  color: var(--dash-ink, currentColor);
}

.audio-clip.is-timeline .audio-clip__toggle:focus-visible,
.audio-clip__scrub:focus-visible {
  outline: 2px solid var(--teacher-accent, var(--accent, currentColor));
  outline-offset: 2px;
}

.audio-clip__scrub {
  flex: 1 1 auto;
  min-width: 0;
  height: 4px;
  margin: 0;
  appearance: none;
  border-radius: 999px;
  background: linear-gradient(
    to right,
    var(--dash-ink, currentColor) var(--clip-progress, 0%),
    color-mix(in srgb, var(--dash-ink, currentColor) 18%, transparent) var(--clip-progress, 0%)
  );
  cursor: pointer;
}

.audio-clip__scrub::-webkit-slider-thumb {
  appearance: none;
  width: 12px;
  height: 12px;
  border: 0;
  border-radius: 999px;
  background: var(--dash-ink, currentColor);
}

.audio-clip__scrub::-moz-range-thumb {
  width: 12px;
  height: 12px;
  border: 0;
  border-radius: 999px;
  background: var(--dash-ink, currentColor);
}

.audio-clip__duration {
  flex: 0 0 auto;
  min-width: 2.75rem;
  font-variant-numeric: tabular-nums;
  font-size: 0.8125rem;
  line-height: 1;
  text-align: end;
  color: var(--teacher-text-muted, var(--dash-muted, currentColor));
}
</style>
