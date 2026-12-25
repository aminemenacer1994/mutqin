/* Run only against the disposable mobile QA database described in the audit. */
const assert = require('node:assert/strict')
const { chromium } = require('playwright')
const base = process.env.MUTQIN_MOBILE_QA_BASE || 'http://127.0.0.1:8125'
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname))

async function main() {
  const browser = await chromium.launch({ headless: true })
  const page = await browser.newPage({ viewport: { width: 320, height: 700 } })
  const contained = () => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)
  try {
    await page.goto(`${base}/login`)
    await page.locator('[name=email]').fill('qa.desktop@school.test')
    await page.locator('[name=password]').fill('Beta-qa-password-123')
    await page.locator('form button[type=submit]:visible').first().click()
    await page.waitForURL('**/teacher')
    await page.waitForLoadState('networkidle')

    for (const view of ['students', 'assignments', 'plans', 'attendance', 'messages']) {
      await page.goto(`${base}/teacher?view=${view}`)
      await page.waitForLoadState('networkidle')
      await page.evaluate(() => { document.documentElement.style.fontSize = '200%' })
      assert.ok(await contained(), `200% text: ${view}`)
    }
    console.log('PASS text scaling')
    await page.evaluate(() => { document.documentElement.style.fontSize = '' })
    const more = page.locator('.teacher-nav-shell--mobile .teacher-nav__admin-toggle')
    await more.click()
    await page.locator('#teacher-mobile-more').waitFor()
    await page.keyboard.press('Escape')
    await page.locator('#teacher-mobile-more').waitFor({ state: 'detached' })
    assert.equal(await more.evaluate(el => document.activeElement === el), true)
    console.log('PASS More keyboard focus')

    await page.goto(`${base}/teacher?view=students`)
    await page.waitForLoadState('networkidle')
    await page.locator('.teacher-student-search input').fill('No such student zzzzz')
    await page.waitForTimeout(600)
    assert.equal(await page.locator('.teacher-mobile-student-row').count(), 0)
    console.log('PASS empty search')

    await page.route('**/api/teacher/overview**', route => route.fulfill({
      status: 500,
      contentType: 'application/json',
      body: JSON.stringify({ message: 'Local QA failure' }),
    }))
    await page.goto(`${base}/teacher`)
    await page.locator('.teacher-overview-error').waitFor()
    assert.ok(await contained())
    await page.unroute('**/api/teacher/overview**')
    await page.locator('.teacher-overview-error button').first().click()
    await page.locator('.teacher-overview-error').waitFor({ state: 'detached' })
    console.log('PASS error and retry')

    let release
    const gate = new Promise(resolve => { release = resolve })
    await page.route('**/api/teacher/overview**', async route => { await gate; await route.continue() })
    await page.goto(`${base}/teacher`)
    await page.locator('.teacher-workspace-skeleton').first().waitFor()
    release()
    await page.locator('.teacher-workspace-skeleton').first().waitFor({ state: 'detached' })
    await page.unroute('**/api/teacher/overview**')
    console.log('PASS loading state')

    await page.locator('.navbar-toggler[data-bs-target="#primaryNavbar"]').click()
    await page.locator('#primaryNavbar.show, #primaryNavbar.showing').waitFor()
    assert.ok(await page.locator('.mobile-nav-account').isVisible())
    console.log('PASS mobile nav drawer')
  } catch (error) {
    await page.screenshot({ path: '/tmp/mutqin-mobile-states-failure.png' })
    throw error
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
