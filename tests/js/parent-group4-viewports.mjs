import { chromium } from 'playwright'
import { mkdirSync, readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const outDir = join(root, 'tests/js/screenshots/group4-parent-ui')
mkdirSync(outDir, { recursive: true })

const widths = [320, 360, 375, 390, 412, 430, 540, 600, 768, 820, 1024, 1280, 1440, 1920, 2560, 3840]
const css = [
  readFileSync(join(root, 'public/css/teacher-dashboard.css'), 'utf8'),
  readFileSync(join(root, 'resources/js/styles/parent-workspace.css'), 'utf8'),
].map((sheet) => `<style>${sheet}</style>`).join('')

const html = `<!doctype html>
<html data-theme="light" dir="ltr">
<head>
  <meta charset="utf-8">
  ${css}
  <style>body{margin:0}</style>
</head>
<body>
  <div class="user-dashboard teacher-dashboard" data-platform-shell="parent" data-parent-nav="expanded" data-keyboard="closed">
    <div class="container-fluid user-dashboard__shell teacher-dashboard__shell">
      <div class="teacher-dashboard__layout">
        <div class="parent-sidebar">
          <nav class="teacher-nav-shell teacher-nav-shell--desktop" aria-label="Parent menu">
            <a class="teacher-nav__link is-active" href="#"><i class="bi bi-house"></i><span class="teacher-nav__label">Home</span></a>
            <a class="teacher-nav__link" href="#"><i class="bi bi-journal-check"></i><span class="teacher-nav__label">Homework</span></a>
            <a class="teacher-nav__link" href="#"><i class="bi bi-chat-left-text"></i><span class="teacher-nav__label">Messages</span></a>
            <a class="teacher-nav__link" href="#"><i class="bi bi-person"></i><span class="teacher-nav__label">Profile</span></a>
          </nav>
        </div>
        <main class="teacher-dashboard__main">
          <section class="parent-home parent-home-dashboard teacher-stack">
            <header class="teacher-hero parent-home-hero"><h1 class="teacher-hero__title">Welcome back, Amin</h1></header>
            <div class="parent-home-summary">
              <section class="parent-panel">
                <h2>Homework</h2>
                <dl class="parent-home-summary__stats">
                  <div class="parent-home-summary__stat"><dt><span class="parent-status is-ok">Completed</span></dt><dd>4</dd></div>
                  <div class="parent-home-summary__stat"><dt><span class="parent-status is-submitted">Awaiting review</span></dt><dd>1</dd></div>
                  <div class="parent-home-summary__stat"><dt><span class="parent-status is-late">Overdue</span></dt><dd>0</dd></div>
                  <div class="parent-home-summary__stat"><dt><span class="parent-status is-wait">In progress</span></dt><dd>2</dd></div>
                </dl>
              </section>
              <section class="parent-panel">
                <h2>Attendance</h2>
                <ul class="parent-home-attendance"><li><span class="parent-status is-ok">Present</span></li></ul>
              </section>
            </div>
            <div class="parent-home-columns parent-home-columns--split">
              <section class="teacher-pane parent-panel"><h2>Recent homework</h2><p>Al-Fatiha · due today</p><button class="btn btn-primary" type="button">Open homework</button></section>
              <section class="teacher-pane parent-panel"><h2>Teacher feedback</h2><p dir="auto">أحسنت، واصل المراجعة</p></section>
            </div>
          </section>
          <nav class="teacher-nav-shell teacher-nav-shell--mobile" aria-label="Parent menu">
            <a class="teacher-nav__link" href="#"><span class="teacher-nav__label">Home</span></a>
            <a class="teacher-nav__link" href="#"><span class="teacher-nav__label">Progress</span></a>
            <a class="teacher-nav__link" href="#"><span class="teacher-nav__label">Messages</span></a>
            <a class="teacher-nav__link" href="#"><span class="teacher-nav__label">Profile</span></a>
          </nav>
        </main>
      </div>
    </div>
  </div>
</body>
</html>`

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()
const failures = []

async function measure(width, height, name) {
  await page.setViewportSize({ width, height })
  const box = await page.evaluate(() => ({
    scroll: document.documentElement.scrollWidth,
    client: document.documentElement.clientWidth,
  }))
  if (box.scroll > box.client + 1) failures.push(`${name} overflow ${box.scroll} > ${box.client}`)
  return box
}

await page.setContent(html, { waitUntil: 'load' })
for (const width of widths) {
  await measure(width, 800, `${width}x800`)
}
await measure(844, 390, 'landscape-844x390')
await measure(390, 500, 'short-390x500')
await page.emulateMedia({ reducedMotion: 'reduce' })
await page.evaluate(() => { document.documentElement.dataset.theme = 'dark' })
await measure(390, 800, 'dark-390')
await page.screenshot({ path: join(outDir, 'home-390-dark.png') })
await page.evaluate(() => { document.documentElement.dataset.theme = 'light'; document.documentElement.dir = 'rtl' })
await measure(390, 800, 'rtl-390')
await page.screenshot({ path: join(outDir, 'home-390-rtl.png') })
await page.setViewportSize({ width: 320, height: 800 })
await page.screenshot({ path: join(outDir, 'home-320-light.png') })
await page.setViewportSize({ width: 768, height: 800 })
await page.evaluate(() => { document.documentElement.dir = 'ltr' })
await page.screenshot({ path: join(outDir, 'home-768-light.png') })
await page.setViewportSize({ width: 1440, height: 900 })
await page.screenshot({ path: join(outDir, 'home-1440-light.png') })

await browser.close()
if (failures.length) {
  console.error(failures.join('\n'))
  process.exit(1)
}
console.log(`parent-group4-viewports: ${widths.length + 4} checks, no horizontal overflow`)
