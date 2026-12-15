import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { normalizeParentView, PARENT_NAV } from '../../resources/js/scripts/parent/navigation.js'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const read = (relativePath) => fs.readFileSync(path.join(root, relativePath), 'utf8')

const reportsVue = read('resources/js/components/parent/ParentFamilyReports.vue')
const progressVue = read('resources/js/components/parent/ParentFamilyProgress.vue')
const moreVue = read('resources/js/components/parent/ParentFamilyMore.vue')
const dashboard = read('resources/js/views/ParentDashboard.vue')
const collector = read('app/Services/Parent/RecordParentLearningReportCollector.php')
const reader = read('app/Services/Parent/ParentLearningReportReader.php')

assert.match(reportsVue, /getParentReports/, 'Reports component still loads data from the shared reports API')
assert.match(reportsVue, /reports_home_practice/, 'Reports surface teacher-approved home practice')
assert.match(reportsVue, /reports_section_attendance/, 'Reports surface attendance when shared')
assert.match(reportsVue, /reports_evidence_note/, 'Reports explain AI vs teacher evidence')
assert.match(reportsVue, /reports\/\$\{(?:this\.)?active\.id\}\/download/, 'PDF download uses existing report endpoint')
assert.doesNotMatch(progressVue, /getParentReports/, 'Progress does not duplicate report generation logic')

assert.doesNotMatch(progressVue, /open-reports/, 'Progress no longer links to the Reports destination')
assert.doesNotMatch(moreVue, /id:\s*'reports'/, 'More hub hides Reports')
assert.doesNotMatch(dashboard, /ParentFamilyReports/, 'Dashboard no longer mounts the Reports page')
assert.equal(normalizeParentView('reports'), 'children', 'Deep links to reports redirect to children')
assert.ok(!PARENT_NAV.some((item) => item.id === 'reports'), 'Sidebar nav hides Reports')

assert.match(collector, /homePractice/, 'Collector builds home practice from teacher tasks')
assert.match(collector, /private function attendance/, 'Collector includes attendance in the period snapshot')
assert.match(reader, /ViewAttendance/, 'Reader respects attendance permission')
assert.match(reader, /visibleHomePractice/, 'Reader gates home practice by guardian permissions')

console.log('phase-07-parent-reports-verify.mjs: ok')
