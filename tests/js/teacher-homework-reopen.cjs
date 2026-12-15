/* Requires a completed An-Nas homework fixture in the disposable local QA classroom. */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const { chromium } = require('playwright')
const base = process.env.MUTQIN_MOBILE_QA_BASE || 'http://127.0.0.1:8125'
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname))

async function main() {
  const browser = await chromium.launch({ headless: true })
  const page = await browser.newPage({ viewport: { width: 390, height: 844 } })
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  try {
    await page.goto(`${base}/login`)
    await page.locator('[name=email]').fill('qa.desktop@school.test')
    await page.locator('[name=password]').fill('Beta-qa-password-123')
    await page.locator('form button[type=submit]:visible').first().click()
    await page.waitForURL('**/teacher')
    let studentId = 5
    try {
      const meta = JSON.parse(fs.readFileSync('/tmp/mutqin-mobile-qa-meta.json', 'utf8'))
      if (meta?.primaryStudentId) studentId = meta.primaryStudentId
    } catch {}
    await page.goto(`${base}/teacher?view=student&student=${studentId}&section=tasks`)
    await page.waitForLoadState('networkidle')
    await page.locator('.teacher-student-tasks__open').filter({ hasText: 'An-Nas' }).first().click()
    await page.getByRole('button', { name: 'Reopen homework', exact: true }).waitFor()
    assert.equal(await page.locator('.teacher-task-detail-dialog textarea').count(), 0)
    await page.goto(`${base}/teacher?view=assignments`)
    await page.waitForLoadState('networkidle')
    await page.locator('.teacher-homework-stat').filter({ hasText: 'Done' }).click()
    await page.locator('.teacher-homework-card').filter({ hasText: 'An-Nas' }).first().locator('.teacher-task-row__open').click()
    const detail = page.locator('.teacher-dialog:visible').first()
    assert.equal(await detail.locator('textarea').count(), 0, 'Completed detail has no editor')
    const reopen = detail.getByRole('button', { name: 'Reopen homework', exact: true })
    await reopen.click()
    const confirmation = page.locator('.teacher-reopen-dialog')
    await confirmation.waitFor()
    for (const width of [320, 390, 768, 1440]) {
      await page.setViewportSize({ width, height: 700 })
      for (const theme of ['light', 'dark']) {
        await page.evaluate(value => { document.documentElement.dataset.theme = value }, theme)
        const box = await confirmation.locator('.modal-content').boundingBox()
        if (width < 992) assert.ok(box.height < 650, 'Confirmation stays compact')
        assert.ok(box.x >= 0 && box.x + box.width <= width + 1 && box.y >= 0 && box.y + box.height <= 701)
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1))
        if (width === 390) await page.screenshot({ path: `/tmp/mutqin-homework-reopen-${theme}.png` })
      }
    }
    await page.setViewportSize({ width: 390, height: 844 })
    await confirmation.getByRole('button', { name: 'Cancel', exact: true }).click()
    await confirmation.waitFor({ state: 'detached' })
    assert.equal(await reopen.evaluate(el => document.activeElement === el), true)
    await reopen.click()
    await confirmation.locator('textarea').fill('Reopened for another practice — أعد القراءة')
    const responsePromise = page.waitForResponse(response => response.url().endsWith('/reopen') && response.request().method() === 'POST')
    await confirmation.getByRole('button', { name: 'Reopen homework', exact: true }).dblclick()
    const response = await responsePromise
    assert.ok(response.ok(), await response.text())
    const recipient = (await response.json()).recipient
    assert.equal(recipient.review_state, 'needs_correction')
    assert.equal(recipient.progress.completed, 0)
    const history = recipient.completion_evidence.reviews
    assert.equal(history.at(-1).kind, 'reopened')
    assert.ok(history.some(row => row.kind === 'approved'))
    await confirmation.waitFor({ state: 'detached' })
    await page.reload()
    await page.waitForLoadState('networkidle')
    await page.locator('.teacher-homework-stat').filter({ hasText: 'Assigned' }).click()
    await page.locator('.teacher-homework-card').filter({ hasText: 'An-Nas' }).first().locator('.teacher-task-row__open').click()
    await page.getByText('Reopened for another practice — أعد القراءة', { exact: true }).first().waitFor()
    assert.equal(await page.getByRole('button', { name: 'Mark complete', exact: true }).count(), 0)
    assert.deepEqual(errors, [])
    console.log('PASS reopening: confirmation, cancel/focus, four widths/light-dark, save, preserved history, new practice, reload')
  } catch (error) {
    await page.screenshot({ path: '/tmp/mutqin-homework-reopen-failure.png' })
    throw error
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
