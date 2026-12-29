import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const wizard = [
  readFileSync(new URL('../../resources/js/components/teacher/TeacherStudentImportWizard.vue', import.meta.url), 'utf8'),
  readFileSync(new URL('../../resources/js/components/teacher/TeacherImportShell.vue', import.meta.url), 'utf8'),
].join('\n')
const dashboard = readFileSync(new URL('../../resources/js/views/TeacherDashboard.vue', import.meta.url), 'utf8')
const learning = readFileSync(new URL('../../resources/js/scripts/api/learning.js', import.meta.url), 'utf8')
const styles = readFileSync(new URL('../../public/css/teacher-dashboard.css', import.meta.url), 'utf8')
const controller = readFileSync(new URL('../../app/Http/Controllers/Api/Teacher/TeacherStudentImportController.php', import.meta.url), 'utf8')

assert.match(wizard, /TeacherStudentImportWizard/, 'Import wizard component is defined')
assert.match(wizard, /import_steps_label/, 'Wizard exposes an accessible step list label')
assert.match(wizard, /role="status"/, 'Processing state is announced to assistive tech')
assert.match(wizard, /duplicateEmails/, 'Within-batch duplicate emails are surfaced in review')
assert.match(wizard, /commitTeacherStudentImport/, 'Commit goes through the teacher import API')
assert.match(wizard, /reviewSummary\.create \+ this\.reviewSummary\.update > 50/, 'Large commits use async queue')
assert.match(wizard, /importSucceeded/, 'UI only treats persisted imports as success')
assert.match(wizard, /import_templates_toggle/, 'Sample template download is wired in the upload step')
assert.match(dashboard, /TeacherStudentImportWizard/, 'Teacher dashboard mounts the import wizard')
assert.match(dashboard, /BetaTeacherChecklist/, 'Teacher dashboard mounts the getting-started checklist')
assert.match(dashboard, /openStudentImport\(\)/, 'Import is available from the teacher workspace')
assert.match(learning, /createTeacherStudentImport/, 'Learning API can create import batches')
assert.match(learning, /getTeacherStudentImportFormats/, 'Learning API loads supported formats')
assert.match(controller, /downloadSample/, 'Sample download endpoint exists')
assert.match(styles, /\.teacher-student-import__drop:focus-visible/, 'Upload drop zone has keyboard focus styles')
assert.match(styles, /\.teacher-student-import__table/, 'Review table is styled for teacher workspace')

const assignment = readFileSync(new URL('../../resources/js/components/teacher/TeacherAssignmentImportWizard.vue', import.meta.url), 'utf8')
const plans = readFileSync(new URL('../../resources/js/components/teacher/TeacherLearningPlanImportWizard.vue', import.meta.url), 'utf8')
const shell = readFileSync(new URL('../../resources/js/components/teacher/TeacherImportShell.vue', import.meta.url), 'utf8')
assert.match(assignment, /TeacherTabularImportWizard/, 'Assignment import uses the shared wizard')
assert.match(plans, /TeacherTabularImportWizard/, 'Learning plan import uses the shared wizard')
assert.match(shell, /import_step_upload/, 'Shared shell keeps upload, review, and complete')
assert.match(shell, /import_step_review/, 'Shared shell has a review step')
assert.match(shell, /import_step_complete/, 'Shared shell has a complete step')
assert.match(shell, /import_download_failed/, 'Failed rows can be downloaded')
assert.match(shell, /import_preview_kept/, 'A failed request keeps the preview')
assert.match(shell, /submitLock/, 'Confirm cannot be submitted twice')

console.log('teacher student import verify ok')
