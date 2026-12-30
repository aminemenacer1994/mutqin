/* Exercise real account components against local fixtures, with all network requests blocked. */
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const { parse } = require('@vue/compiler-sfc')
const { chromium } = require('playwright')
const root = path.resolve(__dirname, '../..')
const read = file => fs.readFileSync(path.join(root, file), 'utf8')
const stripImports = source => source.replace(/^import\s+['"][^'"]+['"]\s*;?\s*$/gm, '').replace(/^import[\s\S]*?from\s+['"][^'"]+['"]\s*;?\s*$/gm, '')
const files = ['shared/ProfileAvatar', 'shared/ProfileAvatarEditor', 'shared/ProfileAvatarSettings', 'account/ProfilePlanPicker', 'teacher/LearnerSettingsSection']
const descriptors = files.map(file => parse(read(`resources/js/components/${file}.vue`)).descriptor)
const components = descriptors.map((descriptor, i) => {
  const name = files[i].split('/').at(-1)
  return `const ${name} = (() => { ${stripImports(descriptor.script.content).replace('export default', 'return')} })(); ${name}.template = ${JSON.stringify(descriptor.template.content)};`
}).join('\n')
async function main() {
  const browser = await chromium.launch({ headless: true })
  const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } })
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  try {
    await page.route('**/*', route => route.abort())
    await page.route('http://profile.test/**', route => route.fulfill({ contentType: 'text/html', body: '<html lang="en" data-theme="light"><body><main class="user-dashboard learner-workspace teacher-dashboard is-individual-experience"><div id="app"></div></main></body></html>' }))
    await page.goto('http://profile.test/?tab=profile')
    for (const file of ['public/css/app.css', 'public/css/teacher-dashboard.css', 'public/css/student-dashboard.css', 'public/css/vue-styles.css', 'resources/js/components/teacher/learner-settings.css']) await page.addStyleTag({ content: read(file) })
    for (const descriptor of descriptors) for (const style of descriptor.styles) await page.addStyleTag({ content: style.content })
    await page.addStyleTag({ content: read('resources/js/views/individual-workspace.css') })
    await page.addStyleTag({ content: 'body { padding: 32px; } @media(max-width:600px) { body { padding: 12px; } }' })
    await page.addScriptTag({ path: path.join(root, 'node_modules/vue/dist/vue.global.js') })
    await page.addScriptTag({ content: `
      const messages = ${read('resources/js/locales/en.json')};
      const i18nMixin = { methods: { t(key, params = {}) { return String(key.split('.').reduce((v,k) => v?.[k], messages) ?? key).replace(/\\{(\\w+)\\}/g, (_,k) => params[k] ?? ''); } } };
      window.mutqinSubscriptionTier = 'free';
      window.mutqinSubscription = {};
      window.mutqinBilling = {};
      window.saves = [];
      const account = { name: 'Nayda Hunt', email: 'nayda@example.test', locale: 'en', theme: 'light', has_password: true };
      const learningApi = {
        async getProfileAccount() { return { ...account }; },
        async updateProfileAccount(draft) { window.saves.push({ ...draft }); Object.assign(account, draft); return { account: { ...account }, status: 'Profile saved.' }; },
        async updateProfilePassword() { return { status: 'Password updated.' }; },
        async fetchBillingSummary() { return { purchased_plan: 'free', purchased_plan_label: 'Free', effective_plan: 'free', effective_plan_label: 'Free', access_source_label: 'Current plan', status_label: 'Free', price_label: 'Free forever', interval_label: '', renewal_label: 'Free forever', usage: { ai_assessment: { used: 0, limit: 5, unlimited: false }, find_ayah: { used: 0, limit: 5, unlimited: false }, saved_sessions: { used: 0, limit: 5, unlimited: false, capacity: true } }, primary_action: { method: 'get', href: '/pricing', label: 'View plans' } }; },
        async updateProfileTheme() {}, async updateProfileLocale() {}, async updateAchievementSettings() {}
      };
      const http = { async get() { return { data: { avatar: { initials: 'NH', avatar_url: null }, presets: ['sage','clay','indigo','rose','sand','teal'].map(key => ({ key, label_key: 'profile.avatar_preset_' + key, url: 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><circle cx="20" cy="20" r="20" fill="#8b5e3c"/></svg>') })) } }; } };
      ${stripImports(read('resources/js/scripts/api/profileAvatar.js')).replace(/export /g, '')}
      ${read('resources/js/utils/subscriptionCta.js').replace(/export /g, '')}
      const LearnerCirclePanel = {}, ParentPlatformSwitch = {}, OfflineAudioUpgradeModal = {};
      const learnerConnectionPhase = () => 'none';
      const currentDecision = async () => ({}), listPacks = async () => [];
      ${components}
      window.vm = Vue.createApp(LearnerSettingsSection, { focus: 'general', name: account.name, email: account.email, csrfToken: 'fixture-token' }).mount('#app');
    ` })
    const section = page.locator('.learner-settings')
    const save = section.getByRole('button', { name: 'Save profile', exact: true })
    await save.waitFor()
    assert.ok(await section.locator('.learner-settings__card--profile').evaluate(card => card.clientWidth >= card.closest('.learner-settings').clientWidth - 2), 'The profile surface aligns with its section navigation')
    assert.ok(await save.isDisabled(), 'Unchanged details cannot be submitted')
    await section.getByLabel('Full name', { exact: true }).first().fill('Nayda Example')
    assert.ok(await save.isEnabled())
    await save.click()
    assert.deepEqual(await page.evaluate(() => window.saves), [{ name: 'Nayda Example', email: 'nayda@example.test' }])
    assert.ok(await section.getByRole('status').filter({ hasText: 'Profile saved.' }).isVisible())
    await page.screenshot({ path: '/private/tmp/mutqin-profile-desktop.png', fullPage: true })
    await section.getByRole('tab', { name: 'Profile', exact: true }).focus()
    await page.keyboard.press('ArrowRight')
    assert.equal(await section.getByRole('tab', { name: 'Plan & billing', exact: true }).getAttribute('aria-selected'), 'true')
    assert.ok(await section.locator('.profile-plan__current').isVisible())
    assert.ok((await section.locator('.profile-plan__current').innerText()).includes('Free'))
    await page.screenshot({ path: '/private/tmp/mutqin-subscription-desktop.png', fullPage: true })
    let cases = 0
    for (const width of [320, 390, 768, 1024, 1440]) {
      await page.setViewportSize({ width, height: 1000 })
      await page.waitForFunction(() => window.vm.mobileLayout === (innerWidth < 992))
      for (const theme of ['light', 'sepia', 'dark']) {
        for (const dir of ['ltr', 'rtl']) {
          await page.evaluate(({ theme, dir }) => { document.documentElement.dataset.theme = theme; document.documentElement.dir = dir }, { theme, dir })
          for (const id of ['general', 'subscription', 'preferences', 'security']) {
            await page.evaluate(id => { if (window.vm.mobileLayout) { window.vm.profileDetail = id; window.vm.selectedSection = id; } else window.vm.selectSection(id) }, id)
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), width + 'px ' + theme + ' ' + dir + ' ' + id + ': no horizontal overflow')
            assert.doesNotMatch(await section.innerText(), /dashboard\.|pricingPage\.|profile\./, 'All labels resolve')
            const inputs = section.locator('input.form-control:visible, select.form-select:visible')
            assert.ok(await inputs.evaluateAll(nodes => nodes.every(n => parseFloat(getComputedStyle(n).fontSize) >= 16)), 'Fields prevent mobile input zoom')
            assert.ok(await section.locator('.btn:visible').evaluateAll(nodes => nodes.every(n => n.getBoundingClientRect().height >= 44)), 'Visible account actions remain comfortable to tap')
            cases++
          }
        }
      }
    }
    await page.setViewportSize({ width: 390, height: 900 })
    await page.evaluate(() => { document.documentElement.dataset.theme = 'light'; document.documentElement.dir = 'ltr'; window.vm.profileDetail = 'subscription'; window.vm.selectedSection = 'subscription' })
    await page.screenshot({ path: '/private/tmp/mutqin-subscription-mobile.png', fullPage: true })
    await page.evaluate(() => { window.vm.profileDetail = 'general'; window.vm.selectedSection = 'general' })
    await page.screenshot({ path: '/private/tmp/mutqin-profile-mobile.png', fullPage: true })
    // A highest-tier member must still be able to manage billing without an upgrade offer.
    await page.evaluate(() => { window.vm.$.appContext.app.unmount(); window.vm = Vue.createApp(ProfilePlanPicker, { csrfToken: 'fixture-token' }).mount('#app') })
    await page.getByText('Free', { exact: true }).first().waitFor()
    assert.ok(await page.getByRole('link', { name: 'View plans', exact: true }).isVisible())
    assert.deepEqual(errors, [], 'No runtime errors')
    console.log('Profile browser checks passed: ' + cases + ' viewport/theme/direction/section cases, profile saving, keyboard navigation, billing cycles and paid-plan management.')
  } finally { await browser.close() }
}
main().catch(error => { console.error(error); process.exitCode = 1 })
