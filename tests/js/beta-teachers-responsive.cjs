/* Isolated, read-only component previews. All identities and API responses below
   are fixtures; this test never connects to application data or authenticates. */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const os = require('node:os')
const path = require('node:path')
const http = require('node:http')
const webpack = require('webpack')
const { VueLoaderPlugin } = require('vue-loader')
const { chromium } = require('playwright')
const root = path.resolve(__dirname, '../..')
const output = fs.mkdtempSync(path.join(os.tmpdir(), 'mutqin-beta-preview-'))
const fixture = {
  roster_available: true, limitation: 'Illustrative preview fixtures only.', timezone: 'Europe/London',
  metrics: { invited: 40, registered: 24, added_students: 12, assigned_homework: 8 },
  data: [
    { id: 1, name: 'Ahmed Hassan', email: 'ahmed@example.com', registered: true, registered_at: '2026-12-30T10:00:00Z', student_count: 8, homework_count: 12, last_login_at: '2026-12-31T12:00:00Z', last_active_at: '2027-01-02T11:50:00Z' },
    { id: 2, name: 'Yusuf Khan', email: 'yusuf@example.com', registered: true, registered_at: '2026-12-29T10:00:00Z', student_count: 3, homework_count: 0, last_login_at: '2027-01-01T12:00:00Z', last_active_at: '2027-01-02T11:00:00Z' },
    { id: 3, name: 'Aisha Omar', email: 'aisha@example.com', registered: true, registered_at: '2026-12-28T10:00:00Z', student_count: 0, homework_count: 0, last_login_at: null, last_active_at: null },
    { id: 4, name: 'Fatima Noor', email: 'fatima@example.com', registered: false, registered_at: null, student_count: null, homework_count: null, last_login_at: null, last_active_at: null },
    { id: 5, name: 'A teacher with a very long name that wraps naturally across several lines', email: 'long.teacher.address.with.no.spaces.and.extra.characters@example.com', registered: true, registered_at: '2026-12-27T10:00:00Z', student_count: 0, homework_count: 0, last_login_at: null, last_active_at: null },
  ],
  meta: { current_page: 1, last_page: 2, total: 24, from: 1, to: 5 },
}
fixture.data.sort((a, b) => Number(b.registered) - Number(a.registered) || String(b.registered_at).localeCompare(String(a.registered_at)) || a.id - b.id)
async function main() {
  fs.writeFileSync(path.join(output, 'entry.js'), `import { createApp, h } from ${JSON.stringify(path.join(root, 'node_modules/vue/dist/vue.esm-bundler.js'))}; import Component from ${JSON.stringify(path.join(root, 'resources/js/views/AdminBetaTeachers.vue'))}; createApp({ render: () => h(Component, { auth: { locale: 'en', api_url: '/admin/beta-teachers/data' } }) }).mount('#app');`)
  await new Promise((resolve, reject) => webpack({ mode: 'development', devtool: false, context: root, entry: path.join(output, 'entry.js'), output: { path: output, filename: 'preview.js' }, resolve: { modules: [path.join(root, 'node_modules')] }, resolveLoader: { modules: [path.join(root, 'node_modules')] }, module: { rules: [{ test: /\.vue$/, loader: 'vue-loader' }, { test: /\.css$/, use: ['style-loader', 'css-loader'] }] }, plugins: [new VueLoaderPlugin(), new webpack.DefinePlugin({ __VUE_OPTIONS_API__: true, __VUE_PROD_DEVTOOLS__: false, __VUE_PROD_HYDRATION_MISMATCH_DETAILS__: false })] }, (error, stats) => error || stats.hasErrors() ? reject(error || new Error(stats.toString({ all: false, errors: true }))) : resolve()))
  const server = http.createServer((req, res) => {
    if (req.url === '/base.css') { res.setHeader('Content-Type', 'text/css; charset=utf-8'); return res.end(fs.readFileSync(path.join(process.env.MUTQIN_QA_BUILT_PUBLIC || path.join(root, 'public'), 'css/app.css'))) }
    if (req.url === '/preview.js') { res.setHeader('Content-Type', 'text/javascript; charset=utf-8'); return res.end(fs.readFileSync(path.join(output, 'preview.js'))) }
    res.setHeader('Content-Type', 'text/html; charset=utf-8'); res.end('<!doctype html><html lang="en"><head><meta charset="utf-8"><link rel="stylesheet" href="/base.css"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font-family:system-ui,sans-serif;background:white} .preview-header{display:flex;justify-content:space-between;padding:18px 24px;border-bottom:1px solid #e4e7e5;color:#252a28}.visually-hidden{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}</style></head><body><header class="preview-header"><strong>Mutqin</strong><span>Admin</span></header><main id="mainContent"><div id="app"></div></main><script src="/preview.js"></script></body></html>')
  })
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve))
  const browser = await chromium.launch({ headless: true })
  const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } })
  await context.addInitScript(() => { const Original = Date; window.Date = class extends Original { constructor(...args) { super(...(args.length ? args : ['2027-01-02T12:00:00Z'])) } static now() { return new Original('2027-01-02T12:00:00Z').getTime() } } })
  const page = await context.newPage()
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  let mode = 'normal'; const queries = []
  await page.route('**/admin/beta-teachers/data?*', async route => {
    const params = new URL(route.request().url()).searchParams; queries.push(Object.fromEntries(params))
    if (mode === 'loading') await new Promise(resolve => setTimeout(resolve, 800))
    if (mode === 'error') return route.fulfill({ status: 500, json: { message: 'Test failure' } })
    const result = structuredClone(fixture)
    if (mode === 'fallback') { result.roster_available = false; result.metrics.invited = null; result.limitation = 'Registered teachers only. No verified invitation roster is available.' }
    if (mode === 'empty' || params.get('search') === 'missing' || (mode === 'fallback' && params.get('filter') === 'unregistered')) { result.data = []; result.meta = { current_page: 1, last_page: 1, total: 0, from: null, to: null } }
    if (params.get('page') === '2' && result.data.length) result.meta = { current_page: 2, last_page: 2, total: 24, from: 21, to: 24 }
    return route.fulfill({ json: result })
  })
  try {
    await page.goto(`http://127.0.0.1:${server.address().port}`)
    await page.getByRole('status').filter({ hasText: 'Showing' }).waitFor()
    assert.equal(queries[0].sort, 'registered_at'); assert.equal(queries[0].direction, 'desc')
    for (const width of [1440, 1024, 768, 390, 320]) {
      await page.setViewportSize({ width, height: width < 768 ? 844 : 1000 })
      const desktop = width >= 1024
      assert.equal(await page.locator('.beta-directory__table').isVisible(), desktop)
      assert.equal(await page.locator('.beta-directory__mobile').isVisible(), !desktop)
      const geometry = await page.evaluate(() => ({ overflow: document.documentElement.scrollWidth > innerWidth, smallControls: [...document.querySelectorAll('.beta-directory button,.beta-directory input,.beta-directory select,.beta-directory summary')].filter(e => e.getClientRects().length).filter(e => e.getBoundingClientRect().height < 44).length }))
      assert.deepEqual(geometry, { overflow: false, smallControls: 0 }, `${width}px layout and tap targets`)
      const visibleRoot = page.locator(desktop ? '.beta-directory__table' : '.beta-directory__mobile')
      const summary = visibleRoot.locator('summary').first()
      await summary.focus(); await page.keyboard.press('Enter')
      await visibleRoot.locator('details[open] time').first().waitFor({ state: 'visible' })
      assert.match(await visibleRoot.locator('details[open] time').first().innerText(), /2026/)
      await summary.click()
      await page.screenshot({ path: path.join(output, `teachers-${width}.png`), fullPage: true })
    }
    await page.getByRole('searchbox').fill('missing')
    await page.getByText('No teachers match your search and filter.').waitFor()
    await page.screenshot({ path: path.join(output, 'empty-320.png'), fullPage: true })
    await page.getByRole('searchbox').fill('')
    await page.locator('.beta-directory__mobile li').first().waitFor()
    await page.getByLabel('Filter teachers', { exact: true }).selectOption('homework')
    await page.getByRole('button', { name: 'Next page' }).click()
    await page.getByText('Showing 21–24 of 24').waitFor()
    const beforeResize = queries.length
    await page.setViewportSize({ width: 1440, height: 1000 })
    assert.equal(queries.length, beforeResize, 'resizing does not refetch/reset state')
    assert.equal(await page.getByLabel('Filter teachers', { exact: true }).inputValue(), 'homework')
    await page.getByRole('button', { name: /Last login/ }).click()
    await page.waitForFunction(() => document.querySelector('th[aria-sort="descending"]')?.textContent.includes('Last login'))
    assert.equal(queries.at(-1).sort, 'last_login_at'); assert.equal(queries.at(-1).page, '1')
    mode = 'error'; await page.getByRole('button', { name: 'Refresh teachers' }).click()
    await page.getByRole('alert').waitFor()
    for (const width of [1440, 320]) { await page.setViewportSize({ width, height: 900 }); await page.screenshot({ path: path.join(output, `error-${width}.png`), fullPage: true }); assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false) }
    mode = 'loading'; await page.getByRole('button', { name: 'Try again' }).click()
    await page.getByText('Loading teachers…').waitFor(); await page.screenshot({ path: path.join(output, 'loading-320.png') })
    await page.locator('.beta-directory__mobile li').first().waitFor()
    mode = 'fallback'; await page.getByRole('button', { name: 'Refresh teachers' }).click()
    await page.getByText('Unavailable', { exact: true }).waitFor()
    await page.getByLabel('Filter teachers', { exact: true }).selectOption('unregistered')
    await page.getByText('Unregistered invitees are unavailable without a verified invitation roster.').waitFor()
    await page.screenshot({ path: path.join(output, 'roster-unavailable-320.png'), fullPage: true })
    assert.deepEqual(errors, [])
    console.log(`PASS: 1440, 1024, 768, 390, 320px; long names/emails, zero/unknown/unregistered states, keyboard/tap timestamps, shared resizing state, sorting, pagination, empty/error/loading. Previews: ${output}`)
  } finally { await browser.close(); await new Promise(resolve => server.close(resolve)) }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
