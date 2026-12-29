<template>
  <section ref="root" class="beta-checklist" :class="{ 'beta-checklist--hidden': hidden }" aria-labelledby="beta-checklist-title" :aria-busy="busy">
    <template v-if="hidden">
      <h2 id="beta-checklist-title" class="visually-hidden">{{ t('beta_setup.checklist.title') }}</h2>
      <div class="beta-checklist__restore-row">
        <button type="button" class="beta-checklist__restore" :disabled="busy" @click="save({ action: 'show_checklist' })">
          <i class="bi bi-list-check" aria-hidden="true"></i>{{ t('beta_setup.checklist.show') }}
        </button>
      </div>
    </template>
    <template v-else>
      <header class="beta-checklist__header">
        <div class="beta-checklist__heading">
          <h2 id="beta-checklist-title">{{ t('beta_setup.checklist.kicker') }}</h2>
        </div>
        <button type="button" class="beta-checklist__hide" :disabled="busy" @click="save({ action: 'hide_checklist' })">{{ t('beta_setup.checklist.dismiss') }}</button>
      </header>
      <ol class="beta-checklist__items">
        <li
          v-for="(item, index) in items"
          :key="item"
          class="beta-checklist__card"
          :class="{ 'is-done': completed.includes(item), 'is-next': item === nextItem }"
        >
          <div class="beta-checklist__card-main">
            <span class="beta-checklist__number" aria-hidden="true">{{ index + 1 }}</span>
            <div class="beta-checklist__copy">
              <p class="beta-checklist__step">{{ t(`beta_setup.checklist.${item}.title`) }}</p>
              <p class="beta-checklist__help">{{ t(`beta_setup.checklist.${item}.body`) }}</p>
            </div>
            <span v-if="completed.includes(item)" class="beta-checklist__done" aria-hidden="true"><i class="bi bi-check-lg"></i><span class="visually-hidden">{{ t('beta_setup.checklist.done') }}</span></span>
          </div>
          <button v-if="item === nextItem" type="button" class="beta-checklist__action" @click="$emit('navigate', item)">
            {{ t(`beta_setup.checklist.${item}.action`) }}
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
          </button>
        </li>
      </ol>
    </template>
    <p v-if="error" class="beta-checklist__error" role="alert">{{ error }}</p>
  </section>
</template>
<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { http } from '../../scripts/api/learning'
import { teacherErrorMessage } from '../../scripts/teacher/errors'
const props = defineProps({ initial: { type: Object, default: () => ({}) } })
defineEmits(['navigate'])
const { t } = useI18n()
const items = ['students', 'assignments', 'reviews']
const completed = ref([])
const hidden = ref(false)
const busy = ref(false)
const root = ref(null)
const error = ref('')
function apply(state) {
  const source = state || {}
  completed.value = (source.checklist || []).filter(item => items.includes(item))
  hidden.value = Boolean(source.checklist_hidden)
}
apply(props.initial)
watch(() => props.initial, apply, { deep: true })
const nextItem = computed(() => items.find(item => !completed.value.includes(item)))
async function save(payload) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    const { data } = await http.patch('/teacher/onboarding', payload)
    apply(data.state)
  } catch (err) { error.value = teacherErrorMessage(err, t) } finally { busy.value = false }
  if (['hide_checklist', 'show_checklist'].includes(payload.action) && !error.value) {
    await nextTick()
    root.value?.querySelector('.beta-checklist__restore, .beta-checklist__hide')?.focus()
  }
}
</script>
<style scoped>
.beta-checklist { margin: 8px 0 16px; padding: 14px 14px 12px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface); color: var(--text); box-shadow: 0 1px 0 color-mix(in srgb, var(--border) 55%, transparent); }
.beta-checklist__header, .beta-checklist__heading { display: flex; align-items: center; gap: 12px; }
.beta-checklist__header { justify-content: space-between; padding-bottom: 10px; border-bottom: 1px solid var(--border); }
.beta-checklist__heading { flex-wrap: wrap; gap: 4px 12px; min-width: 0; }
.beta-checklist h2 { font-size: .9rem; font-weight: 650; line-height: 1.4; margin: 0; }
.beta-checklist button { font: inherit; cursor: pointer; }
.beta-checklist__hide { border: 0; border-radius: 8px; min-height: 44px; padding: 6px 10px; background: transparent; color: var(--text-muted); font-size: .74rem !important; }
.beta-checklist__items { list-style: none; display: grid; gap: 8px; padding: 12px 0 0; margin: 0; }
.beta-checklist__card { display: grid; gap: 10px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface-soft); }
.beta-checklist__card.is-next { border-color: color-mix(in srgb, var(--accent) 38%, var(--border)); background: color-mix(in srgb, var(--accent-light) 42%, var(--surface)); }
.beta-checklist__card-main { display: flex; align-items: flex-start; gap: 10px; min-width: 0; }
.beta-checklist__number { display: grid; place-items: center; flex-shrink: 0; width: 26px; height: 26px; border-radius: 8px; background: var(--surface); color: var(--text-muted); font-size: .7rem; border: 1px solid var(--border); }
.beta-checklist__card.is-next .beta-checklist__number { background: var(--accent-light); color: var(--accent-strong); border-color: transparent; }
.beta-checklist__copy { min-width: 0; flex: 1; }
.beta-checklist__step, .beta-checklist__help { margin: 0; }
.beta-checklist__step { font-size: .82rem; font-weight: 650; line-height: 1.35; }
.beta-checklist__help { margin-top: 2px; color: var(--text-muted); font-size: .74rem; line-height: 1.45; }
.beta-checklist__action { display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: 100%; min-height: 44px; padding: 8px 12px; border: 1px solid var(--border); border-radius: 9px; background: var(--surface); color: var(--accent-strong); font-size: .76rem !important; font-weight: 600 !important; }
.beta-checklist__done { display: grid; place-items: center; flex-shrink: 0; width: 28px; height: 28px; color: var(--success); }
.beta-checklist .is-done .beta-checklist__step { color: var(--text-muted); }
.beta-checklist .is-done .beta-checklist__help { opacity: .9; }
.beta-checklist__hide:hover, .beta-checklist__action:hover { background: var(--surface-soft); }
.beta-checklist--hidden { padding: 0; background: transparent; border: 0; box-shadow: none; }
.beta-checklist__restore { display: flex; gap: 10px; align-items: center; background: transparent; border: 0; border-radius: 8px; min-height: 44px; padding: 8px; color: var(--text-muted); font-size: .76rem !important; }
.beta-checklist__error { font-size: .8rem; margin: 8px 0; color: var(--danger-strong); }
.beta-checklist :focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
[dir="rtl"] .beta-checklist .bi-arrow-right { transform: scaleX(-1); }
@media (max-width: 600px) {
  .beta-checklist__header { flex-wrap: wrap; align-items: flex-start; }
}
</style>
