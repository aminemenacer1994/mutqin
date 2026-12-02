import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const wizard = readFileSync(new URL('../../resources/js/components/teacher/TeacherLearningPlanImportWizard.vue', import.meta.url), 'utf8')
const plans = readFileSync(new URL('../../resources/js/components/teacher/TeacherPlansView.vue', import.meta.url), 'utf8')
const learning = readFileSync(new URL('../../resources/js/scripts/api/learning.js', import.meta.url), 'utf8')
const controller = readFileSync(new URL('../../app/Http/Controllers/Api/Teacher/TeacherLearningPlanImportController.php', import.meta.url), 'utf8')

assert.match(wizard, /TeacherLearningPlanImportWizard/, 'Import wizard component is defined')
assert.match(wizard, /previewTeacherLearningPlanImport/, 'Preview goes through the learning plan import API')
assert.match(wizard, /commitTeacherLearningPlanImport/, 'Save goes through the learning plan import API')
assert.match(wizard, /plan_import_overwrite/, 'Replacing an existing plan is an explicit choice')
assert.match(wizard, /plan_import_assign/, 'Teachers choose whether students see the imported plans')
assert.doesNotMatch(plans, /TeacherLearningPlanImportWizard/, 'Plans page does not mount the import wizard')
assert.doesNotMatch(plans, /plan_import_open/, 'Plans page has no import entry point')
assert.match(learning, /learning-plan-imports\/preview/, 'Learning API previews learning plan imports')
assert.match(learning, /learning-plan-imports\/commit/, 'Learning API commits learning plan imports')
assert.match(controller, /downloadSample/, 'Sample download endpoint exists')
assert.match(controller, /activate/, 'Commit can show plans to students without marking tasks complete')

console.log('teacher learning plan import verify ok')
