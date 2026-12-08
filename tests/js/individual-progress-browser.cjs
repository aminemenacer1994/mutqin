/* Render the real progress SFCs with deterministic API fixtures; no account or DB writes. */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const { parse } = require('@vue/compiler-sfc')
const { chromium } = require('playwright')
const root = path.resolve(__dirname, '../..')
const read = file => fs.readFileSync(path.join(root, file), 'utf8')
const messages = JSON.parse(read('resources/js/locales/en.json'))
const components = [
  ['AppStatus', 'AppStatus'],
  ['TeacherEmpty', 'teacher/TeacherEmpty'],
  ['TeacherWorkspaceSkeleton', 'teacher/TeacherWorkspaceSkeleton'],
  ['TeacherPageHeader', 'teacher/TeacherPageHeader'],
  ['WorkspaceFilterTabs', 'shared/WorkspaceFilterTabs'],
  ['IndividualMobileProgress', 'dashboard/IndividualMobileProgress'],
  ['IndividualProgressPage', 'dashboard/IndividualProgressPage'],
]
const compiled = components.map(([name, file]) => {
  const { descriptor, errors } = parse(read(`resources/js/components/${file}.vue`))
  assert.deepEqual(errors, [])
  const script = descriptor.script.content.replace(/^import .*$/gm, '').replace('export default', 'return')
  return `const ${name} = (() => { ${script} })(); ${name}.template = ${JSON.stringify(descriptor.template.content)};`
}).join('\n')
const helpers = ['individualWeakAreas', 'progressView'].map(file => read(`resources/js/scripts/dashboard/${file}.js`).replace(/export /g, '')).join('\n')
const href = goal => `/memorisation?setup=1&goal=${goal}`
const payload = {
  overview: { memorised: 2, revised: 1, wording_match: 83, chart: { sufficient: false, buckets: [] } },
  memorisation: { confirmed: 12, surahs_practised: 3, duration_seconds: 2460, surahs: [], unfinished: [], recent: [{ label: 'Al-Fatihah · 1–5', at: '2026-12-08', href: href('memorise') }], continue_href: href('memorise'), start_href: href('memorise') },
  revision: { unique_ayahs: 9, sessions: 3, ranges: [], recommendations: [], history: [{ label: 'Al-Ikhlas · 1–4', at: '2026-12-07', href: href('revise') }], start_href: href('revise') },
  ai: { completed: 1, average: 83, trends: [], results: [], start_href: href('test') },
  weak: { items: [1, 2].map(from => ({ surah_number: 1, from, label: `Al-Fatihah · ${from}`, status: 'needs_practice', latest_accuracy: 83, flagged_checks: 1, attempt_id: 17, reference_text: from === 1 ? 'بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ' : 'الْحَمْدُ لِلَّهِ رَبِّ الْعَالَمِينَ', words: [], href_revise: href('revise'), href_practise: href('memorise'), href_retest: href('test') })), resolved: [] },
  access: { trends: true, analytics: 'advanced', upgrade_prompt: false },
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
    for (const file of ['public/css/app.css', 'public/css/teacher-dashboard.css', 'public/css/student-dashboard.css', 'public/css/vue-styles.css', 'resources/js/views/individual-progress.css', 'resources/js/views/individual-workspace.css']) {
      await page.addStyleTag({ content: read(file) })
    }
    await page.addStyleTag({ content: 'body { padding: 24px; } @media(max-width: 600px) { body { padding: 12px; } }' })
    await page.addScriptTag({ path: path.join(root, 'node_modules/vue/dist/vue.global.js') })
    await page.evaluate(data => { window.fixture = data; window.requests = []; window.events = [] }, payload)
    await page.addScriptTag({ content: `
      const messages = ${JSON.stringify(messages)};
      const i18nMixin = { methods: {
        t(key, params = {}) { return String(key.split('.').reduce((v, k) => v?.[k], messages) ?? key).replace(/\\{(\\w+)\\}/g, (_, k) => params[k] ?? ''); },
        pluralCount(key, n) { return this.t(key + (n === 1 ? '_one' : '_other'), { n }); }
      }};
      const learningApi = { async getIndividualProgress(period) { window.requests.push(period); return structuredClone(window.fixture); } };
      ${helpers}
      ${compiled}
      window.vm = Vue.createApp(IndividualProgressPage, { initialTab: 'learning', onOpenAttempt: id => window.events.push(id) }).mount('#app');
    ` })
    const section = page.locator('.individual-progress')
    await page.locator('.individual-progress__learning-stats').waitFor()
    assert.deepEqual(await page.locator('.individual-progress__learning-stats .individual-progress__stat-value').allTextContents(), ['12', '9', '3'], 'Learning uses all-time totals, not the selected analytics period')
    assert.equal(await section.getByRole('link', { name: 'Continue', exact: true }).count(), 1)
    assert.equal(await section.getByRole('heading', { name: 'Learning history', exact: true }).count(), 1)
    assert.equal(await section.getByRole('button', { name: 'Achievements', exact: true }).count(), 0)
    await page.screenshot({ path: '/private/tmp/mutqin-progress-learning.png' })

    await section.getByRole('button', { name: 'Recitation', exact: true }).click()
    assert.equal(await section.locator('.ip-path__step:visible').count(), 2)
    assert.equal(await section.locator('.ip-path__step:visible').getByText('83%', { exact: true }).count(), 0, 'Check-wide accuracy is not presented as an ayah score')
    await section.getByRole('button', { name: 'View results', exact: true }).first().click()
    assert.deepEqual(await page.evaluate(() => window.events), [17])
    await page.screenshot({ path: '/private/tmp/mutqin-progress-recitation.png' })

    await section.getByRole('button', { name: 'Insights', exact: true }).click()
    assert.ok(await section.getByText(messages.dashboard.individual_progress.trends_empty, { exact: true }).isVisible())
    await section.getByRole('button', { name: 'This week', exact: true }).click()
    assert.equal(await page.evaluate(() => window.requests.at(-1)), 'week')
    await section.getByRole('button', { name: 'Download report', exact: true }).click()
    assert.deepEqual(await page.locator('#individual-report-type option').evaluateAll(nodes => nodes.map(n => n.value)), ['basic_analytics', 'advanced_analytics', 'complete_progress'])
    assert.equal(await page.evaluate(() => document.activeElement.id), 'individual-report-type', 'Report focuses its first control')
    await page.keyboard.press('Shift+Tab')
    assert.equal(await page.evaluate(() => document.activeElement.type), 'submit', 'Report traps reverse keyboard navigation')
    await page.keyboard.press('Tab')
    assert.equal(await page.evaluate(() => document.activeElement.id), 'individual-report-type')
    await page.keyboard.press('Escape')
    assert.equal(await page.getByRole('dialog').count(), 0)
    assert.equal(await page.evaluate(() => document.activeElement.textContent.trim()), 'Download report', 'Closing restores trigger focus')
    await page.screenshot({ path: '/private/tmp/mutqin-progress-insights.png' })

    await page.evaluate(async () => {
      window.fixture.access = { trends: false, analytics: 'basic', upgrade_prompt: true };
      await window.vm.load();
    })
    assert.ok(await section.getByRole('button', { name: 'See plans', exact: true }).isVisible())
    await page.evaluate(() => window.addEventListener('mutqin:upgrade-required', event => window.upgrade = event.detail))
    await section.getByRole('button', { name: 'See plans', exact: true }).click()
    assert.deepEqual(await page.evaluate(() => window.upgrade), { feature: 'advanced_analytics', minTier: 'premium', force: true })

    let cases = 0
    for (const width of [320, 390, 768, 1024, 1440]) {
      await page.setViewportSize({ width, height: 1000 })
      await page.waitForFunction(() => window.vm.mobileLayout === (innerWidth < 992))
      for (const theme of ['light', 'sepia', 'dark']) {
        await page.evaluate(value => { document.documentElement.dataset.theme = value }, theme)
        for (const tab of ['learning', 'recitation', 'insights']) {
          await page.evaluate(tab => { if (window.vm.mobileLayout) window.vm.openMobileView(tab === 'insights' ? 'analytics' : tab); else window.vm.setTab(tab) }, tab)
          assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${width}px ${theme} ${tab}: no horizontal overflow`)
          assert.doesNotMatch(await section.innerText(), /dashboard\.individual_progress\./, 'All labels resolve')
          if (width < 992 && tab === 'recitation') {
            assert.ok(await section.locator('.ip-path__step').evaluateAll(cards => cards.every(card => {
              const ayah = card.querySelector('.ip-path__arabic').getBoundingClientRect();
              const actions = card.querySelector('.ip-path__actions').getBoundingClientRect();
              return actions.top >= ayah.bottom && ayah.width >= card.clientWidth * 0.75;
            })), `${width}px ${theme}: Arabic and actions remain full-width and never overlap`)
          }
          cases++
        }
      }
    }
    await page.evaluate(async () => {
      window.fixture.memorisation.surahs = Array.from({ length: 5 }, (_, i) => ({ surah_number: i + 1, surah_name: `Passage ${i + 1}`, surah_name_ar: 'الفاتحة', memorised: 5, total: 7, percent: 71, ranges: [{ surah_number: i + 1, from: 1, to: 5 }] }));
      window.fixture.revision.recommendations = [{ label: 'Al-Fatihah · 1–5', status: 'ready_to_revisit', href: '/memorisation?goal=revise&surah=1&from=1&to=5' }];
      window.fixture.overview.chart = { sufficient: true, buckets: [{ key: 'a', label: '1 Dec', value: 2 }, { key: 'b', label: '8 Dec', value: 3 }] };
      await window.vm.load();
    })
    for (const width of [390, 1024, 1440]) {
      await page.setViewportSize({ width, height: 1000 })
      await page.waitForFunction(() => window.vm.mobileLayout === (innerWidth < 992))
      for (const dir of ['ltr', 'rtl']) {
        await page.evaluate(dir => {
          document.documentElement.dir = dir;
          document.querySelector('.individual-progress').style.maxWidth = innerWidth >= 992 ? '760px' : '100%';
          if (window.vm.mobileLayout) window.vm.openMobileView('learning'); else window.vm.setTab('learning');
        }, dir)
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${width}px ${dir}: populated learning fits a sidebar-width container`)
        if (width >= 992) assert.equal(await section.getByRole('meter').count(), 5, 'All saved surahs remain accessible')
        assert.ok(await section.getByRole('link', { name: 'Revise', exact: true }).first().isVisible())
      }
    }
    await page.evaluate(() => { document.documentElement.dir = 'ltr'; document.querySelector('.individual-progress').style.maxWidth = '' })
    await page.setViewportSize({ width: 390, height: 900 })
    await page.waitForFunction(() => window.vm.mobileLayout)
    await page.evaluate(() => { window.vm.openMobileView('learning'); document.documentElement.dataset.theme = 'light' })
    const mobileNav = page.locator('.individual-mobile__detail-nav')
    await page.screenshot({ path: '/private/tmp/mutqin-progress-mobile-learning.png', fullPage: true })
    await mobileNav.getByRole('button', { name: 'Recitation', exact: true }).click()
    assert.equal(await page.locator('.ip-path__arabic:visible').count(), 2, 'Mobile retains the Arabic reference text')
    await page.screenshot({ path: '/private/tmp/mutqin-progress-mobile-recitation.png', fullPage: true })
    await mobileNav.getByRole('button', { name: 'Insights', exact: true }).click()
    assert.ok(await page.locator('[data-testid="individual-progress-mobile-analytics"]').isVisible())
    await page.screenshot({ path: '/private/tmp/mutqin-progress-mobile-insights.png', fullPage: true })
    assert.ok(await mobileNav.locator('button').evaluateAll(nodes => nodes.every(n => n.getBoundingClientRect().height >= 44)), 'Mobile section controls meet the touch-target minimum')
    await page.evaluate(() => { window.vm.mobileView = 'hub'; document.documentElement.dataset.theme = 'light' })
    await page.locator('.individual-mobile__hub').waitFor()
    assert.equal(await page.locator('.individual-mobile__row').count(), 3)
    await page.screenshot({ path: '/private/tmp/mutqin-progress-mobile.png' })
    await page.evaluate(() => { window.vm.applyInitialTab('achievements'); window.vm.mobileView = window.vm.mobileViewFor('achievements') })
    assert.ok(await page.locator('[data-testid="individual-progress-mobile-analytics"]').isVisible(), 'Legacy achievement routes lead to analytics')

    // A genuinely new account has clear calls to action, not a blank screen.
    await page.evaluate(async () => {
      window.fixture.memorisation = { confirmed: 0, surahs_practised: 0, surahs: [], recent: [], unfinished: [], start_href: '/memorisation?goal=memorise' };
      window.fixture.revision = { unique_ayahs: 0, sessions: 0, history: [], start_href: '/memorisation?goal=revise' };
      window.fixture.ai = { completed: 0, results: [], trends: [], start_href: '/memorisation?goal=test' };
      window.fixture.weak = { items: [], resolved: [] };
      await window.vm.load(); window.vm.openMobileView('learning');
    })
    assert.ok(await section.getByRole('link', { name: 'Start memorising', exact: true }).isVisible())
    await page.setViewportSize({ width: 1440, height: 1000 })
    await page.waitForFunction(() => !window.vm.mobileLayout)
    await page.evaluate(() => window.vm.setTab('recitation'))
    assert.equal(await section.getByRole('link', { name: 'Complete your first AI check', exact: true }).count(), 1, 'Fresh recitation has one clear primary action')
    assert.equal(await section.locator('.individual-progress__upgrade-callout:visible').count(), 0, 'A new account is guided to its first check before upgrade prompts')
    await page.screenshot({ path: '/private/tmp/mutqin-progress-recitation-empty.png', fullPage: true })
    assert.deepEqual(errors, [], 'No runtime errors')
    console.log(`Progress browser checks passed: ${cases} responsive/theme cases, totals, actions, reports, legacy routes and empty states.`)
  } finally {
    await browser.close()
  }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
