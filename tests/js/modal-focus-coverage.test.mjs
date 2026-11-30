import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (path) => readFileSync(join(root, path), 'utf8')

const modals = [
  ['resources/js/components/AskMutqinModal.vue', /handleModalKeydown/],
  ['resources/js/components/mrMutqin/MrMutqinAssistantModal.vue', /handleModalKeydown/],
  ['resources/js/components/SessionVoiceAssistant.vue', /handleModalKeydown/],
  ['resources/js/components/seo/WalkthroughVideoModal.vue', /handleModalKeydown/],
  ['resources/js/components/preview/PreviewSandboxWalkthrough.vue', /handleModalKeydown/],
  ['resources/js/views/AdminDashboard.vue', /onAdminModalKeydown[\s\S]*handleModalKeydown/],
  ['resources/js/components/WaitingListLaunchEmail.vue', /handleModalKeydown/],
  ['resources/js/components/RegisteredUserBroadcastEmail.vue', /handleModalKeydown/],
  ['resources/js/components/teacher/TeacherNav.vue', /handleModalKeydown/],
]

for (const [path, pattern] of modals) {
  assert.match(read(path), pattern, `${path} must wire shared modal focus + Escape`)
}

const memorisation = read('resources/js/views/Memorisation.vue')
assert.match(
  memorisation,
  /quiz-overlay[\s\S]*?onModalOverlayKeydown[\s\S]*?quizModalDialog[\s\S]*?stopQuiz/,
  'quiz overlay must trap focus and close on Escape',
)
assert.match(
  memorisation,
  /memory-check-overlay[\s\S]*?onModalOverlayKeydown[\s\S]*?memoryCheckDialog[\s\S]*?skipAdaptiveQuestion/,
  'memory-check overlay must trap focus and close on Escape',
)

console.log('modal-focus-coverage.test.mjs: ok')