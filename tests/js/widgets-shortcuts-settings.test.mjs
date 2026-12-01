import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

const read = (rel) => readFileSync(fileURLToPath(new URL(rel, import.meta.url)), 'utf8')

const component = read('../../resources/js/components/widgets/WidgetsShortcutsSettings.vue')
const learner = read('../../resources/js/components/teacher/LearnerSettingsSection.vue')
const teacher = read('../../resources/js/components/teacher/TeacherSettingsSection.vue')

assert.match(component, /widgets\.settings\.native_only_disclaimer/, 'native vs shortcut disclaimer')
assert.match(component, /widgets\.settings\.shortcut_not_widget/, 'PWA shortcut distinction')
assert.match(component, /WidgetsShortcutsSettings/, 'settings component exports name')
assert.match(learner, /selectedSection === 'widgets'/, 'learner settings tab')
assert.match(teacher, /selectedSection === 'widgets'/, 'teacher settings tab')
assert.match(read('../../resources/js/scripts/teacher/constants.js'), /id: 'widgets'/, 'teacher tab constant')