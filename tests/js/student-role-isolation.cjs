const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const base = process.env.MUTQIN_QA_BASE || 'http://localhost:8000'
const out = path.resolve('scratch/student-redesign/roles')
async function main() {
  fs.mkdirSync(out, { recursive: true })
  const browser = await chromium.launch()
  const report = { cases: [], errors: [] }
  try {
    for (const [role, email, password, route] of [
      ['teacher', 'org.demo.halaqa.teacher@example.com', 'OrganisationDemo1!', '/teacher'],
      ['parent', 'guardian.menacer@mutqin.test', 'ParentDemo1!', '/parent'],
    ]) {
      const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' })
      page.on('pageerror', e => report.errors.push({ role, error: e.message }))
      await page.goto(`${base}/login`)
      await page.locator('input[type=email]').fill(email)
      await page.locator('input[type=password]').fill(password)
      await page.getByRole('button', { name: /login/i }).click()
      await page.waitForURL(u => u.pathname !== '/login')
      await page.goto(`${base}${route}`)
      await page.locator(`[data-platform-shell=${role}]`).waitFor()
      for (const width of [320, 375, 390, 430, 768, 1024, 1440, 1920]) {
        await page.setViewportSize({ width, height: 900 })
        for (const theme of ['light', 'dark']) {
          await page.evaluate(t => { document.documentElement.dataset.theme = t }, theme)
          await page.waitForTimeout(100)
          const result = await page.evaluate(() => ({
            overflow: document.documentElement.scrollWidth - innerWidth,
            studentSheet: Boolean(document.getElementById('mutqin-student-dashboard-styles')),
            studentRoot: Boolean(document.querySelector('.student-ui, .student-practice-ui, .student-recite-result')),
          }))
          assert.equal(result.studentSheet, false, `${role}: student stylesheet remains isolated`)
          assert.equal(result.studentRoot, false, `${role}: student compositions remain isolated`)
          assert.ok(result.overflow <= 1, `${role}/${width}/${theme}: no page overflow`)
          report.cases.push({ role, width, theme, ...result })
          if ([390, 1440].includes(width)) await page.screenshot({ path: path.join(out, `${role}-${width}-${theme}.png`), fullPage: true })
        }
      }
      await page.close()
    }
  } finally {
    await browser.close()
    fs.writeFileSync(path.join(out, 'report.json'), JSON.stringify(report, null, 2))
    console.log(JSON.stringify({ cases: report.cases.length, errors: report.errors }, null, 2))
  }
  assert.deepEqual(report.errors, [])
}
main().catch(e => { console.error(e); process.exitCode = 1 })
