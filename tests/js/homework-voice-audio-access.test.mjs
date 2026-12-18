import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'

const routes = readFileSync(new URL('../../routes/api.php', import.meta.url), 'utf8')
const controller = readFileSync(new URL('../../app/Http/Controllers/Api/Learning/LearnerSupportController.php', import.meta.url), 'utf8')
const parentBlade = readFileSync(new URL('../../resources/views/parent/dashboard.blade.php', import.meta.url), 'utf8')
const learnerSection = routes.slice(
  routes.indexOf("Route::middleware('learner.teacher.section')"),
  routes.indexOf("Route::middleware(['learner.teacher.section', 'learner.learning.network']"),
)

test('homework voice notes stay playable for teachers and parents', () => {
  assert.match(routes, /Route::get\('\/task-messages\/\{note\}\/audio'/)
  assert.equal(learnerSection.includes('task-messages/{note}/audio'), false)
  const audioMethod = controller.slice(
    controller.indexOf('function assignmentMessageAudio'),
    controller.indexOf('function assignmentInstructionAudio'),
  )
  assert.match(audioMethod, /TeacherFeatures::enabled\(\) \|\| ParentFeatures::enabled\(\)/)
  assert.equal(audioMethod.includes('abortUnlessLearnerSectionEnabled'), false)
})

test('parent workspace declares its shell before the Vue bundle mounts', () => {
  assert.match(parentBlade, /data-platform-shell="parent"/)
})
