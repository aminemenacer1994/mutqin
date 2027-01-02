<template>
  <TeacherSignInState v-if="sessionExpired" />
  <main v-else class="beta-setup" :class="[`is-${stage}`]" :aria-busy="busy">
    <header class="beta-setup__chrome">
      <div class="beta-setup__brand">
        <span class="beta-setup__badge"><span aria-hidden="true"></span>{{ t('beta_setup.badge') }}</span>
        <span class="beta-setup__time"><i class="bi bi-clock" aria-hidden="true"></i>{{ t('beta_setup.time') }}</span>
      </div>
      <div class="beta-setup__meter" role="progressbar" :aria-valuenow="stepIndex + 1" aria-valuemin="1" :aria-valuemax="totalSteps" :aria-label="t('beta_setup.setup_progress')">
        <span v-for="n in totalSteps" :key="n" :class="{ 'is-done': n <= stepIndex, 'is-current': n === stepIndex + 1 }"></span>
      </div>
      <p class="beta-setup__meter-label">{{ t('beta_setup.step', { current: stepIndex + 1, total: totalSteps }) }}</p>
    </header>

    <div class="beta-setup__shell">
      <section class="beta-setup__content" :key="stage">
        <template v-if="stage === 'intro'">
          <p class="beta-setup__eyebrow">{{ t('beta_setup.welcome_step') }}</p>
          <h1 ref="heading" tabindex="-1">{{ t('beta_setup.greeting') }}<span class="beta-setup__heading-dot" aria-hidden="true">.</span></h1>
          <p class="beta-setup__lede">{{ t('beta_setup.welcome') }}</p>
          <BetaTeacherJourney class="beta-setup__journey" />
          <div class="beta-setup__beta-note"><i class="bi bi-flower2" aria-hidden="true"></i><div><strong>{{ t('beta_setup.preview_title') }}</strong><p>{{ t('beta_setup.preview_body') }}</p></div></div>
        </template>

        <template v-else-if="stage === 'name'">
          <p class="beta-setup__eyebrow">{{ t('beta_setup.profile_step') }}</p>
          <h1 ref="heading" tabindex="-1">{{ t('beta_setup.profile_title') }}</h1>
          <p class="beta-setup__lede">{{ t('beta_setup.profile_lede') }}</p>
          <form class="beta-setup__form" @submit.prevent="advance">
            <label for="beta-teacher-name" class="form-label">{{ t('beta_setup.name') }}</label>
            <input id="beta-teacher-name" v-model="name" class="form-control" autocomplete="name" required maxlength="255" :disabled="busy" aria-describedby="beta-name-help">
            <p id="beta-name-help" class="beta-setup__hint">{{ t('beta_setup.name_help') }}</p>
          </form>
        </template>

        <template v-else-if="stage === 'context'">
          <p class="beta-setup__eyebrow">{{ t('beta_setup.profile_step') }}</p>
          <h1 ref="heading" tabindex="-1">{{ t('beta_setup.context_legend') }}</h1>
          <p class="beta-setup__lede">{{ t('beta_setup.profile_lede') }}</p>
          <fieldset class="beta-setup__options" :disabled="busy">
            <legend class="visually-hidden">{{ t('beta_setup.context_legend') }}</legend>
            <label v-for="option in contexts" :key="option.value" class="beta-setup__option" :class="{ 'is-selected': context === option.value }">
              <input v-model="context" type="radio" name="beta-context" :value="option.value">
              <span class="beta-setup__option-icon" aria-hidden="true"><i class="bi" :class="option.icon"></i></span>
              <span class="beta-setup__option-copy"><strong>{{ t(`beta_setup.context.${option.value}`) }}</strong></span>
              <span class="beta-setup__option-radio" aria-hidden="true"></span>
            </label>
          </fieldset>
        </template>

        <template v-else-if="stage === 'size'">
          <p class="beta-setup__eyebrow">{{ t('beta_setup.profile_step') }}</p>
          <h1 ref="heading" tabindex="-1">{{ t('beta_setup.size_legend') }}</h1>
          <p class="beta-setup__lede">{{ t('beta_setup.profile_lede') }}</p>
          <fieldset class="beta-setup__chips" :disabled="busy">
            <legend class="visually-hidden">{{ t('beta_setup.size_legend') }}</legend>
            <label v-for="option in sizes" :key="option" class="beta-setup__chip" :class="{ 'is-selected': classroomSize === option }">
              <input v-model="classroomSize" type="radio" name="beta-size" :value="option">
              {{ t(`beta_setup.size.${option}`) }}
            </label>
          </fieldset>
        </template>

        <template v-else-if="stage === 'focus'">
          <p class="beta-setup__eyebrow">{{ t('beta_setup.focus_step') }}</p>
          <h1 ref="heading" tabindex="-1">{{ t('beta_setup.focus_title') }}</h1>
          <p class="beta-setup__lede">{{ t('beta_setup.focus_lede') }}</p>
          <div class="beta-setup__options" role="group" :aria-label="t('beta_setup.focus_title')">
            <button
              v-for="option in focusOptions"
              :key="option"
              type="button"
              class="beta-setup__option"
              :class="{ 'is-selected': focus.includes(option) }"
              :disabled="busy"
              :aria-pressed="focus.includes(option)"
              @click="toggleFocus(option)"
            >
              <span class="beta-setup__option-icon" aria-hidden="true"><i class="bi" :class="focusIcons[option]"></i></span>
              <span class="beta-setup__option-copy"><strong>{{ t(`beta_setup.focus.${option}`) }}</strong></span>
              <span class="beta-setup__option-check" aria-hidden="true"><i class="bi bi-check2"></i></span>
            </button>
          </div>
        </template>

        <template v-else-if="stage === 'student'">
          <p class="beta-setup__eyebrow">{{ t('beta_setup.class_step') }}</p>
          <h1 ref="heading" tabindex="-1">{{ t('beta_setup.students_optional_title') }}</h1>
          <p class="beta-setup__lede">{{ t('beta_setup.students_optional_body') }}</p>
          <div v-if="added" class="beta-setup__success" role="status"><i class="bi bi-check-circle" aria-hidden="true"></i><div><strong>{{ t('beta_setup.roster_ready') }}</strong><p>{{ t('beta_setup.students_ready') }}</p></div></div>

          <button ref="addButton" type="button" class="beta-setup__path beta-setup__path--solo" :class="{ 'is-selected': adding }" :disabled="busy" :aria-expanded="adding" aria-controls="beta-student-form" @click="toggleAdding">
            <span class="beta-setup__path-icon" aria-hidden="true"><i class="bi bi-person-plus"></i></span>
            <strong>{{ t('beta_setup.add') }}</strong>
            <small>{{ t('beta_setup.add_help') }}</small>
          </button>

          <form v-if="adding" id="beta-student-form" class="beta-setup__student-form" @submit.prevent="addStudent">
            <label for="beta-student-name" class="form-label">{{ t('beta_setup.student_name') }}</label>
            <input id="beta-student-name" ref="studentInput" v-model="studentName" class="form-control" maxlength="120" required :disabled="busy" autocomplete="off" aria-describedby="beta-student-help">
            <p id="beta-student-help" class="beta-setup__hint">{{ t('beta_setup.sample_help') }}</p>
            <div class="beta-setup__student-actions">
              <button class="btn btn-primary" :disabled="busy || !studentName.trim()">{{ t(busy ? 'beta_setup.saving' : 'beta_setup.add') }}</button>
              <button type="button" class="btn btn-link" :disabled="busy" @click="toggleAdding">{{ t('beta_setup.cancel') }}</button>
            </div>
          </form>
        </template>

        <template v-else-if="stage === 'demo_pack'">
          <p class="beta-setup__eyebrow">{{ t('beta_setup.demo_step') }}</p>
          <h1 ref="heading" tabindex="-1">{{ t('beta_setup.demo_pack_title') }}</h1>
          <p class="beta-setup__lede">{{ t('beta_setup.demo_pack_lede') }}</p>
          <ul class="beta-setup__demo-list">
            <li v-for="item in demoPackItems" :key="item"><i class="bi bi-check2-circle" aria-hidden="true"></i>{{ t(`beta_setup.demo_pack_items.${item}`) }}</li>
          </ul>
        </template>

        <template v-else>
          <p class="beta-setup__eyebrow">{{ t('beta_setup.demo_step') }}</p>
          <h1 ref="heading" tabindex="-1">{{ t('beta_setup.demo_play_title') }}</h1>
          <p class="beta-setup__lede">{{ t('beta_setup.demo_play_body') }}</p>
          <div class="beta-setup__demo-note"><i class="bi bi-stars" aria-hidden="true"></i><p>{{ t('beta_setup.demo_play_note') }}</p></div>
        </template>

        <p v-if="error" class="beta-setup__error" role="alert">{{ error }}</p>
      </section>
    </div>

    <footer class="beta-setup__dock">
      <button v-if="canGoBack" type="button" class="beta-setup__back" :disabled="busy || adding" @click="goBack">
        <i class="bi bi-chevron-left" aria-hidden="true"></i>{{ t('beta_setup.back') }}
      </button>
      <span v-else class="beta-setup__dock-spacer" aria-hidden="true"></span>
      <div class="beta-setup__dock-actions">
        <button v-if="stage === 'student'" type="button" class="btn btn-link" :disabled="busy || adding" @click="advance">{{ t('beta_setup.skip') }}</button>
        <button v-if="stage === 'focus'" type="button" class="btn btn-link" :disabled="busy" @click="advance">{{ t('beta_setup.focus_skip') }}</button>
        <button
          type="button"
          class="btn btn-primary beta-setup__continue"
          :disabled="busy || !canAdvance || adding"
          @click="stage === 'demo_play' ? complete() : advance()"
        >
          {{ primaryLabel }}
          <kbd v-if="stage !== 'demo_play'" class="beta-setup__enter" aria-hidden="true">⏎</kbd>
          <i v-else class="bi bi-arrow-right" aria-hidden="true"></i>
        </button>
      </div>
    </footer>

    <p class="beta-setup__footer"><i class="bi bi-heart" aria-hidden="true"></i>{{ t('beta_setup.footer') }}</p>
  </main>
</template>

<script setup>
import { recordTeacherActivity } from '../scripts/teacher/activity'
import { computed, ref, nextTick, onMounted, onUnmounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { http } from '../scripts/api/learning'
import { teacherErrorMessage } from '../scripts/teacher/errors'
import { markTeacherSessionExpiredUi } from '../scripts/teacher/sessionExpiredUi'
import { pushAppToast } from '../utils/appToast'
import TeacherSignInState from '../components/teacher/TeacherSignInState.vue'
import BetaTeacherJourney from '../components/teacher/BetaTeacherJourney.vue'

const props = defineProps({ initial: { type: Object, required: true } })
const { t } = useI18n()

const stages = ['intro', 'name', 'context', 'size', 'focus', 'student', 'demo_pack', 'demo_play']
const totalSteps = stages.length
const demoPackItems = ['students', 'assignments', 'plans', 'attendance', 'messages']
const state = ref(props.initial.state)
const name = ref(props.initial.name)
const context = ref(state.value.context || '')
const classroomSize = ref(state.value.classroom_size || '')
const focus = ref([...(state.value.focus || [])])
const stage = ref(stageFromState(state.value.step))
const busy = ref(false)
const error = ref('')
const sessionExpired = ref(false)
const heading = ref(null)
const studentInput = ref(null)
const addButton = ref(null)
const adding = ref(false)
const added = ref(Boolean(props.initial.has_students))
const studentName = ref('')
let studentRequestId = null

const contexts = [
  { value: 'independent', icon: 'bi-person' },
  { value: 'tutor', icon: 'bi-mortarboard' },
  { value: 'madrassah', icon: 'bi-book' },
  { value: 'academy', icon: 'bi-building' },
  { value: 'mosque', icon: 'bi-moon-stars' },
  { value: 'school', icon: 'bi-bank' },
]
const sizes = ['1_10', '11_30', '31_50', '50_plus']
const focusOptions = ['hifz', 'nazra', 'tajweed', 'revision']
const focusIcons = { hifz: 'bi-journal-bookmark', nazra: 'bi-eyeglasses', tajweed: 'bi-soundwave', revision: 'bi-arrow-repeat' }

const stepIndex = computed(() => Math.max(0, stages.indexOf(stage.value)))
const canGoBack = computed(() => stage.value !== 'intro')
const canAdvance = computed(() => {
  if (stage.value === 'name') return Boolean(name.value.trim())
  if (stage.value === 'student') return !adding.value
  return true
})
const primaryLabel = computed(() => {
  if (busy.value) return t('beta_setup.saving')
  if (stage.value === 'intro') return t('beta_setup.begin')
  if (stage.value === 'demo_play') return t('beta_setup.finish')
  return t('beta_setup.continue')
})

function stageFromState(step) {
  if (step === 'profile') return 'name'
  if (step === 'focus') return 'focus'
  if (step === 'students') return 'student'
  return 'intro'
}

function expireSession() {
  markTeacherSessionExpiredUi()
  sessionExpired.value = true
}

onMounted(() => {
  window.addEventListener('mutqin:teacher-session-expired', expireSession)
  window.addEventListener('keydown', onEnter)
  focusHeading()
})
onUnmounted(() => {
  window.removeEventListener('mutqin:teacher-session-expired', expireSession)
  window.removeEventListener('keydown', onEnter)
})

watch(stage, () => focusHeading())

async function focusHeading() {
  await nextTick()
  heading.value?.focus()
}

function onEnter(event) {
  if (event.key !== 'Enter' || event.metaKey || event.ctrlKey || event.altKey) return
  if (busy.value || adding.value || stage.value === 'student' || stage.value === 'demo_play') return
  const tag = event.target?.tagName
  if (tag === 'TEXTAREA' || tag === 'BUTTON' || event.target?.isContentEditable) return
  if (stage.value === 'name' && tag === 'INPUT' && event.target?.type === 'text' && !name.value.trim()) return
  event.preventDefault()
  advance()
}

async function run(action) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    await action()
    void recordTeacherActivity('interaction')
  } catch (err) {
    if (err?.response?.status === 401) {
      markTeacherSessionExpiredUi()
      sessionExpired.value = true
    }
    error.value = teacherErrorMessage(err, t)
  } finally {
    busy.value = false
  }
}

function toggleFocus(option) {
  focus.value = focus.value.includes(option)
    ? focus.value.filter(item => item !== option)
    : [...focus.value, option]
}

function advance() {
  if (stage.value === 'intro') {
    return run(async () => {
      const { data } = await http.patch('/teacher/onboarding', { action: 'continue' })
      state.value = data.state
      stage.value = 'name'
    })
  }
  if (stage.value === 'name') {
    stage.value = 'context'
    return
  }
  if (stage.value === 'context') {
    stage.value = 'size'
    return
  }
  if (stage.value === 'size') {
    return run(async () => {
      const { data } = await http.patch('/teacher/onboarding', {
        action: 'continue',
        name: name.value.trim(),
        context: context.value || null,
        classroom_size: classroomSize.value || null,
        environment: ['madrassah', 'academy', 'mosque', 'school'].includes(context.value) ? 'institution' : (context.value ? 'independent' : null),
      })
      state.value = data.state
      stage.value = 'focus'
    })
  }
  if (stage.value === 'focus') {
    return run(async () => {
      const { data } = await http.patch('/teacher/onboarding', {
        action: 'continue',
        name: name.value.trim(),
        context: context.value || null,
        classroom_size: classroomSize.value || null,
        focus: focus.value,
      })
      state.value = data.state
      stage.value = 'student'
    })
  }
  if (stage.value === 'student') {
    stage.value = 'demo_pack'
    return
  }
  if (stage.value === 'demo_pack') {
    stage.value = 'demo_play'
  }
}

function goBack() {
  if (stage.value === 'intro') return
  if (stage.value === 'context') { stage.value = 'name'; return }
  if (stage.value === 'size') { stage.value = 'context'; return }
  if (stage.value === 'demo_pack') { stage.value = 'student'; return }
  if (stage.value === 'demo_play') { stage.value = 'demo_pack'; return }
  if (stage.value === 'name') {
    return run(async () => {
      const { data } = await http.patch('/teacher/onboarding', { action: 'back' })
      state.value = data.state
      stage.value = 'intro'
    })
  }
  if (stage.value === 'student') {
    return run(async () => {
      const { data } = await http.patch('/teacher/onboarding', { action: 'back' })
      state.value = data.state
      stage.value = 'focus'
    })
  }
  if (stage.value === 'focus') {
    return run(async () => {
      const { data } = await http.patch('/teacher/onboarding', { action: 'back' })
      state.value = data.state
      stage.value = data.state.step === 'profile' ? 'size' : 'intro'
    })
  }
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

function addStudent() {
  return run(async () => {
    studentRequestId ||= crypto.randomUUID()
    await http.post('/teacher/onboarding/students', { student_name: studentName.value.trim(), request_id: studentRequestId })
    studentRequestId = null
    studentName.value = ''
    added.value = true
    adding.value = false
    pushAppToast({ kind: 'success', message: t('beta_setup.student_added') })
  }).then(async () => {
    await nextTick()
    if (!adding.value) addButton.value?.focus()
  })
}

</script>

<style scoped>
.beta-setup {
  --beta-rail: min(100% - 48px, 720px);
  min-height: calc(100vh - 88px);
  display: flex;
  flex-direction: column;
  color: var(--text);
  background:
    radial-gradient(ellipse 80% 50% at 50% -10%, color-mix(in srgb, var(--accent) 12%, transparent), transparent 70%),
    var(--bg, var(--surface-soft, #f7f3ec));
}
.beta-setup__chrome { width: var(--beta-rail); margin: 28px auto 0; }
.beta-setup__brand { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 22px; }
.beta-setup__badge { display: inline-flex; align-items: center; gap: 8px; color: var(--accent-strong); border: 1px solid var(--border); background: var(--accent-light); border-radius: 24px; padding: 7px 12px; font-size: .67rem; font-weight: 700; text-transform: uppercase; letter-spacing: .1em; }
.beta-setup__badge > span { width: 6px; height: 6px; background: var(--accent); border-radius: 50%; }
.beta-setup__time { display: flex; align-items: center; gap: 7px; color: var(--text-muted); font-size: .75rem; }
.beta-setup__meter { display: grid; grid-template-columns: repeat(8, 1fr); gap: 6px; }
.beta-setup__meter > span { height: 4px; border-radius: 999px; background: color-mix(in srgb, var(--border) 80%, transparent); transition: background .25s ease, transform .25s ease; }
.beta-setup__meter > .is-done, .beta-setup__meter > .is-current { background: var(--accent); }
.beta-setup__meter > .is-current { transform: scaleY(1.35); }
.beta-setup__meter-label { margin: 10px 0 0; color: var(--text-subtle); font-size: .72rem; font-weight: 600; letter-spacing: .04em; }
.beta-setup__shell { width: var(--beta-rail); margin: 0 auto; flex: 1; display: flex; align-items: flex-start; padding: 28px 0 160px; }
.beta-setup__content { width: 100%; animation: beta-in .35s ease; }
.beta-setup__eyebrow { color: var(--accent-strong); text-transform: uppercase; letter-spacing: .12em; font-size: .69rem; font-weight: 700; margin: 0 0 14px; }
.beta-setup h1 { font-family: var(--font-auth-serif); font-size: clamp(2.1rem, 4vw, 3rem); line-height: 1.15; margin: 0 0 14px; max-width: 16ch; }
.beta-setup h1:focus { outline: none; }
.beta-setup__heading-dot { color: var(--accent); }
.beta-setup__lede { color: var(--text-muted); font-size: .98rem; line-height: 1.75; margin: 0 0 28px; max-width: 42ch; }
.beta-setup__form .form-label, .beta-setup__student-form .form-label, .beta-setup__options legend, .beta-setup__chips legend { font-size: .82rem; font-weight: 650; margin-bottom: 9px; }
.beta-setup .form-control { min-height: 52px; background: var(--surface-strong); border-radius: 14px; font-size: .95rem; }
.beta-setup__hint { color: var(--text-subtle); font-size: .74rem; line-height: 1.7; margin: 9px 0 0; }
.beta-setup__hint i { margin-inline-end: 6px; }
.beta-setup__options { display: grid; gap: 10px; margin: 8px 0 0; border: 0; padding: 0; }
.beta-setup__options legend, .beta-setup__chips legend { float: none; width: 100%; padding: 0; margin: 22px 0 10px; }
.beta-setup__option { width: 100%; display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: 14px; padding: 16px 18px; border: 1px solid var(--border); border-radius: 16px; background: var(--surface-strong); color: var(--text); text-align: start; cursor: pointer; transition: border-color .2s ease, background .2s ease, transform .2s ease; }
.beta-setup__option:hover { border-color: color-mix(in srgb, var(--accent) 55%, var(--border)); }
.beta-setup__option input { position: absolute; opacity: 0; pointer-events: none; }
.beta-setup__option-icon { width: 40px; height: 40px; border-radius: 12px; display: grid; place-items: center; background: var(--accent-light); color: var(--accent-strong); font-size: 1.15rem; }
.beta-setup__option-copy strong { font-size: .92rem; font-weight: 650; }
.beta-setup__option-radio, .beta-setup__option-check { width: 22px; height: 22px; border-radius: 50%; border: 1.5px solid var(--border); display: grid; place-items: center; color: transparent; }
.beta-setup__option-check { border-radius: 8px; }
.beta-setup .is-selected { border-color: var(--accent); background: var(--accent-light); }
.beta-setup .is-selected .beta-setup__option-radio { border-color: var(--accent); background: radial-gradient(circle at center, var(--accent) 45%, transparent 48%); }
.beta-setup .is-selected .beta-setup__option-check { border-color: var(--accent); background: var(--accent); color: #fff; }
.beta-setup__chips { display: flex; flex-wrap: wrap; gap: 10px; border: 0; padding: 0; margin: 0; }
.beta-setup__chip { min-height: 44px; padding: 10px 16px; border: 1px solid var(--border); border-radius: 999px; background: var(--surface-strong); cursor: pointer; font-size: .84rem; font-weight: 600; }
.beta-setup__chip input { position: absolute; opacity: 0; pointer-events: none; }
.beta-setup__paths { display: grid; gap: 12px; }
.beta-setup__path { position: relative; width: 100%; display: grid; grid-template-columns: auto 1fr; grid-template-rows: auto auto; column-gap: 14px; row-gap: 4px; align-items: center; padding: 20px 18px; border: 1px solid var(--border); border-radius: 18px; text-align: start; background: var(--surface-strong); color: var(--text); transition: border-color .2s ease, transform .2s ease; }
.beta-setup__path:hover:not(:disabled) { border-color: var(--accent); transform: translateY(-1px); }
.beta-setup__path--featured { border-color: color-mix(in srgb, var(--accent) 45%, var(--border)); background: linear-gradient(180deg, color-mix(in srgb, var(--accent-light) 80%, var(--surface-strong)), var(--surface-strong)); }
.beta-setup__path-badge { position: absolute; top: 12px; inset-inline-end: 12px; font-size: .65rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--accent-strong); background: var(--accent-light); border-radius: 999px; padding: 4px 8px; }
.beta-setup__path-icon { grid-row: 1 / span 2; width: 44px; height: 44px; border-radius: 14px; display: grid; place-items: center; background: var(--accent-light); color: var(--accent-strong); font-size: 1.25rem; }
.beta-setup__path strong { font-size: .95rem; font-weight: 650; }
.beta-setup__path small { color: var(--text-muted); font-size: .78rem; line-height: 1.55; }
.beta-setup__student-form { padding: 20px; background: var(--surface); border: 1px solid var(--border); border-radius: 16px; }
.beta-setup__student-actions { display: flex; gap: 10px; margin-top: 16px; }
.beta-setup__path--solo { max-width: 100%; }
.beta-setup__demo-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
.beta-setup__demo-list li { display: flex; align-items: flex-start; gap: 10px; padding: 14px 16px; border: 1px solid var(--border); border-radius: 14px; background: var(--surface-strong); font-size: .86rem; line-height: 1.55; }
.beta-setup__demo-list i { color: var(--accent-strong); font-size: 1rem; margin-top: 2px; }
.beta-setup__demo-note { display: flex; align-items: flex-start; gap: 12px; margin-top: 8px; padding: 18px; border-radius: 16px; background: color-mix(in srgb, var(--accent) 8%, var(--surface-strong)); border: 1px solid color-mix(in srgb, var(--accent) 25%, var(--border)); }
.beta-setup__demo-note i { color: var(--accent-strong); font-size: 1.2rem; }
.beta-setup__demo-note p { margin: 0; color: var(--text-muted); font-size: .84rem; line-height: 1.7; }
.beta-setup__success { display: flex; align-items: flex-start; gap: 12px; background: var(--success-soft); border: 1px solid color-mix(in srgb, var(--success) 35%, transparent); border-radius: 14px; padding: 16px; margin-bottom: 18px; font-size: .82rem; }
.beta-setup__success i { color: var(--success); font-size: 1.15rem; }
.beta-setup__success p { margin: 4px 0 0; font-size: .76rem; line-height: 1.6; }
.beta-setup__error { color: var(--danger-strong); border-inline-start: 3px solid var(--danger); padding-inline-start: 12px; font-size: .85rem; margin-top: 18px; }
.beta-setup__journey { margin: 8px 0 28px; }
.beta-setup__beta-note { display: flex; align-items: flex-start; gap: 12px; border-top: 1px solid var(--border); padding-top: 22px; margin-top: 8px; }
.beta-setup__beta-note > i { color: var(--accent); font-size: 1.2rem; }
.beta-setup__beta-note strong { font-size: .8rem; }
.beta-setup__beta-note p { color: var(--text-muted); font-size: .76rem; line-height: 1.7; margin: 6px 0 0; }
.beta-setup__dock { position: sticky; bottom: 0; z-index: 5; display: flex; align-items: center; justify-content: space-between; gap: 16px; width: min(100%, 840px); margin: 0 auto; padding: 16px 24px calc(16px + env(safe-area-inset-bottom)); background: color-mix(in srgb, var(--surface-strong) 92%, transparent); border-top: 1px solid var(--border); backdrop-filter: blur(10px); }
.beta-setup__dock-actions { display: flex; align-items: center; gap: 8px; }
.beta-setup__back { display: inline-flex; align-items: center; gap: 6px; min-height: 46px; padding: 0 14px; border: 0; border-radius: 12px; background: color-mix(in srgb, var(--border) 35%, transparent); color: var(--text); font: inherit; font-size: .84rem; font-weight: 600; }
.beta-setup__dock-spacer { width: 88px; }
.beta-setup .btn { min-height: 46px; font-size: .84rem; border-radius: 12px; }
.beta-setup .btn-primary { display: inline-flex; justify-content: center; align-items: center; gap: 10px; padding: 12px 22px; }
.beta-setup__continue { min-width: 148px; }
.beta-setup__enter { font: inherit; font-size: .72rem; opacity: .75; border: 1px solid color-mix(in srgb, #fff 35%, transparent); border-radius: 6px; padding: 1px 5px; }
.beta-setup .btn-link { color: var(--text-muted); text-decoration: underline; text-underline-offset: 4px; }
.beta-setup__footer { display: flex; align-items: center; justify-content: center; gap: 8px; font-size: .72rem; color: var(--text-subtle); margin: 8px 0 20px; text-align: center; }
.beta-setup :focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
.beta-setup button:disabled { opacity: .6; cursor: not-allowed; }
[dir="rtl"] .beta-setup .bi-arrow-right, [dir="rtl"] .beta-setup .bi-chevron-right { transform: scaleX(-1); }
[dir="rtl"] .beta-setup .bi-chevron-left { transform: scaleX(-1); }
@keyframes beta-in {
  from { opacity: 0; transform: translateY(10px); }
  to { opacity: 1; transform: translateY(0); }
}
@media (max-width: 720px) {
  .beta-setup { --beta-rail: calc(100% - 32px); }
  .beta-setup__chrome { margin-top: 18px; }
  .beta-setup__shell { padding-top: 20px; padding-bottom: 132px; }
  .beta-setup__dock { width: 100%; padding-inline: 16px; }
  .beta-setup__dock-spacer { display: none; }
  .beta-setup h1 { max-width: none; }
}
</style>
