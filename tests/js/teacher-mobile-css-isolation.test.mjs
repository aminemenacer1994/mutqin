import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import postcss from 'postcss'

const file = 'resources/js/styles/teacher-mobile.css'
const before = execFileSync('git', ['show', `HEAD:${file}`], { encoding: 'utf8' })
const after = readFileSync(new URL(`../../${file}`, import.meta.url), 'utf8')
function declarations(css) {
  const map = new Map()
  postcss.parse(css).walkDecls(decl => {
    const rule = decl.parent
    if (rule.type !== 'rule') return
    const media = []
    for (let parent = rule.parent; parent; parent = parent.parent) {
      if (parent.type === 'atrule' && parent.name === 'media') media.push(parent.params)
    }
    const key = JSON.stringify([media, rule.selector, decl.prop])
    map.set(key, `${decl.value}${decl.important ? ' !important' : ''}`)
  })
  return map
}
const oldRules = declarations(before), newRules = declarations(after)
let changes = 0
for (const key of new Set([...oldRules.keys(), ...newRules.keys()])) {
  if (oldRules.get(key) === newRules.get(key)) continue
  const [media, selector] = JSON.parse(key)
  assert.ok(media.some(query => /max-width:\s*(\d+(?:\.\d+)?)px/.test(query) && Number(query.match(/max-width:\s*(\d+(?:\.\d+)?)px/)[1]) <= 991.98), `Desktop CSS change: ${key}`)
  assert.ok(selector.includes('[data-platform-shell="teacher"]'), `Unscoped platform CSS change: ${key}`)
  changes++
}
assert.ok(changes > 0)
console.log(`PASS ${changes} CSS changes are teacher-only and below 992px`)
