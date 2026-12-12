<template>
  <section class="beta-journey" aria-labelledby="beta-journey-title">
    <div class="beta-journey__intro">
      <span class="beta-journey__emblem" aria-hidden="true"><i class="bi bi-book"></i></span>
      <p class="beta-journey__eyebrow">{{ t('beta_setup.journey.kicker') }}</p>
      <h2 id="beta-journey-title">{{ t('beta_setup.journey.title') }}</h2>
      <p>{{ t('beta_setup.journey.intro') }}</p>
    </div>
    <div class="beta-journey__tabs" role="tablist" :aria-label="t('beta_setup.journey.kicker')">
      <button v-for="(item, index) in stages" :id="`journey-tab-${item}`" :key="item" :ref="el => tabs[index] = el" type="button" role="tab" :aria-selected="stage === item" :aria-controls="`journey-panel-${item}`" :tabindex="stage === item ? 0 : -1" @click="stage = item" @keydown="navigate($event, index)">
        <span aria-hidden="true">{{ index + 1 }}</span>{{ t(`beta_setup.journey.${item}.label`) }}
      </button>
    </div>
    <div :id="`journey-panel-${stage}`" class="beta-journey__panel" role="tabpanel" :aria-labelledby="`journey-tab-${stage}`" tabindex="0">
      <div class="beta-journey__example">
        <div class="beta-journey__example-top"><span>{{ t('beta_setup.journey.example') }}</span><i class="bi" :class="icons[stage]" aria-hidden="true"></i></div>
        <div class="beta-journey__student"><span class="beta-journey__avatar" aria-hidden="true">{{ t('beta_setup.journey.initial') }}</span><div><strong>{{ t('beta_setup.journey.student') }}</strong><small>{{ t('beta_setup.journey.passage') }}</small></div></div>
        <template v-if="stage === 'assign'">
          <div class="beta-journey__detail"><span>{{ t('beta_setup.journey.focus') }}</span><strong>{{ t('beta_setup.journey.revision') }}</strong></div>
          <div class="beta-journey__detail"><span>{{ t('beta_setup.journey.practice') }}</span><strong>{{ t('beta_setup.journey.attempt') }}</strong></div>
          <div class="beta-journey__status"><i class="bi bi-check2-circle" aria-hidden="true"></i>{{ t('beta_setup.journey.clear_goal') }}</div>
        </template>
        <template v-else-if="stage === 'review'">
          <div class="beta-journey__audio" aria-hidden="true"><i class="bi bi-play-circle"></i><span v-for="(height, index) in waveform" :key="index" :style="{ height: `${height}px` }"></span><i class="bi bi-volume-up"></i></div>
          <div class="beta-journey__status"><i class="bi bi-headphones" aria-hidden="true"></i>{{ t('beta_setup.journey.listen') }}</div>
        </template>
        <template v-else>
          <div class="beta-journey__message">{{ t('beta_setup.journey.message') }}</div>
          <div class="beta-journey__status"><i class="bi bi-calendar-check" aria-hidden="true"></i>{{ t('beta_setup.journey.next_lesson') }}</div>
        </template>
      </div>
      <h3>{{ t(`beta_setup.journey.${stage}.title`) }}</h3>
      <p>{{ t(`beta_setup.journey.${stage}.body`) }}</p>
    </div>
    <p class="beta-journey__note"><i class="bi bi-person-check" aria-hidden="true"></i>{{ t('beta_setup.journey.teacher_led') }}</p>
  </section>
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
const { t } = useI18n()
const stages = ['assign', 'review', 'guide']
const stage = ref('assign')
const tabs = []
const icons = { assign: 'bi-journal-plus', review: 'bi-mic', guide: 'bi-chat-left-text' }
const waveform = [10, 18, 26, 14, 32, 22, 38, 28, 16, 30, 40, 24, 14, 32, 22, 12, 26, 18]
function navigate(event, index) {
  const rtl = document.documentElement.dir === 'rtl'
  let next
  if (event.key === 'ArrowRight') next = (index + (rtl ? 2 : 1)) % 3
  if (event.key === 'ArrowLeft') next = (index + (rtl ? 1 : 2)) % 3
  if (event.key === 'Home') next = 0
  if (event.key === 'End') next = 2
  if (next === undefined) return
  event.preventDefault()
  stage.value = stages[next]
  tabs[next]?.focus()
}
</script>

<style scoped>
.beta-journey { background: color-mix(in srgb, var(--success) 5%, var(--surface)); border: 1px solid color-mix(in srgb, var(--success) 20%, var(--border)); border-radius: 24px; overflow: hidden; color: var(--text); }
.beta-journey__intro { padding: 28px 28px 20px; }
.beta-journey__emblem { display: grid; place-items: center; width: 44px; height: 44px; border: 1px solid color-mix(in srgb, var(--success) 25%, transparent); border-radius: 14px; color: var(--success); font-size: 1.4rem; margin-bottom: 20px; }
.beta-journey__eyebrow { font-size: .68rem; text-transform: uppercase; letter-spacing: .13em; font-weight: 700; color: var(--success); margin-bottom: 10px; }
.beta-journey h2 { font-family: var(--font-auth-serif); font-size: 1.9rem; line-height: 1.25; max-width: 18ch; margin: 0 0 12px; }
.beta-journey__intro > p:last-child, .beta-journey__panel > p { font-size: .85rem; line-height: 1.7; color: var(--text-muted); margin: 0; }
.beta-journey__tabs { display: flex; gap: 4px; padding: 0 22px; border-bottom: 1px solid var(--border); }
.beta-journey__tabs button { flex: 1; padding: 13px 2px; border: 0; border-bottom: 2px solid transparent; background: transparent; color: var(--text-muted); font: inherit; font-size: .78rem; font-weight: 600; display: flex; align-items: center; justify-content: center; gap: 6px; }
.beta-journey__tabs button[aria-selected=true] { color: var(--success); border-bottom-color: var(--success); }
.beta-journey__tabs button span { border: 1px solid currentColor; border-radius: 50%; width: 20px; height: 20px; display: inline-grid; place-items: center; font-size: .65rem; flex-shrink: 0; }
.beta-journey__panel { padding: 22px 28px; }
.beta-journey__example { background: var(--surface-strong); border: 1px solid var(--border); border-radius: 14px; padding: 18px; box-shadow: var(--shadow-sm); min-height: 226px; margin-bottom: 24px; }
.beta-journey__example-top { display: flex; justify-content: space-between; font-size: .68rem; color: var(--text-muted); margin-bottom: 18px; }
.beta-journey__example-top > span { text-transform: uppercase; letter-spacing: .07em; }
.beta-journey__student { display: flex; align-items: center; gap: 10px; margin-bottom: 18px; }
.beta-journey__avatar { width: 36px; height: 36px; display: grid; place-items: center; border-radius: 50%; background: var(--accent-light); color: var(--accent-strong); font-size: .85rem; }
.beta-journey__student strong { display: block; font-size: .85rem; }
.beta-journey__student small { display: block; font-size: .73rem; color: var(--text-muted); margin-top: 3px; }
.beta-journey__detail { display: flex; justify-content: space-between; gap: 10px; font-size: .73rem; padding: 5px 0; color: var(--text-muted); }
.beta-journey__detail strong { font-weight: 600; color: var(--text); }
.beta-journey__status { display: flex; align-items: center; gap: 7px; font-size: .72rem; color: var(--success); border-top: 1px solid var(--border); margin-top: 12px; padding-top: 12px; }
.beta-journey__audio { display: flex; align-items: center; justify-content: center; gap: 4px; height: 58px; color: var(--accent); }
.beta-journey__audio span { width: 4px; border-radius: 3px; background: currentColor; opacity: .6; }
.beta-journey__audio i { font-size: 1.3rem; margin-inline: 5px; }
.beta-journey__message { background: var(--surface-soft); border-radius: 10px 10px 10px 0; padding: 12px; font-size: .77rem; line-height: 1.6; }
.beta-journey h3 { font-size: 1rem; margin: 0 0 8px; font-weight: 650; }
.beta-journey__note { display: flex; gap: 9px; align-items: flex-start; margin: 0; padding: 16px 28px; border-top: 1px solid var(--border); color: var(--text-muted); font-size: .73rem; line-height: 1.6; }
.beta-journey__note i { color: var(--success); font-size: 1rem; }
.beta-journey :focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
@media (max-width: 480px) { .beta-journey__intro, .beta-journey__panel { padding: 22px; } .beta-journey__note { padding: 16px 22px; } }
</style>
