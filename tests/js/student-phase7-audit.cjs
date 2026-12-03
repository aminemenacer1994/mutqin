/* Read-only local student and teacher visual audit. Screenshots go to /tmp. */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const { chromium } = require('playwright')

const base = process.env.MUTQIN_QA_BASE || 'http://127.0.0.1:8000'
const phase = process.argv.includes('--after') ? 'after' : 'before'
const out = path.join(process.env.MUTQIN_QA_SHOTS || '/tmp/mutqin-phase7', phase)
const widths = [320, 375, 390, 430, 768, 1024, 1440, 1920]
const panes = ['home', 'learning', 'practice', 'progress', 'activity', 'messages', 'settings']
const paneSelectors = {
  home: '#dash-home', learning: '#dash-welcome-heading', practice: '#dash-practice',
  progress: '.student-progress__chrome', activity: '#dash-activity', messages: '#dash-messages', settings: '#dash-settings',
}

async function login(page, role) {
  await page.goto(`${base}/login`)
  await page.locator('input[type=email]').fill(process.env[`MUTQIN_QA_${role.toUpperCase()}_EMAIL`] || `org.demo.halaqa.${role === 'student' ? 'student1' : 'teacher'}@example.com`)
  await page.locator('input[type=password]').fill(process.env.MUTQIN_QA_PASSWORD || 'OrganisationDemo1!')
  await page.getByRole('button', { name: /login/i }).click()
  await page.waitForURL(url => url.pathname !== '/login')
}

async function sample(page, route, section, width, theme) {
  await page.setViewportSize({ width, height: 900 })
  await page.evaluate(value => { document.documentElement.dataset.theme = value; window.scrollTo(0, 0) }, theme)
  await page.waitForTimeout(80)
  const geometry = await page.evaluate(() => {
    const visible = el => el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden'
    const selector = 'main input, main select, main textarea, main button, main a'
    const outside = [...document.querySelectorAll(selector)].filter(visible).filter(el => {
      const r = el.getBoundingClientRect()
      return r.right > innerWidth + 2 || r.left < -2
    }).slice(0, 8).map(el => ({ tag: el.tagName, text: el.textContent.trim().slice(0, 32), className: el.className }))
    const mobileNav = [...document.querySelectorAll('.teacher-nav-shell--mobile .teacher-nav__link')].filter(visible)
    const navHeights = mobileNav.map(el => Math.round(el.getBoundingClientRect().height))
    return {
      overflow: document.documentElement.scrollWidth - innerWidth,
      outside,
      mobileNavMin: navHeights.length ? Math.min(...navHeights) : null,
      viewport: innerWidth,
      bodyScroll: document.body.scrollHeight > innerHeight,
      reducedMotion: matchMedia('(prefers-reduced-motion: reduce)').matches,
    }
  })
  const row = { route, section, width, theme, ...geometry }
  if ([390, 1440].includes(width) && ['home', 'practice', 'progress', 'settings', 'memorisation', 'profile', 'teacher'].includes(section)) {
    await page.screenshot({ path: path.join(out, `${section}-${width}-${theme}.png`), fullPage: true, animations: 'disabled' })
  }
  return row
}

async function main() {
  fs.mkdirSync(out, { recursive: true })
  const browser = await chromium.launch({ headless: true })
  const report = { phase, rows: [], errors: [], routeFailures: [] }
  try {
    const student = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' })
    student.on('pageerror', error => report.errors.push(`student: ${error.message}`))
    await login(student, 'student')
    for (const pane of panes) {
      const response = await student.goto(`${base}/dashboard?tab=${pane}`)
      if (response?.status() >= 400) report.routeFailures.push(`/dashboard?tab=${pane}: ${response.status()}`)
      await student.locator(paneSelectors[pane]).waitFor({ state: 'visible' })
      for (const width of widths) for (const theme of ['light', 'dark']) {
        report.rows.push(await sample(student, `/dashboard?tab=${pane}`, pane, width, theme))
      }
    }
    for (const [route, section] of [['/progress', 'progress-route'], ['/memorisation', 'memorisation'], ['/profile', 'profile'], ['/hifz-examination', 'examination']]) {
      const response = await student.goto(`${base}${route}`, { waitUntil: 'domcontentloaded' })
      if (response?.status() >= 400) report.routeFailures.push(`${route}: ${response.status()}`)
      await student.waitForTimeout(300)
      for (const width of widths) for (const theme of ['light', 'dark']) {
        report.rows.push(await sample(student, route, section, width, theme))
      }
    }
    const teacher = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' })
    teacher.on('pageerror', error => report.errors.push(`teacher: ${error.message}`))
    await login(teacher, 'teacher')
    await teacher.goto(`${base}/teacher`)
    await teacher.locator('.teacher-dashboard__main').waitFor()
    for (const width of widths) for (const theme of ['light', 'dark']) {
      report.rows.push(await sample(teacher, '/teacher', 'teacher', width, theme))
    }
  } finally {
    fs.writeFileSync(path.join(out, 'report.json'), JSON.stringify(report, null, 2))
    await browser.close()
  }
  const issues = report.rows.filter(row => row.overflow > 1 || row.outside.length || (row.mobileNavMin !== null && row.mobileNavMin < 44))
  console.log(JSON.stringify({ phase, cases: report.rows.length, issueCount: issues.length, issues: issues.slice(0, 25), errors: report.errors, routeFailures: report.routeFailures, screenshots: out }, null, 2))
  if (phase === 'after') {
    assert.deepEqual(report.routeFailures, [])
    assert.deepEqual(report.errors, [])
    assert.deepEqual(issues, [])
  }
}

main().catch(error => { console.error(error); process.exitCode = 1 })
