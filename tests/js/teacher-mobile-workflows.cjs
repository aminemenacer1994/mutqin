/* Exercise existing teacher controls with synthetic local data and a fake microphone. */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const { chromium } = require('playwright')
const base = process.env.MUTQIN_MOBILE_QA_BASE || 'http://127.0.0.1:8135'
assert.ok(['localhost', '127.0.0.1'].includes(new URL(base).hostname))
const out = '/tmp/mutqin-teacher-mobile-workflows'
async function main() {
  fs.mkdirSync(out, { recursive: true })
  const browser = await chromium.launch({ headless: true, args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] })
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, permissions: ['microphone'] })
  const page = await context.newPage()
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  async function goto(route) {
    await page.setViewportSize({ width: 390, height: 844 })
    await page.goto(`${base}${route}`)
    await page.waitForLoadState('networkidle')
    for (const name of ['Got it', 'Dismiss guidance']) {
      const tip = page.getByRole('button', { name, exact: true })
      if (await tip.isVisible()) await tip.click()
    }
  }
  async function layout(name) {
    for (const width of [320, 375, 390, 414, 430]) {
      await page.setViewportSize({ width, height: 844 })
      for (const theme of ['light', 'dark']) {
        await page.evaluate(theme => { document.documentElement.dataset.theme = theme }, theme)
        await page.waitForTimeout(50)
        const geometry = await page.evaluate(() => {
          const dialog = [...document.querySelectorAll('.teacher-dialog')].at(-1)
          const root = dialog?.querySelector('.modal-content') || document.querySelector('[data-platform-shell="teacher"]')
          const b = root.getBoundingClientRect()
          return { left: b.left, right: b.right, top: b.top, bottom: b.bottom, overflow: document.documentElement.scrollWidth - innerWidth, innerOverflow: root.scrollWidth - root.clientWidth }
        })
        assert.ok(geometry.left >= -1 && geometry.right <= width + 1 && geometry.overflow <= 1 && geometry.innerOverflow <= 1, `${name}: ${JSON.stringify(geometry)}`)
        if (await page.locator('.teacher-dialog').count()) assert.ok(geometry.top >= -1 && geometry.bottom <= 845, `${name}: dialog fits`)
        if (width === 320) await page.screenshot({ path: `${out}/${name}-${theme}.png` })
      }
    }
    await page.setViewportSize({ width: 390, height: 844 })
    console.log(`PASS layout: ${name}`)
  }
  async function close() {
    await page.locator('.teacher-dialog').last().locator('.modal-header .btn-close').click()
  }
  async function checkReview() {
    const roster = await page.evaluate(async () => (await (await fetch('/api/teacher/students?per_page=50')).json()).data)
    const reciter = roster.find(student => student.ai_attempts > 0)
    assert.ok(reciter, 'A synthetic student with recitation history is required')
    await goto(`/teacher?view=student&student=${reciter.id}&section=recitations`)
    await page.locator('.teacher-records__review:visible').first().click()
    await page.locator('.teacher-playback__layout').waitFor()
    await layout('recitation-assessment')
    await close()
  }
  try {
    await page.goto(`${base}/login`)
    await page.locator('[name=email]').fill('qa.desktop@school.test')
    await page.locator('[name=password]').fill('Beta-qa-password-123')
    await page.locator('form button[type=submit]:visible').first().click()
    await page.waitForURL('**/teacher')
    if (process.argv.includes('--review-only')) {
      await checkReview()
      assert.deepEqual(errors, [])
      return
    }
    await goto('/teacher?view=assignments')
    await page.locator('.teacher-task-add').click()
    const form = page.locator('.teacher-task-dialog')
    const optional = form.locator('.teacher-task-form__optional')
    assert.equal(await optional.getAttribute('open'), null)
    await optional.locator('summary').click()
    await form.locator('textarea').fill('Read slowly — اقرأ بتأن')
    await page.evaluate(() => {
      const get = navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices)
      navigator.mediaDevices.getUserMedia = async constraints => {
        const stream = await get(constraints)
        window.__qaStream = stream
        return stream
      }
    })
    await form.locator('.teacher-voice-note__start').click()
    await form.locator('.teacher-voice-note__stop').waitFor()
    await optional.locator('summary').click()
    await page.waitForTimeout(100)
    assert.equal(await optional.getAttribute('open'), '', 'Recording remains visible')
    await page.waitForTimeout(1200)
    await form.locator('.teacher-voice-note__stop').click()
    await form.locator('.teacher-voice-note.is-recorded').waitFor()
    await page.waitForFunction(() => window.__qaStream.getTracks().every(track => track.readyState === 'ended'))
    const player = form.locator('.teacher-audio-feedback-player')
    await player.locator('audio').evaluate(audio => audio.readyState >= 1 || new Promise(resolve => audio.addEventListener('loadedmetadata', resolve, { once: true })))
    await player.locator('.teacher-audio-feedback-player__play').click()
    await page.waitForFunction(() => [...document.querySelectorAll('.teacher-task-dialog audio')].some(audio => audio.currentTime > 0))
    const speed = player.locator('.teacher-audio-feedback-player__speed')
    if (await speed.isVisible()) {
      await speed.click()
      assert.equal(await player.locator('audio').evaluate(audio => audio.playbackRate), 1.25)
    }
    await layout('recorded-instruction')
    await close()
    await form.getByRole('button', { name: 'Keep editing', exact: true }).click()
    assert.equal(await form.locator('textarea').inputValue(), 'Read slowly — اقرأ بتأن')
    await close()
    await form.getByRole('button', { name: 'Discard changes', exact: true }).click()
    await form.waitFor({ state: 'detached' })
    console.log('PASS recording, playback, stopped microphone and dirty-form recovery')

    await goto('/teacher?view=assignments')
    for (const status of ['To do', 'Submitted', 'Done']) {
      await page.locator('.teacher-homework-stat').filter({ hasText: status }).click()
      await page.locator('.teacher-task-row__open').first().click()
      await layout(`assignment-${status.toLowerCase().replace(' ', '-')}`)
      await close()
    }
    await goto('/teacher?view=attendance')
    await page.locator('.teacher-attendance__planner-actions .teacher-attendance__icon-btn').click()
    await layout('attendance-date')
    await page.locator('.teacher-dialog input[type=date]').fill('2026-12-17')
    await page.locator('.teacher-dialog').waitFor({ state: 'detached' })
    await page.locator('.teacher-attendance__note-toggle').first().click()
    await layout('attendance-note')
    await close()
    await page.locator('.teacher-attendance__page-actions .btn').click()
    await layout('attendance-schedule')
    await close()

    await goto('/teacher?view=plans')
    await page.locator('.teacher-plan-toolbar select').first().selectOption({ index: 1 })
    await page.locator('[data-tour=teacher-create-plan]').click()
    await layout('plan-goal')
    const activities = page.getByRole('button', { name: /2\. Activities/ })
    if (await activities.isVisible()) { await activities.click(); await layout('plan-activities') }
    await close()
    const discard = page.getByRole('button', { name: 'Discard changes', exact: true })
    if (await discard.isVisible()) await discard.click()

    await checkReview()
    await goto('/teacher?view=settings')
    const tabs = page.locator('.teacher-account-page [role=tab]')
    for (let index = 0; index < await tabs.count(); index++) {
      await tabs.nth(index).click()
      await layout(`account-${index}`)
    }
    assert.deepEqual(errors, [])
    console.log('PASS nested forms and dialogs; no browser runtime errors')
  } catch (error) {
    await page.screenshot({ path: `${out}/failure.png` })
    throw error
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
