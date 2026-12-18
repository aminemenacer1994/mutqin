/* Mutations are allowed only in the separate disposable functional classroom. */
const assert = require('node:assert/strict')
const { chromium } = require('playwright')
const base = process.env.MUTQIN_MOBILE_FUNCTIONAL_BASE || 'http://127.0.0.1:8137'
assert.ok(['localhost', '127.0.0.1'].includes(new URL(base).hostname))
async function main() {
  const browser = await chromium.launch({ headless: true })
  const page = await browser.newPage({ viewport: { width: 390, height: 844 } })
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  async function goto(route) {
    await page.goto(`${base}${route}`)
    await page.waitForLoadState('networkidle')
    for (const name of ['Got it', 'Dismiss guidance']) {
      const tip = page.getByRole('button', { name, exact: true })
      if (await tip.isVisible()) await tip.click()
    }
  }
  try {
    await page.goto(`${base}/login`)
    await page.locator('[name=email]').fill('qa.desktop@school.test')
    await page.locator('[name=password]').fill('Beta-qa-password-123')
    await page.locator('form button[type=submit]:visible').first().click()
    await page.waitForURL('**/teacher')
    const roster = await page.evaluate(async () => (await (await fetch('/api/teacher/students?per_page=50')).json()).data)
    const students = roster.slice(0, 2)
    assert.equal(students.length, 2)
    await goto('/teacher?view=messages')
    await page.getByRole('button', { name: students[0].name, exact: true }).click()
    const composer = page.locator('#teacher-direct-reply')
    await composer.fill('Local mobile QA — رسالة تجربة محلية')
    await page.getByRole('button', { name: 'Send message', exact: true }).click()
    await page.waitForFunction(() => document.querySelector('#teacher-direct-reply')?.value === '')
    for (const height of [844, 400, 320]) {
      await page.setViewportSize({ width: 390, height })
      await composer.focus()
      await page.waitForTimeout(100)
      const b = await page.locator('.teacher-direct-thread__send').boundingBox()
      assert.ok(b.y >= 0 && b.y + b.height <= height + 1)
    }
    await page.setViewportSize({ width: 390, height: 844 })
    await page.locator('.teacher-messages-desk__back').click()
    assert.ok(await page.locator('.teacher-nav-shell--mobile').isVisible())
    console.log('PASS actual message send, short viewport composer and back navigation')

    await goto('/teacher?view=assignments')
    for (const student of students) {
      await page.locator('.teacher-task-add').click()
      const form = page.locator('.teacher-task-dialog')
      await form.locator('.teacher-task-modal__student-picker input').fill(student.name)
      await form.locator('.teacher-task-modal__student-options li').filter({ hasText: student.name }).first().click()
      await form.locator('.teacher-surah-select input').fill('An-Nas')
      await form.getByRole('option', { name: '114. An-Nas', exact: true }).click()
      await form.locator('input[id$="-to"]').fill('2')
      await form.locator('.teacher-task-form__optional > summary').click()
      await form.locator('textarea').fill('Read slowly — اقرأ بتأن')
      const response = page.waitForResponse(r => r.url().endsWith('/api/teacher/assignments') && r.request().method() === 'POST')
      await form.locator('.modal-footer button[type=submit]').click()
      const saved = await response
      assert.ok(saved.ok(), await saved.text())
      assert.equal(String(saved.request().postDataJSON().student_id), String(student.id))
      await form.waitFor({ state: 'detached' })
    }
    await page.reload()
    await page.waitForLoadState('networkidle')
    for (const student of students) assert.ok(await page.locator('.teacher-homework-card').filter({ hasText: student.name }).filter({ hasText: 'An-Nas' }).count())
    console.log('PASS actual assignments, optional instructions and reload persistence')

    await goto('/teacher?view=attendance')
    let row = page.locator('.teacher-attendance__roster-row').first()
    const present = row.locator('.teacher-attendance__segmented button').first()
    const index = await present.getAttribute('aria-pressed') === 'true' ? 1 : 0
    await row.locator('.teacher-attendance__segmented button').nth(index).click()
    await page.waitForLoadState('networkidle')
    await page.reload()
    await page.waitForLoadState('networkidle')
    row = page.locator('.teacher-attendance__roster-row').first()
    assert.equal(await row.locator('.teacher-attendance__segmented button').nth(index).getAttribute('aria-pressed'), 'true')
    console.log('PASS actual attendance save and reload persistence')

    await goto('/teacher?view=plans')
    await page.locator('.teacher-plan-toolbar select').selectOption(String(students[0].id))
    await page.locator('[data-tour=teacher-create-plan]').click()
    const plan = page.locator('.teacher-dialog')
    await plan.locator('input[type=text]').first().fill(`Mobile QA plan ${Date.now()}`)
    await plan.getByRole('button', { name: 'Save draft', exact: true }).click()
    await plan.waitFor({ state: 'detached' })
    console.log('PASS actual learning-plan draft save')
    assert.deepEqual(errors, [])
  } catch (error) {
    await page.screenshot({ path: '/tmp/mutqin-teacher-mobile-save-failure.png' })
    throw error
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
