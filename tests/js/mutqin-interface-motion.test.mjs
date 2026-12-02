import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const motionCss = readFileSync(join(root, 'resources/js/styles/mutqin-interface-motion.css'), 'utf8')
const appScss = readFileSync(join(root, 'resources/sass/app.scss'), 'utf8')
const buttonsCss = readFileSync(join(root, 'resources/js/styles/mutqin-buttons.css'), 'utf8')
const memorisationCss = readFileSync(join(root, 'resources/js/views/Memorisation.css'), 'utf8')

assert.match(motionCss, /--motion-hover/)
assert.match(motionCss, /--motion-ease-out/)
assert.match(motionCss, /\.mutqin-btn-animate/)
assert.match(motionCss, /\.mutqin-disclosure/)
assert.match(motionCss, /@keyframes mutqin-save-settle/)
assert.match(motionCss, /profile-submit-btn\.is-success/)
assert.match(motionCss, /@media \(prefers-reduced-motion: reduce\)/)
assert.match(motionCss, /\[data-reduce-motion="1"\]/)
assert.match(motionCss, /\[data-platform-shell="parent"\]/)
assert.match(motionCss, /\.app :is\(\.tools-btn/)
assert.match(motionCss, /\.student-progress__details/)
assert.match(motionCss, /\.admin-console/)

assert.match(appScss, /mutqin-interface-motion\.css/)
assert.match(buttonsCss, /--motion-transition-color/)
assert.match(memorisationCss, /mutqin-interface-motion\.css/)
assert.doesNotMatch(memorisationCss, /\.mutqin-btn-animate \{/)

console.log('mutqin-interface-motion.test.mjs: ok')