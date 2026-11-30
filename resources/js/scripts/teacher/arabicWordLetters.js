/**
 * Split a canonical Arabic word into letters for teacher marking.
 * Quranic marks stay with the letter they follow. This is the spelling,
 * not a position inside a Mushaf page glyph.
 *
 * @param {string} text
 * @returns {Array<{ index: number, glyph: string }>}
 */
export function arabicWordLetters(text) {
  const raw = String(text || '').replace(/\u0640/g, '').trim()
  if (!raw) return []
  const parts = raw.match(/\p{L}\p{M}*/gu) || []
  return parts.map((glyph, index) => ({ index, glyph }))
}
