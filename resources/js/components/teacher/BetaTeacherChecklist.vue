<template>
  <section ref="root" class="beta-checklist" :class="{ 'beta-checklist--hidden': hidden }" aria-labelledby="beta-checklist-title" :aria-busy="busy">
    <template v-if="hidden">
      <h2 id="beta-checklist-title" class="visually-hidden">{{ t('beta_setup.checklist.title') }}</h2>
      <div class="beta-checklist__restore-row">
        <button type="button" class="beta-checklist__restore" :disabled="busy" @click="save({ action: 'show_checklist' })"><i class="bi bi-list-check" aria-hidden="true"></i>{{ t('beta_setup.checklist.show') }}<i class="bi bi-chevron-down" aria-hidden="true"></i></button>
        <button type="button" class="beta-checklist__tour" :aria-label="t('teacher.beta_tour_replay')" @click="$emit('start-tour')"><i class="bi bi-compass" aria-hidden="true"></i><span>{{ t('teacher.beta_tour_replay') }}</span></button>
      </div>
    </template>
    <template v-else>
      <header class="beta-checklist__header">
        <div class="beta-checklist__heading"><h2 id="beta-checklist-title">{{ t('beta_setup.checklist.kicker') }}</h2><span class="beta-checklist__progress" role="status">{{ t('beta_setup.checklist.progress', { done: completed.length, total: items.length }) }}</span></div>
        <div class="beta-checklist__controls">
          <button type="button" class="beta-checklist__tour" :aria-label="t('teacher.beta_tour_replay')" @click="$emit('start-tour')"><i class="bi bi-compass" aria-hidden="true"></i><span>{{ t('teacher.beta_tour_replay') }}</span></button>
          <button type="button" class="beta-checklist__expand" :aria-expanded="expanded" aria-controls="beta-checklist-steps" @click="expanded = !expanded">{{ t(expanded ? 'beta_setup.checklist.less' : 'beta_setup.checklist.view_steps') }}<i class="bi" :class="expanded ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i></button>
          <button type="button" class="beta-checklist__hide" :disabled="busy" :aria-label="t('beta_setup.checklist.hide')" :title="t('beta_setup.checklist.hide')" @click="save({ action: 'hide_checklist' })"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
      </header>
      <div v-if="!expanded && nextItem" class="beta-checklist__next">
        <span class="beta-checklist__number" aria-hidden="true">{{ items.indexOf(nextItem) + 1 }}</span>
        <p>{{ t(`beta_setup.checklist.${nextItem}.title`) }}</p>
        <button type="button" class="beta-checklist__action" @click="$emit('navigate', nextItem)">{{ t(`beta_setup.checklist.${nextItem}.action`) }}<i class="bi bi-arrow-right" aria-hidden="true"></i></button>
      </div>
      <p v-else-if="!expanded" class="beta-checklist__complete"><i class="bi bi-check-circle" aria-hidden="true"></i>{{ t('beta_setup.checklist.all_done') }}</p>
      <ul v-show="expanded" id="beta-checklist-steps" class="beta-checklist__items">
        <li v-for="item in items" :key="item" :class="{ 'is-done': completed.includes(item) }">
          <label class="beta-checklist__check" :title="t(completed.includes(item) ? 'beta_setup.checklist.undo' : 'beta_setup.checklist.done')"><input type="checkbox" :checked="completed.includes(item)" :disabled="busy" :aria-label="`${t(completed.includes(item) ? 'beta_setup.checklist.undo' : 'beta_setup.checklist.done')}: ${t(`beta_setup.checklist.${item}.title`)}`" @change="toggle(item, $event)"></label>
          <button type="button" class="beta-checklist__row" :aria-label="t(`beta_setup.checklist.${item}.action`)" :aria-describedby="`beta-checklist-${item}-help`" @click="$emit('navigate', item)"><span>{{ t(`beta_setup.checklist.${item}.title`) }}</span><i class="bi bi-arrow-right" aria-hidden="true"></i></button>
          <span :id="`beta-checklist-${item}-help`" class="visually-hidden">{{ t(`beta_setup.checklist.${item}.body`) }}</span>
        </li>
      </ul>
    </template>
    <p v-if="error" class="beta-checklist__error" role="alert">{{ error }}</p>
  </section>
</template>
<script setup>
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { http } from '../../scripts/api/learning'
import { teacherErrorMessage } from '../../scripts/teacher/errors'
const props = defineProps({ initial: { type: Object, default: () => ({}) } })
defineEmits(['navigate', 'start-tour'])
const { t } = useI18n()
const items = ['students', 'assignments', 'plans']
const completed = ref(props.initial.checklist || [])
const nextItem = computed(() => items.find(item => !completed.value.includes(item)))
const hidden = ref(Boolean(props.initial.checklist_hidden))
const expanded = ref(false)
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
    root.value?.querySelector('.beta-checklist__restore, .beta-checklist__expand')?.focus()
  }
}
async function toggle(item, event) {
  const input = event.target
  await save({ action: 'check', item, checked: input.checked })
  input.checked = completed.value.includes(item)
}
</script>
<style scoped>
.beta-checklist { margin: 14px 0; padding: 10px 16px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface-strong); color: var(--text); }
.beta-checklist__header, .beta-checklist__heading, .beta-checklist__controls { display: flex; align-items: center; gap: 12px; }
.beta-checklist__header { justify-content: space-between; }
.beta-checklist__heading { flex-wrap: wrap; gap: 4px 12px; min-width: 0; }
.beta-checklist h2 { font-size: .88rem; font-weight: 650; line-height: 1.4; margin: 0; }
.beta-checklist__progress { font-size: .72rem; color: var(--text-muted); }
.beta-checklist button { font: inherit; cursor: pointer; }
.beta-checklist__controls { gap: 2px; flex-shrink: 0; }
.beta-checklist__expand, .beta-checklist__hide, .beta-checklist__tour { display: inline-flex; justify-content: center; align-items: center; gap: 8px; border: 0; border-radius: 8px; min-height: 44px; background: transparent; color: var(--text-muted); }
.beta-checklist__tour { padding: 6px 10px; font-size: .74rem !important; font-weight: 650; color: var(--accent-strong); }
.beta-checklist__restore-row { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; }
.beta-checklist__expand { padding: 6px 10px; font-size: .74rem !important; }
.beta-checklist__hide { width: 44px; padding: 0; font-size: .8rem !important; }
.beta-checklist__next { display: flex; align-items: center; gap: 12px; padding-top: 8px; border-top: 1px solid var(--border); }
.beta-checklist__number { display: grid; place-items: center; flex-shrink: 0; width: 26px; height: 26px; border-radius: 8px; background: var(--accent-light); color: var(--accent-strong); font-size: .7rem; }
.beta-checklist__next p { font-size: .82rem; line-height: 1.5; margin: 0; }
.beta-checklist__action { display: inline-flex; align-items: center; justify-content: space-between; gap: 12px; margin-inline-start: auto; padding: 8px 12px; min-height: 44px; flex-shrink: 0; border: 1px solid var(--border); border-radius: 9px; background: var(--surface); color: var(--accent-strong); font-size: .76rem !important; font-weight: 600 !important; }
.beta-checklist__items { list-style: none; padding: 4px 0 0; margin: 0; border-top: 1px solid var(--border); }
.beta-checklist__items li { display: flex; align-items: center; border-radius: 8px; }
.beta-checklist__items li + li { border-top: 1px solid var(--border); }
.beta-checklist__check { display: grid; place-items: center; flex: 0 0 44px; min-height: 46px; cursor: pointer; }
.beta-checklist input { accent-color: var(--success); width: 17px; height: 17px; }
.beta-checklist__row { display: flex; justify-content: space-between; align-items: center; gap: 12px; min-height: 46px; width: 100%; padding: 8px; background: transparent; border: 0; color: var(--text); text-align: start; font-size: .8rem !important; }
.beta-checklist__row i { color: var(--accent-strong); flex-shrink: 0; }
.beta-checklist .is-done .beta-checklist__row { color: var(--text-muted); }
.beta-checklist :is(.beta-checklist__row, .beta-checklist__expand, .beta-checklist__hide):hover { background: var(--surface-soft); }
.beta-checklist__complete { display: flex; align-items: center; gap: 10px; margin: 4px 0; padding-block: 8px; color: var(--success); font-size: .8rem; }
.beta-checklist--hidden { padding: 0; background: transparent; border: 0; }
.beta-checklist__restore { display: flex; gap: 10px; align-items: center; background: transparent; border: 0; border-radius: 8px; min-height: 44px; padding: 8px; color: var(--text-muted); font-size: .76rem !important; }
.beta-checklist__error { font-size: .8rem; margin: 8px 0; color: var(--danger-strong); }
.beta-checklist :focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
[dir="rtl"] .beta-checklist .bi-arrow-right { transform: scaleX(-1); }
@media (max-width: 600px) {
  .beta-checklist { padding: 8px 12px; }
  .beta-checklist--hidden { padding: 0; }
  .beta-checklist__heading { display: grid; gap: 2px; }
  .beta-checklist__header { flex-wrap: wrap; align-items: flex-start; gap: 4px; }
  .beta-checklist__controls { flex: 1 1 100%; justify-content: flex-start; flex-wrap: wrap; }
  .beta-checklist__expand { padding-inline: 6px; }
  .beta-checklist__next { flex-wrap: wrap; gap: 8px; padding-block: 10px 4px; }
  .beta-checklist__next p { flex: 1 1 12rem; min-width: 0; }
  .beta-checklist__action { width: 100%; margin: 0; }
  .beta-checklist__items li { align-items: stretch; }
  .beta-checklist__row { min-width: 0; }
  .beta-checklist__row span { overflow-wrap: anywhere; }
}
</style>
