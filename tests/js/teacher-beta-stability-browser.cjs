/* Run after beta-teacher-onboarding-browser.cjs on an isolated local beta. */
const assert = require('node:assert/strict')
const { chromium } = require('playwright')
const base = process.env.MUTQIN_BETA_QA_BASE || 'http://127.0.0.1:8123'

async function main() {
  assert.ok(['localhost', '127.0.0.1'].includes(new URL(base).hostname), 'Use an isolated local beta')
  const browser = await chromium.launch({ headless: true })
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  const page = await context.newPage()
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  page.on('console', message => { if (message.type() === 'warning' && message.text().includes('[Vue warn]')) errors.push(message.text()) })
  try {
    await page.goto(`${base}/login`)
    await page.locator('[name=email]').fill('qa.desktop@school.test')
    await page.locator('[name=password]').fill('Beta-qa-password-123')
    await page.locator('form button[type=submit]:visible').first().click()
    await page.waitForURL('**/teacher')
    await page.locator('.teacher-workspace-skeleton').waitFor({ state: 'detached' })
    // Real cookie-backed API authentication, including when Referer is omitted.
    assert.equal(await page.evaluate(async () => (await fetch('/api/teacher/overview', { referrerPolicy: 'no-referrer' })).status), 200)
    // This test must run outside APP_ENV=testing so CSRF is actually enforced.
    assert.equal(await page.evaluate(async () => (await fetch('/api/teacher/onboarding', {
      method: 'PATCH', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'dismiss', section: 'overview' }),
    })).status), 419)

    let overviewRequests = 0
    await page.route('**/api/teacher/overview**', async route => {
      overviewRequests++
      await new Promise(resolve => setTimeout(resolve, 1800))
      await route.continue()
    })
    await page.reload()
    await page.locator('.teacher-workspace-skeleton').waitFor()
    const nav = await page.locator('.teacher-dashboard__layout .teacher-nav').elementHandle()
    await page.evaluate(() => { for (let i = 0; i < 4; i++) document.dispatchEvent(new Event('visibilitychange')) })
    await page.locator('[data-sandbox-tour=nav-overview]:visible').click({ clickCount: 3 })
    await page.locator('.teacher-workspace-skeleton').waitFor({ state: 'detached' })
    assert.equal(overviewRequests, 1, 'Slow initial load, polling and clicks share one request')
    assert.ok(await nav.evaluate(node => node.isConnected), 'Navigation remains mounted')
    await page.unroute('**/api/teacher/overview**')

    // Navigation uses the same shell and preserves the current overview snapshot.
    for (const view of ['students', 'assignments', 'plans', 'messages', 'attendance', 'overview']) {
      await page.locator(`[data-sandbox-tour=nav-${view}]:visible`).click()
      assert.ok(await nav.evaluate(node => node.isConnected), `${view}: persistent sidebar`)
      const tip = page.getByRole('button', { name: 'Got it', exact: true })
      if (await tip.isVisible()) await tip.click()
    }
    assert.equal(await page.locator('.teacher-workspace-skeleton').count(), 0)
    await page.goBack()
    await page.goForward()
    assert.ok(await nav.evaluate(node => node.isConnected))

    // Re-entering data-heavy sections must retain loaded (including empty) data.
    // Delaying every API response exposes skeletons that a fast local server hides.
    await page.goto(`${base}/teacher`)
    await page.waitForLoadState('networkidle')
    const sectionReads = { attendance: 0, plans: 0 }
    await page.route('**/api/teacher/**', async route => {
      const path = new URL(route.request().url()).pathname
      if (path === '/api/teacher/attendance') sectionReads.attendance++
      if (path === '/api/teacher/learning-plans') sectionReads.plans++
      await new Promise(resolve => setTimeout(resolve, 700))
      await route.continue()
    })
    for (const view of ['plans', 'attendance']) {
      await page.locator(`[data-sandbox-tour=nav-${view}]:visible`).click()
      await page.waitForLoadState('networkidle')
      const count = sectionReads[view]
      assert.equal(count, 1, `${view}: one initial data request`)
      if (view === 'plans') await page.locator('.teacher-plan-toolbar input[type=search]').fill('remember this filter')
      await page.locator('[data-sandbox-tour=nav-overview]:visible').click()
      await page.locator(`[data-sandbox-tour=nav-${view}]:visible`).click()
      await page.waitForTimeout(100)
      assert.equal(await page.locator('.teacher-workspace-skeleton:visible, .teacher-loading-inline:visible').count(), 0, `${view}: no repeat loading flash`)
      assert.equal(sectionReads[view], count, `${view}: fresh data is reused`)
      if (view === 'plans') assert.equal(await page.locator('.teacher-plan-toolbar input[type=search]').inputValue(), 'remember this filter')
    }
    await page.unroute('**/api/teacher/**')

    await page.goto(`${base}/teacher?view=plans`)
    await page.waitForLoadState('networkidle')
    const planTip = page.getByRole('button', { name: 'Got it', exact: true })
    if (await planTip.isVisible()) await planTip.click()
    for (const width of [390, 768, 1440]) {
      await page.setViewportSize({ width, height: 900 })
      for (const theme of ['light', 'dark']) {
        await page.evaluate(theme => { document.documentElement.dataset.theme = theme }, theme)
        await page.waitForTimeout(100)
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${width} ${theme}: no page overflow`)
        const controls = await page.locator('.teacher-plan-toolbar select').evaluateAll(nodes => nodes.map(node => {
          const rect = node.getBoundingClientRect()
          return { left: rect.left, right: rect.right, top: rect.top, height: rect.height }
        }))
        assert.equal(controls.length, 2)
        assert.ok(controls.every(rect => rect.left >= 0 && rect.right <= width + 1), `${width}: filters remain on screen`)
        assert.ok(Math.abs(controls[0].top - controls[1].top) <= 1, `${width}: filters align`)
        await page.screenshot({ path: `/tmp/mutqin-beta-plans-${width}-${theme}.png` })
      }
    }
    await page.goto(`${base}/teacher`)
    await page.waitForLoadState('networkidle')

    // Background data errors keep content visible and use neutral feedback.
    await page.route('**/api/teacher/overview**', route => route.fulfill({ status: 503, contentType: 'application/json', body: '{"message":"SQLSTATE secret technical error"}' }))
    await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')))
    await page.locator('.app-toast--info').waitFor()
    assert.equal(await page.locator('.teacher-workspace-skeleton').count(), 0)
    assert.equal(await page.locator('.alert-danger, .alert-warning').count(), 0)
    assert.equal(await page.getByText('SQLSTATE secret technical error', { exact: true }).count(), 0)
    await page.unroute('**/api/teacher/overview**')

    // A 403 is a permission failure, not a logout or login redirect.
    await page.route('**/api/teacher/overview**', route => route.fulfill({ status: 403, contentType: 'application/json', body: '{"message":"Forbidden"}' }))
    await Promise.all([
      page.waitForResponse(response => response.url().includes('/api/teacher/overview') && response.status() === 403),
      page.evaluate(() => document.dispatchEvent(new Event('visibilitychange'))),
    ])
    assert.equal(await page.locator('.teacher-sign-in-state').count(), 0)
    await page.unroute('**/api/teacher/overview**')

    // Invalidate the server session, then refresh the still-open workspace.
    const cookies = await context.cookies()
    const sessionCookie = cookies.find(cookie => cookie.httpOnly && cookie.name !== 'XSRF-TOKEN')
    assert.ok(sessionCookie, 'A persistent HttpOnly session cookie exists')
    await page.evaluate(async () => {
      const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)[1])
      const response = await fetch('/sign-out', { method: 'POST', headers: { 'X-XSRF-TOKEN': token } })
      if (!response.ok) throw new Error(`Could not invalidate QA session: ${response.status}`)
    })
    let failed = 0
    page.on('response', response => { if (response.url().includes('/api/teacher/') && response.status() === 401) failed++ })
    await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')))
    await page.locator('.teacher-sign-in-state').waitFor()
    assert.equal(await page.locator('.teacher-dashboard').count(), 0, 'Private data is hidden after expiry')
    await page.evaluate(() => { for (let i = 0; i < 5; i++) document.dispatchEvent(new Event('visibilitychange')) })
    await page.waitForTimeout(16000)
    assert.equal(failed, 1, 'Expired sessions are not retried by polling')
    await page.locator('.teacher-sign-in-state a').click()
    await page.waitForURL('**/login')
    await page.goto(`${base}/teacher?view=students`)
    await page.waitForURL('**/login')
    assert.deepEqual(errors, [])
    console.log('PASS: login, cookies, CSRF, slow requests, deduplication, persistent navigation, recoverable errors, 403 and real session expiry')
  } catch (error) {
    console.error('Browser URL at failure:', page.url())
    await page.screenshot({ path: '/tmp/mutqin-stability-failure.png' }).catch(() => {})
    throw error
  } finally {
    await browser.close()
  }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
