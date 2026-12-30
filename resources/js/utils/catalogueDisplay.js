/**
 * Read plan prices and allowances from the backend catalogue payload.
 * Missing catalogue data is treated as unavailable, not as hardcoded fallbacks.
 */

export function cataloguePayload() {
  if (typeof window === 'undefined') return null
  const catalogue = window.mutqinBilling?.catalogue
  return catalogue && typeof catalogue === 'object' ? catalogue : null
}

export function catalogueReady() {
  return cataloguePayload() !== null
}

export function cataloguePlan(planId) {
  const catalogue = cataloguePayload()
  const plan = catalogue?.plans?.[planId]
  return plan && typeof plan === 'object' ? plan : null
}

export function catalogueAmount(planId, cadence) {
  const plan = cataloguePlan(planId)
  const key = cadence === 'annual' || cadence === 'year' ? 'year' : 'month'
  const display = plan?.prices?.[key]?.display
  return display == null ? '' : String(display)
}

export function catalogueYearlyEquivalent(planId) {
  const plan = cataloguePlan(planId)
  const display = plan?.yearly_monthly_equivalent?.display
  return display == null ? '' : String(display)
}

export function catalogueAllowance(planId, key) {
  const plan = cataloguePlan(planId)
  const allowance = plan?.allowances?.[key]
  if (!allowance || typeof allowance !== 'object') return undefined
  return allowance.unlimited ? null : allowance.limit
}

export function catalogueFeature(planId, key) {
  const plan = cataloguePlan(planId)
  if (!plan?.features || !Object.prototype.hasOwnProperty.call(plan.features, key)) {
    return undefined
  }
  return plan.features[key]
}

export function catalogueSavingsPercent() {
  const catalogue = cataloguePayload()
  const value = Number(catalogue?.annual_savings_percent)
  return Number.isFinite(value) ? value : null
}

export function allowanceLabel(limit, unlimitedLabel, perDayLabel) {
  if (limit === null) return unlimitedLabel
  if (limit === undefined) return ''
  return typeof perDayLabel === 'function' ? perDayLabel(limit) : String(limit)
}
