<template>
  <TeacherSignInState v-if="sessionExpired" />
  <main v-else class="beta-setup" :aria-busy="busy">
    <header class="beta-setup__top">
      <span class="beta-setup__badge"><span aria-hidden="true"></span>{{ t('beta_setup.badge') }}</span>
      <span class="beta-setup__time"><i class="bi bi-clock" aria-hidden="true"></i>{{ t('beta_setup.time') }}</span>
    </header>
    <ol class="beta-setup__steps" :aria-label="t('beta_setup.setup_progress')">
      <li :aria-current="state.step === 'welcome' ? 'step' : undefined" :class="{ 'is-complete': state.step === 'students' }"><span aria-hidden="true"><i v-if="state.step === 'students'" class="bi bi-check2"></i><template v-else>1</template></span>{{ t('beta_setup.welcome_step') }}</li>
      <li :aria-current="state.step === 'students' ? 'step' : undefined"><span aria-hidden="true">2</span>{{ t('beta_setup.class_step') }}</li>
    </ol>
    <div class="beta-setup__layout">
      <section class="beta-setup__content">
        <p class="beta-setup__eyebrow">{{ t('beta_setup.step', { current: state.step === 'welcome' ? 1 : 2 }) }}</p>
        <template v-if="state.step === 'welcome'">
          <h1 ref="heading" tabindex="-1">{{ t('beta_setup.greeting') }}<span class="beta-setup__heading-dot" aria-hidden="true">.</span></h1>
          <p class="beta-setup__lede">{{ t('beta_setup.welcome') }}</p>
          <form class="beta-setup__form" @submit.prevent="advance">
            <label for="beta-teacher-name" class="form-label">{{ t('beta_setup.name') }}</label>
            <input id="beta-teacher-name" v-model="name" class="form-control" autocomplete="name" required maxlength="255" :disabled="busy" aria-describedby="beta-name-help">
            <p id="beta-name-help" class="beta-setup__hint">{{ t('beta_setup.name_help') }}</p>
            <fieldset class="beta-setup__environments" :disabled="busy">
              <legend>{{ t('beta_setup.environment') }}</legend>
              <label v-for="option in environments" :key="option.value" class="beta-setup__environment" :class="{ 'is-selected': environment === option.value }">
                <input v-model="environment" type="radio" name="beta-environment" :value="option.value">
                <i class="bi" :class="option.icon" aria-hidden="true"></i>
                <span>{{ t(`beta_setup.${option.value}`) }}</span>
              </label>
            </fieldset>
            <div class="beta-setup__actions">
              <button class="btn btn-primary" :disabled="busy || !name.trim()">{{ t(busy ? 'beta_setup.saving' : 'beta_setup.continue') }}<i class="bi bi-arrow-right" aria-hidden="true"></i></button>
              <p class="beta-setup__hint"><i class="bi bi-check2-circle" aria-hidden="true"></i>{{ t('beta_setup.saved_help') }}</p>
            </div>
          </form>
          <div class="beta-setup__beta-note"><i class="bi bi-flower2" aria-hidden="true"></i><div><strong>{{ t('beta_setup.preview_title') }}</strong><p>{{ t('beta_setup.preview_body') }}</p></div></div>
        </template>
        <template v-else>
          <h1 ref="heading" tabindex="-1">{{ t('beta_setup.students') }}<span class="beta-setup__heading-dot" aria-hidden="true">.</span></h1>
          <p class="beta-setup__lede">{{ t('beta_setup.students_help') }}</p>
          <div v-if="added" class="beta-setup__success" role="status"><i class="bi bi-check-circle" aria-hidden="true"></i><div><strong>{{ t('beta_setup.roster_ready') }}</strong><p>{{ t('beta_setup.students_ready') }}</p></div></div>
          <div class="beta-setup__choices">
            <button ref="addButton" type="button" class="beta-setup__choice" :class="{ 'is-selected': adding }" :disabled="busy" :aria-label="t('beta_setup.add')" aria-describedby="beta-add-description" :aria-expanded="adding" aria-controls="beta-student-form" @click="toggleAdding">
              <span class="beta-setup__choice-icon"><i class="bi bi-person-plus" aria-hidden="true"></i></span><span><strong>{{ t('beta_setup.add') }}</strong><small id="beta-add-description">{{ t('beta_setup.add_help') }}</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i>
            </button>
            <form v-if="adding" id="beta-student-form" class="beta-setup__student-form" @submit.prevent="addStudent">
              <label for="beta-student-name" class="form-label">{{ t('beta_setup.student_name') }}</label>
              <input id="beta-student-name" ref="studentInput" v-model="studentName" class="form-control" maxlength="120" required :disabled="busy" autocomplete="off" aria-describedby="beta-student-help">
              <p id="beta-student-help" class="beta-setup__hint">{{ t('beta_setup.sample_help') }}</p>
              <div class="beta-setup__student-actions"><button class="btn btn-primary" :disabled="busy || !studentName.trim()">{{ t(busy ? 'beta_setup.saving' : 'beta_setup.add') }}</button><button type="button" class="btn btn-link" :disabled="busy" @click="toggleAdding">{{ t('beta_setup.cancel') }}</button></div>
            </form>
            <button type="button" class="beta-setup__choice" :disabled="busy" :aria-label="t('beta_setup.import')" aria-describedby="beta-import-description" @click="importOpen = true">
              <span class="beta-setup__choice-icon"><i class="bi bi-file-earmark-arrow-up" aria-hidden="true"></i></span><span><strong>{{ t('beta_setup.import') }}</strong><small id="beta-import-description">{{ t(initial.real_imports ? 'beta_setup.import_help' : 'beta_setup.import_limited') }}</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i>
            </button>
          </div>
          <p class="beta-setup__hint beta-setup__sample-note"><i class="bi bi-info-circle" aria-hidden="true"></i>{{ t('beta_setup.beta_students') }}</p>
          <div class="beta-setup__actions">
            <button class="btn btn-primary" :disabled="busy || adding" @click="complete">{{ t(busy ? 'beta_setup.saving' : 'beta_setup.finish') }}<i class="bi bi-arrow-right" aria-hidden="true"></i></button>
            <button class="btn btn-link" :disabled="busy || adding" @click="complete">{{ t('beta_setup.skip') }}</button>
          </div>
          <p class="beta-setup__hint">{{ t(adding ? 'beta_setup.finish_student' : 'beta_setup.later_help') }}</p>
        </template>
        <p v-if="error" class="beta-setup__error" role="alert">{{ error }}</p>
      </section>
      <BetaTeacherJourney />
    </div>
    <footer class="beta-setup__footer"><i class="bi bi-heart" aria-hidden="true"></i>{{ t('beta_setup.footer') }}</footer>
    <TeacherStudentImportWizard :open="importOpen" :groups="initial.groups" :default-group-id="initial.groups[0]?.id" :real-imports="initial.real_imports" @close="importOpen = false" @finished="onImported" @view-students="importOpen = false" />
  </main>
</template>

<script setup>
import { ref, nextTick, onMounted, onUnmounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { http } from '../scripts/api/learning'
import { teacherErrorMessage } from '../scripts/teacher/errors'
import { pushAppToast } from '../utils/appToast'
import TeacherSignInState from '../components/teacher/TeacherSignInState.vue'
import TeacherStudentImportWizard from '../components/teacher/TeacherStudentImportWizard.vue'
import BetaTeacherJourney from '../components/teacher/BetaTeacherJourney.vue'
const props = defineProps({ initial: { type: Object, required: true } })
const { t } = useI18n()
const state = ref(props.initial.state)
const name = ref(props.initial.name)
const environment = ref(state.value.environment || '')
const environments = [{ value: 'independent', icon: 'bi-person' }, { value: 'institution', icon: 'bi-building' }]
const busy = ref(false)
const error = ref('')
const sessionExpired = ref(false)
const expireSession = () => { sessionExpired.value = true; importOpen.value = false }
onMounted(() => window.addEventListener('mutqin:teacher-session-expired', expireSession))
onUnmounted(() => window.removeEventListener('mutqin:teacher-session-expired', expireSession))
const heading = ref(null)
const studentInput = ref(null)
const addButton = ref(null)
const adding = ref(false)
const added = ref(Boolean(props.initial.has_students))
const studentName = ref('')
const importOpen = ref(false)
let studentRequestId = null
async function run(action) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try { await action() } catch (err) {
    if (err?.response?.status === 401) sessionExpired.value = true
    error.value = teacherErrorMessage(err, t)
  } finally { busy.value = false }
}
function advance() {
  return run(async () => {
    const { data } = await http.patch('/teacher/onboarding', { action: 'continue', name: name.value.trim(), environment: environment.value || null })
    state.value = data.state
    await nextTick()
    heading.value?.focus()
  })
}
function complete() {
  return run(async () => {
    const { data } = await http.patch('/teacher/onboarding', { action: 'complete' })
    window.location.assign(data.redirect)
  })
}
async function toggleAdding() {
  adding.value = !adding.value
  error.value = ''
  await nextTick()
  ;(adding.value ? studentInput.value : addButton.value)?.focus()
}
function onImported(batch) {
  if (Number(batch?.rows_imported) > 0) added.value = true
}
function addStudent() {
  return run(async () => {
    studentRequestId ||= crypto.randomUUID()
    await http.post('/teacher/onboarding/students', { student_name: studentName.value.trim(), request_id: studentRequestId })
    studentRequestId = null
    studentName.value = ''
    added.value = true
    adding.value = false
    pushAppToast({ kind: 'success', message: t('beta_setup.student_added') })
  }).then(async () => { await nextTick(); if (!adding.value) addButton.value?.focus() })
}
</script>

<style scoped>
.beta-setup { width: min(100% - 48px, 1040px); margin: 36px auto 24px; color: var(--text); }
.beta-setup__top { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.beta-setup__badge { display: inline-flex; align-items: center; gap: 8px; color: var(--accent-strong); border: 1px solid var(--border); background: var(--accent-light); border-radius: 24px; padding: 7px 12px; font-size: .67rem; font-weight: 700; text-transform: uppercase; letter-spacing: .1em; }
.beta-setup__badge > span { width: 6px; height: 6px; background: var(--accent); border-radius: 50%; }
.beta-setup__time { display: flex; align-items: center; gap: 7px; color: var(--text-muted); font-size: .75rem; }
.beta-setup__steps { display: flex; gap: 28px; list-style: none; margin: 26px 0 32px; padding: 0 0 22px; border-bottom: 1px solid var(--border); }
.beta-setup__steps li { display: flex; align-items: center; gap: 9px; color: var(--text-subtle); font-size: .8rem; }
.beta-setup__steps li > span { width: 26px; height: 26px; border-radius: 50%; border: 1px solid var(--border); display: grid; place-items: center; font-size: .73rem; }
.beta-setup__steps [aria-current=step] { color: var(--accent-strong); font-weight: 700; }
.beta-setup__steps [aria-current=step] > span { background: var(--accent-light); border-color: var(--accent); }
.beta-setup__steps .is-complete { color: var(--success); }
.beta-setup__steps .is-complete > span { background: var(--success-soft); border-color: transparent; }
.beta-setup__layout { display: grid; grid-template-columns: 1.12fr 1fr; gap: 64px; align-items: start; }
.beta-setup__content { padding-block: 16px; min-width: 0; }
.beta-setup__eyebrow { color: var(--accent-strong); text-transform: uppercase; letter-spacing: .12em; font-size: .69rem; font-weight: 700; margin: 0 0 14px; }
.beta-setup h1 { font-family: var(--font-auth-serif); font-size: clamp(2.2rem, 3.6vw, 3rem); line-height: 1.2; margin: 0 0 16px; }
.beta-setup h1:focus { outline: none; }
.beta-setup__heading-dot { color: var(--accent); }
.beta-setup__lede { color: var(--text-muted); font-size: .96rem; line-height: 1.8; margin: 0 0 28px; max-width: 44ch; }
.beta-setup__form .form-label, .beta-setup__student-form .form-label, .beta-setup__environments legend { font-size: .82rem; font-weight: 650; margin-bottom: 9px; }
.beta-setup .form-control { min-height: 50px; background: var(--surface-strong); border-radius: 12px; font-size: .9rem; }
.beta-setup__hint { color: var(--text-subtle); font-size: .74rem; line-height: 1.7; margin: 9px 0 0; }
.beta-setup__hint i { margin-inline-end: 6px; }
.beta-setup__environments { display: flex; gap: 10px; margin-top: 26px; }
.beta-setup__environments legend { float: none; }
.beta-setup__environment { flex: 1; display: flex; align-items: center; gap: 8px; padding: 14px 10px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface-strong); cursor: pointer; font-size: .75rem; }
.beta-setup__environment input { accent-color: var(--accent); flex-shrink: 0; }
.beta-setup__environment i { color: var(--accent-strong); font-size: 1rem; }
.beta-setup .is-selected { border-color: var(--accent); background: var(--accent-light); }
.beta-setup__actions { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 30px; }
.beta-setup__form .beta-setup__actions { align-items: flex-start; flex-direction: column; gap: 2px; }
.beta-setup .btn { min-height: 46px; font-size: .84rem; border-radius: 12px; }
.beta-setup .btn-primary { display: inline-flex; justify-content: center; align-items: center; gap: 26px; padding: 12px 24px; }
.beta-setup__form > .beta-setup__actions .btn-primary { width: 100%; }
.beta-setup .btn-link { color: var(--text-muted); text-decoration: underline; text-underline-offset: 4px; }
.beta-setup__beta-note { display: flex; align-items: flex-start; gap: 12px; border-top: 1px solid var(--border); padding-top: 22px; margin-top: 26px; }
.beta-setup__beta-note > i { color: var(--accent); font-size: 1.2rem; }
.beta-setup__beta-note strong { font-size: .8rem; }
.beta-setup__beta-note p { color: var(--text-muted); font-size: .76rem; line-height: 1.7; margin: 6px 0 0; }
.beta-setup__choices { display: grid; gap: 12px; }
.beta-setup__choice { width: 100%; display: flex; align-items: center; gap: 14px; padding: 20px 16px; border: 1px solid var(--border); border-radius: 16px; text-align: start; background: var(--surface-strong); color: var(--text); }
.beta-setup__choice:hover { border-color: var(--accent); }
.beta-setup__choice-icon { background: var(--accent-light); color: var(--accent-strong); width: 42px; height: 42px; flex-shrink: 0; display: grid; place-items: center; border-radius: 12px; font-size: 1.2rem; }
.beta-setup__choice strong { display: block; font-size: .9rem; font-weight: 650; }
.beta-setup__choice small { display: block; margin-top: 6px; font-size: .76rem; color: var(--text-muted); line-height: 1.6; }
.beta-setup__choice > i:last-child { margin-inline-start: auto; font-size: .85rem; color: var(--text-subtle); }
.beta-setup__student-form { padding: 20px; background: var(--surface); border: 1px solid var(--border); border-radius: 14px; }
.beta-setup__student-actions { display: flex; gap: 10px; margin-top: 16px; }
.beta-setup__sample-note { margin-top: 20px; }
.beta-setup__success { display: flex; align-items: flex-start; gap: 12px; background: var(--success-soft); border: 1px solid color-mix(in srgb, var(--success) 35%, transparent); border-radius: 14px; padding: 16px; margin-bottom: 18px; font-size: .82rem; }
.beta-setup__success i { color: var(--success); font-size: 1.15rem; }
.beta-setup__success p { margin: 4px 0 0; font-size: .76rem; line-height: 1.6; }
.beta-setup__error { color: var(--danger-strong); border-inline-start: 3px solid var(--danger); padding-inline-start: 12px; font-size: .85rem; margin-top: 18px; }
.beta-setup__footer { display: flex; align-items: center; justify-content: center; gap: 8px; font-size: .72rem; color: var(--text-subtle); margin-top: 34px; padding-bottom: 16px; text-align: center; }
.beta-setup :focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
.beta-setup button:disabled { opacity: .6; cursor: not-allowed; }
:global([dir=rtl]) .beta-setup .bi-arrow-right, :global([dir=rtl]) .beta-setup .bi-chevron-right { transform: scaleX(-1); }
@media (max-width: 900px) { .beta-setup__layout { gap: 28px; } .beta-setup__environments { flex-direction: column; } }
@media (max-width: 680px) { .beta-setup { width: calc(100% - 32px); margin-top: 22px; } .beta-setup__layout { grid-template-columns: 1fr; gap: 24px; } .beta-setup__content { padding: 0; } .beta-setup__steps { gap: 22px; margin-block: 22px; padding-bottom: 18px; } .beta-setup__environments { flex-direction: row; } .beta-setup__lede { margin-bottom: 24px; } }
@media (max-width: 380px) { .beta-setup__environments { flex-direction: column; } .beta-setup__time { font-size: .65rem; } }
</style>
