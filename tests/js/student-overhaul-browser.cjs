/* Local, read-only visual audit. Run with --baseline before building changes. */
const fs = require('node:fs')
const path = require('node:path')
const assert = require('node:assert/strict')
const { chromium } = require('playwright')
const base = process.env.MUTQIN_QA_BASE || 'http://localhost:8001'
const demoPassword = process.env.MUTQIN_PLATFORM_DEMO_PASSWORD || process.env.MUTQIN_QA_PASSWORD || 'PlatformDemo1!'
const phase = process.argv.includes('--baseline') ? 'before' : 'after'
const root = path.join(__dirname, 'screenshots/student-overhaul')
const out = path.join(root, phase)
const accounts = {
  student: ['platform.demo.student.01@mutqin.test', demoPassword, '/dashboard'],
  teacher: ['platform.demo.teacher.01@mutqin.test', demoPassword, '/teacher'],
  parent: ['platform.demo.parent.01@mutqin.test', demoPassword, '/parent'],
}
const panes = ['home', 'learning', 'progress', 'messages', 'settings']

async function openStudentPane(page, pane) {
  const labels = {
    home: 'Home',
    learning: /^(Homework|My learning|Learning)/,
    progress: 'Progress',
    messages: /^(Messages|Inbox|Notes)/,
  }
  if (pane === 'settings') {
    const more = page.locator('.teacher-nav-shell:visible button').filter({ hasText: /^More$/i })
    if (await more.count()) {
      await more.first().click()
      const profile = page.locator('.teacher-nav__admin-sheet').getByRole('button', { name: /profile|settings/i })
      if (await profile.count()) {
        await profile.first().click()
        await page.waitForTimeout(300)
        return true
      }
    }
    const desktopSettings = page.locator('.teacher-nav-shell--desktop').getByRole('button', { name: /settings|profile/i })
    if (await desktopSettings.count()) {
      await desktopSettings.first().click()
      return true
    }
    return false
  }
  const nav = page.locator('.teacher-nav-shell:visible')
  const button = nav.locator('button').filter({ hasText: labels[pane] })
  if (!(await button.count())) return false
  await button.first().click()
  return true
}
function measure() {
  const visible = el => el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden'
  const style = selector => {
    const el = [...document.querySelectorAll(selector)].find(visible)
    if (!el) return null
    const s = getComputedStyle(el), r = el.getBoundingClientRect()
    return Object.fromEntries(['fontFamily','fontSize','fontWeight','lineHeight','padding','gap','borderRadius','borderColor','backgroundColor','backgroundImage','boxShadow'].map(k => [k, s[k]]).concat([['width',r.width],['top',r.top],['height',r.height]]))
  }
  const header = document.querySelector('.app-navbar')
  const metrics = [...document.querySelectorAll('.teacher-metric__copy')].filter(visible).map(el => ({width:el.getBoundingClientRect().width, text:el.textContent.trim()}))
  return {
    overflow: document.documentElement.scrollWidth - innerWidth,
    shell: style('.teacher-dashboard__shell'), main: style('.teacher-dashboard__main'),
    font: style('main'), heading: style('h1'),
    nav: style('.teacher-nav-shell--desktop .teacher-nav__link.is-active, .teacher-nav-shell--mobile .teacher-nav__link.is-active'),
    pane: style('.teacher-pane'), button: style('.btn-primary'),
    headerBottom:header?.getBoundingClientRect().bottom || 0,
    metricCopies:metrics,
  }
}
async function main() {
  fs.mkdirSync(out, {recursive:true})
  const browser = await chromium.launch({headless:true})
  const report = {phase, cases:[], errors:[], blockers:[]}
  try {
    for (const [role, [email,password,url]] of Object.entries(accounts)) {
      const context = await browser.newContext({viewport:{width:1440,height:1000}, reducedMotion:'reduce'})
      const page = await context.newPage()
      page.on('pageerror', e => report.errors.push({role,error:e.message}))
      await page.goto(`${base}/login`)
      await page.locator('input[type=email]').fill(email)
      await page.locator('input[type=password]').fill(password)
      await page.getByRole('button',{name:/login/i}).click()
      await page.waitForURL(u => u.pathname !== '/login', {timeout:20000, waitUntil:'domcontentloaded'})
      await page.goto(`${base}${url}`)
      await page.locator('.teacher-nav-shell--desktop').waitFor()
      await page.evaluate(() => document.fonts.ready)
      if(role==='student') await page.waitForFunction(() => {
        const vm = document.querySelector('user-dashboard')?._vnode?.component?.subTree?.component?.proxy
        return vm && !vm.supportLoading
      })
      for (const width of [1920,1440,1280,1024,768,430,390,375,320]) {
        await page.setViewportSize({width,height:1000})
        for (const theme of ['light','dark']) {
          await page.evaluate(t => {document.documentElement.dataset.theme=t},theme)
          for (const pane of role === 'student' ? panes : ['home']) {
            if (role === 'student') {
              if (!(await openStudentPane(page, pane))) {
                report.blockers.push(`${role}/${width}/${pane}: navigation unavailable`)
                continue
              }
            }
            await page.evaluate(() => {window.scrollTo(0,0); document.activeElement?.blur()})
            await page.waitForTimeout(400)
            const key = `${role}-${pane}-${width}-${theme}`
            const data = await page.evaluate(measure)
            report.cases.push({key,role,pane,width,theme,...data})
            if ([1440,390].includes(width) || (role==='student' && pane==='home')) {
              await page.screenshot({path:path.join(out,`${key}.png`),fullPage:true,animations:'disabled'})
            }
          }
        }
      }
      if (role === 'student') {
        report.breakpoints = []
        for (const width of [992,991]) {
          await page.setViewportSize({width,height:844})
          await page.evaluate(() => window.scrollTo(0,500))
          await page.waitForTimeout(200)
          const desktop = await page.locator('.teacher-nav-shell--desktop').isVisible()
          assert.equal(desktop,width===992,'Navigation changes at the shared 992px breakpoint')
          if (desktop) {
            const navTop = await page.locator('.teacher-nav-shell--desktop').evaluate(e=>e.getBoundingClientRect().top)
            const headerBottom = await page.locator('.app-navbar').evaluate(e=>e.getBoundingClientRect().bottom)
            assert.ok(navTop >= headerBottom,'Sticky navigation clears the application header')
          }
          report.breakpoints.push({width,desktop})
        }
        await context.close()
        const navContext = await browser.newContext({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' })
        const navPage = await navContext.newPage()
        navPage.on('pageerror', e => report.errors.push({ role: 'student', error: e.message }))
        await navPage.goto(`${base}/login`)
        await navPage.locator('input[type=email]').fill(accounts.student[0])
        await navPage.locator('input[type=password]').fill(accounts.student[1])
        await navPage.getByRole('button', { name: /login/i }).click()
        await navPage.waitForURL(u => u.pathname !== '/login', { timeout: 20000, waitUntil: 'domcontentloaded' })
        await navPage.goto(`${base}/dashboard?tab=progress`, { waitUntil: 'domcontentloaded' })
        await navPage.waitForFunction(() => {
          const el = document.getElementById('dash-progress')
          return el && getComputedStyle(el).display !== 'none' && el.getClientRects().length > 0
        }, null, { timeout: 45000 })
        const learningNav = navPage.locator('.teacher-nav-shell:visible button').filter({ hasText: /^(Homework|My learning|Learning)/i })
        assert.ok(await learningNav.count(), 'My Learning navigation is available for history checks')
        await learningNav.first().click()
        await navPage.goBack()
        await navPage.waitForFunction(() => {
          const el = document.getElementById('dash-progress')
          return el && getComputedStyle(el).display !== 'none' && el.getClientRects().length > 0
        }, null, { timeout: 45000 })
        assert.ok(navPage.url().includes('tab=progress'), 'Browser back restores the Progress deep link')
        report.navigation = { deepLink: true, back: true }
        await navPage.evaluate(() => { document.documentElement.dir = 'rtl'; document.documentElement.lang = 'ar' })
        await navPage.screenshot({ path: path.join(out, 'student-progress-390-rtl.png'), fullPage: true })
        report.rtlOverflow = await navPage.evaluate(() => document.documentElement.scrollWidth - innerWidth)
        await navContext.close()
      }
      await context.close()
    }
  } finally {
    await browser.close()
    fs.writeFileSync(path.join(out,'report.json'),JSON.stringify(report,null,2))
  }
  console.log(JSON.stringify({phase,cases:report.cases.length,errors:report.errors,blockers:report.blockers,overflow:report.cases.filter(c=>c.overflow>1).map(c=>c.key),narrowMetrics:report.cases.filter(c=>c.metricCopies.some(m=>m.width<70)).map(c=>c.key)},null,2))
  if (phase === 'after') {
    assert.deepEqual(report.errors,[],'No JavaScript exceptions')
    assert.deepEqual(report.blockers,[],'All required destinations are available')
    assert.ok(report.cases.every(c=>c.overflow<=1),'No page horizontal overflow')
    assert.ok(report.cases.filter(c=>c.role==='student').every(c=>c.metricCopies.every(m=>m.width>=70)),'Metric labels have natural wrapping space')
    assert.ok(report.rtlOverflow<=1,'RTL does not overflow')
    for (const student of report.cases.filter(c=>c.role==='student' && c.pane==='home')) {
      const teacher = report.cases.find(c=>c.role==='teacher' && c.width===student.width && c.theme===student.theme)
      for (const field of ['font','nav','pane','heading']) {
        for (const prop of ['fontFamily','fontSize','fontWeight','lineHeight','padding','borderRadius','backgroundColor','backgroundImage','boxShadow']) {
          assert.equal(student[field]?.[prop],teacher[field]?.[prop],`${student.key}: shared ${field}.${prop}`)
        }
      }
    }
    console.log('Student/reference sampled primitives match; responsive navigation passed. Protected-role preservation requires separate source and regression evidence.')
  }
}
main().catch(e=>{console.error(e);process.exitCode=1})
