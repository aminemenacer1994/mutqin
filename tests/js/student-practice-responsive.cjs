/* Browser component states for the student practice UI. No recording, submission,
 * playback, account writes or learning evidence is produced by this test. */
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const base = process.env.MUTQIN_QA_BASE || 'http://localhost:8000'
const out = path.resolve('scratch/student-redesign/practice')
const report = { cases: [], failures: [], errors: [] }
async function main() {
  fs.mkdirSync(out, { recursive: true })
  const browser = await chromium.launch()
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' })
  page.on('pageerror', e => report.errors.push(e.message))
  await page.route('**/api/profile/locale', r => r.fulfill({ json: { success: true } }))
  try {
    await page.goto(`${base}/login`)
    await page.locator('input[type=email]').fill('org.demo.halaqa.student1@example.com')
    await page.locator('input[type=password]').fill('OrganisationDemo1!')
    await page.getByRole('button', { name: /login/i }).click()
    await page.waitForURL(u => u.pathname !== '/login')
    await page.goto(`${base}/memorisation?from_dashboard=1`)
    await page.locator('.workspace-shell').waitFor({ timeout: 60000 })
    await page.evaluate(() => document.fonts.ready)
    await page.evaluate(() => {
      const island = document.querySelector('memorisation')
      const vm = island?._vnode?.component?.subTree?.component?.proxy || document.querySelector('.app')?.__vueParentComponent?.proxy
      if (!vm?.openToolsPanel) throw new Error('Student practice component unavailable')
      window.__studentPracticeQa = vm
    })
    for (const locale of ['en', 'ar']) {
      await page.evaluate(l => window.mutqinSetLocale(l), locale)
      for (const theme of ['light', 'dark']) {
        await page.evaluate(t => { window.__studentPracticeQa.theme = t; document.documentElement.dataset.theme = t }, theme)
        for (const width of [320, 375, 390, 430, 768, 1024, 1440, 1920]) {
          await page.setViewportSize({ width, height: 900 })
          // The Quran renderer debounces width fitting by 120ms.
          await page.waitForTimeout(350)
          for (const state of ['workspace', 'setup', 'techniques', 'saved', 'shortcuts', 'search']) {
            await page.evaluate(state => {
              const vm = window.__studentPracticeQa
              vm.showTools = false
              vm.showWelcomeBackModal = false
              vm.workspaceTourActive = false
              vm.returningUserChoicePending = false
              vm.welcomeBackWorkspaceHidden = false
              vm.showPostLoginOnboarding = false
              vm.showPostSessionModal = false
              vm.showSessionExitModal = false
              vm.showSelfCheckModal = false
              vm.showKeyboardShortcuts = false
              vm.showQuranSearchModal = false
              if (state === 'setup') vm.openToolsPanel({ tab: 'tools' })
              if (state === 'techniques') vm.openToolsPanel({ tab: 'techniques' })
              if (state === 'saved') vm.openToolsPanel({ tab: 'saved' })
              if (state === 'shortcuts') vm.showKeyboardShortcuts = true
              if (state === 'search') vm.showQuranSearchModal = true
              vm.syncBodyScrollLock()
            }, state)
            await page.waitForTimeout(100)
            const key = `${state}-${width}-${theme}-${locale}`
            const result = await page.evaluate(() => {
              const visible = e => e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden'
              return {
                overflow: document.documentElement.scrollWidth - innerWidth,
                clippedWords: [...document.querySelectorAll('.qpc-madani-word')].filter(visible).filter(e => { const r = e.getBoundingClientRect(); return r.left < -2 || r.right > innerWidth + 2 }).length,
                controls: [...document.querySelectorAll('.student-action')].filter(visible).map(e => ({
                  label: e.getAttribute('aria-label'), width: e.getBoundingClientRect().width, height: e.getBoundingClientRect().height,
                  labelWidths: [...e.querySelectorAll('.student-action__label')].map(s => s.getBoundingClientRect().width),
                })),
              }
            })
            report.cases.push({ key, ...result })
            if (result.overflow > 1) report.failures.push(`${key}: page overflows`)
            if (state === 'workspace' && result.clippedWords) report.failures.push(`${key}: Quran words extend beyond viewport`)
            if (result.controls.some(c => !c.label)) report.failures.push(`${key}: missing accessible action name`)
            if (width < 768 && result.controls.some(c => c.width < 43 || c.height < 43 || c.labelWidths.some(w => w > 1))) report.failures.push(`${key}: mobile action target or label`)
            if ([390, 1440].includes(width)) await page.screenshot({ path: path.join(out, `${key}.png`), fullPage: true })
          }
        }
      }
    }
  } finally {
    await browser.close()
    fs.writeFileSync(path.join(out, 'report.json'), JSON.stringify(report, null, 2))
    console.log(JSON.stringify({ cases: report.cases.length, errors: report.errors, failures: report.failures }, null, 2))
  }
  assert.deepEqual(report.errors, [])
  assert.deepEqual(report.failures, [])
}
main().catch(e => { console.error(e); process.exitCode = 1 })
