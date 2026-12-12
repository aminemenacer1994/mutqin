<template>
  <TeacherSignInState v-if="sessionExpired" />
  <main v-else class="beta-setup" :aria-busy="busy">
    <p class="teacher-meta">{{ $t('beta_setup.step', { current: state.step === 'welcome' ? 1 : 2 }) }}</p>
    <template v-if="state.step === 'welcome'">
      <h1 tabindex="-1">{{ $t('beta_setup.greeting') }}</h1>
      <p>{{ $t('beta_setup.welcome') }}</p>
      <form @submit.prevent="advance">
        <label for="beta-teacher-name" class="form-label">{{ $t('beta_setup.name') }}</label>
        <input id="beta-teacher-name" v-model="name" class="form-control" autocomplete="name" required maxlength="255" :disabled="busy">
        <label for="beta-environment" class="form-label mt-3">{{ $t('beta_setup.environment') }}</label>
        <select id="beta-environment" v-model="environment" class="form-select" :disabled="busy">
          <option value="">{{ $t('beta_setup.optional') }}</option>
          <option value="independent">{{ $t('beta_setup.independent') }}</option>
          <option value="institution">{{ $t('beta_setup.institution') }}</option>
        </select>
        <button class="btn btn-primary mt-3" :disabled="busy || !name.trim()">{{ $t(busy ? 'beta_setup.saving' : 'beta_setup.continue') }}</button>
      </form>
    </template>
    <template v-else>
      <h1 tabindex="-1">{{ $t('beta_setup.students') }}</h1>
      <p>{{ $t('beta_setup.students_help') }}</p>
      <div class="d-flex flex-wrap gap-2">
        <button class="btn btn-outline-secondary" :disabled="busy" @click="adding = !adding">{{ $t('beta_setup.add') }}</button>
        <button class="btn btn-outline-secondary" :disabled="busy" @click="importOpen = true">{{ $t('beta_setup.import') }}</button>
      </div>
      <form v-if="adding" class="mt-3" @submit.prevent="addStudent">
        <label for="beta-student-name" class="form-label">{{ $t('beta_setup.student_name') }}</label>
        <input id="beta-student-name" v-model="studentName" class="form-control" maxlength="120" required :disabled="busy" autocomplete="off">
        <button class="btn btn-primary mt-2" :disabled="busy || !studentName.trim()">{{ $t(busy ? 'beta_setup.saving' : 'beta_setup.add') }}</button>
      </form>
      <p v-if="added" class="teacher-meta mt-3" role="status">{{ $t('beta_setup.students_ready') }}</p>
      <div class="d-flex flex-wrap gap-2 mt-4">
        <button class="btn btn-primary" :disabled="busy" @click="complete">{{ $t(busy ? 'beta_setup.saving' : 'beta_setup.finish') }}</button>
        <button class="btn btn-link" :disabled="busy" @click="complete">{{ $t('beta_setup.skip') }}</button>
      </div>
    </template>
    <p v-if="error" class="text-danger mt-3" role="alert">{{ error }}</p>
    <TeacherStudentImportWizard :open="importOpen" :groups="initial.groups" :default-group-id="initial.groups[0]?.id" :real-imports="initial.real_imports" @close="importOpen = false" @finished="added = true" @view-students="importOpen = false" />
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
const props = defineProps({ initial: { type: Object, required: true } })
const { t } = useI18n()
const state = ref(props.initial.state)
const name = ref(props.initial.name)
const environment = ref(state.value.environment)
const busy = ref(false)
const error = ref('')
const sessionExpired = ref(false)
const expireSession = () => { sessionExpired.value = true; importOpen.value = false }
onMounted(() => window.addEventListener('mutqin:teacher-session-expired', expireSession))
onUnmounted(() => window.removeEventListener('mutqin:teacher-session-expired', expireSession))
const adding = ref(false)
const added = ref(false)
const studentName = ref('')
const importOpen = ref(false)
let studentRequestId = null
async function run(action) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try { await action() } catch (err) { sessionExpired.value = err?.response?.status === 401; error.value = teacherErrorMessage(err, t) } finally { busy.value = false }
}
function advance() {
  return run(async () => {
    const { data } = await http.patch('/teacher/onboarding', { action: 'continue', name: name.value.trim(), environment: environment.value || null })
    state.value = data.state
    await nextTick()
    document.querySelector('.beta-setup h1')?.focus()
  })
}
function complete() {
  return run(async () => {
    const { data } = await http.patch('/teacher/onboarding', { action: 'complete' })
    window.location.assign(data.redirect)
  })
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
  })
}
</script>

<style scoped>
.beta-setup { width: min(100% - 2rem, 30rem); margin: 2rem auto; padding: 1.25rem; border: 1px solid var(--border); border-radius: 12px; background: var(--surface); color: var(--text); }
.beta-setup h1 { font-size: 1.4rem; margin-bottom: .5rem; }
.beta-setup p { font-size: .95rem; }
@media (max-width: 480px) { .beta-setup { margin-block: 1rem; padding: 1rem; } }
</style>
