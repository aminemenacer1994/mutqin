/* Visual pass for pricing, payment confirmation, and profile subscription.
   Requires a local server (default http://127.0.0.1:8000) and PlanDemoSeeder accounts. */
const fs = require('node:fs')
const path = require('node:path')
const { chromium } = require('playwright')

const base = (process.env.MUTQIN_BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '')
const outDir = path.resolve(__dirname, '../../storage/app/billing-visual-qa')
const widths = [390, 768, 1440]

async function login(page, email, password) {
  await page.goto(`${base}/login`, { waitUntil: 'domcontentloaded', timeout: 60000 })
  await page.locator('input[name="email"]').fill(email)
  await page.locator('input[name="password"]').fill(password)
  await Promise.all([
    page.waitForLoadState('domcontentloaded'),
    page.locator('form.auth-form button[type="submit"]').click(),
  ])
  if (new URL(page.url()).pathname === '/login') {
    const error = await page.locator('.invalid-feedback, .alert, [role="alert"]').allTextContents()
    throw new Error(`Login failed for ${email}: ${error.join(' ').trim()}`)
  }
}

async function shot(page, name) {
  await page.waitForTimeout(400)
  const file = path.join(outDir, `${name}.png`)
  await page.screenshot({ path: file, fullPage: true })
  return file
}

async function setTheme(page, theme) {
  await page.evaluate((value) => {
    document.documentElement.dataset.theme = value
  }, theme)
}

async function main() {
  fs.mkdirSync(outDir, { recursive: true })
  const browser = await chromium.launch({ headless: true })
  const issues = []
  const shots = []

  const premium = await browser.newContext()
  const page = await premium.newPage()
  page.on('pageerror', (error) => issues.push(error.message))

  await login(page, 'plan.premium@mutqin.test', 'PlanPremium-2026!')

  for (const width of widths) {
    await page.setViewportSize({ width, height: 900 })
    await page.goto(`${base}/pricing`, { waitUntil: 'domcontentloaded', timeout: 60000 })
    await page.locator('.pricing-card').first().waitFor({ timeout: 20000 })
    const recommended = await page.locator('.pricing-card--featured .pricing-badge').filter({ hasText: /recommended/i }).count()
    const current = await page.locator('.pricing-badge--current').count()
    if (current < 1) issues.push(`premium user at ${width}px: missing current-plan badge`)
    if (recommended > 0) issues.push(`premium user at ${width}px: recommended badge still visible`)
    const overlap = await page.locator('.pricing-card--featured .pricing-card-top').evaluate((node) => {
      const title = node.querySelector('.pricing-plan-name')
      const badges = node.querySelector('.pricing-card-badges')
      if (!title || !badges) return false
      const a = title.getBoundingClientRect()
      const b = badges.getBoundingClientRect()
      const horizontal = a.left < b.right && b.left < a.right
      const vertical = a.top < b.bottom && b.top < a.bottom
      return horizontal && vertical
    })
    if (overlap) issues.push(`premium user at ${width}px: badge overlaps plan title`)
    shots.push(await shot(page, `pricing-premium-${width}`))

    await setTheme(page, 'dark')
    shots.push(await shot(page, `pricing-premium-dark-${width}`))
    await setTheme(page, 'light')
  }

  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto(`${base}/profile?billing_portal=1`, { waitUntil: 'domcontentloaded', timeout: 60000 })
  await page.waitForURL(/section=subscription/, { timeout: 20000 })
  await page.locator('.learner-settings, [data-profile-panel="subscription"]').first().waitFor({ timeout: 30000 })
  const subscriptionPanel = page.locator('[id$="-panel-subscription"], [data-profile-panel="subscription"]').first()
  await subscriptionPanel.waitFor({ state: 'visible', timeout: 20000 })
  const avatar = page.locator('#dropdownToggle .app-user-avatar')
  if (!(await avatar.count())) issues.push('nav avatar missing on profile')
  shots.push(await shot(page, 'profile-subscription-1440'))
  await page.setViewportSize({ width: 390, height: 900 })
  shots.push(await shot(page, 'profile-subscription-390'))

  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto(`${base}/billing/success`, { waitUntil: 'domcontentloaded', timeout: 60000 })
  await page.locator('[data-billing-success]').waitFor({ timeout: 20000 })
  const headline = await page.locator('[data-billing-success] h1').innerText()
  if (!/no payment to confirm|confirming your payment|premium/i.test(headline)) {
    issues.push(`unexpected success headline: ${headline}`)
  }
  const overlap = await page.locator('.billing-success-page .billing-confirmation').evaluate((card) => {
    const actions = card.querySelector('.billing-confirmation-actions')
    const details = card.querySelector('.billing-confirmation__details, .billing-confirmation__body p')
    if (!actions || !details) return false
    const a = actions.getBoundingClientRect()
    const b = details.getBoundingClientRect()
    return a.top < b.bottom - 4 && b.top < a.bottom - 4 && a.left < b.right && b.left < a.right
  })
  if (overlap) issues.push('billing success actions overlap the confirmation copy')
  shots.push(await shot(page, 'billing-success-1440'))
  await setTheme(page, 'dark')
  shots.push(await shot(page, 'billing-success-dark-1440'))
  await page.setViewportSize({ width: 390, height: 900 })
  shots.push(await shot(page, 'billing-success-390'))

  await premium.close()

  const free = await browser.newContext()
  const freePage = await free.newPage()
  await login(freePage, 'plan.free@mutqin.test', 'PlanFree-2026!')
  await freePage.setViewportSize({ width: 1440, height: 900 })
  await freePage.goto(`${base}/pricing`, { waitUntil: 'domcontentloaded', timeout: 60000 })
  await freePage.locator('.pricing-card--featured').waitFor({ timeout: 20000 })
  const freeRecommended = await freePage.locator('.pricing-card--featured .pricing-badge').filter({ hasText: /recommended/i }).count()
  if (freeRecommended < 1) issues.push('free user: recommended badge missing on Premium')
  shots.push(await shot(freePage, 'pricing-free-1440'))
  await free.close()

  await browser.close()

  const report = { shots, issues }
  fs.writeFileSync(path.join(outDir, 'report.json'), JSON.stringify(report, null, 2))
  if (issues.length) {
    console.error(issues.join('\n'))
    process.exit(1)
  }
  console.log(`billing visual pass ok (${shots.length} screenshots)`)
  for (const file of shots) console.log(file)
}

main().catch((error) => {
  console.error(error)
  process.exit(1)
})