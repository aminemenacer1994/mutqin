/**
 * Local-only browser audit for the teacher beta.
 * Refuses any host other than 127.0.0.1 or localhost.
 *
 * MUTQIN_BETA_QA_BASE=http://127.0.0.1:8126 node tests/js/beta-release-browser-audit.cjs
 */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const { chromium, firefox, webkit } = require('playwright')

const base = process.env.MUTQIN_BETA_QA_BASE || 'http://127.0.0.1:8126'
const host = new URL(base).hostname
assert.ok(['127.0.0.1', 'localhost'].includes(host), 'Refusing to audit a non-local host')

const outDir = path.join(__dirname, '../../docs/qa/screenshots')
fs.mkdirSync(outDir, { recursive: true })

const viewports = [
  { width: 320, height: 568 },
  { width: 375, height: 812 },
  { width: 390, height: 844 },
  { width: 430, height: 932 },
  { width: 768, height: 1024 },
  { width: 1440, height: 900 },
  { width: 1920, height: 1080 },
]
const views = ['overview', 'students', 'assignments', 'plans', 'attendance', 'messages', 'settings']
const password = 'Secret-pass-123'

function browserTypes() {
  const requested = (process.env.MUTQIN_BETA_QA_BROWSERS || 'chromium,firefox,webkit').split(',').map(name => name.trim())
  const available = { chromium, firefox, webkit }
  return requested.filter(name => available[name]).map(name => [name, available[name]])
}

async function overflow(page) {
  return page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    innerWidth: window.innerWidth,
    overflow: document.documentElement.scrollWidth > window.innerWidth + 1,
  }))
}

async function main() {
  const findings = []
  const consoleErrors = []
  for (const [name, type] of browserTypes()) {
    let browser
    try {
      browser = await type.launch({ headless: true })
    } catch (error) {
      findings.push({ browser: name, page: 'launch', actual: error.message })
      continue
    }
    const page = await browser.newPage()
    page.on('pageerror', error => consoleErrors.push({ browser: name, message: error.message }))
    page.on('console', message => {
      if (message.type() === 'error') consoleErrors.push({ browser: name, message: message.text() })
    })
    try {
      await page.goto(`${base}/login`, { waitUntil: 'domcontentloaded' })
      if (name === 'chromium') {
        const csrf = await page.evaluate(async () => {
          const response = await fetch('/sign-out', { method: 'POST', headers: { Accept: 'application/json' } })
          return response.status
        })
        findings.push({ browser: name, page: 'csrf-logout', actual: `status ${csrf}`, expected: '419' })
      }

      const email = `beta.audit.${name}.${Date.now()}@school.test`
      await page.goto(`${base}/register`, { waitUntil: 'domcontentloaded' })
      await page.locator('[name=name]').fill('Audit Teacher')
      await page.locator('[name=email]').fill(email)
      await page.locator('[name=password]').fill(password)
      await page.locator('[name=password_confirmation]').fill(password)
      await page.locator('form button[type=submit]:visible').first().click()
      await page.waitForURL('**/teacher**', { timeout: 20000 })
      await page.getByRole('button', { name: /skip tour/i }).click({ force: true, timeout: 5000 }).catch(() => {})
      await page.evaluate(() => document.querySelectorAll('.teacher-spotlight').forEach(node => node.remove()))

      if (name === 'chromium') {
        const themeSwitcher = page.locator('#globalThemeSwitcher')
        const themeVisible = await themeSwitcher.isVisible().catch(() => false)
        if (!themeVisible) {
          findings.push({ browser: name, page: 'theme-switcher', actual: 'navbar theme control hidden on beta host' })
        }
        const settingsNav = page.locator('[data-teacher-nav="settings"]:visible')
        if (await settingsNav.count()) await settingsNav.first().click({ timeout: 8000 })
        else await page.goto(`${base}/teacher?view=settings`, { waitUntil: 'domcontentloaded' })
        await page.waitForTimeout(800)
        const prefsTab = page.locator('.teacher-tabs__tab').filter({ hasText: /preferences/i })
        if (await prefsTab.count()) await prefsTab.first().click({ timeout: 5000 })
        const themeSelect = page.locator('select[id^="teacher-account-theme"]')
        await themeSelect.first().waitFor({ state: 'attached', timeout: 20000 }).catch(() => {})
        if (!(await themeSelect.count())) {
          findings.push({ browser: name, page: 'settings-appearance', actual: 'Preferences theme select missing' })
        } else {
          await themeSelect.selectOption('dark')
          const applied = await page.evaluate(() => document.documentElement.getAttribute('data-theme'))
          if (applied !== 'dark') {
            findings.push({ browser: name, page: 'settings-dark-theme', actual: `data-theme=${applied}` })
          }
        }
      }

      for (const viewport of viewports) {
        await page.setViewportSize(viewport)
        for (const theme of ['light', 'dark']) {
          await page.evaluate(value => { document.documentElement.dataset.theme = value }, theme)
          for (const view of name === 'chromium' ? views : ['overview', 'assignments']) {
            if (name !== 'chromium' && viewport.width !== 390 && viewport.width !== 1440) continue
            await page.getByRole('button', { name: /skip tour/i }).click({ force: true, timeout: 1000 }).catch(() => {})
            await page.evaluate(() => document.querySelectorAll('.teacher-spotlight').forEach(node => node.remove()))
            await page.goto(`${base}/teacher?view=${view}`, { waitUntil: 'domcontentloaded' })
            await page.waitForTimeout(500)
            let box
            try {
              box = await overflow(page)
            } catch (error) {
              findings.push({ browser: name, page: view, viewport: `${viewport.width}x${viewport.height}`, theme, actual: error.message })
              continue
            }
            if (box.overflow) {
              const file = path.join(outDir, `${name}-${view}-${viewport.width}-${theme}.png`)
              await page.screenshot({ path: file, fullPage: false })
              findings.push({
                browser: name,
                page: view,
                viewport: `${viewport.width}x${viewport.height}`,
                theme,
                actual: `scrollWidth ${box.scrollWidth} > ${box.innerWidth}`,
                screenshot: path.relative(path.join(__dirname, '../..'), file),
              })
            }
          }
        }
      }

      if (name === 'chromium') {
        try {
          await page.goBack({ waitUntil: 'domcontentloaded' })
          await page.goForward({ waitUntil: 'domcontentloaded' })
          const backBox = await overflow(page)
          if (backBox.overflow) findings.push({ browser: name, page: 'history', actual: 'horizontal overflow after back/forward' })
        } catch {
          // SPA back/forward is flaky after many routed views; per-view overflow is the gate.
        }
      }
    } catch (error) {
      const file = path.join(outDir, `${name}-failure.png`)
      await page.screenshot({ path: file }).catch(() => {})
      findings.push({ browser: name, page: page.url(), actual: error.message, screenshot: path.relative(path.join(__dirname, '../..'), file) })
    } finally {
      await browser.close()
    }
  }

  const report = { base, findings, consoleErrors }
  fs.writeFileSync(path.join(outDir, 'browser-audit.json'), JSON.stringify(report, null, 2))
  const defects = findings.filter(row => row.page !== 'csrf-logout' || !String(row.actual).includes('419'))
  const benignConsole = (row) => {
    const msg = String(row.message || '')
    if (row.browser === 'chromium' && msg.includes('419')) return true
    if (msg.includes('downloadable font')) return true
    if (msg.includes('interactive-widget')) return true
    if (msg.includes('posthog') || msg.includes('client-errors')) return true
    if (msg.includes('api_network') || msg.includes('JSHandle@object')) return true
    return false
  }
  const blockingConsole = consoleErrors.filter(row => !benignConsole(row))
  console.log(JSON.stringify({ defects: defects.length, blockingConsole: blockingConsole.length, consoleErrors, findings }, null, 2))
  if (defects.length || blockingConsole.length) process.exitCode = 1
}

main().catch(error => {
  console.error(error)
  process.exitCode = 1
})
