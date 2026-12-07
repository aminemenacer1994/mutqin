/* Read-only smoke check against the seeded local student account. */
const assert = require('node:assert/strict')
const { chromium } = require('playwright')

const base = process.env.MUTQIN_QA_BASE || 'http://127.0.0.1:8000'

async function main() {
  const browser = await chromium.launch({ headless: true })
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' })
    const errors = []
    page.on('pageerror', error => errors.push(error.message))
    await page.goto(`${base}/login`)
    await page.locator('input[type=email]').fill(process.env.MUTQIN_QA_STUDENT_EMAIL || 'org.demo.halaqa.student1@example.com')
    await page.locator('input[type=password]').fill(process.env.MUTQIN_QA_PASSWORD || 'OrganisationDemo1!')
    await page.getByRole('button', { name: /login/i }).click()
    await page.waitForURL(url => url.pathname !== '/login')

    for (const width of [1440, 390]) {
      await page.setViewportSize({ width, height: 900 })
      await page.goto(`${base}/dashboard?tab=settings`)
      const settings = page.locator('.learner-settings')
      await settings.locator('input[autocomplete=name]').waitFor()
      assert.equal(await settings.locator('input[autocomplete=email]').count(), 1)
      assert.ok(await settings.locator('.mutqin-avatar-editor').count(), 'avatar is part of profile')

      assert.equal(await settings.locator('input[autocomplete=new-password]').count(), 1, 'password stays on Profile')
      const tabLabels = await settings.locator('.teacher-tabs__tab').allInnerTexts()
      assert.deepEqual(tabLabels.map(label => label.trim()), ['Profile', 'Teachers & classes', 'Preferences'])

      for (const [section, selector] of [
        ['profile', 'input[autocomplete=new-password]'],
        ['teachers', '.learner-settings__card--connections'],
        ['preferences', '.learner-settings__card--prefs select'],
      ]) {
        const tab = settings.locator('.teacher-tabs__tab').filter({ hasText: {
          profile: 'Profile', teachers: 'Teachers', preferences: 'Preferences',
        }[section] }).first()
        await tab.click()
        await settings.locator(selector).first().waitFor({ state: 'visible' })
        assert.ok(page.url().includes(`settings_section=${section}`), `${section} is directly addressable`)
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${section} fits ${width}px`)
      }
    }
    await page.route('**/api/profile/account', route => route.fulfill({ status: 503, contentType: 'application/json', body: '{"message":"Account temporarily unavailable"}' }))
    await page.goto(`${base}/dashboard?tab=settings`)
    await page.locator('.learner-settings__card--profile [role=alert]').getByText('Account temporarily unavailable').waitFor()
    await page.unroute('**/api/profile/account')
    assert.deepEqual(errors, [])
    console.log('Student settings smoke: profile with security, teachers, and preferences passed at 1440px and 390px.')
  } finally {
    await browser.close()
  }
}

main().catch(error => { console.error(error); process.exitCode = 1 })
