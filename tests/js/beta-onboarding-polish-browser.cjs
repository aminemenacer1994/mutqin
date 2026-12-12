/* Run after beta-teacher-onboarding-browser.cjs on an isolated local beta. */
const assert = require('node:assert/strict')
const { chromium } = require('playwright')
const base = process.env.MUTQIN_BETA_QA_BASE || 'http://127.0.0.1:8123'

async function main() {
  assert.ok(['localhost', '127.0.0.1'].includes(new URL(base).hostname), 'Use an isolated local beta')
  const browser = await chromium.launch({ headless: true })
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  const results = []
  try {
    await page.goto(`${base}/register`)
    await page.evaluate(() => document.fonts.ready)
    const arabic = page.locator('.auth-greeting__arabic')
    await arabic.waitFor()
    const greeting = await arabic.evaluate(el => {
      const styles = getComputedStyle(el)
      let mirrored = false
      for (let node = el; node; node = node.parentElement) {
        const transform = getComputedStyle(node).transform
        if (transform !== 'none' && new DOMMatrixReadOnly(transform).a < 0) mirrored = true
      }
      return { direction: styles.direction, text: el.textContent.trim(), mirrored }
    })
    assert.equal(greeting.direction, 'rtl')
    assert.ok(greeting.text.includes('عَلَيْكُمْ'))
    assert.equal(greeting.mirrored, false, 'Arabic greeting must never be mirrored')
    await arabic.screenshot({ path: '/tmp/mutqin-arabic-after.png' })
    await page.goto(`${base}/login`)
    await page.locator('[name=email]').fill('qa.desktop@school.test')
    await page.locator('[name=password]').fill('Beta-qa-password-123')
    await page.locator('form button[type=submit]:visible').first().click()
    await page.waitForURL('**/teacher')
    await page.locator('.beta-tip').waitFor()
    const tip = page.locator('.beta-tip')
    const trigger = page.locator('.teacher-hero .beta-tip-anchor__button')
    await tip.press('Tab')
    assert.equal(await page.locator('.beta-tip__close').evaluate(el => el === document.activeElement), true)
    await page.keyboard.press('Shift+Tab')
    assert.equal(await page.locator('.beta-tip__ack').evaluate(el => el === document.activeElement), true)
    await page.keyboard.press('Tab')
    assert.equal(await page.locator('.beta-tip__close').evaluate(el => el === document.activeElement), true)
    await page.keyboard.press('Escape')
    await tip.waitFor({ state: 'detached' })
    assert.equal(await trigger.evaluate(el => el === document.activeElement), true)
    assert.equal(await page.locator('body').evaluate(el => el.classList.contains('modal-open')), false)
    await page.waitForLoadState('networkidle')
    await page.reload()
    await trigger.waitFor()
    assert.equal(await tip.count(), 0, 'Dismissal persists across reload')

    for (const width of [320, 390, 768, 1440]) {
      await page.setViewportSize({ width, height: 900 })
      for (const theme of ['light', 'dark']) {
        await page.evaluate(theme => { document.documentElement.dataset.theme = theme }, theme)
        await page.waitForTimeout(500)
        const checklist = page.locator('.beta-checklist')
        const height = await checklist.evaluate(el => el.getBoundingClientRect().height)
        assert.ok(height < 210, `${width}: compact checklist height ${height}`)
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${width}: page overflow`)
        await page.screenshot({ path: `/tmp/mutqin-polish-${width}-${theme}.png`, animations: 'disabled' })
        await trigger.click()
        await tip.waitFor()
        const bounds = await tip.boundingBox()
        assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width + 1 && bounds.y >= 0 && bounds.y + bounds.height <= 901, `${width}: guidance stays in viewport`)
        const surface = await tip.evaluate(el => ({ background: getComputedStyle(el).backgroundColor, opacity: getComputedStyle(el).opacity }))
        assert.match(surface.background, /^rgb\(/, 'Guidance has an opaque surface')
        assert.equal(surface.opacity, '1')
        await page.screenshot({ path: `/tmp/mutqin-polish-tip-${width}-${theme}.png`, animations: 'disabled' })
        await page.locator('.beta-tip-scrim').click({ position: { x: 4, y: 4 } })
        await tip.waitFor({ state: 'detached' })
        await checklist.getByRole('button', { name: 'View steps', exact: true }).click()
        assert.equal(await checklist.getByRole('checkbox').count(), 3)
        assert.ok(await checklist.evaluate(el => el.getBoundingClientRect().height < 300), `${width}: expanded checklist remains compact`)
        await checklist.locator('.beta-checklist__expand').click()
        results.push({ width, theme, checklistHeight: height })
      }
    }

    // A failed persistence request must never trap a teacher behind guidance.
    await page.route('**/api/teacher/onboarding', route => route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Unavailable' }) }))
    await page.goto(`${base}/teacher?view=messages`)
    await tip.waitFor()
    await tip.press('Escape')
    await tip.waitFor({ state: 'detached' })
    assert.equal(await page.locator('body').evaluate(el => el.classList.contains('modal-open')), false)
    await page.locator('.app-toast').waitFor()
    await page.unroute('**/api/teacher/onboarding')
    assert.deepEqual(errors, [])
    console.log(JSON.stringify({ greeting, layouts: results, keyboardAndOfflineDismissal: 'passed' }, null, 2))
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
