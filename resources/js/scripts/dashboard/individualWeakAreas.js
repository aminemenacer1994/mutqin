/** Collapse repeated weak-area rows onto one canonical surah and ayah. */
export function groupWeakItems(items) {
  const map = new Map()
  for (const item of items || []) {
    const surah = Number(item?.surah_number || item?.surah || 0)
    const ayah = Number(item?.from || item?.ayah_number || item?.ayah || 0)
    const key = `${surah}:${ayah}`
    const existing = map.get(key)
    if (!existing) {
      map.set(key, { ...item, surah_number: surah, from: ayah })
      continue
    }
    const flagged = Math.max(Number(existing.flagged_checks || 0), Number(item.flagged_checks || 0))
    const newer = String(item.last_identified_at || '') > String(existing.last_identified_at || '')
    map.set(key, { ...(newer ? item : existing), surah_number: surah, from: ayah, flagged_checks: flagged })
  }
  return [...map.values()].sort((a, b) => String(b.last_identified_at || '').localeCompare(String(a.last_identified_at || '')))
}
