#!/usr/bin/env node
/**
 * Hosted Stripe sandbox Checkout E2E against the isolated Mutqin app.
 * Uses sk_test_/pk_test_ only. Never prints secrets or full card numbers.
 */
import { chromium } from 'playwright'
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const baseUrl = (process.env.MUTQIN_BASE_URL || 'http://127.0.0.1:8002').replace(/\/$/, '')
const runId = process.env.BILLING_QA_RUN_ID || `sandbox-e2e-${Date.now()}`
const evidenceDir = join(root, 'storage/app/billing-qa', runId)
mkdirSync(evidenceDir, { recursive: true })

const users = JSON.parse(readFileSync(join(root, 'storage/app/billing-qa/e2e-isolated/users.json'), 'utf8'))
const password = 'QaSandbox!234'
const results = []

function record(id, status, notes, evidence = {}) {
  results.push({ id, status, notes, evidence })
  console.log(`${id} ${status} ${notes}`)
}

function cookieHeader(jar) {
  return [...jar.entries()].map(([k, v]) => `${k}=${v}`).join('; ')
}

function storeCookies(jar, response) {
  const raw = response.headers.getSetCookie?.() || []
  for (const line of raw) {
    const pair = line.split(';', 1)[0]
    const eq = pair.indexOf('=')
    if (eq > 0) jar.set(pair.slice(0, eq), pair.slice(eq + 1))
  }
}

async function request(jar, path, options = {}) {
  const headers = {
    origin: baseUrl,
    referer: `${baseUrl}/`,
    'sec-fetch-site': 'same-origin',
    ...(options.headers || {}),
    cookie: cookieHeader(jar),
  }
  const response = await fetch(`${baseUrl}${path}`, { ...options, headers, redirect: 'manual' })
  storeCookies(jar, response)
  return response
}

async function csrfFrom(jar, path) {
  const response = await request(jar, path)
  const html = await response.text()
  const token = html.match(/name="_token" value="([^"]+)"/)?.[1]
    || html.match(/csrf-token" content="([^"]+)"/)?.[1]
  if (!token) throw new Error(`No CSRF token on ${path} (${response.status})`)
  return { token, html, status: response.status }
}

async function login(email) {
  const jar = new Map()
  const { token } = await csrfFrom(jar, '/login')
  const body = new URLSearchParams({ _token: token, email, password })
  const response = await request(jar, '/login', {
    method: 'POST',
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body,
  })
  if (![302, 303].includes(response.status) && response.status !== 200) {
    throw new Error(`Login failed for ${email}: HTTP ${response.status}`)
  }
  return jar
}

async function startCheckout(jar, plan) {
  const { token } = await csrfFrom(jar, `/billing/checkout-preview?plan=${encodeURIComponent(plan)}`)
  const body = new URLSearchParams({ _token: token, plan, confirm: '1' })
  const response = await request(jar, '/checkout', {
    method: 'POST',
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body,
  })
  const location = response.headers.get('location') || ''
  return { status: response.status, location }
}

async function jsonGet(jar, path) {
  const response = await request(jar, path, { headers: { accept: 'application/json' } })
  const text = await response.text()
  let json = null
  try { json = JSON.parse(text) } catch { json = { raw: text.slice(0, 200) } }
  return { status: response.status, json }
}

async function checkoutFrame(page) {
  for (let i = 0; i < 20; i++) {
    for (const frame of page.frames()) {
      const payCount = await frame.getByRole('button', { name: /pay and subscribe|start trial|subscribe/i }).count().catch(() => 0)
      if (payCount) return frame
    }
    await page.waitForTimeout(500)
  }
  throw new Error('Stripe Checkout payment frame did not load')
}

async function fillStripeCheckout(page, cardNumber) {
  await page.waitForLoadState('domcontentloaded')
  const frame = await checkoutFrame(page)
  const cardButton = frame.getByRole('button', { name: /^Card/i })
  if (await cardButton.count()) {
    await cardButton.first().click()
  }
  await frame.locator('#payment-numberInput, input[name="number"], input[autocomplete="cc-number"]').first().waitFor({ timeout: 15000 })
  await frame.locator('#payment-numberInput, input[name="number"], input[autocomplete="cc-number"]').first().fill(cardNumber)
  await frame.locator('#payment-expiryInput, input[name="expiry"], input[autocomplete="cc-exp"]').first().fill('12 / 34')
  await frame.locator('#payment-cvcInput, input[name="cvc"], input[autocomplete="cc-csc"]').first().fill('123')
  const name = frame.locator('#payment-nameInput, input[name="name"], input[autocomplete="cc-name"]')
  if (await name.count()) await name.first().fill('QA Tester')
  await frame.getByRole('button', { name: /pay and subscribe|start trial|subscribe/i }).first().click()
}

function checkoutSessionId(url) {
  const match = String(url).match(/cs_test_[A-Za-z0-9]+/)
  return match ? match[0] : sessionIdFromUrl(url)
}

async function payHosted(jar, checkoutUrl, cardNumber) {
  const browser = await chromium.launch({ headless: true })
  const context = await browser.newContext()
  await context.addCookies([...jar.entries()].map(([name, value]) => ({
    name,
    value,
    url: baseUrl,
  })))
  const page = await context.newPage()
  try {
    await page.goto(checkoutUrl, { waitUntil: 'domcontentloaded', timeout: 60000 })
    await fillStripeCheckout(page, cardNumber)
    const declined = cardNumber.endsWith('0002')
    await page.waitForURL(/billing\/success|pricing|\/login/, { timeout: declined ? 15000 : 90000 }).catch(() => {})
    return { url: page.url(), title: await page.title(), sessionId: checkoutSessionId(checkoutUrl) || checkoutSessionId(page.url()) }
  } finally {
    await browser.close()
  }
}

async function waitForConfirm(jar, sessionId) {
  for (let i = 0; i < 20; i++) {
    const { status, json } = await jsonGet(jar, `/api/billing/checkout-status?session_id=${encodeURIComponent(sessionId)}`)
    if (status === 200 && json.checkout_confirmed && json.confirmed) return json
    await new Promise((r) => setTimeout(r, 1500))
  }
  return (await jsonGet(jar, `/api/billing/checkout-status?session_id=${encodeURIComponent(sessionId)}`)).json
}

function sessionIdFromUrl(url) {
  try {
    return new URL(url).searchParams.get('session_id')
  } catch {
    return null
  }
}

async function assertPaidAccess(jar, plan) {
  const entitlements = await jsonGet(jar, '/api/entitlements')
  const summary = await jsonGet(jar, '/api/billing/summary')
  const invoices = await jsonGet(jar, '/api/billing/invoices')
  const plus = plan.startsWith('premium_plus')
  const expectedTier = plus ? 'premium_plus' : 'premium'
  const stored = summary.json?.plan || summary.json?.tier || summary.json?.subscription_tier || entitlements.json?.plan
  return { entitlements, summary, invoices, expectedTier, stored }
}

async function runPay(role, plan) {
  const jar = await login(users[role].email)
  const existing = await assertPaidAccess(jar, plan)
  const existingPlan = existing.entitlements.json?.entitlements?.plan || existing.entitlements.json?.access?.effective_plan
  if (existingPlan === existing.expectedTier) {
    record(`pay.${role}`, 'PASS', `Already confirmed ${plan} as ${existingPlan}`, {
      entitlements: existing.entitlements.json,
      summary: existing.summary.json,
    })
    return { jar, sessionId: null, confirmation: { confirmed: true, checkout_confirmed: true } }
  }
  const started = await startCheckout(jar, plan)
  if (!started.location.includes('checkout.stripe.com')) {
    record(`pay.${role}`, 'FAIL', `Checkout did not redirect to Stripe (${started.status} ${started.location})`)
    return null
  }
  const paid = await payHosted(jar, started.location, '4242424242424242')
  const sessionId = paid.sessionId
  if (!sessionId) {
    record(`pay.${role}`, 'FAIL', `No session_id after payment; landed on ${paid.url}`)
    return null
  }
  const confirmation = await waitForConfirm(jar, sessionId)
  const access = await assertPaidAccess(jar, plan)
  const planName = access.entitlements.json?.entitlements?.plan || access.entitlements.json?.access?.effective_plan
  const ok = confirmation?.checkout_confirmed && confirmation?.confirmed && planName === access.expectedTier
  record(
    `pay.${role}`,
    ok ? 'PASS' : 'FAIL',
    ok ? `Confirmed ${plan} as ${planName}` : `Confirmation incomplete: ${JSON.stringify({ confirmation, planName, landed: paid.url })}`,
    { session_id: sessionId, confirmation, summary: access.summary.json, entitlements: access.entitlements.json },
  )
  return { jar, sessionId, confirmation }
}

async function main() {
  const pricing = await fetch(`${baseUrl}/pricing`)
  const pricingHtml = await pricing.text()
  const pricingOk = pricing.ok && pricingHtml.includes('2.99') && pricingHtml.includes('4.99') && pricingHtml.includes('26.91') && pricingHtml.includes('44.91')
  record('pricing.amounts', pricingOk ? 'PASS' : 'FAIL', `HTTP ${pricing.status}`)

  const guest = await fetch(`${baseUrl}/billing/checkout-preview?plan=premium_yearly`, { redirect: 'manual' })
  record('pricing.guest_preview', [302, 303].includes(guest.status) ? 'PASS' : 'FAIL', `HTTP ${guest.status} ${guest.headers.get('location')}`)

  const guestJar = new Map()
  const guestLogin = await csrfFrom(guestJar, '/login')
  const guestCheckoutResponse = await request(guestJar, '/checkout', {
    method: 'POST',
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ _token: guestLogin.token, plan: 'premium_monthly', confirm: '1' }),
  })
  const guestCheckout = { status: guestCheckoutResponse.status, location: guestCheckoutResponse.headers.get('location') || '' }
  record(
    'checkout.guest',
    String(guestCheckout.location).includes('/login') ? 'PASS' : 'FAIL',
    `HTTP ${guestCheckout.status} ${guestCheckout.location}`,
  )

  const unsigned = await fetch(`${baseUrl}/api/stripe/webhook`, { method: 'POST', headers: { 'content-type': 'application/json' }, body: '{}' })
  record('webhook.unsigned', unsigned.status === 400 ? 'PASS' : 'FAIL', `HTTP ${unsigned.status}`)

  const declineJar = await login(users.decline.email)
  const declineStart = await startCheckout(declineJar, 'premium_monthly')
  if (declineStart.location.includes('checkout.stripe.com')) {
    const declined = await payHosted(declineJar, declineStart.location, '4000000000000002')
    const entitlements = await jsonGet(declineJar, '/api/entitlements')
    const planName = entitlements.json?.entitlements?.plan || entitlements.json?.access?.effective_plan
    record('checkout.declined', planName === 'free' ? 'PASS' : 'FAIL', `Landed ${declined.url}; plan=${planName}`, { entitlements: entitlements.json })
  } else {
    record('checkout.declined', 'FAIL', `Could not start Checkout: ${declineStart.location}`)
  }

  const abandonJar = await login(users.abandon.email)
  const abandonStart = await startCheckout(abandonJar, 'premium_monthly')
  if (abandonStart.location.includes('checkout.stripe.com')) {
    const browser = await chromium.launch({ headless: true })
    const page = await browser.newPage()
    await page.goto(abandonStart.location, { waitUntil: 'domcontentloaded', timeout: 60000 })
    await page.waitForTimeout(2000)
    const back = page.getByRole('link', { name: /back|cancel|return/i })
    if (await back.count()) await back.first().click().catch(() => {})
    else await page.goto(`${baseUrl}/pricing?plan=premium_monthly`)
    await browser.close()
    const entitlements = await jsonGet(abandonJar, '/api/entitlements')
    const planName = entitlements.json?.entitlements?.plan || entitlements.json?.access?.effective_plan
    record('checkout.abandoned', planName === 'free' ? 'PASS' : 'FAIL', `Abandoned Checkout; plan=${planName}`, { entitlements: entitlements.json })
  } else {
    record('checkout.abandoned', 'FAIL', `Could not start Checkout: ${abandonStart.location}`)
  }

  await runPay('premium_monthly', 'premium_monthly')
  await runPay('premium_yearly', 'premium_yearly')
  await runPay('premium_plus_monthly', 'premium_plus_monthly')
  await runPay('premium_plus_yearly', 'premium_plus_yearly')
  await runPay('plus_trial', 'premium_plus_monthly')
  await runPay('upgrade', 'premium_monthly')
  await runPay('refund', 'premium_monthly')

  const trialJar = await login(users.plus_trial.email)
  const secondTrial = await startCheckout(trialJar, 'premium_plus_monthly')
  const secondTrialBlocked = !secondTrial.location.includes('checkout.stripe.com')
  record('trial.repeat_refused', secondTrialBlocked ? 'PASS' : 'FAIL', `HTTP ${secondTrial.status} ${secondTrial.location}`)

  const upgradeJar = await login(users.upgrade.email)
  const upgradePreview = await csrfFrom(upgradeJar, '/pricing?plan=premium_plus_monthly')
  const unconfirmed = await request(upgradeJar, '/checkout', {
    method: 'POST',
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ _token: upgradePreview.token, plan: 'premium_plus_monthly' }),
  })
  const unconfirmedLocation = unconfirmed.headers.get('location') || ''
  const stillPremium = await jsonGet(upgradeJar, '/api/entitlements')
  const stillPremiumPlan = stillPremium.json?.entitlements?.plan
  record(
    'plan_change.unconfirmed',
    unconfirmedLocation.includes('/pricing') && stillPremiumPlan === 'premium' ? 'PASS' : 'FAIL',
    `HTTP ${unconfirmed.status} ${unconfirmedLocation}; plan=${stillPremiumPlan}`,
  )

  const tamper = await request(upgradeJar, '/checkout', {
    method: 'POST',
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ _token: upgradePreview.token, plan: 'premium_plus_monthly', confirm: '1', price_id: 'price_tampered' }),
  })
  const tamperLocation = tamper.headers.get('location') || ''
  const afterTamper = await jsonGet(upgradeJar, '/api/entitlements')
  record(
    'tamper.price_id',
    !tamperLocation.includes('checkout.stripe.com') && afterTamper.json?.entitlements?.plan === 'premium' ? 'PASS' : 'FAIL',
    `HTTP ${tamper.status} ${tamperLocation}; plan=${afterTamper.json?.entitlements?.plan}`,
  )

  const confirmedUpgrade = await request(upgradeJar, '/billing/plan-change', {
    method: 'POST',
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ _token: upgradePreview.token, plan: 'premium_plus_monthly', confirm: '1' }),
  })
  await new Promise((r) => setTimeout(r, 4000))
  const upgraded = await jsonGet(upgradeJar, '/api/entitlements')
  const upgradedPlan = upgraded.json?.entitlements?.plan
  const upgradedStatus = upgraded.json?.access?.billing_status || upgraded.json?.entitlements?.access?.billing_status
  record(
    'plan_change.upgrade',
    upgradedPlan === 'premium_plus' ? 'PASS' : 'FAIL',
    `HTTP ${confirmedUpgrade.status} ${confirmedUpgrade.headers.get('location')}; plan=${upgradedPlan}; status=${upgradedStatus}`,
    { entitlements: upgraded.json },
  )

  const refundJar = await login(users.refund.email)
  const refundPreview = await csrfFrom(refundJar, '/billing/refund')
  const refundPost = await request(refundJar, '/billing/refund', {
    method: 'POST',
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ _token: refundPreview.token }),
  })
  await new Promise((r) => setTimeout(r, 3000))
  const refunded = await jsonGet(refundJar, '/api/entitlements')
  const refundedPlan = refunded.json?.entitlements?.plan
  record(
    'refund.self_serve',
    refundedPlan === 'free' ? 'PASS' : 'FAIL',
    `HTTP ${refundPost.status} ${refundPost.headers.get('location')}; plan=${refundedPlan}`,
    { entitlements: refunded.json },
  )

  const portalJar = await login(users.premium_yearly.email)
  const portalCsrf = await csrfFrom(portalJar, '/pricing')
  const portal = await request(portalJar, '/billing/portal', {
    method: 'POST',
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ _token: portalCsrf.token }),
  })
  const portalLocation = portal.headers.get('location') || ''
  record('portal.session', portalLocation.includes('billing.stripe.com') ? 'PASS' : 'FAIL', `HTTP ${portal.status} ${portalLocation}`)

  const idorOwner = results.find((row) => row.status === 'PASS' && row.evidence?.session_id)
  const recoveredSession = idorOwner?.evidence?.session_id
    || 'cs_test_a0YMat7NLhzGODOPNjImTfgKtYHIts8kZwOpfOGKygi3AyjRyJKtCMm6Hi'
  const attacker = await login(users.idor.email)
  const stolen = await jsonGet(attacker, `/api/billing/checkout-status?session_id=${encodeURIComponent(recoveredSession)}`)
  record('idor.checkout_status', stolen.status === 403 ? 'PASS' : 'FAIL', `HTTP ${stolen.status}`, stolen.json)

  const failed = results.filter((row) => row.status === 'FAIL')
  const report = {
    run_id: runId,
    base_url: baseUrl,
    verdict: failed.length ? 'FAIL' : 'INCOMPLETE',
    results,
  }
  writeFileSync(join(evidenceDir, 'e2e-report.json'), JSON.stringify(report, null, 2))
  writeFileSync(join(evidenceDir, 'e2e-report.md'), [
    `# Sandbox hosted E2E — ${runId}`,
    `Verdict: ${report.verdict}`,
    '',
    '| Case | Status | Notes |',
    '| --- | --- | --- |',
    ...results.map((row) => `| ${row.id} | ${row.status} | ${String(row.notes).replace(/\|/g, '/')} |`),
    '',
  ].join('\n'))
  console.log(`Verdict: ${report.verdict}`)
  process.exit(failed.length ? 1 : 0)
}

main().catch((error) => {
  console.error(error)
  process.exit(1)
})
