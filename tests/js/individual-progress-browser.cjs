/* Render the shared Progress workspace with deterministic fixtures and no account writes. */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const { parse } = require('@vue/compiler-sfc')
const { chromium } = require('playwright')
const root = path.resolve(__dirname, '../..')
const read = file => fs.readFileSync(path.join(root, file), 'utf8')
const messages = JSON.parse(read('resources/js/locales/en.json'))
const compiled = ['ProgressWorkspace', 'IndividualProgressPage'].map(name => {
  const { descriptor, errors } = parse(read(`resources/js/components/dashboard/${name}.vue`))
  assert.deepEqual(errors, [])
  const script = descriptor.script.content.replace(/^import .*$/gm, '').replace('export default', 'return')
  return `const ${name} = (() => { ${script} })(); ${name}.template = ${JSON.stringify(descriptor.template.content)};`
}).join('\n')
const helpers = read('resources/js/scripts/dashboard/individualWeakAreas.js').replace(/export /g, '')
const href = goal => `/memorisation?setup=1&goal=${goal}`
const payload = {
  overview: { memorised: 2, revised: 1, wording_match: 83, chart: { sufficient: false, buckets: [] } },
  memorisation: {
    confirmed: 12, unfinished: [],
    surahs: [
      { surah_number: 1, surah_name: 'Al-Fatihah', surah_name_ar: 'الفاتحة', memorised: 2, total: 7, percent: 29, ranges: [{ from: 1, to: 2 }] },
      { surah_number: 2, surah_name: 'Al-Baqarah', surah_name_ar: 'البقرة', memorised: 6, total: 286, percent: 2, ranges: [{ from: 1, to: 6 }] },
      { surah_number: 112, surah_name: 'Al-Ikhlas', surah_name_ar: 'الإخلاص', memorised: 4, total: 4, percent: 100, ranges: [{ from: 1, to: 4 }] },
    ],
    recent: [1, 2, 3, 4].map(day => ({ label: `Al-Fatihah · ${day}`, at: `2026-12-0${day}`, href: href('memorise') })),
    continue_href: href('memorise'), start_href: href('memorise'),
  },
  revision: { unique_ayahs: 9, sessions: 3, ranges: [], recommendations: [], history: [{ label: 'Al-Ikhlas · 1–4', at: '2026-12-07', href: href('revise') }], start_href: href('revise') },
  ai: { completed: 1, average: 83, results: [{ id: 17, label: 'Al-Fatihah · 1–2', at: '2026-12-08', scored: true, accuracy: 83 }], start_href: href('test') },
  weak: {
    items: [1, 2].map(from => ({ surah_number: 1, from, label: `Al-Fatihah · ${from}`, status: 'needs_practice', latest_accuracy: 83, flagged_checks: from, persistent: from === 2, attempt_id: 17, reference_text: 'بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ', href_revise: href('revise'), href_retest: href('test') })),
    resolved: [{ surah_number: 112, from: 1, label: 'Al-Ikhlas · 1', href_revise: href('revise') }],
  },
  access: { trends: true, analytics: 'advanced' },
}

async function main() {
  const browser = await chromium.launch({ headless: true })
  const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } })
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  try {
    await page.route('**/*', route => route.abort())
    await page.route('http://progress.test/**', route => route.fulfill({ contentType: 'text/html', body: '<html lang="en" data-theme="light"><body><main class="user-dashboard learner-workspace teacher-dashboard is-individual-experience"><div id="app"></div></main></body></html>' }))
    await page.goto('http://progress.test/')
    for (const file of ['public/css/app.css', 'public/css/teacher-dashboard.css', 'public/css/student-dashboard.css', 'public/css/vue-styles.css', 'resources/js/views/progress-workspace.css']) {
      await page.addStyleTag({ content: read(file) })
    }
    await page.addStyleTag({ content: 'body { padding: 24px; } @media(max-width: 600px) { body { padding: 12px; } }' })
    await page.addScriptTag({ path: path.join(root, 'node_modules/vue/dist/vue.global.js') })
    await page.evaluate(data => { window.fixture = data; window.requests = []; window.events = []; window.exports = [] }, payload)
    await page.addScriptTag({ content: `
      const messages = ${JSON.stringify(messages)};
      const i18nMixin = { methods: {
        t(key, params = {}) { return String(key.split('.').reduce((v, k) => v?.[k], messages) ?? key).replace(/\\{(\\w+)\\}/g, (_, k) => params[k] ?? ''); },
        pluralCount(key, n) { return this.t(key + (n === 1 ? '_one' : '_other'), { n }); }
      }};
      const ProgressAnalyticsCharts = { template: '<div data-testid="charts">Chart fixture</div>' };
      const learningApi = {
        async getIndividualProgress(period) { window.requests.push(period); return structuredClone(window.fixture); },
        async getAdvancedAnalytics() { return null; },
        async exportIndividualReport(request) { window.exports.push(request); return { data: new Blob(['%PDF-1.4 fixture export payload for direct download'], { type: 'application/pdf' }), headers: {} }; }
      };
      ${helpers}
      ${compiled}
      window.vm = Vue.createApp(IndividualProgressPage, { initialTab: 'learning', onOpenAttempt: id => window.events.push(id) }).mount('#app');
    ` })
    const workspace = page.locator('.progress-workspace')
    const tabs = workspace.locator('.pw-navigation button')
    await workspace.locator('.pw-surah').first().waitFor()
    assert.ok(await workspace.locator('[data-testid="progress-back-memorisation"]').isVisible(), 'Back to Memorisation is visible on Learning')
    assert.match(await workspace.locator('[data-testid="progress-back-memorisation"]').getAttribute('href'), /^\/memorisation/)
    assert.deepEqual(await workspace.locator('.pw-total strong').allTextContents(), ['12', '1', '9'], 'Learning shows all-time totals and completed surahs')
    await workspace.getByRole('searchbox').fill('baqarah')
    assert.equal(await workspace.locator('.pw-surah').count(), 1)
    assert.match(await workspace.locator('.pw-surah a').getAttribute('href'), /surah=2&from=1&to=6/)
    await workspace.getByRole('searchbox').fill('الْبَقَرَة')
    assert.equal(await workspace.locator('.pw-surah').count(), 1, 'Arabic search ignores vowel marks')
    await workspace.getByRole('searchbox').fill('')
    await workspace.locator('.pw-filters button').nth(2).click()
    assert.equal(await workspace.locator('.pw-surah').count(), 1)
    assert.match(await workspace.locator('.pw-surah').textContent(), /Al-Ikhlas/)
    await workspace.locator('.pw-filters button').first().click()
    await workspace.locator('.pw-recent .pw-panel-link').click()
    assert.equal(await workspace.locator('.pw-timeline li').count(), 5)
    await workspace.locator('.pw-recent .pw-panel-link').click()
    assert.equal(await workspace.locator('.pw-timeline li').count(), 3)

    await tabs.nth(1).click()
    assert.equal(await workspace.locator('.pw-focus-row').count(), 2)
    assert.equal(await workspace.locator('.pw-focus-row').getByText('83%', { exact: true }).count(), 0, 'A check-wide score is not presented as an ayah score')
    await workspace.locator('.pw-focus-detail summary').first().click()
    await workspace.getByRole('button', { name: 'Open saved check' }).first().click()
    assert.deepEqual(await page.evaluate(() => window.events), [17])
    await workspace.locator('.pw-focus-metrics button').nth(1).click()
    assert.equal(await workspace.locator('.pw-focus-row').count(), 1)
    await workspace.locator('.pw-focus-metrics button').nth(2).click()
    assert.match(await workspace.locator('.pw-focus-row').textContent(), /Al-Ikhlas/)

    await tabs.nth(2).click()
    await workspace.locator('.pw-period button').first().click()
    await page.waitForFunction(() => window.requests.at(-1) === 'week')
    assert.match(page.url(), /progress_view=insights/)
    assert.match(page.url(), /window=week/)
    const download = page.waitForEvent('download')
    await workspace.locator('.pw-export').click()
    await download
    assert.deepEqual(await page.evaluate(() => window.exports), [{ type: 'advanced_analytics', range: 'all', format: 'pdf' }])
    assert.equal(await page.getByRole('dialog').count(), 0, 'Export starts without a report modal')
    await page.goBack()
    await page.waitForFunction(() => window.vm.windowId === 'month')
    await page.goBack()
    assert.equal(await tabs.nth(1).getAttribute('aria-current'), 'page')

    for (const width of [320, 390, 768, 1440]) {
      await page.setViewportSize({ width, height: 900 })
      for (const index of [0, 1, 2]) {
        await tabs.nth(index).click()
        await page.waitForTimeout(100)
        const fits = await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1)
        assert.ok(fits, `Progress section ${index} fits ${width}px`)
      }
    }
    await page.evaluate(() => window.vm.backMobileView())
    assert.equal(await tabs.first().getAttribute('aria-current'), 'page', 'Progress navigation returns to Learning')
    await page.evaluate(async () => {
      Object.assign(window.fixture.memorisation, { confirmed: 0, surahs: [], recent: [], unfinished: [] });
      Object.assign(window.fixture.weak, { items: [], resolved: [] });
      await window.vm.load();
    })
    assert.ok(await workspace.getByText('Your learning starts here', { exact: true }).isVisible())
    await tabs.nth(1).click()
    await workspace.locator('.pw-focus-metrics button').first().click()
    assert.ok(await workspace.getByText('Ready for your next check', { exact: true }).isVisible())
    assert.deepEqual(errors, [])
    console.log('individual-progress-browser.cjs: shared layout, search, filters, navigation, export, empty states and 320–1440px passed')
  } finally {
    await browser.close()
  }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
