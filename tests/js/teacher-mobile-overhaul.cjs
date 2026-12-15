/* Browser QA uses only a disposable local database. No external accounts or services. */
const assert = require('node:assert/strict')
const { chromium } = require('playwright')
const fs = require('node:fs')
const base = process.env.MUTQIN_MOBILE_QA_BASE || 'http://127.0.0.1:8125'
const widths = [320, 360, 375, 390, 393, 412, 430, 480, 768, 1024, 1440]
const shots = '/tmp/mutqin-mobile-overhaul'
async function main() {
  assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname))
  fs.mkdirSync(shots, { recursive: true })
  const browser = await chromium.launch({ headless: true, args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] })
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, permissions: ['microphone'] })
  const page = await context.newPage()
  const errors = []
  page.on('pageerror', err => errors.push(err.message))
  page.on('console', msg => { if (msg.type() === 'warning' && msg.text().includes('[Vue warn]')) errors.push(msg.text()) })
  async function settle() {
    await page.waitForLoadState('networkidle')
    for (const name of ['Got it', 'Dismiss guidance']) {
      const tip = page.getByRole('button', { name, exact: true })
      if (await tip.isVisible()) { await tip.click(); await page.locator('.beta-tip').waitFor({ state: 'detached' }); break }
    }
  }
  async function layout(name) {
    for (const width of widths) {
      await page.setViewportSize({ width, height: width === 768 ? 500 : 844 })
      for (const theme of ['light', 'dark']) {
        await page.evaluate(theme => { document.documentElement.dataset.theme = theme }, theme)
        await page.waitForTimeout(80)
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)
        assert.ok(overflow <= 1, `${name} ${width} ${theme}: overflow ${overflow}`)
        const dialog = page.locator('.teacher-dialog:visible').last()
        if (await dialog.count()) {
          const rect = await dialog.locator('.modal-content').boundingBox()
          assert.ok(rect.x >= -1 && rect.x + rect.width <= width + 1 && rect.y >= -1 && rect.y + rect.height <= (width === 768 ? 500 : 844) + 1, `${name} ${width}: contained dialog ${JSON.stringify(rect)}`)
          assert.equal(await page.locator('.teacher-nav-shell--mobile').isVisible(), false, `${name}: focused workflow hides navigation`)
        }
        if ([320,390,1440].includes(width)) await page.screenshot({ path: `${shots}/${name}-${width}-${theme}.png` })
      }
    }
    console.log(`PASS layout: ${name} (${widths.length} widths, light/dark)`)
  }
  try {
    await page.goto(`${base}/login`)
    await page.locator('[name=email]').fill('qa.desktop@school.test')
    await page.locator('[name=password]').fill('Beta-qa-password-123')
    await page.locator('form button[type=submit]:visible').first().click()
    await page.waitForURL('**/teacher')
    await settle()
    await layout('home')
    for (const view of ['students', 'assignments', 'plans', 'attendance', 'messages', 'reviews', 'settings']) {
      await page.goto(`${base}/teacher?view=${view}`)
      await settle()
      await layout(view)
    }
    await page.setViewportSize({ width: 390, height: 844 })
    await page.goto(`${base}/teacher?view=students`)
    await settle()
    await page.getByRole('button', { name: 'Add student', exact: true }).click()
    await layout('add-student')
    await page.setViewportSize({ width: 390, height: 844 })
    const stamp = Date.now()
    const firstName = `عبد الرحمن محمد الطالب ذو الاسم الطويل — Long Student Name ${stamp}`
    const secondName = `Bulk QA student ${stamp}`
    const add = page.locator('.teacher-add-student')
    await add.locator('input').first().fill(firstName)
    await add.locator('input[type=email]').fill(`qa.mobile.overhaul.${stamp}@school.test`)
    await add.getByRole('button', { name: 'Add student', exact: true }).dblclick()
    await add.waitFor({ state: 'detached' })
    await settle()
    await page.getByRole('button', { name: 'Add student', exact: true }).click()
    await add.locator('input').first().fill(secondName)
    await add.locator('input[type=email]').fill(`qa.mobile.bulk.${stamp}@school.test`)
    await add.getByRole('button', { name: 'Add student', exact: true }).click()
    await add.waitFor({ state: 'detached' })
    await settle()
    const roster = await page.evaluate(async () => (await (await fetch('/api/teacher/students?per_page=50')).json()).data)
    assert.ok(roster.length >= 2)
    const student = roster.find(row => row.email === `qa.mobile.overhaul.${stamp}@school.test`)
    assert.ok(student)
    assert.equal(roster.filter(row => row.email === student.email).length, 1)
    await layout('long-students')
    await page.goto(`${base}/teacher?view=student&student=${student.id}`)
    await settle()
    await layout('student-profile')
    await page.setViewportSize({ width: 390, height: 844 })
    await page.goto(`${base}/teacher?view=messages`)
    await settle()
    await page.getByRole('button', { name: student.name, exact: true }).click()
    await settle()
    await page.locator('.teacher-messages-desk--focused').waitFor()
    assert.equal(await page.locator('.teacher-nav-shell--mobile').isVisible(), false)
    const composer = page.locator('#teacher-direct-reply')
    await composer.fill('رسالة تجربة محلية — Mobile classroom message')
    await page.getByRole('button', { name: 'Send message', exact: true }).click()
    await composer.waitFor()
    await page.waitForFunction(() => document.querySelector('#teacher-direct-reply')?.value === '')
    for (const height of [844, 400, 320]) {
      await page.setViewportSize({ width: 390, height })
      await composer.focus()
      await page.waitForTimeout(150)
      const box = await page.locator('.teacher-direct-thread__send').boundingBox()
      assert.ok(box && box.y >= 0 && box.y + box.height <= height + 1, `Composer stays above keyboard: ${height}, ${JSON.stringify(box)}`)
      await page.screenshot({ path: `${shots}/conversation-${height}.png` })
    }
    await page.setViewportSize({ width: 390, height: 844 })
    await page.locator('.teacher-messages-desk__back').click()
    assert.equal(await page.locator('.teacher-nav-shell--mobile').isVisible(), true)
    await page.goto(`${base}/teacher?view=assignments`)
    await settle()
    await page.locator('.teacher-task-add').click()
    await layout('assign-homework')
    await page.setViewportSize({ width: 390, height: 844 })
    const form = page.locator('.teacher-task-dialog')
    const surah = form.locator('.teacher-surah-select input')
    await surah.tap()
    const options = form.locator('.teacher-surah-select__options')
    const box = await options.boundingBox()
    const touch = await context.newCDPSession(page)
    const point = { x: box.x + box.width / 2, y: box.y + Math.min(box.height - 10, 150) }
    await touch.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [point] })
    for (let distance = 20; distance <= 100; distance += 20) {
      await touch.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: point.x, y: point.y - distance }] })
    }
    await touch.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] })
    assert.ok(await options.isVisible(), 'Touch scrolling must not choose a surah')
    await touch.detach()
    await surah.fill('An-Nas')
    await options.getByRole('option', { name: '114. An-Nas', exact: true }).tap()
    assert.equal(await surah.inputValue(), '114. An-Nas')
    assert.equal(await options.count(), 0)
    console.log('PASS touch scrolling and surah selection')
    async function pickStudent(name) {
      const field = form.locator('.teacher-task-modal__student-picker input').first()
      await field.fill(name)
      await form.locator('.teacher-task-modal__student-options li').filter({ hasText: name }).first().click()
    }
    const submit = form.locator('button[type=submit]')
    await pickStudent(firstName)
    assert.equal(await submit.isEnabled(), true)
    const created = []
    const collect = response => {
      if (response.url().endsWith('/api/teacher/assignments') && response.request().method() === 'POST') created.push(response)
    }
    page.on('response', collect)
    await submit.click()
    await form.waitFor({ state: 'detached' })
    await settle()
    await page.locator('.teacher-task-add').click()
    await page.locator('.teacher-task-dialog').waitFor()
    const form2 = page.locator('.teacher-task-dialog')
    await form2.locator('.teacher-surah-select input').fill('An-Nas')
    await form2.locator('.teacher-surah-select__options').getByRole('option', { name: '114. An-Nas', exact: true }).tap()
    await form2.locator('.teacher-task-modal__student-picker input').first().fill(secondName)
    await form2.locator('.teacher-task-modal__student-options li').filter({ hasText: secondName }).first().click()
    await form2.locator('button[type=submit]').click()
    await form2.waitFor({ state: 'detached' })
    await settle()
    page.off('response', collect)
    assert.equal(created.length, 2, 'Create one An-Nas task per student via the task sheet')
    assert.ok(created.every(result => result.ok()))
    assert.equal(new Set(created.map(result => result.request().postDataJSON().student_id)).size, 2)
    fs.writeFileSync('/tmp/mutqin-mobile-qa-meta.json', JSON.stringify({ primaryStudentId: student.id, stamp }))
    console.log('PASS: student creation, duplicate prevention, profile, messaging, keyboard resize, per-student assignment')
    for (const url of ['/memorisation', '/parent', '/api/me/progress']) assert.equal((await page.request.get(`${base}${url}`)).status(), 404)
    assert.deepEqual(errors, [])
    console.log('PASS: private beta role isolation; no uncaught browser/Vue errors')
  } catch (error) {
    await page.screenshot({ path: `${shots}/failure.png` }).catch(() => {})
    console.log('FAIL URL', page.url())
    console.log('BROWSER ERRORS', errors)
    throw error
  } finally { await browser.close() }
}
main().catch(err => { console.error(err); process.exitCode = 1 })
