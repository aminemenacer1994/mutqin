/* Local browser gate. Uses demo credentials; never sends learning evidence or messages.
 * Run after a build. Evidence is deliberately gitignored under scratch/.
 */
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const base = process.env.MUTQIN_QA_BASE || 'http://localhost:8000'
const output = path.resolve('scratch/student-redesign/verified')
const widths = [320, 375, 390, 430, 768, 1024, 1440, 1920]
const panes = ['home', 'learning', 'progress', 'messages', 'settings']
const report = { cases: [], errors: [], checks: [], failures: [] }
const check = (condition, label) => { (condition ? report.checks : report.failures).push(label) }
async function main() {
  fs.mkdirSync(output, { recursive: true })
  const browser = await chromium.launch()
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' })
  page.on('pageerror', e => report.errors.push(e.message))
  // Changing locale in the browser should not change the demo account's saved preference.
  await page.route('**/api/profile/locale', r => r.fulfill({ json: { success: true } }))
  try {
    await page.goto(`${base}/login`)
    await page.locator('input[type=email]').fill(process.env.MUTQIN_QA_STUDENT_EMAIL || 'org.demo.halaqa.student1@example.com')
    await page.locator('input[type=password]').fill(process.env.MUTQIN_QA_PASSWORD || 'OrganisationDemo1!')
    await page.getByRole('button', { name: /login/i }).click()
    await page.waitForURL(u => u.pathname !== '/login')
    await page.goto(`${base}/dashboard`)
    await page.locator('#studentWorkspace.student-ui').waitFor()
    await page.waitForFunction(() => {
      const vm = document.querySelector('user-dashboard')?._vnode?.component?.subTree?.component?.proxy
      return vm && !vm.supportLoading
    })
    for (const locale of ['en', 'ar']) {
      await page.evaluate(locale => window.mutqinSetLocale(locale), locale)
      await page.waitForFunction(locale => document.documentElement.lang === locale, locale)
      for (const theme of ['light', 'dark']) {
        await page.evaluate(t => { document.documentElement.dataset.theme = t }, theme)
        for (const width of widths) {
          await page.setViewportSize({ width, height: 900 })
          for (const pane of panes) {
            await page.locator(`[data-teacher-nav="${pane}"]:visible`).first().click()
            await page.evaluate(() => { window.scrollTo(0, 0); document.activeElement?.blur() })
            await page.waitForTimeout(100)
            const metrics = await page.evaluate(() => {
              const visible = el => el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden'
              const rect = selector => { const e = [...document.querySelectorAll(selector)].find(visible); return e?.getBoundingClientRect().toJSON() }
              const controls = [...document.querySelectorAll('.student-ui .student-action, .student-ui .student-icon-btn')].filter(visible)
              return {
                overflow: document.documentElement.scrollWidth - innerWidth,
                height: document.documentElement.scrollHeight,
                search: rect('.student-assignment-search'),
                filters: rect('.student-assignment-filters .teacher-filter-disclosure__toggle'),
                actions: controls.map(el => ({ name: el.getAttribute('aria-label'), width: el.getBoundingClientRect().width, height: el.getBoundingClientRect().height, icon: Boolean(el.querySelector('.bi')), labelWidth: el.querySelector('.student-action__label')?.getBoundingClientRect().width })),
                background: [...document.querySelectorAll('.student-progress__zone')].filter(visible).map(e => e.classList.contains('teacher-pane')),
                sections: [...document.querySelectorAll('.student-progress__zone')].filter(visible).map(e => ({ id: e.id, top: e.getBoundingClientRect().top })),
              }
            })
            const key = `${pane}-${width}-${theme}-${locale}`
            report.cases.push({ key, ...metrics })
            check(metrics.overflow <= 1, `${key}: no horizontal overflow`)
            if (pane === 'learning') check(Math.abs(metrics.search?.y - metrics.filters?.y) <= 1, `${key}: search and filters share one row`)
            if (pane === 'learning') check(await page.locator('.teacher-page-header__title:visible').count() === 1, `${key}: one Homework page heading`)
            if (pane === 'learning') check(metrics.search?.height >= 44 && metrics.search?.height <= 48 && metrics.search?.width >= 200, `${key}: usable compact search`)
            check(metrics.actions.every(a => a.name && a.icon && a.width >= 43 && a.height >= 43), `${key}: named 44px action controls`)
            if (width < 768) check(metrics.actions.every(a => (a.labelWidth == null || a.labelWidth <= 1) && a.width <= 46), `${key}: icon-only actions`)
            if (pane === 'messages') check(await page.locator('.teacher-messages-toolbar .teacher-search:visible').count() === 1, `${key}: shared messages search toolbar`)
            if (pane === 'progress') {
              check(metrics.background.every(Boolean), `${key}: shared teacher section surfaces`)
              check(metrics.sections.length === 1 && ['progress-recitation', 'progress-feedback', 'progress-assignments'].includes(metrics.sections[0].id), `${key}: one progress section visible`)
            }
            if ([390, 1440].includes(width)) await page.screenshot({ path: path.join(output, `${key}.png`), fullPage: true })
          }
        }
      }
    }
    await page.evaluate(() => window.mutqinSetLocale('en'))
    await page.setViewportSize({ width: 390, height: 844 })
    await page.locator('[data-teacher-nav=learning]:visible').click()
    for (const width of [390, 1440]) {
      await page.setViewportSize({ width, height: 900 })
      const toggle = page.locator('.student-assignment-filters .teacher-filter-disclosure__toggle')
      await toggle.click()
      const panel = page.locator('.student-assignment-filters .teacher-filter-disclosure__panel')
      check(await panel.locator('select').count() === 3, `filters/${width}: status, type and deadline controls`)
      const bounds = await panel.boundingBox()
      check(bounds.x >= 0 && bounds.x + bounds.width <= width + 1, `filters/${width}: panel contained`)
      await panel.locator('select').first().focus()
      await page.keyboard.press('Escape')
      check(await toggle.evaluate(e => e === document.activeElement), `filters/${width}: focus restored`)
      await panel.waitFor({ state: 'hidden' })
    }
    await page.setViewportSize({ width: 390, height: 844 })
    for (const status of ['actionable', 'review', 'completed']) {
      const index = ['actionable', 'review', 'completed'].indexOf(status)
      await page.locator('.student-homework-tabs button').nth(index).click()
      await page.waitForTimeout(500)
      const action = page.locator('[data-student-assignment-row]:visible button').filter({ hasText: /Details|feedback|submission/i }).first()
      if (await action.count()) {
        await action.click()
        const dialog = page.locator('[data-testid=learner-assignment-detail-modal]:visible, [data-testid=learner-submission-modal]:visible')
        await dialog.waitFor()
        const box = await dialog.locator('.modal-content').boundingBox()
        check(box.x >= 0 && box.x + box.width <= 391 && box.height <= 844, `${status}: dialog fits viewport`)
        check((await dialog.locator('.modal-body').innerText()).length > 30, `${status}: dialog renders assignment content`)
        await page.keyboard.press('Tab')
        check(await dialog.evaluate(e => e.contains(document.activeElement)), `${status}: dialog focus contained`)
        await page.screenshot({ path: path.join(output, `assignment-${status}-390.png`), fullPage: true })
        await page.keyboard.press('Escape')
        await dialog.waitFor({ state: 'hidden' })
        check(await action.evaluate(e => e === document.activeElement), `${status}: focus restored`)
      }
    }
    const emptyResponse = page.waitForResponse(r => r.url().includes('/api/me/assignments?') && new URL(r.url()).searchParams.get('search') === 'no-matching-assignment-qa');
    await page.locator('.student-assignment-search input').fill('no-matching-assignment-qa')
    await emptyResponse
    await page.locator('[data-student-assignment-row]:visible').first().waitFor({ state: 'hidden' })
    check(await page.locator('[data-student-assignment-row]:visible').count() === 0, 'search: status-specific empty result')
    await page.route('**/api/me/assignments?**', r => r.fulfill({ status: 503, json: { message: 'Temporary QA failure' } }))
    await page.locator('.student-assignment-search input').fill('Al')
    await page.locator('#dash-my-learning .alert-danger:visible').waitFor()
    check(true, 'search: error is visible')
    await page.unroute('**/api/me/assignments?**')
    await page.locator('#dash-my-learning .alert-danger:visible button').click()
    await page.locator('[data-student-assignment-row]:visible').first().waitFor()
    check(true, 'search: retry recovers')
    await page.locator('[data-teacher-nav=messages]:visible').click()
    await page.locator('.learner-messages__list button').first().click()
    await page.locator('.learner-messages-back:visible').waitFor()
    const send = page.locator('.learner-messages-workspace button[type=submit]')
    check(await send.isDisabled(), 'messages: empty composer is disabled')
    await page.locator('.learner-messages-workspace textarea').fill('Unsaved QA draft')
    check(await send.isEnabled(), 'messages: draft enables send')
    await page.setViewportSize({ width: 390, height: 500 })
    await page.waitForTimeout(200)
    const sendBox = await send.boundingBox()
    check(sendBox.y >= 0 && sendBox.y + sendBox.height <= 501, 'messages: composer fits reduced keyboard viewport')
    await page.screenshot({ path: path.join(output, 'messages-keyboard-390.png') })
    await page.locator('.learner-messages-workspace textarea').fill('')
    await page.locator('.learner-messages-back').click()
    check(await page.locator('.learner-messages__list').isVisible(), 'messages: back restores inbox')
    for (const width of [768, 900, 1024, 1440]) {
      await page.setViewportSize({ width, height: 900 })
      const thread = page.locator('.learner-messages__list button').first()
      await thread.click()
      const pane = page.locator('.learner-messages-thread-pane')
      check(await pane.isVisible(), `messages/${width}: selected conversation remains visible`)
      check(await pane.locator('textarea').isVisible(), `messages/${width}: composer remains available`)
      check(await thread.getAttribute('aria-current') === 'true', `messages/${width}: selected teacher is identified`)
      check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `messages/${width}: no horizontal overflow`)
      const sendBounds = await pane.locator('button[type=submit]').boundingBox()
      check(sendBounds && sendBounds.y + sendBounds.height <= 900, `messages/${width}: send button fits viewport`)
      if (width === 768 || width === 1440) await page.screenshot({ path: path.join(output, `messages-selected-${width}.png`) })
    }
  } finally {
    fs.writeFileSync(path.join(output, 'report.json'), JSON.stringify(report, null, 2))
    await browser.close()
    console.log(JSON.stringify({ cases: report.cases.length, checks: report.checks.length, errors: report.errors, failures: report.failures }, null, 2))
  }
  assert.deepEqual(report.errors, [])
  assert.deepEqual(report.failures, [])
}
main().catch(e => { console.error(e); process.exitCode = 1 })
