/* Read-only local QA. Uses the seeded demo accounts; screenshots stay outside the checkout. */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const { chromium } = require('playwright')
const base = process.env.MUTQIN_QA_BASE || 'http://127.0.0.1:8000'
const out = process.env.MUTQIN_QA_SHOTS || '/tmp/mutqin-phase1/after'
const themes = ['light', 'dark']
const widths = [1440, 768, 390, 320]
const panes = ['home', 'learning', 'practice', 'progress', 'activity', 'messages', 'settings']
const fields = ['fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'padding', 'borderRadius', 'borderColor', 'backgroundColor', 'backgroundImage', 'boxShadow']
async function styles(locator) {
  return locator.evaluate((el, keys) => Object.fromEntries(keys.map(k => [k, getComputedStyle(el)[k]])), fields)
}
async function login(page, role) {
  await page.goto(`${base}/login`)
  await page.locator('input[type=email]').fill(process.env[`MUTQIN_QA_${role.toUpperCase()}_EMAIL`] || `org.demo.halaqa.${role === 'student' ? 'student1' : 'teacher'}@example.com`)
  await page.locator('input[type=password]').fill(process.env.MUTQIN_QA_PASSWORD || 'OrganisationDemo1!')
  await page.getByRole('button', { name: /login/i }).click()
  await page.waitForURL(u => u.pathname !== '/login')
}
async function main() {
  fs.mkdirSync(out, { recursive: true })
  const browser = await chromium.launch({ headless: true })
  const errors = [], reference = {}, cases = []
  try {
    const teacher = await browser.newPage({ viewport: { width: 1440, height: 1000 }, reducedMotion: 'reduce' })
    teacher.on('pageerror', e => errors.push(e.message))
    await login(teacher, 'teacher')
    await teacher.goto(`${base}/teacher`)
    await teacher.locator('.teacher-metric').first().waitFor()
    await teacher.evaluate(() => {
      const button = document.createElement('button')
      button.className = 'btn btn-primary qa-primary'
      button.textContent = 'Shared primary action'
      document.querySelector('.teacher-dashboard__main').append(button)
    })
    await teacher.addStyleTag({ content: '*, *::before, *::after { transition: none !important; animation: none !important; }' })
    for (const width of widths) {
      await teacher.setViewportSize({ width, height: 1000 })
      for (const theme of themes) {
        await teacher.evaluate(t => { document.documentElement.dataset.theme = t }, theme)
        reference[`${width}-${theme}`] = {
          nav: await styles(teacher.locator('.teacher-nav__link.is-active:visible').first()),
          metric: await styles(teacher.locator('.teacher-metric').first()),
          primary: await styles(teacher.locator('.qa-primary')),
          shell: await styles(teacher.locator('.teacher-dashboard__shell')),
        }
      }
    }
    await teacher.close()
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 }, reducedMotion: 'reduce' })
    page.on('pageerror', e => errors.push(e.message))
    await login(page, 'student')
    for (const pane of panes) {
      await page.goto(`${base}/dashboard?tab=${pane}`)
      await page.locator('.teacher-nav-shell--desktop').waitFor({ state: 'attached' })
      await page.waitForLoadState('networkidle')
      await page.addStyleTag({ content: '*, *::before, *::after { transition: none !important; animation: none !important; }' })
      for (const width of widths) {
        await page.setViewportSize({ width, height: 1000 })
        for (const theme of themes) {
          await page.evaluate(t => { document.documentElement.dataset.theme = t; window.scrollTo(0, 0) }, theme)
          await page.waitForTimeout(100)
          const key = `${pane}-${width}-${theme}`
          const problems = await page.evaluate(() => {
            const visible = el => el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden'
            return {
              overflow: document.documentElement.scrollWidth - innerWidth,
              defaultButtons: [...document.querySelectorAll('main button')].filter(visible).filter(el => ['outset', 'inset'].includes(getComputedStyle(el).borderTopStyle)).map(el => el.textContent.trim()),
              clippedInputs: [...document.querySelectorAll('main input, main select')].filter(visible).filter(el => el.getBoundingClientRect().right > innerWidth + 1 || el.getBoundingClientRect().left < -1).map(el => el.className),
            }
          })
          assert.ok(problems.overflow <= 1, `${key}: page overflow ${problems.overflow}`)
          assert.deepEqual(problems.defaultButtons, [], `${key}: no browser-default buttons`)
          assert.deepEqual(problems.clippedInputs, [], `${key}: controls stay in viewport`)
          assert.deepEqual(await styles(page.locator('.teacher-dashboard__shell')), reference[`${width}-${theme}`].shell, `${key}: canonical shell`)
          if (pane === 'home') {
            assert.deepEqual(await styles(page.locator('.teacher-nav__link.is-active:visible').first()), reference[`${width}-${theme}`].nav, `${key}: canonical navigation`)
            const metrics = page.locator('.learner-home__progress-metrics .teacher-metric')
            if (await metrics.count()) {
              assert.deepEqual(await styles(metrics.first()), reference[`${width}-${theme}`].metric, `${key}: canonical metrics`)
              const heights = await metrics.evaluateAll(els => els.map(el => el.getBoundingClientRect().height))
              if (width === 1440) assert.ok(Math.max(...heights) - Math.min(...heights) < 1, `${key}: equal metric heights`)
            }
            const primary = page.locator('.dash-home-pane .btn-primary:visible').first()
            if (await primary.count()) assert.deepEqual(await styles(primary), reference[`${width}-${theme}`].primary, `${key}: canonical primary action`)
            const singleContinue = page.locator('.learner-home__stack:not(:has(> .learner-home__next-action)) > .student-continue')
            if (await singleContinue.count()) assert.equal(await singleContinue.evaluate(el => Math.round(el.getBoundingClientRect().width)), await page.locator('.learner-home__stack').evaluate(el => Math.round(el.getBoundingClientRect().width)), `${key}: single action fills row`)
          }
          if (pane === 'progress') {
            assert.equal(await page.locator('.student-progress__weekly-stats').evaluate(el => getComputedStyle(el).display), 'grid', `${key}: weekly metrics have layout`)
          }
          if ([1440, 390].includes(width)) await page.screenshot({ path: path.join(out, `${key}.png`), fullPage: true })
          cases.push(key)
        }
      }
    }
    // Activity filters are available on desktop and in the shared modal on phones.
    for (const width of [1440, 390]) {
      await page.setViewportSize({ width, height: 1000 })
      await page.goto(`${base}/dashboard?tab=activity`)
      const filter = page.locator('.student-activity__open')
      await filter.click()
      const container = width === 390 ? page.locator('.student-activity-filters-dialog:visible') : page.locator('#dash-activity')
      await container.locator('select').first().waitFor()
      if (width === 390) {
        await page.keyboard.press('Shift+Tab')
        assert.ok(await container.evaluate(el => el.contains(document.activeElement)), 'Filter dialog traps focus')
        await page.keyboard.press('Escape')
        assert.ok(await filter.evaluate(el => el === document.activeElement), 'Dialog returns focus')
      }
    }
    // Hold a read response to verify loading, then exercise error/retry/empty rendering.
    let releaseActivity
    const heldActivity = new Promise(resolve => { releaseActivity = resolve })
    await page.route('**/api/dashboard/activity?**', async route => {
      await heldActivity
      await route.fulfill({ status: 503, contentType: 'application/json', body: '{"message":"Temporary QA failure"}' })
    })
    await page.goto(`${base}/dashboard?tab=activity`)
    await page.locator('#dash-activity .teacher-skeleton:visible').first().waitFor()
    releaseActivity()
    await page.locator('#dash-activity .teacher-empty[role=alert]').waitFor()
    await page.unroute('**/api/dashboard/activity?**')
    await page.route('**/api/dashboard/activity?**', route => route.fulfill({ status: 200, contentType: 'application/json', body: '{"activity":[],"has_more":false}' }))
    await page.locator('#dash-activity .teacher-empty[role=alert] button').click()
    await page.locator('#dash-activity .student-activity__empty .teacher-empty').waitFor()
    await page.unroute('**/api/dashboard/activity?**')
    await page.goto(`${base}/dashboard?tab=progress`)
    await page.locator('.student-progress__window button').last().click()
    assert.ok(await page.locator('.student-progress__custom-range input').first().isVisible(), 'Custom date controls remain usable')
    await page.locator('.student-progress__custom-range input').first().fill('')
    assert.ok(await page.locator('.student-progress__custom-range button').isDisabled(), 'Invalid date range disables Apply')
    await page.evaluate(() => { document.documentElement.dir = 'rtl'; document.documentElement.lang = 'ar' })
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'RTL custom range fits')
    await page.screenshot({ path: path.join(out, 'progress-rtl.png'), fullPage: true })
    await page.evaluate(() => { document.documentElement.dir = 'ltr'; document.documentElement.lang = 'en' })
    await page.locator('.teacher-nav-shell--mobile button').filter({ hasText: 'More' }).click()
    await page.locator('.teacher-nav__admin-sheet').getByRole('button', { name: 'Activity', exact: true }).click()
    assert.ok(page.url().includes('tab=activity'), 'More sheet navigates to Activity')
    await page.goBack()
    await page.locator('.student-progress__window').waitFor()
    assert.ok(page.url().includes('tab=progress'), 'History restores Progress')
    await page.setViewportSize({ width: 1440, height: 1000 })
    const logout = page.locator('.teacher-nav-shell--desktop form')
    assert.ok((await logout.getAttribute('action')).endsWith('/sign-out'), 'Shared logout has the existing endpoint')
    assert.ok(await logout.locator('input[name=_token]').inputValue(), 'Shared logout has CSRF protection')
    assert.deepEqual(errors, [], 'No runtime exceptions')
    fs.writeFileSync(path.join(out, 'report.json'), JSON.stringify({ cases, errors }, null, 2))
    console.log(`Student platform parity: ${cases.length} responsive/theme cases, filters, modal focus, history, RTL and account controls passed.`)
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
