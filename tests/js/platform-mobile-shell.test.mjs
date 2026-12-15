import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const platformMobile = readFileSync(join(root, 'resources/js/styles/platform-mobile.css'), 'utf8')
const teacherDashScss = readFileSync(join(root, 'resources/sass/teacher-dashboard.scss'), 'utf8')
const polish = readFileSync(join(root, 'resources/js/styles/preview-landing-polish.css'), 'utf8')

assert.match(teacherDashScss, /platform-mobile\.css/)
assert.match(platformMobile, /data-platform-shell="student"/)
assert.match(platformMobile, /data-platform-shell="parent"/)
assert.match(platformMobile, /font-size:\s*16px/)
assert.match(platformMobile, /safe-area-inset/)
assert.match(polish, /preview-product-stage__tabs[\s\S]*overflow-x:\s*auto/)

console.log('platform-mobile-shell.test.mjs: ok')