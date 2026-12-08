<template>
  <Teleport to="body">
    <div
      v-if="open && step"
      class="teacher-tour"
      role="dialog"
      aria-modal="false"
      :aria-labelledby="titleId"
      @keydown="onKeydown"
    >
      <div
        v-if="rect"
        class="teacher-tour__hole"
        :style="holeStyle"
        aria-hidden="true"
      />
      <div
        ref="card"
        class="teacher-tour__card"
        :class="{ 'is-sheet': compact }"
        :style="cardStyle"
        tabindex="-1"
      >
        <p class="teacher-tour__progress" aria-live="polite">
          {{ t('teacher.beta_tour_progress', { current: index + 1, total: steps.length }) }}
        </p>
        <h2 :id="titleId" class="teacher-tour__title">{{ t(step.titleKey) }}</h2>
        <p class="teacher-tour__body">{{ t(step.bodyKey) }}</p>
        <p v-if="missing" class="teacher-tour__hint" role="status">{{ t('teacher.beta_tour_missing') }}</p>
        <p v-if="error" class="teacher-tour__hint" role="alert">{{ error }}</p>
        <div class="teacher-tour__actions">
          <button type="button" class="btn btn-outline-secondary" @click="skip">{{ t('teacher.beta_tour_skip') }}</button>
          <button type="button" class="btn btn-outline-secondary" @click="close">{{ t('teacher.beta_tour_close') }}</button>
          <button v-if="index > 0" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="back">{{ t('teacher.beta_tour_back') }}</button>
          <button type="button" class="btn btn-primary" :disabled="busy" @click="next">
            {{ index === steps.length - 1 ? t('teacher.beta_tour_finish') : t('teacher.beta_tour_next') }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { TEACHER_TOUR_STEPS, TEACHER_TOUR_VERSION } from '../../scripts/teacher/workspaceTour'

let tourUid = 0

export default {
  name: 'TeacherWorkspaceTour',
  mixins: [i18nMixin],
  props: {
    open: { type: Boolean, default: false },
    view: { type: String, default: 'overview' },
    initialStep: { type: Number, default: 0 },
  },
  emits: ['go', 'close', 'saved'],
  data() {
    tourUid += 1
    return {
      titleId: `teacher-tour-${tourUid}`,
      steps: TEACHER_TOUR_STEPS,
      index: Math.max(0, Math.min(TEACHER_TOUR_STEPS.length - 1, Number(this.initialStep) || 0)),
      rect: null,
      missing: false,
      compact: false,
      busy: false,
      error: '',
      reducedMotion: false,
    }
  },
  computed: {
    step() {
      return this.steps[this.index] || null
    },
    holeStyle() {
      if (!this.rect) return {}
      const pad = 6
      return {
        top: `${this.rect.top - pad}px`,
        left: `${this.rect.left - pad}px`,
        width: `${this.rect.width + pad * 2}px`,
        height: `${this.rect.height + pad * 2}px`,
      }
    },
    cardStyle() {
      if (this.compact) return {}
      if (!this.rect || typeof window === 'undefined') {
        return { top: '5rem', left: '50%', transform: 'translateX(-50%)' }
      }
      const below = this.rect.bottom + 12
      const placeAbove = below > window.innerHeight - 220
      return placeAbove
        ? { top: `${Math.max(12, this.rect.top - 12)}px`, left: '50%', transform: 'translate(-50%, -100%)' }
        : { top: `${below}px`, left: '50%', transform: 'translateX(-50%)' }
    },
  },
  watch: {
    open(value) {
      if (value) this.begin()
      else this.unbind()
    },
    view() {
      if (this.open) this.place()
    },
  },
  mounted() {
    this.reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches === true
    if (this.open) this.begin()
  },
  beforeUnmount() {
    this.unbind()
  },
  methods: {
    begin() {
      this.error = ''
      this.bind()
      this.goTo(this.index, 'active')
      this.$nextTick(() => this.$refs.card?.focus?.())
    },
    bind() {
      this.onReflow = () => this.place()
      window.addEventListener('resize', this.onReflow)
      window.addEventListener('scroll', this.onReflow, true)
    },
    unbind() {
      if (this.onReflow) {
        window.removeEventListener('resize', this.onReflow)
        window.removeEventListener('scroll', this.onReflow, true)
      }
      this.rect = null
    },
    async goTo(index, status) {
      this.index = index
      const step = this.steps[index]
      if (!step) return
      if (this.view !== step.view) this.$emit('go', step.view)
      await this.persist(status, index)
      await this.place()
    },
    async place() {
      this.compact = window.innerWidth < 768
      const step = this.step
      if (!step) return
      const found = await this.waitFor(step)
      this.missing = !found
      if (!found) {
        this.rect = null
        return
      }
      found.scrollIntoView({ block: 'center', inline: 'nearest', behavior: this.reducedMotion ? 'auto' : 'smooth' })
      await new Promise((resolve) => window.requestAnimationFrame(resolve))
      const box = found.getBoundingClientRect()
      this.rect = { top: box.top, left: box.left, width: box.width, height: box.height, bottom: box.bottom }
    },
    waitFor(step) {
      const started = Date.now()
      return new Promise((resolve) => {
        const tick = () => {
          const node = document.querySelector(step.anchor) || document.querySelector(step.fallback)
          if (node) {
            resolve(node)
            return
          }
          if (Date.now() - started > 2000) {
            resolve(null)
            return
          }
          window.setTimeout(tick, 50)
        }
        tick()
      })
    },
    async next() {
      if (this.index >= this.steps.length - 1) {
        await this.persist('completed', this.index)
        this.$emit('close')
        return
      }
      await this.goTo(this.index + 1, 'active')
    },
    async back() {
      if (this.index === 0) return
      await this.goTo(this.index - 1, 'active')
    },
    async skip() {
      await this.persist('skipped', this.index)
      this.$emit('close')
    },
    async close() {
      await this.persist('paused', this.index)
      this.$emit('close')
    },
    async persist(status, step) {
      this.busy = true
      this.error = ''
      try {
        const { data } = await window.axios.post('/teacher/beta/tour', {
          status,
          step,
          version: TEACHER_TOUR_VERSION,
        })
        if (data?.checklist) this.$emit('saved', data.checklist)
      } catch {
        this.error = this.t('teacher.load_failed')
      } finally {
        this.busy = false
      }
    },
    onKeydown(event) {
      if (event.key === 'Escape') {
        event.preventDefault()
        this.close()
      }
    },
  },
}
</script>

<style scoped>
.teacher-tour__hole {
  position: fixed;
  z-index: 1080;
  border-radius: 12px;
  pointer-events: none;
  box-shadow: 0 0 0 9999px color-mix(in srgb, var(--text, #1f1a17) 45%, transparent);
}
.teacher-tour__card {
  position: fixed;
  z-index: 1081;
  width: min(22rem, calc(100vw - 1.5rem));
  padding: 0.9rem 1rem 1rem;
  border: 1px solid var(--border, #e7dfd4);
  border-radius: 16px;
  background: var(--surface, #fff);
  color: var(--text, #1f1a17);
  box-shadow: 0 12px 40px color-mix(in srgb, var(--text, #1f1a17) 18%, transparent);
}
.teacher-tour__card.is-sheet {
  left: 0.75rem !important;
  right: 0.75rem;
  top: auto !important;
  bottom: max(0.75rem, env(safe-area-inset-bottom));
  width: auto;
  transform: none !important;
}
.teacher-tour__progress {
  margin: 0 0 0.35rem;
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--muted, #6d6258);
}
.teacher-tour__title { margin: 0 0 0.35rem; font-size: 1.05rem; }
.teacher-tour__body,
.teacher-tour__hint { margin: 0 0 0.75rem; }
.teacher-tour__actions { display: flex; flex-wrap: wrap; gap: 0.5rem; }
.teacher-tour__actions .btn { min-height: 44px; }
@media (prefers-reduced-motion: reduce) {
  .teacher-tour__card { scroll-behavior: auto; }
}
</style>
