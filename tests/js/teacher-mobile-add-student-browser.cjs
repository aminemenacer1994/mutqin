const assert = require('node:assert/strict')
const { chromium } = require('playwright')
const base = process.env.MUTQIN_MOBILE_QA_BASE || 'http://127.0.0.1:8137'
assert.ok(['localhost', '127.0.0.1'].includes(new URL(base).hostname))
async function main() {
  const browser = await chromium.launch({ headless: true })
  const page = await browser.newPage({ viewport: { width: 320, height: 844 } })
  const errors = [], uploads = []
  page.on('pageerror', error => errors.push(error.message))
  page.on('request', request => {
    if (/\/api\/teacher\/groups\/\d+\/imports$/.test(request.url()) && request.method() === 'POST') uploads.push(request.url())
  })
  try {
    await page.goto(`${base}/login`)
    await page.locator('[name=email]').fill('qa.desktop@school.test')
    await page.locator('[name=password]').fill('Beta-qa-password-123')
    await page.locator('form button[type=submit]:visible').first().click()
    await page.waitForURL('**/teacher')
    await page.goto(`${base}/teacher?view=students`)
    await page.waitForLoadState('networkidle')
    await page.getByRole('button', { name: 'Add student', exact: true }).click()
    const dialog = page.locator('.teacher-add-student')
    const stamp = Date.now()
    const name = `أمينة — Mobile student ${stamp}`
    const email = `qa.mobile.final.${stamp}@school.test`
    await dialog.locator('input').first().fill(name)
    if (await dialog.locator('input[type=email]').count()) await dialog.locator('input[type=email]').fill(email)
    await dialog.getByRole('button', { name: 'Add student', exact: true }).dblclick()
    await dialog.waitFor({ state: 'detached' })
    await page.reload()
    await page.waitForLoadState('networkidle')
    const roster = await page.evaluate(async () => (await (await fetch('/api/teacher/students?per_page=50')).json()).data)
    assert.equal(roster.filter(student => student.name === name).length, 1)
    assert.equal(uploads.length, 1, 'One import for a double click')
    assert.deepEqual(errors, [])
    console.log('PASS actual mobile student save, Arabic name, double-click protection and reload persistence')
  } catch (error) {
    await page.screenshot({ path: '/tmp/mutqin-teacher-mobile-add-failure.png' })
    throw error
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
