/* Runs against an isolated beta QA database with qa.{mobile,tablet,desktop}@school.test invitations. */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const { chromium } = require('playwright')
const base = process.env.MUTQIN_BETA_QA_BASE || 'http://127.0.0.1:8123'
const shots = '/tmp/mutqin-beta-onboarding-shots'
async function main() {
  fs.mkdirSync(shots, { recursive: true })
  const browser = await chromium.launch({ headless: true })
  const results = []
  try {
    for (const [device, width] of [['mobile', 390], ['tablet', 768], ['desktop', 1440]]) {
      const context = await browser.newContext({ viewport: { width, height: 900 }, locale: 'en-GB' })
      const page = await context.newPage()
      const errors = []
      page.on('pageerror', err => errors.push(err.message))
      page.on('response', response => { if (response.url().startsWith(base) && response.status() === 401) errors.push(`401 ${response.url()}`) })
      await page.goto(`${base}/register`)
      assert.equal(await page.locator('[id^="account-role-"]').count(), 0)
      const started = Date.now()
      await page.locator('[name=name]').fill('Amina Teacher')
      await page.locator('[name=email]').fill(`qa.${device}@school.test`)
      await page.locator('[name=password]').fill('Beta-qa-password-123')
      await page.locator('[name=password_confirmation]').fill('Beta-qa-password-123')
      await page.locator('#register-form button[type=submit]:visible').click()
      await page.waitForURL('**/teacher/onboarding')
      await page.getByRole('heading', { name: 'Assalamu Alaikum' }).waitFor()
      assert.equal(await page.locator('#beta-teacher-name').inputValue(), 'Amina Teacher')
      async function checkLayout(label) {
        await page.waitForLoadState('networkidle')
        await page.waitForFunction(() => !document.querySelector('.teacher-workspace-skeleton, .teacher-plan-hub .teacher-loading-inline'))
        for (const theme of ['light', 'dark']) {
          await page.evaluate(theme => { document.documentElement.dataset.theme = theme }, theme)
          const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)
          assert.ok(overflow <= 1, `${label}: ${width} ${theme} overflow ${overflow}`)
          await page.screenshot({ path: `${shots}/${device}-${label}-${theme}.png` })
        }
      }
      await checkLayout('welcome')
      // A rotated session must use the current cookie, even on a stale tab.
      await page.evaluate(() => { document.querySelector('meta[name="csrf-token"]').content = 'stale-page-token' })
      await page.getByRole('button', { name: 'Continue', exact: true }).click()
      await page.getByRole('heading', { name: 'Your students', exact: true }).waitFor()
      await page.reload()
      await page.getByRole('heading', { name: 'Your students', exact: true }).waitFor()
      await checkLayout('students')
      if (device === 'desktop') {
        await page.getByRole('button', { name: 'Add student', exact: true }).click()
        await page.locator('#beta-student-name').fill('Sample Student')
        await page.locator('.beta-setup form').getByRole('button', { name: 'Add student', exact: true }).dblclick()
        await page.getByText('Student added.', { exact: true }).waitFor()
        await page.getByRole('button', { name: 'Import students', exact: true }).click()
        const dialog = page.locator('.teacher-student-import-dialog')
        await dialog.waitFor()
        const [download] = await Promise.all([page.waitForEvent('download'), dialog.locator('a[download]').first().click()])
        assert.equal(download.suggestedFilename(), 'mutqin-students-sample.csv')
        await dialog.locator('input[type=file]').setInputFiles({ name: 'students.csv', mimeType: 'text/csv', buffer: Buffer.from('name,email\nCSV Student,qa.csv@school.test\n') })
        await dialog.locator('.modal-footer .btn-primary').click()
        await dialog.locator('.teacher-student-import__table-wrap').waitFor()
        await dialog.locator('.modal-footer .btn-primary').click()
        await dialog.locator('.teacher-student-import__complete').waitFor()
        await page.getByText('Students imported.', { exact: true }).waitFor()
        await dialog.locator('.modal-header .btn-close').click()
      }
      await page.getByRole('button', { name: 'Skip for now', exact: true }).click()
      await page.waitForURL('**/teacher')
      await page.locator('.teacher-hero').waitFor()
      const elapsed = Date.now() - started
      if (device !== 'desktop') assert.ok(elapsed < 60000, `${device}: ${elapsed}ms`)
      await page.getByText('You’re ready to teach.', { exact: true }).waitFor()
      await page.locator('.beta-tip').waitFor()
      await checkLayout('dashboard-tip')
      await page.getByRole('button', { name: 'Got it', exact: true }).click()
      await page.locator('.beta-tip').waitFor({ state: 'detached' })
      await page.reload()
      await page.locator('.teacher-hero').waitFor()
      assert.equal(await page.locator('.beta-tip').count(), 0)
      if (device === 'desktop') {
        await page.locator('[data-sandbox-tour=teacher-new-assignment]').click()
        const task = page.locator('.teacher-task-dialog')
        await task.getByRole('combobox').first().fill('Sample Student')
        await task.getByRole('option', { name: 'Sample Student', exact: true }).click()
        await task.locator('.modal-footer button[type=submit]').click()
        await page.locator('.app-toast--success').waitFor()
        await task.waitFor({ state: 'detached' })
      }
      for (const view of ['students', 'assignments', 'plans', 'attendance', 'messages']) {
        await page.goto(`${base}/teacher?view=${view}`)
        await page.locator('.beta-tip').waitFor()
        await checkLayout(`${view}-tip`)
        await page.getByRole('button', { name: 'Dismiss guidance', exact: true }).click()
        await page.locator('.beta-tip').waitFor({ state: 'detached' })
      }
      if (device === 'desktop') {
        const roster = await page.evaluate(async () => (await (await fetch('/api/teacher/students')).json()).data)
        assert.equal(roster.length, 2, 'Double-click did not duplicate the student')
        await page.goto(`${base}/teacher?view=student&student=${roster[0].id}&section=progress`)
        await page.locator('.beta-tip').waitFor()
        await page.getByRole('button', { name: 'Got it', exact: true }).click()
        await page.locator('.beta-tip').waitFor({ state: 'detached' })
      }
      await page.goto(`${base}/teacher/onboarding`)
      await page.waitForURL('**/teacher')
      await page.goto(`${base}/profile`)
      await page.getByRole('button', { name: 'Restart teacher guidance', exact: true }).click()
      await page.waitForURL('**/teacher')
      await page.locator('.beta-tip').waitFor()
      for (const url of ['/memorisation', '/parent', '/api/me/progress']) {
        const response = await page.request.get(`${base}${url}`)
        assert.equal(response.status(), 404, `Beta blocks ${url}`)
      }
      // Expiry hides private content behind a clean sign-in state without a reload loop.
      await page.route('**/api/teacher/overview**', route => route.fulfill({ status: 401, contentType: 'application/json', body: JSON.stringify({ message: 'Unauthenticated.' }) }))
      await page.reload()
      await page.locator('.teacher-sign-in-state').waitFor()
      assert.equal(new URL(page.url()).pathname, '/teacher')
      assert.deepEqual(errors.filter(error => !error.includes('/api/teacher/overview')), [])
      results.push({ device, width, registrationToDashboardMs: elapsed, includesImport: device === 'desktop' })
      await context.close()
    }
  } finally { await browser.close() }
  console.log(JSON.stringify(results, null, 2))
}
main().catch(error => { console.error(error); process.exitCode = 1 })
