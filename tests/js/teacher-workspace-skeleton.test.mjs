import assert from 'node:assert/strict'
import fs from 'node:fs'
import { fileURLToPath } from 'node:url'

const root = fileURLToPath(new URL('../../', import.meta.url))
const skeleton = fs.readFileSync(`${root}resources/js/components/teacher/TeacherWorkspaceSkeleton.vue`, 'utf8')
const css = fs.readFileSync(`${root}resources/js/views/TeacherDashboard.css`, 'utf8')

assert.match(skeleton, /variant === 'students'/)
assert.match(skeleton, /variant === 'attendance'/)
assert.match(skeleton, /variant === 'assignments'/)
assert.match(skeleton, /aria-busy="true"/)
assert.match(skeleton, /app-status__spinner/)
assert.match(css, /\.teacher-workspace-skeleton/)
assert.match(css, /prefers-reduced-motion: reduce[\s\S]*\.teacher-workspace-skeleton/)