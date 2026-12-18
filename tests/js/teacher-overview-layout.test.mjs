import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const source = readFileSync(new URL('../../resources/js/components/teacher/TeacherOverviewSection.vue', import.meta.url), 'utf8')
const template = source.slice(source.indexOf('<template>'), source.indexOf('<script>'))

const kpi = template.indexOf('TeacherKpiGrid')
const queue = template.indexOf('teacher-overview-queue')

assert.ok(kpi > 0 && queue > kpi, 'Overview keeps the metric grid and the action queue')
assert.match(source, /if \(this\.mobileShell\) return \[\]/, 'Mobile overview avoids duplicating the need-a-look list')
assert.doesNotMatch(template, /teacher\.today_priorities/)
assert.doesNotMatch(template, /teacher-overview-columns/)
assert.doesNotMatch(template, /NotificationCentre/)
assert.doesNotMatch(template, /TeacherClassPerformanceSummary/)
assert.doesNotMatch(template, /teacher-overview-trends/)
assert.doesNotMatch(template, /<TeacherActivityChart/)
assert.doesNotMatch(template, /overview_task_status/)

const css = readFileSync(new URL('../../resources/js/views/TeacherDashboard.css', import.meta.url), 'utf8')
assert.match(css, /grid-template-columns: repeat\(4, minmax\(0, 1fr\)\)/)
assert.match(css, /@media \(max-width: 1100px\)[\s\S]*repeat\(2, minmax\(0, 1fr\)\)/)
assert.match(css, /@media \(max-width: 720px\)[\s\S]*teacher-overview-facts__grid--quad \{ grid-template-columns: 1fr; \}/)
assert.match(css, /teacher-insights__charts \{[^}]*grid-template-columns: repeat\(2, minmax\(0, 1fr\)\)/)
assert.match(css, /@media \(max-width: 860px\)[\s\S]*teacher-insights__charts \{ grid-template-columns: minmax\(0, 1fr\); \}/)

const constants = readFileSync(new URL('../../resources/js/scripts/teacher/constants.js', import.meta.url), 'utf8')
assert.match(constants, /TEACHER_CHART_DAY_OPTIONS = \[7, 30, 90\]/)

console.log('teacher-overview-layout.test.mjs: ok')
