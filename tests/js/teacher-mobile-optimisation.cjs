/* Local synthetic classroom only. Capture before editing, then verify after building.
   MUTQIN_MOBILE_QA_BASE=http://127.0.0.1:8135 node ... --baseline|--verify */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const { chromium } = require('playwright')
const compareScreenshots = require('./helpers/teacher-visual-compare.cjs')

const base = process.env.MUTQIN_MOBILE_QA_BASE || 'http://127.0.0.1:8135'
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname), 'Use a disposable local classroom')
const baseline = process.argv.includes('--baseline')
const shots = process.env.MUTQIN_MOBILE_QA_SHOTS || '/tmp/mutqin-teacher-mobile-dec18'
const assetRoot = process.env.MUTQIN_MOBILE_QA_ASSET_ROOT
const phase = baseline ? 'before' : 'after'
const widths = baseline ? [320, 390, 1024, 1280, 1440, 1920] : [320, 375, 390, 414, 430, 768, 991, 1024, 1280, 1440, 1920]

async function main() {
  fs.mkdirSync(path.join(shots, phase), { recursive: true })
  const browser = await chromium.launch({ headless: true, args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] })
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, permissions: ['microphone'], locale: 'en-GB' })
  const page = await context.newPage()
  if (assetRoot) await page.route('**/*', async route => {
    const pathname = new URL(route.request().url()).pathname
    if (/^\/(css|js)\//.test(pathname)) {
      const file = path.resolve(assetRoot, `.${pathname}`)
      assert.ok(file.startsWith(`${path.resolve(assetRoot)}${path.sep}`))
      if (fs.existsSync(file)) return route.fulfill({ path: file })
    }
    await route.continue()
  })
  const errors = []
  const results = []
  const desktopDifferences = []
  page.on('pageerror', error => errors.push(error.message))
  page.on('response', response => {
    if (response.url().includes('/api/teacher/') && response.status() >= 400 && response.headers()['content-type']?.includes('json')) errors.push(`${response.status()} ${response.url()}`)
  })
  await page.clock.setFixedTime(new Date('2026-12-18T11:00:00Z'))
  async function settle() {
    await page.waitForLoadState('networkidle')
    await page.locator('.teacher-workspace-skeleton').first().waitFor({ state: 'hidden' })
    const skip = page.locator('.teacher-spotlight__skip')
    if (await skip.isVisible()) await skip.click()
    for (const name of ['Got it', 'Dismiss guidance']) {
      const tip = page.getByRole('button', { name, exact: true })
      if (await tip.isVisible()) await tip.click()
    }
    await page.evaluate(() => document.fonts.ready)
  }
  async function inspect(name) {
    for (const width of widths) {
      await page.setViewportSize({ width, height: 900 })
      await page.mouse.move(0, 0)
      for (const theme of ['light', 'dark']) {
        await page.evaluate(theme => { document.documentElement.dataset.theme = theme }, theme)
        await page.waitForTimeout(100)
        const state = await page.evaluate(() => {
          const visible = el => el.checkVisibility() && !!el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden'
          const shell = document.querySelector('[data-platform-shell="teacher"]')
          const root = document.querySelector('.teacher-dialog') || shell
          const small = [...root.querySelectorAll('button, summary, [role="tab"], input:not([type=checkbox]):not([type=radio]), select, textarea')]
            .filter(visible).filter(el => !el.closest('.teacher-surah-select__options, .teacher-task-modal__student-options'))
            .map(el => ({ text: (el.getAttribute('aria-label') || el.textContent || el.id).trim().slice(0, 65), w: el.getBoundingClientRect().width, h: el.getBoundingClientRect().height }))
            .filter(box => box.w < 43.9 || box.h < 43.9)
          return { overflow: document.documentElement.scrollWidth - innerWidth, small, viewport: shell.dataset.teacherViewport }
        })
        assert.ok(state.overflow <= 1, `${name} ${width} ${theme}: overflow ${state.overflow}`)
        assert.equal(state.viewport, width < 992 ? 'mobile' : 'desktop')
        results.push({ name, width, theme, ...state })
        if (width >= 1024 || [320, 390].includes(width)) {
          const filename = `${name}-${width}-${theme}.png`
          const png = await page.screenshot({ path: path.join(shots, phase, filename), fullPage: true, animations: 'disabled', caret: 'hide' })
          if (!baseline && width >= 1024) {
            const previous = fs.readFileSync(path.join(shots, 'before', filename))
            try { await compareScreenshots(page, previous, png, `Desktop ${filename}`) }
            catch (error) { desktopDifferences.push({ filename, message: error.message }) }
          }
        }
      }
    }
    console.log(`PASS ${phase}: ${name}`)
  }
  try {
    await page.goto(`${base}/login`)
    await page.locator('[name=email]').fill('qa.desktop@school.test')
    await page.locator('[name=password]').fill('Beta-qa-password-123')
    await page.locator('form button[type=submit]:visible').first().click()
    await page.waitForURL('**/teacher')
    await settle()
    const roster = await page.evaluate(async () => (await (await fetch('/api/teacher/students?per_page=50')).json()).data)
    const student = roster.find(row => row.ai_attempts > 0) || roster[0]
    assert.ok(student)
    const routes = [
      ['home', '/teacher'],
      ...['students', 'assignments', 'plans', 'attendance', 'messages', 'settings'].map(view => [view, `/teacher?view=${view}`]),
      ...['tasks', 'recitations', 'memorisation', 'plans', 'attendance'].map(section => [`profile-${section}`, `/teacher?view=student&student=${student.id}&section=${section}`]),
    ]
    for (const [name, route] of routes) {
      await page.setViewportSize({ width: 390, height: 900 })
      await page.goto(`${base}${route}`)
      await settle()
      if (name.startsWith('profile-')) await page.locator('.teacher-profile-hero').waitFor()
      await inspect(name)
      if (!baseline && name === 'assignments') {
        const total = Number(await page.locator('.teacher-homework-stat[aria-pressed="true"] .teacher-homework-stat__value').innerText())
        await page.setViewportSize({ width: 320, height: 900 })
        assert.deepEqual(await page.locator('.teacher-homework-stat__label').allTextContents(), ['To do', 'Submitted', 'Done'])
        for (const label of ['Submitted', 'Done', 'To do']) {
          await page.locator('.teacher-homework-stat').filter({ hasText: label }).click()
          assert.equal(await page.locator('.teacher-homework-stat[aria-pressed="true"] .teacher-homework-stat__label').innerText(), label)
        }
        await page.locator('.teacher-filter-disclosure > summary').click()
        const status = page.locator('.teacher-homework-toolbar__fields select').first()
        await status.selectOption('overdue')
        assert.equal(await status.inputValue(), 'overdue')
        await status.selectOption('all')
        assert.equal(await page.locator('.teacher-homework-card').count(), Math.min(25, total), 'All assignments stay reachable behind the filter')
        await page.setViewportSize({ width: 1440, height: 900 })
        assert.equal(await page.locator('.teacher-homework-stat[aria-pressed="true"] .teacher-homework-stat__label').innerText(), 'All', 'Mobile filters do not change the desktop selection')
      }
    }
    for (const [name, route, selector] of [
      ['create-assignment', '/teacher?view=assignments', '.teacher-task-add'],
      ['add-student', '/teacher?view=students', '.teacher-page-header__aside .btn-primary'],
    ]) {
      await page.setViewportSize({ width: 390, height: 900 })
      await page.goto(`${base}${route}`)
      await settle()
      await page.locator(selector).click()
      await page.locator('.teacher-dialog').waitFor()
      await inspect(name)
    }
    if (!baseline) {
      const small = results.filter(row => row.width < 992 && row.small.length)
      fs.writeFileSync(path.join(shots, 'touch-targets.json'), JSON.stringify(small, null, 2))
      assert.deepEqual(small, [], 'Every visible mobile control has a 44px target (see touch-targets.json)')
    }
    assert.deepEqual(errors, [], 'No browser runtime errors')
    assert.deepEqual(desktopDifferences, [], 'Desktop differences are recorded in desktop-differences.json')
  } finally {
    fs.writeFileSync(path.join(shots, `${phase}.json`), JSON.stringify(results, null, 2))
    if (!baseline) fs.writeFileSync(path.join(shots, 'desktop-differences.json'), JSON.stringify(desktopDifferences, null, 2))
    await browser.close()
  }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
