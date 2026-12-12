<template>
  <section ref="root" class="beta-checklist" :class="{ 'beta-checklist--hidden': hidden }" aria-labelledby="beta-checklist-title" :aria-busy="busy">
    <template v-if="hidden">
      <h2 id="beta-checklist-title" class="visually-hidden">{{ t('beta_setup.checklist.title') }}</h2>
      <button type="button" class="beta-checklist__restore" :disabled="busy" @click="save({ action: 'show_checklist' })"><i class="bi bi-compass" aria-hidden="true"></i>{{ t('beta_setup.checklist.show') }}<i class="bi bi-chevron-down" aria-hidden="true"></i></button>
    </template>
    <template v-else>
      <header class="beta-checklist__header">
        <div><p class="beta-checklist__kicker">{{ t('beta_setup.checklist.kicker') }}</p><h2 id="beta-checklist-title">{{ t('beta_setup.checklist.title') }}</h2><p>{{ t(completed.length === items.length ? 'beta_setup.checklist.complete' : 'beta_setup.checklist.intro') }}</p></div>
        <button type="button" class="beta-checklist__hide" :disabled="busy" @click="save({ action: 'hide_checklist' })">{{ t('beta_setup.checklist.hide') }}<i class="bi bi-chevron-up" aria-hidden="true"></i></button>
      </header>
      <div class="beta-checklist__progress"><span role="status">{{ t('beta_setup.checklist.progress', { done: completed.length, total: items.length }) }}</span><progress :value="completed.length" :max="items.length" :aria-label="t('beta_setup.checklist.title')"></progress></div>
      <div class="beta-checklist__items">
        <article v-for="(item, index) in items" :key="item" :class="{ 'is-done': completed.includes(item) }">
          <span class="beta-checklist__number" aria-hidden="true"><i v-if="completed.includes(item)" class="bi bi-check2"></i><template v-else>0{{ index + 1 }}</template></span>
          <h3>{{ t(`beta_setup.checklist.${item}.title`) }}</h3><p>{{ t(`beta_setup.checklist.${item}.body`) }}</p>
          <button type="button" class="beta-checklist__action" @click="$emit('navigate', item)">{{ t(`beta_setup.checklist.${item}.action`) }}<i class="bi bi-arrow-right" aria-hidden="true"></i></button>
          <label class="beta-checklist__check"><input type="checkbox" :checked="completed.includes(item)" :disabled="busy" :aria-label="`${t(completed.includes(item) ? 'beta_setup.checklist.undo' : 'beta_setup.checklist.done')}: ${t(`beta_setup.checklist.${item}.title`)}`" @change="toggle(item, $event)">{{ t('beta_setup.checklist.done') }}</label>
        </article>
      </div>
      <footer><p><i class="bi bi-headphones" aria-hidden="true"></i>{{ t('beta_setup.checklist.teacher_note') }}</p><button type="button" @click="openFeedback"><i class="bi bi-chat-left-text" aria-hidden="true"></i>{{ t('beta_setup.checklist.feedback') }}</button></footer>
    </template>
    <p v-if="error" class="beta-checklist__error" role="alert">{{ error }}</p>
  </section>
</template>
<script setup>
import { nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { http } from '../../scripts/api/learning'
import { teacherErrorMessage } from '../../scripts/teacher/errors'
const props = defineProps({ initial: { type: Object, default: () => ({}) } })
defineEmits(['navigate'])
const { t } = useI18n()
const items = ['students', 'assignments', 'plans']
const completed = ref(props.initial.checklist || [])
const hidden = ref(Boolean(props.initial.checklist_hidden))
const busy = ref(false)
const root = ref(null)
const error = ref('')
async function save(payload) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    const { data } = await http.patch('/teacher/onboarding', payload)
    completed.value = data.state.checklist
    hidden.value = data.state.checklist_hidden
  } catch (err) { error.value = teacherErrorMessage(err, t) } finally { busy.value = false }
  if (['hide_checklist', 'show_checklist'].includes(payload.action) && !error.value) {
    await nextTick()
    root.value?.querySelector('.beta-checklist__restore, .beta-checklist__hide')?.focus()
  }
}
async function toggle(item, event) {
  const input = event.target
  await save({ action: 'check', item, checked: input.checked })
  input.checked = completed.value.includes(item)
}
function openFeedback() {
  window.mutqinRequestFeedback?.({ source: 'teacher-onboarding' })
}
</script>
<style scoped>
.beta-checklist { margin: 22px 0; border: 1px solid var(--border); border-radius: 20px; padding: 24px; background: var(--surface-strong); color: var(--text); }
.beta-checklist__header { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; }
.beta-checklist__kicker { color: var(--accent-strong); text-transform: uppercase; letter-spacing: .12em; font-size: .65rem; font-weight: 700; margin: 0 0 8px; }
.beta-checklist h2 { font-size: 1.3rem; margin: 0 0 8px; }
.beta-checklist__header > div > p:last-child { font-size: .8rem; line-height: 1.6; color: var(--text-muted); margin: 0; }
.beta-checklist button { font: inherit; }
.beta-checklist__hide { border: 0; background: transparent; color: var(--text-muted); font-size: .73rem !important; display: flex; align-items: center; gap: 8px; min-height: 44px; flex-shrink: 0; }
.beta-checklist__progress { display: flex; align-items: center; gap: 12px; font-size: .72rem; color: var(--success); margin: 18px 0; }
.beta-checklist progress { width: 100px; height: 5px; accent-color: var(--success); border: 0; border-radius: 4px; overflow: hidden; background: var(--surface-soft); }
.beta-checklist progress::-webkit-progress-bar { background: var(--surface-soft); }
.beta-checklist progress::-webkit-progress-value { background: var(--success); }
.beta-checklist progress::-moz-progress-bar { background: var(--success); }
.beta-checklist__items { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
.beta-checklist article { padding: 18px; border: 1px solid var(--border); border-radius: 14px; display: flex; flex-direction: column; align-items: flex-start; }
.beta-checklist article.is-done { background: color-mix(in srgb, var(--success) 4%, var(--surface-strong)); }
.beta-checklist__number { color: var(--accent-strong); font-size: .74rem; background: var(--accent-light); border-radius: 9px; width: 32px; height: 32px; display: grid; place-items: center; margin-bottom: 16px; }
.is-done .beta-checklist__number { color: var(--success); background: var(--success-soft); }
.beta-checklist h3 { font-size: .88rem; margin: 0 0 8px; line-height: 1.4; }
.beta-checklist article p { font-size: .76rem; color: var(--text-muted); line-height: 1.7; margin: 0 0 12px; }
.beta-checklist__action { display: inline-flex; align-items: center; gap: 10px; color: var(--accent-strong); background: transparent; border: 0; padding: 8px 0; min-height: 44px; margin-top: auto; text-align: start; font-size: .78rem !important; font-weight: 650 !important; }
.beta-checklist__check { display: flex; gap: 8px; align-items: center; min-height: 44px; font-size: .7rem; color: var(--text-muted); cursor: pointer; }
.beta-checklist input { accent-color: var(--success); width: 16px; height: 16px; flex-shrink: 0; }
.beta-checklist footer { display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 14px; border-top: 1px solid var(--border); padding-top: 16px; margin-top: 20px; }
.beta-checklist footer p { max-width: 65ch; margin: 0; font-size: .73rem; color: var(--text-muted); line-height: 1.7; flex: 1 1 280px; }
.beta-checklist footer i { margin-inline-end: 8px; }
.beta-checklist footer button { border: 0; background: transparent; color: var(--accent-strong); font-size: .73rem; text-align: start; min-height: 44px; }
.beta-checklist--hidden { padding: 0; background: transparent; border: 0; }
.beta-checklist__restore { display: flex; gap: 10px; align-items: center; background: var(--surface-strong); border: 1px solid var(--border); border-radius: 10px; padding: 12px 16px; color: var(--text-muted); font-size: .8rem !important; }
.beta-checklist__error { font-size: .8rem; margin-top: 12px; color: var(--danger-strong); }
.beta-checklist :focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
@media (max-width: 1100px) { .beta-checklist__items { grid-template-columns: 1fr; } .beta-checklist article { display: grid; grid-template-columns: 32px 1fr; gap: 0 14px; } .beta-checklist article > :not(.beta-checklist__number) { grid-column: 2; } .beta-checklist__number { grid-column: 1; grid-row: 1 / 3; } .beta-checklist__header { flex-wrap: wrap; gap: 4px; } }
@media (max-width: 480px) { .beta-checklist { padding: 18px; } .beta-checklist--hidden { padding: 0; } .beta-checklist article { padding: 14px; } }
</style>
