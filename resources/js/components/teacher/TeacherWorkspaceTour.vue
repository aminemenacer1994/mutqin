<template>
  <Teleport to="body">
    <div
      v-if="open && step"
      class="teacher-spotlight"
      role="dialog"
      aria-modal="false"
      :aria-labelledby="titleId"
      @keydown="onKeydown"
    >
      <template v-if="rect">
        <div class="teacher-spotlight__blocker" :style="blockers.top" />
        <div class="teacher-spotlight__blocker" :style="blockers.left" />
        <div class="teacher-spotlight__blocker" :style="blockers.right" />
        <div class="teacher-spotlight__blocker" :style="blockers.bottom" />
        <div class="teacher-spotlight__ring" :style="ringStyle" aria-hidden="true" />
      </template>
      <div v-else class="teacher-spotlight__scrim" />

      <div
        ref="card"
        class="teacher-spotlight__card"
        :class="[`is-${placement}`, { 'is-sheet': compact }]"
        :style="cardStyle"
        tabindex="-1"
      >
        <button type="button" class="teacher-spotlight__close" :aria-label="t('teacher.beta_tour_skip')" @click="skip">
          <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
        <p class="teacher-spotlight__progress" aria-live="polite">
          {{ t('teacher.beta_tour_progress', { current: index + 1, total: steps.length }) }}
        </p>
        <div class="teacher-spotlight__dots" aria-hidden="true">
          <span
            v-for="(item, dot) in steps"
            :key="item.id"
            :class="{ 'is-done': dot < index, 'is-current': dot === index }"
          />
        </div>
        <h2 :id="titleId" class="teacher-spotlight__title">{{ t(step.titleKey) }}</h2>
        <p class="teacher-spotlight__body">{{ t(step.bodyKey) }}</p>
        <p v-if="missing" class="teacher-spotlight__hint" role="status">{{ t('teacher.beta_tour_missing') }}</p>
        <div class="teacher-spotlight__actions">
          <button type="button" class="teacher-spotlight__skip" @click="skip">{{ t('teacher.beta_tour_skip') }}</button>
          <div class="teacher-spotlight__nav">
            <button v-if="index > 0" type="button" class="teacher-spotlight__back" :disabled="busy" @click="back">
              {{ t('teacher.beta_tour_back') }}
            </button>
            <button type="button" class="teacher-spotlight__next" :disabled="busy" @click="next">
              {{ index === steps.length - 1 ? t('teacher.beta_tour_finish') : t('teacher.beta_tour_next') }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { captureReturnFocus, restoreReturnFocus, handleModalKeydown } from '../../utils/modalFocus.js'
import { TEACHER_TOUR_STEPS, TEACHER_TOUR_VERSION, visibleTourTarget } from '../../scripts/teacher/workspaceTour'
import { http } from '../../scripts/api/learning'

let tourUid = 0

export default {
  name: 'TeacherWorkspaceTour',
  mixins: [i18nMixin],
  props: {
    open: { type: Boolean, default: false },
    view: { type: String, default: 'overview' },
    initialStep: { type: Number, default: 0 },
  },
  emits: ['go', 'close', 'saved', 'spotlight'],
  data() {
    tourUid += 1
    return {
      titleId: `teacher-spotlight-${tourUid}`,
      steps: TEACHER_TOUR_STEPS,
      index: Math.max(0, Math.min(TEACHER_TOUR_STEPS.length - 1, Number(this.initialStep) || 0)),
      rect: null,
      missing: false,
      compact: false,
      busy: false,
      placement: 'below',
      cardStyle: {},
      reducedMotion: false,
    }
  },
  computed: {
    step() {
      return this.steps[this.index] || null
    },
    hole() {
      if (!this.rect) return null
      const pad = 6
      const top = Math.max(0, this.rect.top - pad)
      const left = Math.max(0, this.rect.left - pad)
      const right = Math.min(window.innerWidth, this.rect.right + pad)
      const bottom = Math.min(window.innerHeight, this.rect.bottom + pad)
      return {
        top,
        left,
        width: Math.max(0, right - left),
        height: Math.max(0, bottom - top),
      }
    },
    ringStyle() {
      const hole = this.hole
      if (!hole) return {}
      return {
        top: `${hole.top}px`,
        left: `${hole.left}px`,
        width: `${hole.width}px`,
        height: `${hole.height}px`,
      }
    },
    blockers() {
      const hole = this.hole
      if (!hole) return { top: {}, left: {}, right: {}, bottom: {} }
      const top = hole.top
      const left = hole.left
      const width = hole.width
      const height = hole.height
      return {
        top: { top: '0', left: '0', right: '0', height: `${top}px` },
        left: { top: `${top}px`, left: '0', width: `${left}px`, height: `${height}px` },
        right: { top: `${top}px`, left: `${left + width}px`, right: '0', height: `${height}px` },
        bottom: { top: `${top + height}px`, left: '0', right: '0', bottom: '0' },
      }
    },
  },
  watch: {
    open(value) {
      if (value) this.begin()
      else this.unbind()
    },
    view() {
      if (this.open) this.queuePlace()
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
      this.returnFocusEl = captureReturnFocus()
      this.bind()
      this.goTo(this.index, 'active')
      this.$nextTick(() => this.$refs.card?.focus?.())
    },
    bind() {
      this.onReflow = () => this.queuePlace()
      window.addEventListener('resize', this.onReflow)
      window.addEventListener('scroll', this.onReflow, true)
    },
    unbind() {
      if (this.onReflow) {
        window.removeEventListener('resize', this.onReflow)
        window.removeEventListener('scroll', this.onReflow, true)
      }
      if (this.placeTimer) window.clearTimeout(this.placeTimer)
      this.rect = null
      if (this.returnFocusEl) {
        const target = this.returnFocusEl.getClientRects().length ? this.returnFocusEl : document.querySelector('.teacher-dashboard')
        restoreReturnFocus(target)
        this.returnFocusEl = null
      }
    },
    selectorsFor(step) {
      this.compact = window.innerWidth < 992
      if (this.compact && Array.isArray(step.compactSelectors)) return step.compactSelectors
      return step.selectors
    },
    async goTo(index, status) {
      const step = this.steps[index]
      if (!step) return
      this.index = index
      this.$emit('spotlight', step.sheet ? step.id : '')
      if (this.view !== step.view) this.$emit('go', step.view)
      this.persist(status, index)
      await this.$nextTick()
      await this.place()
      this.$nextTick(() => this.$refs.card?.focus?.())
    },
    queuePlace() {
      if (this.placeTimer) window.clearTimeout(this.placeTimer)
      this.placeTimer = window.setTimeout(() => {
        this.placeTimer = null
        this.place()
      }, 60)
    },
    async place() {
      const step = this.step
      if (!step || !this.open) return
      this.compact = window.innerWidth < 992
      const found = await this.waitFor(step)
      this.missing = !found
      if (!found) {
        this.rect = null
        if (this.compact) this.dockMobileCard()
        else {
          this.cardStyle = { top: '5.5rem', left: '50%', transform: 'translateX(-50%)' }
          this.placement = 'below'
        }
        return
      }
      const shell = found.closest('.teacher-nav-shell--mobile')
      if (!shell) {
        found.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: this.reducedMotion ? 'auto' : 'smooth' })
        await new Promise((resolve) => window.requestAnimationFrame(resolve))
      }
      const box = found.getBoundingClientRect()
      this.rect = { top: box.top, left: box.left, width: box.width, height: box.height, bottom: box.bottom, right: box.right }
      await this.$nextTick()
      if (this.compact) this.dockMobileCard()
      else this.positionCard()
    },
    dockMobileCard() {
      const margin = 12
      const navClearance = 76
      const vh = window.innerHeight
      let anchor = vh - navClearance
      document.querySelectorAll('.teacher-nav-shell--mobile, .teacher-nav__admin-sheet').forEach((node) => {
        const box = node.getBoundingClientRect()
        if (box.height > 24 && box.width > 0 && box.top < vh) anchor = Math.min(anchor, box.top)
      })
      const bottom = Math.max(navClearance, vh - anchor + 12)
      this.placement = 'above'
      this.cardStyle = {
        left: `${margin}px`,
        right: `${margin}px`,
        bottom: `${bottom}px`,
        top: 'auto',
        width: 'auto',
        maxHeight: `${Math.max(168, anchor - margin - 16)}px`,
        transform: 'none',
      }
    },
    positionCard() {
      const rect = this.rect
      const card = this.$refs.card
      if (!rect || !card) return
      const box = card.getBoundingClientRect()
      const gap = 14
      const margin = 12
      const vw = window.innerWidth
      const vh = window.innerHeight
      const width = Math.min(box.width || 340, vw - margin * 2)
      const height = box.height || 210
      const center = rect.left + rect.width / 2
      const towardRight = center < vw * 0.45
      let left = towardRight
        ? Math.min(rect.right + gap, vw - width - margin)
        : Math.max(margin, rect.left - width - gap)
      if (!towardRight && rect.left < 320) left = Math.min(rect.right + gap, vw - width - margin)
      let top = Math.min(Math.max(margin, rect.top), vh - height - margin)
      const overlaps = top < rect.bottom && top + height > rect.top && left < rect.right && left + width > rect.left
      if (overlaps) {
        top = rect.bottom + gap + height < vh
          ? rect.bottom + gap
          : Math.max(margin, rect.top - height - gap)
      }
      this.placement = top >= rect.bottom ? 'below' : top + height <= rect.top ? 'above' : (left >= rect.right ? 'right' : 'left')
      this.cardStyle = { top: `${top}px`, left: `${left}px`, width: `${width}px`, right: 'auto', transform: 'none' }
    },
    waitFor(step) {
      const started = Date.now()
      return new Promise((resolve) => {
        const tick = () => {
          const node = visibleTourTarget(this.selectorsFor(step))
          if (node) {
            resolve(node)
            return
          }
          if (Date.now() - started > 1800) {
            resolve(null)
            return
          }
          window.setTimeout(tick, 50)
        }
        tick()
      })
    },
    async next() {
      if (this.busy) return
      if (this.index >= this.steps.length - 1) {
        await this.persist('completed', this.index)
        this.$emit('spotlight', '')
        this.$emit('close')
        return
      }
      await this.goTo(this.index + 1, 'active')
    },
    async back() {
      if (this.busy) return
      if (this.index === 0) return
      await this.goTo(this.index - 1, 'active')
    },
    async skip() {
      this.$emit('spotlight', '')
      this.$emit('close')
      await this.persist('skipped', this.index)
    },
    async persist(status, step) {
      this.busy = true
      try {
        const { data } = await http.patch('/teacher/onboarding', {
          action: 'tour',
          status,
          step,
          version: TEACHER_TOUR_VERSION,
        })
        if (data?.state) this.$emit('saved', data.state)
      } catch {
        /* The tour still advances. A later step saves again. */
      } finally {
        this.busy = false
      }
    },
    onKeydown(event) {
      const card = this.$refs.card
      const rtl = document.documentElement.dir === 'rtl'
      const forward = rtl ? 'ArrowLeft' : 'ArrowRight'
      const backward = rtl ? 'ArrowRight' : 'ArrowLeft'
      if (event.key === forward && !event.altKey && !event.metaKey && !event.ctrlKey) {
        event.preventDefault()
        this.next()
        return
      }
      if (event.key === backward && this.index > 0 && !event.altKey && !event.metaKey && !event.ctrlKey) {
        event.preventDefault()
        this.back()
        return
      }
      handleModalKeydown(event, {
        container: card,
        open: true,
        onEscape: () => this.skip(),
      })
    },
  },
}
</script>

<style scoped>
.teacher-spotlight__blocker,
.teacher-spotlight__scrim {
  position: fixed;
  z-index: 1288;
  background: color-mix(in srgb, #1c1612 58%, transparent);
}
.teacher-spotlight__scrim { inset: 0; }
.teacher-spotlight__ring {
  position: fixed;
  z-index: 1289;
  border-radius: 14px;
  pointer-events: none;
  box-shadow:
    0 0 0 2px var(--surface-strong, #fff),
    0 0 0 4px var(--accent, #8a5a2b);
  animation: teacher-spotlight-pulse 1.8s ease-out infinite;
}
.teacher-spotlight__card {
  position: fixed;
  z-index: 1300;
  pointer-events: auto;
  width: min(22.5rem, calc(100vw - 1.5rem));
  padding: 1rem 1rem 0.9rem;
  border: 1px solid var(--border, #e7dfd4);
  border-radius: 18px;
  background: var(--surface-strong, #fff);
  color: var(--text, #1f1a17);
  box-shadow: 0 18px 50px color-mix(in srgb, #1c1612 22%, transparent);
}
.teacher-spotlight__close {
  position: absolute;
  top: 0.55rem;
  inset-inline-end: 0.55rem;
  display: grid;
  place-items: center;
  width: 2.25rem;
  height: 2.25rem;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: var(--text-muted, #6d6258);
}
.teacher-spotlight__progress {
  margin: 0 0 0.45rem;
  padding-inline-end: 2rem;
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--text-muted, #6d6258);
}
.teacher-spotlight__dots {
  display: flex;
  gap: 0.35rem;
  margin: 0 0 0.7rem;
}
.teacher-spotlight__dots span {
  width: 0.45rem;
  height: 0.45rem;
  border-radius: 999px;
  background: color-mix(in srgb, var(--text, #1f1a17) 18%, transparent);
}
.teacher-spotlight__dots span.is-done,
.teacher-spotlight__dots span.is-current {
  background: var(--accent, #8a5a2b);
}
.teacher-spotlight__dots span.is-current { width: 1.15rem; }
.teacher-spotlight__title {
  margin: 0 0 0.35rem;
  font-size: 1.12rem;
  line-height: 1.3;
}
.teacher-spotlight__body,
.teacher-spotlight__hint {
  margin: 0 0 0.9rem;
  color: var(--text-muted, #5c534c);
  font-size: 0.95rem;
  line-height: 1.45;
}
.teacher-spotlight__actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}
.teacher-spotlight__nav { display: flex; gap: 0.5rem; }
.teacher-spotlight__skip,
.teacher-spotlight__back,
.teacher-spotlight__next {
  min-height: 44px;
  border-radius: 12px;
  font: inherit;
  font-weight: 650;
  cursor: pointer;
}
.teacher-spotlight__skip {
  border: 0;
  background: transparent;
  color: var(--text-muted, #6d6258);
  padding: 0 0.25rem;
}
.teacher-spotlight__back,
.teacher-spotlight__next { padding: 0 0.95rem; }
.teacher-spotlight__back {
  border: 1px solid var(--border, #e7dfd4);
  background: transparent;
  color: var(--text, #1f1a17);
}
.teacher-spotlight__next {
  border: 0;
  background: var(--accent-strong, var(--accent, #8a5a2b));
  color: var(--on-accent, #fff);
}
.teacher-spotlight__close:focus-visible,
.teacher-spotlight__skip:focus-visible,
.teacher-spotlight__back:focus-visible,
.teacher-spotlight__next:focus-visible {
  outline: 2px solid var(--accent, #8a5a2b);
  outline-offset: 2px;
}
@keyframes teacher-spotlight-pulse {
  0% { box-shadow: 0 0 0 2px var(--surface-strong, #fff), 0 0 0 4px var(--accent, #8a5a2b); }
  70% { box-shadow: 0 0 0 2px var(--surface-strong, #fff), 0 0 0 7px color-mix(in srgb, var(--accent, #8a5a2b) 35%, transparent); }
  100% { box-shadow: 0 0 0 2px var(--surface-strong, #fff), 0 0 0 4px var(--accent, #8a5a2b); }
}
@media (prefers-reduced-motion: reduce) {
  .teacher-spotlight__ring { animation: none; }
}
@media (max-width: 991.98px) {
  .teacher-spotlight__card.is-sheet {
    width: auto;
    max-width: none;
    overflow: auto;
    -webkit-overflow-scrolling: touch;
    padding: 0.85rem;
  }
  .teacher-spotlight__title {
    font-size: 1.02rem;
    padding-inline-end: 1.75rem;
  }
  .teacher-spotlight__body { font-size: 0.9rem; margin-bottom: 0.7rem; }
  .teacher-spotlight__actions { flex-wrap: wrap; align-items: stretch; gap: 0.5rem; }
  .teacher-spotlight__nav { flex: 1 1 8rem; justify-content: flex-end; }
  .teacher-spotlight__back,
  .teacher-spotlight__next { flex: 1 1 0; }
  .teacher-spotlight__skip { min-width: 44px; }
}
</style>
