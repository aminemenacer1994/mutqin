<template>
  <span v-if="visible" ref="anchor" class="beta-tip-anchor">
    <button type="button" class="beta-tip-anchor__button" :aria-label="$t('beta_setup.help')" :aria-expanded="open" @click="open = !open">?</button>
    <Teleport to="body">
      <aside v-if="open" ref="bubble" class="beta-tip" :style="position" role="note" :aria-label="$t('beta_setup.help')" @keydown.esc.stop="dismiss">
        <button class="beta-tip__close" type="button" :disabled="busy" :aria-label="$t('beta_setup.dismiss')" @click="dismiss">×</button>
        <p>{{ $t(`beta_setup.tips.${section}`) }}</p>
        <button class="beta-tip__ack" type="button" :disabled="busy" @click="dismiss">{{ $t('beta_setup.got_it') }}</button>
        <p v-if="error" class="text-danger mt-2 mb-0" role="alert">{{ error }}</p>
      </aside>
    </Teleport>
  </span>
</template>
<script setup>
import { computed, inject, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { teacherErrorMessage } from '../../scripts/teacher/errors'
const props = defineProps({ section: { type: String, required: true } })
const guidance = inject('betaTeacherGuidance', null)
const { t } = useI18n()
const visible = computed(() => guidance && !guidance.dismissed.value.includes(props.section))
const anchor = ref(null)
const bubble = ref(null)
const open = ref(true)
const busy = ref(false)
const error = ref('')
const position = ref({ visibility: 'hidden' })
function place() {
  if (!anchor.value || !bubble.value) return
  const rect = anchor.value.getBoundingClientRect()
  const width = Math.min(300, window.innerWidth - 24)
  const height = bubble.value.offsetHeight
  const left = Math.max(12, Math.min(rect.left, window.innerWidth - width - 12))
  const top = rect.bottom + height + 12 < window.innerHeight ? rect.bottom + 8 : Math.max(12, rect.top - height - 8)
  position.value = { width: `${width}px`, left: `${left}px`, top: `${top}px`, visibility: rect.bottom < 0 || rect.top > window.innerHeight ? 'hidden' : 'visible' }
}
async function dismiss() {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try { await guidance.dismiss(props.section) } catch (err) { error.value = teacherErrorMessage(err, t) } finally { busy.value = false }
}
watch(open, () => nextTick(place))
onMounted(() => { nextTick(place); window.addEventListener('resize', place); window.addEventListener('scroll', place, true) })
onUnmounted(() => { window.removeEventListener('resize', place); window.removeEventListener('scroll', place, true) })
</script>
<style>
.beta-tip-anchor { display: inline-flex; vertical-align: middle; margin-inline-start: .5rem; }
.beta-tip-anchor__button { border: 1px solid var(--border); border-radius: 50%; background: var(--surface); color: var(--text-muted); font-size: .75rem; line-height: 1; width: 1.4rem; height: 1.4rem; }
.beta-tip { position: fixed; z-index: 1025; padding: .85rem; padding-inline-end: 2rem; background: var(--surface); color: var(--text); border: 1px solid var(--border); border-radius: 8px; box-shadow: 0 3px 12px rgb(0 0 0 / 12%); font-size: .85rem; font-weight: 400; }
.beta-tip__ack { border: 1px solid var(--border); border-radius: 6px; padding: .4rem .65rem; background: var(--surface); color: var(--text); font: inherit; cursor: pointer; }
.beta-tip p { margin: 0 0 .6rem; line-height: 1.5; }
.beta-tip__close { position: absolute; inset-inline-end: .25rem; top: .2rem; border: 0; background: transparent; color: var(--text-muted); width: 1.8rem; height: 1.8rem; font-size: 1.25rem; }
</style>
