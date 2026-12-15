import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
const require = createRequire(import.meta.url)
const { parse, compileStyle } = require('@vue/compiler-sfc')
const postcss = require('postcss')

// Compile the real scoped styles: a misplaced :global() can silently turn an
// icon rule into [dir=rtl] { transform: scaleX(-1) }, mirroring Arabic text.
for (const file of ['views/BetaTeacherOnboarding.vue', 'components/teacher/BetaTeacherChecklist.vue']) {
  const source = readFileSync(new URL(`../../resources/js/${file}`, import.meta.url), 'utf8')
  const { descriptor } = parse(source)
  for (const style of descriptor.styles) {
    const result = compileStyle({ source: style.content, filename: file, id: 'data-v-test', scoped: style.scoped })
    assert.deepEqual(result.errors, [])
    postcss.parse(result.code).walkRules(rule => {
      if (!rule.nodes.some(node => node.prop === 'transform' && /scaleX\(-1\)/.test(node.value))) return
      for (const selector of rule.selector.split(',')) {
        assert.match(selector, /\.bi-(arrow-right|chevron-right|chevron-left)/, `Mirroring must target a directional icon, not Arabic text: ${selector}`)
      }
    })
  }
}
console.log('beta-onboarding-rtl: scoped CSS only mirrors navigation icons')
