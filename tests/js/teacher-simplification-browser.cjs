/* Responsive teacher QA. Live runs use a dedicated test-account storage state
   and only read classroom data; onboarding checks run locally. */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const { chromium } = require('playwright')
const copy = require('../../resources/js/locales/en.json')
const base = process.env.MUTQIN_QA_BASE || 'http://127.0.0.1:8140'
const local = ['localhost', '127.0.0.1'].includes(new URL(base).hostname)
const out = process.env.MUTQIN_QA_SHOTS || '/tmp/mutqin-simplification/verified'
const widths = [320, 390, 768, 991, 1024, 1440]
async function main() {
  fs.mkdirSync(out, { recursive: true })
  const browser = await chromium.launch({ headless: true })
  const context = await browser.newContext({ storageState: process.env.MUTQIN_QA_SESSION, viewport: { width: 390, height: 844 } })
  const page = await context.newPage()
  const errors = [], results = []
  page.on('pageerror', e => errors.push(e.message))
  async function settle() {
    await page.locator('.teacher-dashboard').waitFor()
    await page.locator('.teacher-workspace-skeleton').first().waitFor({ state: 'hidden' })
    await page.waitForLoadState('networkidle')
    await page.evaluate(() => document.fonts.ready)
  }
  async function inspect(name) {
    for (const width of widths) {
      await page.setViewportSize({ width, height: 844 })
      for (const theme of ['light', 'dark']) {
        await page.evaluate(theme => { document.documentElement.dataset.theme = theme }, theme)
        await page.waitForTimeout(70)
        const geometry = await page.evaluate(() => {
          const root = document.querySelector('.teacher-dialog .modal-content') || document.querySelector('.teacher-dashboard')
          const box = root.getBoundingClientRect()
          const primary = [...root.querySelectorAll('.btn-primary')].filter(e => e.checkVisibility()).map(e => ({ text: e.textContent.trim(), height: e.getBoundingClientRect().height }))
          return { overflow: document.documentElement.scrollWidth - innerWidth, innerOverflow: root.scrollWidth - root.clientWidth, left: box.left, right: box.right, primary }
        })
        assert.ok(geometry.overflow <= 1 && geometry.innerOverflow <= 1 && geometry.left >= -1 && geometry.right <= width + 1, `${name} ${width} ${theme}: ${JSON.stringify(geometry)}`)
        if (local && width < 992) assert.ok(geometry.primary.every(b => b.height >= 43.9), `${name}: small primary action ${JSON.stringify(geometry.primary)}`)
        results.push({ name, width, theme, ...geometry })
        if ([390, 1440].includes(width)) await page.screenshot({ path: path.join(out, `${name}-${width}-${theme}.png`), animations: 'disabled' })
      }
    }
    console.log(`PASS ${name}`)
  }
  try {
    if (!process.env.MUTQIN_QA_SESSION) {
      assert.ok(local, 'Live QA requires a dedicated test-account session')
      await page.goto(`${base}/login`)
      await page.locator('[name=email]').fill(process.env.MUTQIN_QA_EMAIL || 'qa.simplification@example.com')
      await page.locator('[name=password]').fill(process.env.MUTQIN_QA_PASSWORD || 'QA-simplification-123!')
      await page.locator('.auth-submit').click()
    }
    await page.goto(`${base}/teacher`)
    await settle()
    if (local) assert.equal(await page.locator('.teacher-spotlight').count(), 0, 'Guidance never starts automatically')
    else if (await page.locator('.teacher-spotlight__skip').isVisible()) await page.locator('.teacher-spotlight__skip').click()
    const roster = await page.evaluate(async () => (await (await fetch('/api/teacher/students?per_page=50')).json()).data)
    assert.ok(roster?.length)
    const student = roster.find(s => s.ai_attempts > 0) || roster[0]
    const routes = [ ['home', '/teacher'], ...['students','assignments','plans','attendance','messages','settings'].map(view => [view, `/teacher?view=${view}`]), ...['tasks','recitations','memorisation','plans','attendance'].map(section => [`profile-${section}`, `/teacher?view=student&student=${student.id}&section=${section}`]) ]
    for (const [name, route] of routes) {
      await page.goto(base + route); await settle()
      if (name === 'home' && local) {
        assert.equal(await page.locator('[data-teacher-nav="overview"]').count(), 0, 'Beta navigation has no home destination')
        assert.ok(await page.locator('[data-teacher-nav="assignments"].is-active').count(), 'Beta teachers land on assignments')
      }
      await inspect(name)
    }
    if (local) {
      await page.goto(`${base}/teacher?view=overview`); await settle()
      assert.ok(await page.locator('[data-teacher-nav="assignments"].is-active').count(), 'Legacy beta home links resolve to assignments')
    }
    await page.goto(`${base}/teacher?view=students`); await settle()
    await page.locator('[data-tour="teacher-add-student"], .teacher-page-header__aside .btn-primary').first().click()
    await page.locator('.teacher-dialog').waitFor(); await inspect('add-student')
    await page.locator('.teacher-dialog .btn-close').click()
    await page.goto(`${base}/teacher?view=assignments`); await settle()
    await page.locator('.teacher-task-add').click()
    await page.locator('.teacher-task-dialog').waitFor(); await inspect('assign-homework')
    await page.locator('.teacher-task-dialog .btn-close').click()
    await page.setViewportSize({ width: 390, height: 844 })
    await page.locator('[data-sandbox-tour="nav-assignments-review"]').click()
    const review = page.locator('.teacher-homework-card .teacher-task-row__review').first()
    await review.waitFor()
    {
      await review.click(); await page.locator('.teacher-dialog').waitFor(); await inspect('review-homework')
      await page.setViewportSize({ width: 390, height: 844 })
      const more = page.locator('.teacher-review-bar__more')
      if (local && await more.count()) {
        assert.equal(await more.getAttribute('open'), null)
        await more.locator('summary').click()
        await more.getByRole('button', { name: copy.teacher.task_request_revision, exact: true }).waitFor()
        await inspect('review-actions')
      }
      await page.locator('.teacher-dialog .modal-header .btn-close').last().click()
    }
    if (local) {
      await page.goto(`${base}/teacher`); await settle()
      const checklist = page.locator('.beta-checklist')
      const restore = checklist.locator('.beta-checklist__restore')
      if (await restore.isVisible()) await restore.click()
      await checklist.locator('.beta-checklist__expand').click()
      assert.equal(await checklist.locator('input[type=checkbox]').count(), 3)
      await checklist.locator('.beta-checklist__tour').click()
      await page.locator('.teacher-spotlight__card').waitFor()
      await page.waitForFunction(() => !document.querySelector('.teacher-spotlight__next')?.disabled)
      await page.locator('.teacher-spotlight__next').click()
      await page.waitForFunction(() => !document.querySelector('.teacher-spotlight__next')?.disabled)
      const heading = await page.locator('.teacher-spotlight__title').innerText()
      const saved = page.waitForResponse(r => r.url().endsWith('/api/teacher/onboarding') && r.request().method() === 'PATCH')
      await page.locator('.teacher-spotlight__skip').click(); await saved
      await page.goto(`${base}/teacher`); await settle()
      assert.equal(await page.locator('.teacher-spotlight').count(), 0)
      await checklist.locator('.beta-checklist__expand').click()
      await checklist.locator('.beta-checklist__tour').click()
      assert.equal(await page.locator('.teacher-spotlight__title').innerText(), heading, 'Guide resumes where it was skipped')
      await page.keyboard.press('Escape'); await page.locator('.teacher-spotlight').waitFor({ state: 'hidden' })
      assert.ok(await page.locator('.teacher-dashboard').evaluate(el => el === document.activeElement), 'Focus returns to the workspace when the opener is hidden')
    }
    assert.deepEqual(errors, [])
    fs.writeFileSync(path.join(out, 'results.json'), JSON.stringify({ base, cases: results.length, errors, results }, null, 2))
    console.log(`PASS ${results.length} layout cases; no runtime errors`)
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
