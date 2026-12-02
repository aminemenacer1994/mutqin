import {
  formatConversationWhen as formatConversationWhenCore,
  formatUnambiguousDate,
} from '../../utils/appDateTime.js'

export function formatWhen(value, locale = 'en', timeZone) {
  return formatUnambiguousDate(value, locale, timeZone, { withYear: false })
}

export function formatConversationWhen(value, locale = 'en', timeZone) {
  const t = (key) => key
  return formatConversationWhenCore(value, t, locale, timeZone)
}

export function activityName(t, activity) {
  if (!activity) return ''
  const key = `parent.activity_${activity}`
  const label = t(key)
  return label && label !== key ? label : activity
}

export function activityIcon(activity) {
  if (activity === 'hifz') return 'bi bi-journal-bookmark'
  if (activity === 'tajweed') return 'bi bi-soundwave'
  if (activity === 'revision') return 'bi bi-arrow-repeat'
  return 'bi bi-book'
}

export function passageLabel(item) {
  if (!item) return ''
  const range = item.ayah_start && item.ayah_end ? `${item.ayah_start}–${item.ayah_end}` : ''
  const passage = [item.surah_name, range].filter(Boolean).join(' · ')
  const custom = String(item.title || '').trim()
  if (!custom) return passage
  if (!passage || custom === passage) return custom
  return `${custom} · ${passage}`
}

export function learningLabel(t, learning) {
  if (!learning) return ''
  if (learning.plan_title) return learning.plan_title
  return [activityName(t, learning.activity), passageLabel(learning)].filter(Boolean).join(' · ')
}

export function initial(name) {
  const parts = String(name || '').trim().split(/\s+/).filter(Boolean)
  return ((parts[0]?.[0] || '') + (parts[1]?.[0] || '')).toUpperCase() || '?'
}