/* Compare representative other-role routes using a disposable platform demo database. */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const { chromium } = require('playwright')
const compareScreenshots = require('./helpers/teacher-visual-compare.cjs')
const base = process.env.MUTQIN_MOBILE_OTHER_BASE || 'http://127.0.0.1:8136'
assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname))
const baseline = process.argv.includes('--baseline')
const out = '/tmp/mutqin-teacher-mobile-other-roles'
async function main() {
  fs.mkdirSync(out, { recursive: true })
  const browser = await chromium.launch({ headless: true })
  try {
    for (const [role, account, route] of [['student', 'student.01', '/progress'], ['parent', 'parent.01', '/parent/children'], ['individual', 'teacher.05', '/progress']]) {
      const page = await browser.newPage({ viewport: { width: 390, height: 900 }, locale: 'en-GB' })
      await page.clock.setFixedTime(new Date('2026-12-18T11:00:00Z'))
      await page.goto(`${base}/login`)
      await page.locator('[name=email]').fill(`platform.demo.${account}@mutqin.test`)
      await page.locator('[name=password]').fill('Mobile-qa-password-123')
      await page.locator('form button[type=submit]:visible').first().click()
      await page.waitForURL(url => url.pathname !== '/login')
      await page.goto(`${base}${route}`)
      await page.waitForLoadState('networkidle')
      await page.evaluate(() => document.fonts.ready)
      const later = page.locator('#mutqin-upgrade-modal:not([hidden]) #mutqin-upgrade-later')
      if (await later.isVisible()) await later.click()
      for (const width of [320, 390, 1024, 1280, 1440, 1920]) {
        await page.setViewportSize({ width, height: 900 })
        for (const theme of ['light', 'dark']) {
          await page.evaluate(theme => { document.documentElement.dataset.theme = theme }, theme)
          await page.waitForTimeout(200)
          const filename = `${role}-${width}-${theme}.png`
          const png = await page.screenshot({ path: path.join(out, `${baseline ? 'before' : 'after'}-${filename}`), animations: 'disabled', caret: 'hide' })
          if (!baseline) await compareScreenshots(page, fs.readFileSync(path.join(out, `before-${filename}`)), png, `Other role ${filename}`)
        }
      }
      console.log(`PASS ${baseline ? 'before' : 'after'}: ${role}`)
      await page.context().close()
    }
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
