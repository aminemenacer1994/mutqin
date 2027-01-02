/* Visual contracts shared by student and teacher workspaces. No account writes. */
const { chromium } = require('playwright')
const fs = require('node:fs')
const path = require('node:path')
const assert = require('node:assert/strict')
const base = process.env.MUTQIN_QA_BASE || 'http://localhost:8000'
const out = path.resolve('scratch/student-redesign/teacher-parity')
const report = { cases: [], failures: [], errors: [] }
async function open(browser, role, email, route) {
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' })
  page.on('pageerror', e => report.errors.push(`${role}: ${e.message}`))
  await page.route('**/api/profile/locale', r => r.fulfill({ json: { success: true } }))
  await page.goto(`${base}/login`)
  await page.locator('input[type=email]').fill(email)
  await page.locator('input[type=password]').fill('OrganisationDemo1!')
  await page.getByRole('button', { name: /login/i }).click()
  await page.waitForURL(u => u.pathname !== '/login')
  await page.goto(`${base}${route}`)
  await page.locator('.teacher-hero__title').waitFor()
  if (role === 'student') await page.waitForFunction(() => !document.querySelector('user-dashboard')?._vnode?.component?.subTree?.component?.proxy?.supportLoading)
  return page
}
async function visual(page) {
  return page.evaluate(() => {
    const visible = e => e?.getClientRects().length && getComputedStyle(e).visibility !== 'hidden'
    const node = selector => [...document.querySelectorAll(selector)].find(visible)
    const rect = selector => { const e = node(selector); const r = e?.getBoundingClientRect(); return r ? { x: r.x, width: r.width } : null }
    const style = (selector, props) => { const e = node(selector); if (!e) return null; const s = getComputedStyle(e); return Object.fromEntries(props.map(p => [p, s[p]])) }
    return {
      shell: rect('.teacher-dashboard__shell'), main: rect('.teacher-dashboard__main'), sidebar: rect('.teacher-nav-shell--desktop'),
      nav: style('.teacher-nav__link.is-active', ['backgroundImage','backgroundColor','color','borderRadius','fontSize','fontWeight']),
      title: style('.teacher-hero__title', ['fontFamily','fontSize','fontWeight','lineHeight','letterSpacing']),
      hero: style('.teacher-hero', ['backgroundImage','backgroundColor','borderRadius','borderColor','boxShadow','paddingTop','paddingLeft']),
      paneTitle: style('.teacher-pane__title', ['fontFamily','fontSize','fontWeight','lineHeight']),
      pane: style('.teacher-pane', ['backgroundImage','backgroundColor','borderRadius','borderColor','boxShadow']),
      bottom: style('.teacher-nav-shell--mobile .teacher-nav', ['backgroundImage','backgroundColor','borderRadius','boxShadow']),
      overflow: document.documentElement.scrollWidth - innerWidth,
      role: node('[data-platform-shell]')?.dataset.platformShell,
    }
  })
}
async function main() {
  fs.mkdirSync(out, { recursive: true })
  const browser = await chromium.launch()
  try {
    const teacher = await open(browser, 'teacher', 'org.demo.halaqa.teacher@example.com', '/teacher')
    const student = await open(browser, 'student', 'org.demo.halaqa.student1@example.com', '/dashboard')
    for (const locale of ['en','ar']) {
      await Promise.all([teacher,student].map(p => p.evaluate(l => window.mutqinSetLocale(l), locale)))
      for (const theme of ['light','dark']) {
        await Promise.all([teacher,student].map(p => p.evaluate(t => { document.documentElement.dataset.theme=t }, theme)))
        for (const width of [320,375,390,430,768,1024,1440,1920]) {
          await Promise.all([teacher,student].map(p => p.setViewportSize({ width, height: 900 })))
          await student.waitForTimeout(150)
          const [reference, actual] = await Promise.all([visual(teacher), visual(student)])
          const key = `${width}-${theme}-${locale}`
          report.cases.push({ key, reference, actual })
          for (const part of ['nav','title','hero','pane','paneTitle','bottom']) {
            if (JSON.stringify(reference[part]) !== JSON.stringify(actual[part])) report.failures.push(`${key}: ${part} differs`)
          }
          for (const part of ['shell','main','sidebar']) {
            const a = actual[part], r = reference[part]
            if (Boolean(a) !== Boolean(r) || (a && (Math.abs(a.x-r.x)>1 || Math.abs(a.width-r.width)>1))) report.failures.push(`${key}: ${part} geometry differs`)
          }
          if (actual.overflow > 1) report.failures.push(`${key}: student overflow`)
          if (actual.role !== 'student') report.failures.push(`${key}: student role marker changed`)
          if ([390,1440].includes(width)) for (const [role,page] of [['teacher',teacher],['student',student]]) await page.screenshot({ path:path.join(out,`${role}-${key}.png`),fullPage:true })
        }
      }
    }
    await Promise.all([teacher,student].map(p => p.evaluate(() => { window.mutqinSetLocale('en'); document.documentElement.dataset.theme='light' })))
    for (const width of [390,1440]) {
      await Promise.all([teacher,student].map(p => p.setViewportSize({width,height:900})))
      await teacher.locator('[data-teacher-nav=assignments]:visible').click()
      await student.locator('[data-teacher-nav=learning]:visible').click()
      const selector = width < 992 ? '.teacher-homework-card' : '.teacher-table--homework'
      await Promise.all([teacher,student].map(p => p.locator(selector+':visible').first().waitFor()))
      const readSurface = p => p.locator(selector+':visible').first().evaluate(e => {
        const s=getComputedStyle(e)
        return Object.fromEntries(['backgroundColor','backgroundImage','borderColor','borderRadius','boxShadow','fontFamily','fontSize'].map(k=>[k,s[k]]))
      })
      const [reference,actual]=await Promise.all([readSurface(teacher),readSurface(student)])
      report.cases.push({key:`assignments-${width}`,reference,actual})
      if(JSON.stringify(reference)!==JSON.stringify(actual))report.failures.push(`assignments-${width}: shared assignment surface differs`)
      for (const part of ['.teacher-page-header__title', '.teacher-search']) {
        const read = p => p.locator(part+':visible').first().evaluate(e => {
          const s = getComputedStyle(e)
          return Object.fromEntries(['backgroundColor','borderRadius','boxShadow','fontFamily','fontSize','fontWeight'].map(k => [k,s[k]]))
        })
        const [reference, actual] = await Promise.all([read(teacher), read(student)])
        if (JSON.stringify(reference) !== JSON.stringify(actual)) report.failures.push(`assignments-${width}: ${part} differs`)
      }
      await Promise.all([teacher, student].map(p => p.evaluate(() => window.scrollTo(0, 0))))
      for(const [role,page] of [['teacher',teacher],['student',student]])await page.screenshot({path:path.join(out,`${role}-assignments-${width}.png`),fullPage:true})
    }
  } finally {
    await browser.close()
    fs.writeFileSync(path.join(out,'report.json'), JSON.stringify(report,null,2))
    console.log(JSON.stringify({cases:report.cases.length,failures:report.failures,errors:report.errors},null,2))
  }
  assert.deepEqual(report.errors,[])
  assert.deepEqual(report.failures,[])
}
main().catch(e=>{console.error(e);process.exitCode=1})
