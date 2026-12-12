<template>
  <span v-if="guidance" ref="anchor" class="beta-tip-anchor">
    <button ref="trigger" type="button" class="beta-tip-anchor__button" :aria-label="`${t('beta_setup.help')}: ${t(`beta_setup.tip_titles.${section}`)}`" :aria-expanded="open" :aria-controls="open ? `beta-tip-${section}` : undefined" aria-haspopup="dialog" @click="show">?</button>
    <Teleport to="body">
      <div v-if="open" class="beta-tip-layer">
        <div class="beta-tip-scrim" aria-hidden="true" @click="dismiss(true)"></div>
        <section :id="`beta-tip-${section}`" ref="bubble" class="beta-tip" :style="position" role="dialog" aria-modal="true" :aria-labelledby="`beta-tip-title-${section}`" :aria-describedby="`beta-tip-copy-${section}`" tabindex="-1" @keydown="onKeydown">
          <header class="beta-tip__header"><span class="beta-tip__icon" aria-hidden="true"><i class="bi bi-compass"></i></span><h2 :id="`beta-tip-title-${section}`">{{ t(`beta_setup.tip_titles.${section}`) }}</h2><button class="beta-tip__close" type="button" :aria-label="t('beta_setup.dismiss')" @click="dismiss(true)"><i class="bi bi-x-lg" aria-hidden="true"></i></button></header>
          <p :id="`beta-tip-copy-${section}`">{{ t(`beta_setup.tips.${section}`) }}</p>
          <footer><span>{{ t('beta_setup.reopen_help') }}</span><button class="beta-tip__ack" type="button" :disabled="busy" @click="dismiss()">{{ t(busy ? 'beta_setup.saving' : 'beta_setup.got_it') }}<i class="bi bi-check2" aria-hidden="true"></i></button></footer>
          <p v-if="error" class="beta-tip__error" role="alert">{{ error }}</p>
        </section>
      </div>
    </Teleport>
  </span>
</template>
<script setup>
import { inject, nextTick, onMounted, onUnmounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { teacherErrorMessage } from '../../scripts/teacher/errors'
import { handleModalKeydown } from '../../utils/modalFocus'
import { setModalScrollLock } from '../../utils/modalScrollLock'
import { pushAppToast } from '../../utils/appToast'
const props = defineProps({ section: { type: String, required: true } })
const guidance = inject('betaTeacherGuidance', null)
const { t } = useI18n()
const anchor = ref(null)
const trigger = ref(null)
const bubble = ref(null)
const open = ref(false)
const busy = ref(false)
const error = ref('')
const position = ref({ visibility: 'hidden' })
const lockOwner = {}
let mounted = false
function place() {
  if (!anchor.value || !bubble.value || !open.value) return
  const viewport = window.visualViewport
  const height = viewport?.height || window.innerHeight
  const offset = viewport?.offsetTop || 0
  if (window.innerWidth <= 600) {
    position.value = { insetInline: '12px', bottom: `${Math.max(12, window.innerHeight - height - offset + 12)}px`, maxHeight: `${height - 32}px`, visibility: 'visible' }
    return
  }
  const rect = anchor.value.getBoundingClientRect()
  const width = Math.min(356, window.innerWidth - 32)
  const bubbleHeight = bubble.value.offsetHeight
  const left = Math.max(16, Math.min(rect.left, window.innerWidth - width - 16))
  const below = rect.bottom + 12
  const above = rect.top - bubbleHeight - 12
  const top = below + bubbleHeight <= height + offset - 16 ? below : Math.max(offset + 16, above)
  position.value = { width: `${width}px`, left: `${left}px`, top: `${Math.min(top, Math.max(offset + 16, height + offset - bubbleHeight - 16))}px`, maxHeight: `${height - 32}px`, visibility: 'visible' }
}
async function show() {
  if (open.value || !guidance) return
  error.value = ''
  open.value = true
  setModalScrollLock(lockOwner, true)
  await nextTick()
  if (!mounted) return
  place()
  bubble.value?.focus({ preventScroll: true })
}
async function close() {
  open.value = false
  setModalScrollLock(lockOwner, false)
  await nextTick()
  if (mounted) trigger.value?.focus({ preventScroll: true })
}
async function dismiss(quiet = false) {
  // Escape and outside-click always let the teacher continue, even while offline.
  if (quiet) close()
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    if (!guidance.dismissed.value.includes(props.section)) await guidance.dismiss(props.section)
    if (!quiet) await close()
  } catch (err) {
    error.value = teacherErrorMessage(err, t)
    if (!open.value && mounted) pushAppToast({ kind: 'error', message: error.value })
  } finally { busy.value = false; await nextTick(); place() }
}
function onKeydown(event) {
  handleModalKeydown(event, { container: bubble.value, onEscape: () => dismiss(true), open: open.value })
}
onMounted(() => {
  mounted = true
  if (guidance && !guidance.dismissed.value.includes(props.section)) show()
  window.addEventListener('resize', place)
  window.addEventListener('scroll', place, true)
  window.visualViewport?.addEventListener('resize', place)
})
onUnmounted(() => {
  mounted = false
  setModalScrollLock(lockOwner, false)
  window.removeEventListener('resize', place)
  window.removeEventListener('scroll', place, true)
  window.visualViewport?.removeEventListener('resize', place)
})
</script>
<style>
.beta-tip-anchor { display: inline-flex; vertical-align: middle; margin-inline-start: .35rem; }
.beta-tip-anchor__button { display: inline-grid; place-items: center; border: 0; border-radius: 50%; background: transparent; color: var(--text-subtle); font-family: var(--font-ui); font-size: .78rem; font-weight: 500; line-height: 1; width: 36px; height: 36px; box-shadow: inset 0 0 0 1px var(--border); }
.beta-tip-anchor__button:hover { background: var(--surface-soft); color: var(--text); }
/* Keep transient success toasts behind the focused guidance panel. */
.beta-tip-layer { position: fixed; inset: 0; z-index: 10900; }
.beta-tip-scrim { position: absolute; inset: 0; background: rgb(31 26 23 / 18%); backdrop-filter: blur(1px); -webkit-backdrop-filter: blur(1px); }
.beta-tip { position: fixed; margin: 0; padding: 18px; overflow-y: auto; overscroll-behavior: contain; background: var(--surface-strong); color: var(--text); border: 1px solid var(--border-strong); border-radius: 16px; box-shadow: 0 16px 48px rgb(0 0 0 / 16%); font-family: var(--font-ui); font-size: .86rem; font-weight: 400; line-height: 1.6; text-align: start; }
.beta-tip__header { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
.beta-tip__icon { display: grid; place-items: center; flex-shrink: 0; width: 32px; height: 32px; border-radius: 9px; background: var(--accent-light); color: var(--accent-strong); font-size: 1rem; }
.beta-tip h2 { font-family: var(--font-ui); font-size: .92rem; line-height: 1.4; font-weight: 650; margin: 0; color: var(--text); }
.beta-tip__close { display: grid; place-items: center; flex-shrink: 0; margin-inline-start: auto; border: 0; border-radius: 8px; background: transparent; color: var(--text-muted); width: 44px; height: 44px; font-size: .85rem; }
.beta-tip__close:hover { background: var(--surface-soft); }
.beta-tip > p { margin: 0; color: var(--text-muted); font-size: .84rem; line-height: 1.7; }
.beta-tip footer { display: flex; align-items: center; gap: 16px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--border); }
.beta-tip footer > span { flex: 1; color: var(--text-subtle); font-size: .7rem; line-height: 1.5; }
.beta-tip__ack { display: inline-flex; justify-content: center; align-items: center; gap: 8px; flex-shrink: 0; min-height: 44px; border: 1px solid var(--border-strong); border-radius: 9px; padding: 9px 14px; background: var(--accent-light); color: var(--accent-strong); font: inherit; font-size: .78rem; font-weight: 650; cursor: pointer; }
.beta-tip .beta-tip__error { color: var(--danger-strong); margin-top: 12px; font-size: .78rem; }
.beta-tip :focus-visible, .beta-tip-anchor__button:focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
.beta-tip:focus { outline: none; }
html[data-theme="dark"] .beta-tip-scrim { background: rgb(0 0 0 / 42%); }
html[data-theme="dark"] .beta-tip { box-shadow: 0 16px 48px rgb(0 0 0 / 40%); }
@media (max-width: 600px) { .beta-tip-anchor__button { width: 44px; height: 44px; box-shadow: none; } .beta-tip { padding: 18px; padding-bottom: max(18px, env(safe-area-inset-bottom)); border-radius: 18px; } }
@media (prefers-reduced-motion: reduce) { .beta-tip-layer *, .beta-tip-scrim { transition: none !important; animation: none !important; } }
</style>
