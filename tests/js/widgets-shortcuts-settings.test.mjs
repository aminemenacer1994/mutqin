import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

const read = (rel) => readFileSync(fileURLToPath(new URL(rel, import.meta.url)), 'utf8')

const component = read('../../resources/js/components/widgets/WidgetsShortcutsSettings.vue')
const learner = read('../../resources/js/components/teacher/LearnerSettingsSection.vue')
const teacher = read('../../resources/js/components/teacher/TeacherSettingsSection.vue')
const parent = read('../../resources/js/components/parent/ParentFamilySettings.vue')

assert.match(component, /WidgetsShortcutsSettings/, 'settings component exports name')
assert.match(component, /widgets\.page\.title/, 'plain widgets heading')
assert.match(component, /widgets\.page\.search_notice/, 'explains widget search needs the app')
assert.match(component, /widgets\.page\.app_required/, 'does not mark web previews as already installable')
assert.match(component, /sanitizeSetupStep/, 'rewrites stale cached setup copy')
assert.match(component, /resolveEnMessage/, 'resolves setup steps when i18n message is an array')
assert.match(component, /TeacherSettingToggle/, 'privacy uses the platform toggle')
assert.match(component, /TeacherDialog/, 'setup instructions open in a dialog')
assert.match(component, /teacher_todays_teaching/, 'teacher widgets')
assert.match(component, /teacher_attendance/, 'teacher attendance widget')
assert.match(component, /teacher_students_needing_attention/, 'teacher attention widget')
assert.match(component, /todays_learning/, 'student learning widget')
assert.match(component, /smart_revision/, 'student revision widget')
assert.match(component, /continue_learning/, 'student continue widget')
assert.match(component, /parent_children_overview/, 'parent overview widget')
assert.match(component, /parent_todays_homework/, 'parent homework widget')
assert.match(component, /parent_teacher_updates/, 'parent updates widget')
assert.doesNotMatch(component, /clients\//, 'no repository paths in the settings UI')
assert.doesNotMatch(component, /WidgetKit|Glance|WorkManager/, 'no developer widget terms in the settings UI')
assert.match(learner, /WidgetsShortcutsSettings role="learner"/, 'learner settings pass the student role')
assert.match(teacher, /WidgetsShortcutsSettings role="teacher"/, 'teacher settings pass the teacher role')
assert.match(parent, /WidgetsShortcutsSettings role="parent"/, 'parent settings pass the parent role')
assert.match(learner, /selectedSection === 'widgets'/, 'learner settings tab')
assert.match(teacher, /selectedSection === 'widgets'/, 'teacher settings tab')
assert.match(read('../../resources/js/scripts/teacher/constants.js'), /id: 'widgets'/, 'teacher tab constant')

console.log('widgets-shortcuts-settings.test.mjs: ok')
